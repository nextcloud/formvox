<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Integration\Store;

use OCA\Files_Trashbin\Trash\ITrashManager;
use OCA\Files_Versions\Versions\IVersionManager;
use OCA\FormVox\Listener\FormRemovedListener;
use OCA\FormVox\Store\FormConverter;
use OCA\FormVox\Store\FormFolders;
use OCA\FormVox\Store\FormMigration;
use OCA\FormVox\Store\FormStore;
use OCA\FormVox\Store\StoredForm;
use OCA\FormVox\Tests\Integration\IntegrationTestCase;
use OCP\App\IAppManager;
use OCP\Constants;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\GenericEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\Node\BeforeNodeCopiedEvent;
use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Events\Node\BeforeNodeTouchedEvent;
use OCP\Files\Events\Node\BeforeNodeWrittenEvent;
use OCP\Files\Events\Node\NodeCopiedEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Events\Node\NodeTouchedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Node;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use OCP\Util;

/**
 * Against a real Nextcloud: moving a form in tidies its file and clears what was beside it without Nextcloud telling
 * anyone. No file hook and no node event fires, which activity, notifications, push and mail hang off; no activity is
 * made, nothing lands in the trash, the versions of what went are gone, and the file cache is as the disk is.
 *
 * @group DB
 */
class SilentHousekeepingIntegrationTest extends IntegrationTestCase {
	private const GROUP = '3c4d5e6f-7a8b-4c9d-8e0f-1a2b3c4d5e6f';
	private const REVISION = 'fedcba9876543210';
	private const KINDS = ['uploads', 'branding', 'templates', 'pdfs'];
	/** Someone who shares a folder with the form's owner. */
	private const SHARER = 'formvox-int-sharer';
	/** The file hooks of Nextcloud's view: activity's own, and the bridge to the node events. */
	private const HOOKS = ['write', 'post_write', 'create', 'post_create', 'update', 'post_update', 'delete', 'post_delete', 'touch', 'post_touch', 'rename', 'post_rename', 'copy', 'post_copy'];
	private const EVENTS = [
		BeforeNodeWrittenEvent::class, NodeWrittenEvent::class, BeforeNodeCreatedEvent::class, NodeCreatedEvent::class,
		BeforeNodeDeletedEvent::class, NodeDeletedEvent::class, BeforeNodeTouchedEvent::class, NodeTouchedEvent::class,
		BeforeNodeRenamedEvent::class, NodeRenamedEvent::class, BeforeNodeCopiedEvent::class, NodeCopiedEvent::class,
	];
	/** The node API's own events, which flow rules hang off; they also fire for a version file. */
	private const NODE_HOOKS = ['preWrite', 'postWrite', 'preCreate', 'postCreate', 'preDelete', 'postDelete', 'preTouch', 'postTouch', 'preRename', 'postRename', 'preCopy', 'postCopy'];

	/** @var list<string> what Nextcloud told of while listening: the hook or event, and its path */
	private static array $heard = [];
	private static bool $listening = false;
	/** @var array<string, callable(Event): void> */
	private array $listeners = [];

	/** A file hook's slot: OC_Hook calls it by the name it was connected with. */
	public static function __callStatic(string $name, array $arguments): void {
		if (self::$listening) {
			self::$heard[] = $name . ' ' . (string)($arguments[0]['path'] ?? '');
		}
	}

	protected function setUp(): void {
		parent::setUp();
		$this->reconnectNodeEvents();
		$this->reconnectActivity();
		$hooks = \OC_Hook::getHooks();
		foreach (self::HOOKS as $hook) {
			$connected = array_filter($hooks['OC_Filesystem'][$hook] ?? [], fn (array $slot) => $slot['class'] === self::class);
			if ($connected === []) {
				Util::connectHook('OC_Filesystem', $hook, self::class, 'heard_' . $hook);
			}
		}
		$dispatcher = Server::get(IEventDispatcher::class);
		foreach (self::EVENTS as $class) {
			$this->listeners[$class] = function (Event $event) use ($class): void {
				if (self::$listening) {
					$node = method_exists($event, 'getNode') ? $event->getNode() : (method_exists($event, 'getTarget') ? $event->getTarget() : null);
					self::$heard[] = substr($class, strrpos($class, '\\') + 1) . ' ' . ($node?->getPath() ?? '');
				}
			};
			$dispatcher->addListener($class, $this->listeners[$class]);
		}
		foreach (self::NODE_HOOKS as $hook) {
			$name = '\\OCP\\Files::' . $hook;
			$this->listeners[$name] = function (Event $event) use ($name): void {
				$subject = $event instanceof GenericEvent ? $event->getSubject() : null;
				$path = ($subject instanceof Node ? $subject : (is_array($subject) ? ($subject[0] ?? null) : null))?->getPath() ?? '';
				// The owner's files and versions; what goes to app data is no one's file to tell of.
				if (self::$listening && str_starts_with($path, '/' . $this->ownerUid . '/')) {
					self::$heard[] = $name . ' ' . $path;
				}
			};
			$dispatcher->addListener($name, $this->listeners[$name]);
		}
		self::$heard = [];
		self::$listening = false;
	}

	protected function tearDown(): void {
		self::$listening = false;
		$dispatcher = Server::get(IEventDispatcher::class);
		foreach ($this->listeners as $class => $listener) {
			$dispatcher->removeListener($class, $listener);
		}
		parent::tearDown();
	}

	/** Activity hooks into the view as the app does at boot; an earlier test class may have cleared every hook. */
	private function reconnectActivity(): void {
		if (!class_exists(\OCA\Activity\FilesHooksStatic::class) || !Server::get(IAppManager::class)->isEnabledForUser('activity')) {
			return;
		}
		$slots = \OC_Hook::getHooks()['OC_Filesystem']['delete'] ?? [];
		if (array_filter($slots, fn (array $slot) => $slot['class'] === \OCA\Activity\FilesHooksStatic::class) !== []) {
			return;
		}
		Util::connectHook('OC_Filesystem', 'post_create', \OCA\Activity\FilesHooksStatic::class, 'fileCreate');
		Util::connectHook('OC_Filesystem', 'post_update', \OCA\Activity\FilesHooksStatic::class, 'fileUpdate');
		Util::connectHook('OC_Filesystem', 'delete', \OCA\Activity\FilesHooksStatic::class, 'fileDelete');
	}

	/** A form as 1.5 wrote it, in a folder of its own, with its folders beside it and a logo that has a version. */
	private function legacy(): File {
		$file = $this->writeFormFile($this->userFolder->newFolder('Housekeeping ' . uniqid()), 'Legacy', [
			'questions' => [['id' => 'name', 'type' => 'text', 'question' => 'Name'], ['id' => 'cv', 'type' => 'file', 'question' => 'CV']],
			'settings' => ['public_token' => 'tok-silent-123'],
			'responses' => [
				['id' => 'r1', 'submitted_at' => '2026-10-01T10:00:00+00:00', 'answers' => ['name' => 'Alice',
					'cv' => [['responseId' => self::GROUP, 'filename' => 'cv.pdf', 'originalName' => 'cv.pdf']]]],
			],
		]);
		// As a form from before the update is: written a while ago, not in the second it is moved in.
		$file->touch(time() - 3600);
		$beside = $file->getParent();
		$group = $beside->newFolder('.formvox-uploads-' . $file->getId())->newFolder(self::GROUP);
		$group->newFile('cv.pdf', 'the cv');
		// What a respondent uploaded under a form's name is no form: removing it removes none.
		$group->newFile('notes.fvform', 'not a form');
		$logo = $beside->newFolder('.formvox-branding-' . $file->getId())->newFile('block_logo.png', 'the first logo');
		// A minute older, so its version is named apart from the logo that replaces it.
		$logo->touch(time() - 60);
		$logo->putContent('the logo now');
		$beside->newFolder('.formvox-templates-' . $file->getId())->newFile('template.odt', 'odt');
		$beside->newFolder('.formvox-pdfs-' . $file->getId())->newFolder('r1')->newFile(self::REVISION . '.pdf', '%PDF-1.7 kept');
		return $file;
	}

	/** The form file again, through its owner, as a request after the move finds it. */
	private function reload(int $fileId): File {
		$file = $this->rootFolder->getUserFolder($this->ownerUid)->getFirstNodeById($fileId);
		$this->assertInstanceOf(File::class, $file);
		return $file;
	}

	private function logo(File $form): File {
		$logo = $form->getParent()->get('.formvox-branding-' . $form->getId() . '/block_logo.png');
		$this->assertInstanceOf(File::class, $logo);
		return $logo;
	}

	/** Where the owner's versions of what is in a folder beside the form are kept, on the form's own storage. */
	private function mirror(File $form, string $kind): string {
		return 'files_versions/' . substr(dirname($form->getInternalPath()), strlen('files/')) . '/.formvox-' . $kind . '-' . $form->getId();
	}

	/** @return list<string> the version files of $file, by path */
	private function versionFiles(File $file): array {
		$versions = Server::get(IVersionManager::class);
		$paths = [];
		foreach ($versions->getVersionsForFile($this->owner, $file) as $version) {
			try {
				$paths[] = $versions->getVersionFile($this->owner, $file, $version->getRevisionId())->getPath();
			} catch (\OCP\Files\NotFoundException) {
				// The current one: the file itself.
			}
		}
		return $paths;
	}

	private function versionRecords(int $fileId): int {
		return count($this->versionSizes($fileId));
	}

	/** @return array<int, int> the size each version record of the file holds, by its time */
	private function versionSizes(int $fileId): array {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select('timestamp', 'size')->from('files_versions')
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$sizes = [];
		foreach ($qb->executeQuery()->fetchAll() as $row) {
			$sizes[(int)$row['timestamp']] = (int)$row['size'];
		}
		return $sizes;
	}

	/** Activity rows, or null without the activity app. */
	private function activities(): ?int {
		if (!Server::get(IAppManager::class)->isEnabledForUser('activity')) {
			return null;
		}
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select($qb->func()->count('*'))->from('activity');
		return (int)$qb->executeQuery()->fetchOne();
	}

	/** What the owner's trash holds, by name. */
	private function trash(): array {
		return array_map(fn ($item) => $item->getName(), Server::get(ITrashManager::class)->listTrashRoot($this->owner));
	}

	/** Listening proves something only where Nextcloud tells of what a user does: a file of their own is heard. */
	private function assertListening(): void {
		$activities = $this->activities();
		self::$listening = true;
		$this->userFolder->newFile('control ' . uniqid() . '.txt', 'a user wrote this');
		self::$listening = false;
		$this->assertNotEmpty(array_filter(self::$heard, fn (string $line) => str_starts_with($line, 'heard_post_create ')), 'the file hooks are heard');
		$this->assertNotEmpty(array_filter(self::$heard, fn (string $line) => str_starts_with($line, 'NodeCreatedEvent ')), 'the node events are heard');
		$this->assertNotEmpty(array_filter(self::$heard, fn (string $line) => str_starts_with($line, '\\OCP\\Files::postCreate ')), 'the node API\'s events are heard');
		if ($activities !== null) {
			$this->assertGreaterThan($activities, $this->activities(), 'activity is made for what a user does');
		}
		self::$heard = [];
	}

	/** The file cache as the disk is: nothing of the folders beside the form, and each folder as large as what it holds. */
	private function assertCacheMatchesDisk(File $form): void {
		$storage = $form->getStorage();
		$cache = $storage->getCache();
		$folder = dirname($form->getInternalPath());
		foreach (self::KINDS as $kind) {
			$path = $folder . '/.formvox-' . $kind . '-' . $form->getId();
			$this->assertFalse($storage->file_exists($path), $kind . ' is gone from the disk');
			$this->assertFalse($cache->inCache($path), $kind . ' is gone from the file cache');
		}
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select($qb->func()->count('*'))->from('filecache')
			->where($qb->expr()->eq('storage', $qb->createNamedParameter($cache->getNumericStorageId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->like('path', $qb->createNamedParameter($folder . '/.formvox-%')));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne(), 'no row of what was beside the form is left');
		$this->assertSame($storage->filesize($form->getInternalPath()), $cache->get($form->getInternalPath())->getSize(), 'the form file as large as on disk');
		foreach ([$folder, dirname($folder)] as $path) {
			$held = array_sum(array_map(fn ($entry) => $entry->getSize(), $cache->getFolderContents($path)));
			$this->assertSame($held, $cache->get($path)->getSize(), $path . ' as large as what it holds');
		}
	}

	public function testMovingAFormInTellsNobody(): void {
		$file = $this->legacy();
		$fileId = $file->getId();
		$logo = $this->logo($file);
		$logoVersions = $this->versionFiles($logo);
		$this->assertCount(1, $logoVersions, 'the logo has a version');
		$this->assertGreaterThan(0, $this->versionRecords($logo->getId()));
		$mirror = $this->mirror($file, 'branding');
		$this->assertTrue($file->getStorage()->is_dir($mirror), 'the logo\'s version is in a folder of its own');
		$this->assertTrue($file->getStorage()->getCache()->inCache($mirror));
		$before = $file->getStorage()->getCache()->get($file->getInternalPath());
		$folderBefore = $file->getStorage()->getCache()->get(dirname($file->getInternalPath()));
		$this->assertListening();
		$activities = $this->activities();
		// As the background job and occ do: nobody is logged in.
		$this->logout();

		self::$listening = true;
		$what = Server::get(FormMigration::class)->moveOne($fileId);
		self::$listening = false;

		$this->assertStringStartsWith('moved in', $what);
		$this->assertSame([], self::$heard, 'Nextcloud told of nothing');
		$file = $this->reload($fileId);
		$cache = $file->getStorage()->getCache();
		$this->assertSame($activities, $this->activities(), 'no activity');
		$form = Server::get(FormStore::class)->byFileId($fileId);
		$this->assertNotNull($form);
		$this->assertTrue($form->tidied);
		$this->assertTrue($form->filesMoved);
		$raw = json_decode((string)$file->getStorage()->file_get_contents($file->getInternalPath()), true);
		$this->assertSame([], $raw['responses'], 'tidied');
		$this->assertArrayNotHasKey('public_token', $raw['settings']);
		$after = $cache->get($file->getInternalPath());
		$this->assertSame($before->getMTime(), $after->getMTime(), 'the form keeps its time');
		$this->assertNotSame($before->getEtag(), $after->getEtag(), 'clients see the file changed');
		$this->assertSame($after->getSize(), $this->versionSizes($fileId)[$after->getMTime()] ?? null, 'the current version\'s record holds the tidied size');
		$this->assertNotSame($folderBefore->getEtag(), $cache->get(dirname($file->getInternalPath()))->getEtag(), 'and the folder it is in');
		$this->assertCacheMatchesDisk($file);
		$this->assertSame('the cv', Server::get(FormFolders::class)->kind($form->id, FormFolders::UPLOADS)->get(self::GROUP . '/cv.pdf')->getContent());
		$this->assertSame('the logo now', Server::get(FormFolders::class)->kind($form->id, FormFolders::BRANDING)->get('block_logo.png')->getContent());
		$this->assertSame([], array_values(array_filter($this->trash(), fn (string $name) => str_contains($name, '.formvox-') || preg_match('/^(cv\.pdf|notes\.fvform|block_logo\.png|template\.odt|' . self::REVISION . '\.pdf)\./', $name) === 1)), 'nothing in the trash');
		foreach ($logoVersions as $path) {
			$this->assertFalse($this->rootFolder->nodeExists($path), 'the logo\'s version went with it');
			$this->assertFalse($this->userFolder->getStorage()->getCache()->inCache(substr($path, strlen('/' . $this->ownerUid . '/'))), 'and its row in the file cache');
		}
		$this->assertSame(0, $this->versionRecords($logo->getId()), 'and its records');
		$this->assertFalse($cache->inCache($mirror), 'the folder it was in has no row left');
		$this->assertFalse($file->getStorage()->file_exists($mirror), 'nor is it on the disk');
		$this->assertTrue($file->getStorage()->is_dir(dirname($mirror)), 'the folder above it stays');
		$this->assertTrue($cache->inCache(dirname($mirror)));
		Server::get(FormRemovedListener::class)->flush();
		$this->assertNotNull(Server::get(FormStore::class)->byFileId($fileId), 'a removed file named as a form beside it removes no form');
		$this->assertNotContains($form->id, array_map(fn (StoredForm $stored) => $stored->id, Server::get(FormStore::class)->unsettled(1000)), 'nothing left to do');
	}

	/** What a run that stopped after the stamp left beside the form is cleared on the next run, as silently. */
	public function testWhatIsLeftBesideAfterTheStampIsClearedSilently(): void {
		$file = $this->legacy();
		$fileId = $file->getId();
		$this->assertListening();
		$activities = $this->activities();
		$this->logout();

		self::$listening = true;
		$form = Server::get(FormConverter::class)->convert($file);
		Server::get(FormStore::class)->markFilesMoved($form->id);
		$this->assertContains($form->id, array_map(fn (StoredForm $stored) => $stored->id, Server::get(FormStore::class)->unsettled(1000)), 'still to be cleared');
		$done = Server::get(FormMigration::class)->run(60.0);
		self::$listening = false;

		$this->assertGreaterThanOrEqual(1, $done['settled']);
		$this->assertSame([], self::$heard, 'Nextcloud told of nothing');
		$file = $this->reload($fileId);
		$this->assertSame($activities, $this->activities(), 'no activity');
		$this->assertCacheMatchesDisk($file);
		$this->assertSame('the cv', Server::get(FormFolders::class)->kind($form->id, FormFolders::UPLOADS)->get(self::GROUP . '/cv.pdf')->getContent(), 'brought over before it went');
		$this->assertNotContains($form->id, array_map(fn (StoredForm $stored) => $stored->id, Server::get(FormStore::class)->unsettled(1000)), 'nothing left to do');
		$this->assertNotNull(Server::get(FormStore::class)->byFileId($fileId));
	}

	/** A versions folder that holds anything else stays as it is: removing a folder on a storage removes what is in it. */
	public function testAVersionsFolderThatHoldsMoreStays(): void {
		$file = $this->legacy();
		$fileId = $file->getId();
		$mirror = $this->mirror($file, 'branding');
		$kept = $this->rootFolder->get('/' . $this->ownerUid . '/' . $mirror)->newFile('old_logo.png.v1600000000', 'a version of a logo removed long ago');
		$this->assertListening();
		$this->logout();

		self::$listening = true;
		$this->assertStringStartsWith('moved in', Server::get(FormMigration::class)->moveOne($fileId));
		self::$listening = false;

		$this->assertSame([], self::$heard, 'Nextcloud told of nothing');
		$file = $this->reload($fileId);
		$storage = $file->getStorage();
		$this->assertFalse($storage->file_exists(dirname($file->getInternalPath()) . '/.formvox-branding-' . $fileId), 'the branding folder is gone');
		$this->assertTrue($storage->is_dir($mirror), 'its versions folder stays');
		$this->assertSame('a version of a logo removed long ago', $storage->file_get_contents($mirror . '/old_logo.png.v1600000000'));
		$row = $storage->getCache()->get($mirror . '/old_logo.png.v1600000000');
		$this->assertNotFalse($row, 'and its row');
		$this->assertSame($kept->getId(), $row->getId());
		$this->assertTrue($storage->getCache()->inCache($mirror));
	}

	/**
	 * A folder someone shared with the owner, which the owner put in a folder beside a form, is not FormVox's own: the
	 * housekeeping leaves it and what is in it as it is, and the sharer's shares with it, and takes over only the
	 * owner's own files there.
	 */
	public function testAShareInAFolderBesideTheFormIsLeftAlone(): void {
		$file = $this->legacy();
		$fileId = $file->getId();
		$beside = $file->getParent()->getPath() . '/.formvox-uploads-' . $fileId;
		$users = Server::get(IUserManager::class);
		$users->get(self::SHARER)?->delete();
		$this->ensureUser(self::SHARER);
		try {
			$projects = $this->rootFolder->getUserFolder(self::SHARER)->newFolder('Projects ' . uniqid());
			$projects->newFile('plan.odt', 'the plan');
			$projects->newFolder('drafts')->newFile('draft.odt', 'a draft');
			$shares = Server::get(IShareManager::class);
			$withOwner = $shares->newShare();
			$withOwner->setNode($projects)->setShareType(IShare::TYPE_USER)->setSharedWith($this->ownerUid)
				->setSharedBy(self::SHARER)->setShareOwner(self::SHARER)->setPermissions(Constants::PERMISSION_ALL);
			$withOwner = $shares->createShare($withOwner);
			// Nextcloud accepts a user share on creation; on Nextcloud 32 that listener no longer runs once another test class tore down.
			$shares->acceptShare($withOwner, $this->ownerUid);
			$link = $shares->newShare();
			$link->setNode($projects)->setShareType(IShare::TYPE_LINK)->setSharedBy(self::SHARER)->setShareOwner(self::SHARER)
				->setPermissions(Constants::PERMISSION_READ);
			$link = $shares->createShare($link);
			// As the owner does in Files: the share into the folder beside the form.
			$this->loginAs($this->ownerUid);
			$received = $this->rootFolder->getUserFolder($this->ownerUid)->get($projects->getName());
			$received->move($beside . '/' . $projects->getName());
			$this->assertNotSame($file->getMountPoint()->getMountPoint(), $this->rootFolder->get($beside . '/' . $projects->getName())->getMountPoint()->getMountPoint(), 'mounted there');
			$this->assertListening();
			$this->logout();

			self::$listening = true;
			$form = Server::get(FormConverter::class)->convert($file);
			Server::get(FormStore::class)->markFilesMoved($form->id);
			$done = Server::get(FormMigration::class)->run(60.0);
			self::$listening = false;

			$this->assertGreaterThanOrEqual(1, $done['settled']);
			$this->assertSame([], self::$heard, 'Nextcloud told of nothing');
			$theirs = $this->rootFolder->getUserFolder(self::SHARER);
			$this->assertSame('the plan', $theirs->get($projects->getName() . '/plan.odt')->getContent(), 'the sharer keeps the folder and what is in it');
			$this->assertSame('a draft', $theirs->get($projects->getName() . '/drafts/draft.odt')->getContent());
			$this->assertTrue($projects->getStorage()->file_exists($projects->getInternalPath() . '/drafts/draft.odt'), 'on the disk too');
			$this->assertSame($projects->getId(), $shares->getShareById($withOwner->getFullId())->getNodeId(), 'and the share with the owner');
			$this->assertSame($projects->getId(), $shares->getShareById($link->getFullId())->getNodeId(), 'and its link');
			$this->assertSame([], Server::get(ITrashManager::class)->listTrashRoot($users->get(self::SHARER)), 'nothing of it in the trash');
			$uploads = Server::get(FormFolders::class)->kind($form->id, FormFolders::UPLOADS);
			$this->assertSame('the cv', $uploads->get(self::GROUP . '/cv.pdf')->getContent(), 'the owner\'s own file is taken over');
			$this->assertFalse($uploads->nodeExists($projects->getName()), 'what was shared is not copied');
			$mine = $this->rootFolder->getUserFolder($this->ownerUid);
			$this->assertFalse($this->rootFolder->nodeExists($beside . '/' . self::GROUP), 'the owner\'s own files are gone from beside the form');
			$this->assertTrue($this->rootFolder->nodeExists($beside . '/' . $projects->getName() . '/plan.odt'), 'the owner still has the share where they put it');
			foreach (['branding', 'templates', 'pdfs'] as $kind) {
				$this->assertFalse($mine->getStorage()->file_exists(dirname($file->getInternalPath()) . '/.formvox-' . $kind . '-' . $fileId), $kind . ' is gone');
			}
		} finally {
			self::$listening = false;
			$users->get(self::SHARER)?->delete();
		}
	}
}
