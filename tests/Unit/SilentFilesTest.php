<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\Service\SilentFiles;
use OCA\FormVox\Versions\IFormVersionCleaner;
use OCP\Files\Cache\ICache;
use OCP\Files\Cache\IUpdater;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Node;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ILockingStorage;
use OCP\Files\Storage\IStorage;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * FormVox's housekeeping in a user's files goes to the storage, never through the node or the view, which tell
 * activity, notifications, push, mail and versions: under Nextcloud's lock on the path and the folders above it, with
 * the file cache brought along, and the lock let go whatever happens.
 */
class SilentFilesTest extends TestCase {
	private const PATH = 'files/Forms/form.fvform';
	private const VERSION = 'files_versions/Forms/.formvox-branding-42/logo.png.v1700000000';
	private const FOLDER = 'files/Forms/.formvox-branding-42';
	private const MIRROR = 'files_versions/Forms/.formvox-branding-42';
	/** The owner's home, where FormVox puts what it keeps beside a form. */
	private const HOME = '/owner/';
	/** A folder someone shared with the owner, which the owner put beside a form. */
	private const SHARE = '/owner/files/Forms/.formvox-uploads-42/Projects/';

	/** @var list<string> what reached the storage, in order */
	private array $log = [];
	/** @var array<string, bool> the storage's answer per operation */
	private array $answers = ['file_put_contents' => true, 'touch' => true, 'unlink' => true, 'rmdir' => true, 'file_exists' => true];
	private ?string $refuseLockOn = null;
	private bool $touchThrows = false;
	/** @var array<string, list<string>|false> what each folder on the storage holds; false where it cannot be listed */
	private array $listings = [];
	/** @var array<string, true> paths the storage lists, as an object store may, but are no folder */
	private array $notFolders = [];
	/** @var list<string> */
	private array $tempDirs = [];
	/** @var list<string> what was logged at info */
	private array $logged = [];
	private IFormVersionCleaner $versions;

	protected function setUp(): void {
		parent::setUp();
		$this->versions = $this->createMock(IFormVersionCleaner::class);
	}

	private function silent(): SilentFiles {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $message): void {
			$this->logged[] = $message;
		});
		return new SilentFiles($this->createMock(ILockingProvider::class), $this->versions, $logger);
	}

	/** Where a node is mounted, and the folder above it; a node mounted apart from that folder is a mount's root. */
	private function placed(MockObject&Node $node, string $mount = self::HOME, string $above = self::HOME): void {
		$own = $this->createMock(IMountPoint::class);
		$own->method('getMountPoint')->willReturn($mount);
		$node->method('getMountPoint')->willReturn($own);
		$theirs = $this->createMock(IMountPoint::class);
		$theirs->method('getMountPoint')->willReturn($above);
		$parent = $this->createMock(Folder::class);
		$parent->method('getMountPoint')->willReturn($theirs);
		$node->method('getParent')->willReturn($parent);
	}

	/** @param array<string, bool>|null $answers the storage's own answers; null for those of the test */
	private function storage(?array $answers = null): IStorage {
		$updater = $this->createMock(IUpdater::class);
		$updater->method('update')->willReturnCallback(function (string $path, ?int $time = null, ?int $sizeDifference = null): void {
			$this->log[] = 'update ' . $path . ($time === null ? '' : ' ' . $time);
		});
		$updater->method('remove')->willReturnCallback(function (string $path): void {
			$this->log[] = 'remove ' . $path;
		});
		$cache = $this->createMock(ICache::class);
		$cache->method('update')->willReturnCallback(function (int $id, array $data): void {
			$this->log[] = 'cache ' . $id . ' ' . json_encode($data);
		});
		$storage = $this->createMockForIntersectionOfInterfaces([IStorage::class, ILockingStorage::class]);
		$storage->method('getUpdater')->willReturn($updater);
		$storage->method('getCache')->willReturn($cache);
		$storage->method('acquireLock')->willReturnCallback(function (string $path, int $type): void {
			if ($path === $this->refuseLockOn) {
				throw new LockedException($path);
			}
			$this->log[] = 'lock ' . ($type === ILockingProvider::LOCK_EXCLUSIVE ? 'X ' : 'S ') . $path;
		});
		$storage->method('releaseLock')->willReturnCallback(function (string $path, int $type): void {
			$this->log[] = 'unlock ' . ($type === ILockingProvider::LOCK_EXCLUSIVE ? 'X ' : 'S ') . $path;
		});
		$storage->method('file_put_contents')->willReturnCallback(function (string $path, mixed $data): int|false {
			$this->log[] = 'put ' . $path . ' ' . $data;
			return $this->answers['file_put_contents'] ? strlen($data) : false;
		});
		$storage->method('touch')->willReturnCallback(function (string $path, ?int $mtime = null): bool {
			$this->log[] = 'touch ' . $path . ' ' . $mtime;
			if ($this->touchThrows) {
				throw new \RuntimeException('This storage cannot set a time');
			}
			return $this->answers['touch'];
		});
		foreach (['unlink', 'rmdir'] as $operation) {
			$storage->method($operation)->willReturnCallback(function (string $path) use ($operation, $answers): bool {
				$this->log[] = $operation . ' ' . $path;
				return ($answers ?? $this->answers)[$operation];
			});
		}
		$storage->method('file_exists')->willReturnCallback(fn (): bool => ($answers ?? $this->answers)['file_exists']);
		$storage->method('is_dir')->willReturnCallback(fn (string $path): bool => isset($this->listings[$path]) && !isset($this->notFolders[$path]));
		$storage->method('opendir')->willReturnCallback(function (string $path) {
			if (($this->listings[$path] ?? false) === false) {
				return false;
			}
			$dir = sys_get_temp_dir() . '/fv-silent-' . bin2hex(random_bytes(6));
			mkdir($dir);
			$this->tempDirs[] = $dir;
			foreach ($this->listings[$path] as $name) {
				touch($dir . '/' . $name);
			}
			return opendir($dir);
		});
		return $storage;
	}

	protected function tearDown(): void {
		foreach ($this->tempDirs as $dir) {
			array_map('unlink', glob($dir . '/*') ?: []);
			rmdir($dir);
		}
		parent::tearDown();
	}

	/** A form file that only lets the storage write it: the node's own write and touch tell everyone. */
	private function file(bool $updateable = true, bool $deletable = true): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('form.fvform');
		$file->method('getStorage')->willReturn($this->storage());
		$file->method('getInternalPath')->willReturn(self::PATH);
		$file->method('isUpdateable')->willReturn($updateable);
		$file->method('isDeletable')->willReturn($deletable);
		$this->placed($file);
		$file->expects($this->never())->method('putContent');
		$file->expects($this->never())->method('touch');
		$file->expects($this->never())->method('delete');
		return $file;
	}

	public function testAWriteGoesToTheStorageUnderNextcloudsLockAndKeepsTheFilesTime(): void {
		$file = $this->file();
		$this->versions->expects($this->once())->method('keepCurrentRecord')->with($file)->willReturnCallback(function (): void {
			$this->log[] = 'record';
		});

		$this->silent()->write($file, 'tidied', 1700000000);

		$this->assertSame([
			'lock X ' . self::PATH, 'lock S files/Forms', 'lock S files',
			'put ' . self::PATH . ' tidied',
			'update ' . self::PATH,
			'touch ' . self::PATH . ' 1700000000',
			'update ' . self::PATH . ' 1700000000',
			'unlock S files', 'unlock S files/Forms', 'unlock X ' . self::PATH,
			'record',
		], $this->log);
	}

	public function testAWriteWithoutATimeLeavesTheTimeAsTheWriteSetIt(): void {
		$this->silent()->write($this->file(), 'tidied');

		$this->assertSame([], array_values(array_filter($this->log, fn (string $line) => str_starts_with($line, 'touch '))));
		$this->assertSame(['update ' . self::PATH], array_values(array_filter($this->log, fn (string $line) => str_starts_with($line, 'update '))));
	}

	/** Where the storage cannot set a file's time, the cache holds it, as Nextcloud's own touch does then. */
	public function testATimeTheStorageCannotSetIsKeptInTheCache(): void {
		$this->answers['touch'] = false;

		$this->silent()->write($this->file(), 'tidied', 1700000000);

		$this->assertContains('cache 42 {"mtime":1700000000}', $this->log);
	}

	/** A storage that throws for it instead (a share on another server): written all the same, the time in the cache. */
	public function testATimeTheStorageThrowsForIsKeptInTheCache(): void {
		$this->touchThrows = true;
		$this->versions->expects($this->once())->method('keepCurrentRecord');

		$this->silent()->write($this->file(), 'tidied', 1700000000);

		$this->assertContains('put ' . self::PATH . ' tidied', $this->log);
		$this->assertContains('cache 42 {"mtime":1700000000}', $this->log);
		$this->assertNotContains('update ' . self::PATH . ' 1700000000', $this->log);
		$this->assertSame(['unlock S files', 'unlock S files/Forms', 'unlock X ' . self::PATH], array_slice($this->log, -3));
	}

	/** A quota, a team folder's rights or a full disk refuse by returning false: that is a failed write, not a quiet one. */
	public function testAWriteTheStorageRefusesFailsAndLetsTheLocksGo(): void {
		$this->answers['file_put_contents'] = false;
		$this->versions->expects($this->never())->method('keepCurrentRecord');

		try {
			$this->silent()->write($this->file(), 'tidied', 1700000000);
			$this->fail('A refused write passed for written');
		} catch (GenericFileException) {
		}

		$this->assertSame([], array_values(array_filter($this->log, fn (string $line) => str_starts_with($line, 'update ') || str_starts_with($line, 'touch '))));
		$this->assertSame(['unlock S files', 'unlock S files/Forms', 'unlock X ' . self::PATH], array_slice($this->log, -3));
	}

	/** Someone holds a folder above the file: nothing is written, and what was locked is let go again. */
	public function testAFileSomeoneHoldsIsLeftAlone(): void {
		$this->refuseLockOn = 'files/Forms';

		try {
			$this->silent()->write($this->file(), 'tidied');
			$this->fail('A held file was written');
		} catch (LockedException) {
		}

		$this->assertSame(['lock X ' . self::PATH, 'unlock X ' . self::PATH], $this->log);
	}

	public function testAFileNobodyMayWriteIsNotWritten(): void {
		$this->expectException(NotPermittedException::class);
		try {
			$this->silent()->write($this->file(updateable: false), 'tidied');
		} finally {
			$this->assertSame([], $this->log);
		}
	}

	/** A version file of the form's logo: it goes through its storage too, as the node would tell of it. */
	private function version(): File {
		$version = $this->createMock(File::class);
		$version->method('getStorage')->willReturn($this->storage(['unlink' => true, 'rmdir' => true, 'file_exists' => false]));
		$version->method('getInternalPath')->willReturn(self::VERSION);
		$version->expects($this->never())->method('delete');
		return $version;
	}

	/** Its versions are looked up while it is there, and go only once it is gone. */
	private function expectVersions(File $file, File $version): void {
		$this->versions->expects($this->once())->method('versionFiles')->with($file)->willReturnCallback(function () use ($version): array {
			$this->log[] = 'versions';
			return [$version];
		});
	}

	/** A file beside a form goes for good, and its versions after it, below the events as well. */
	public function testADeletedFileGoesForGoodWithItsVersions(): void {
		$file = $this->file();
		$this->expectVersions($file, $this->version());
		$this->versions->expects($this->once())->method('forgetRecords')->with($file)->willReturnCallback(function (): void {
			$this->log[] = 'records';
		});

		$this->assertTrue($this->silent()->delete($file));

		$this->assertSame([
			'versions',
			'lock X ' . self::PATH, 'lock S files/Forms', 'lock S files',
			'unlink ' . self::PATH,
			'remove ' . self::PATH,
			'unlock S files', 'unlock S files/Forms', 'unlock X ' . self::PATH,
			'lock X ' . self::VERSION, 'lock S files_versions/Forms/.formvox-branding-42', 'lock S files_versions/Forms', 'lock S files_versions',
			'unlink ' . self::VERSION,
			'remove ' . self::VERSION,
			'unlock S files_versions', 'unlock S files_versions/Forms', 'unlock S files_versions/Forms/.formvox-branding-42', 'unlock X ' . self::VERSION,
			'records',
		], $this->log);
	}

	/** Refused and still there: its versions stay with it, for the next run to take along. */
	public function testADeleteTheStorageRefusesKeepsTheVersions(): void {
		$this->answers['unlink'] = false;
		$file = $this->file();
		$this->expectVersions($file, $this->version());
		$this->versions->expects($this->never())->method('forgetRecords');

		$this->assertFalse($this->silent()->delete($file));

		$this->assertNotContains('unlink ' . self::VERSION, $this->log);
		$this->assertNotContains('remove ' . self::VERSION, $this->log);
	}

	/** Gone already while the storage said no: the versions go as well. */
	public function testTheVersionsOfAFileAlreadyGoneGoToo(): void {
		$this->answers['unlink'] = false;
		$this->answers['file_exists'] = false;
		$file = $this->file();
		$this->expectVersions($file, $this->version());
		$this->versions->expects($this->once())->method('forgetRecords')->with($file);

		$this->assertTrue($this->silent()->delete($file));

		$this->assertContains('remove ' . self::VERSION, $this->log);
	}

	/** A version someone reads now stays behind; the file is gone all the same, and its records with it. */
	public function testAVersionSomeoneHoldsDoesNotUndoTheDelete(): void {
		$this->refuseLockOn = self::VERSION;
		$file = $this->file();
		$this->expectVersions($file, $this->version());
		$this->versions->expects($this->once())->method('forgetRecords')->with($file);

		$this->assertTrue($this->silent()->delete($file));

		$this->assertContains('remove ' . self::PATH, $this->log);
		$this->assertNotContains('unlink ' . self::VERSION, $this->log);
	}

	public function testAFolderIsRemovedAsAFolder(): void {
		$this->listings['files/Forms/.formvox-uploads-42'] = [];
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('.formvox-uploads-42');
		$folder->method('getStorage')->willReturn($this->storage());
		$folder->method('getInternalPath')->willReturn('files/Forms/.formvox-uploads-42');
		$folder->method('isDeletable')->willReturn(true);
		$this->placed($folder);
		$folder->expects($this->never())->method('delete');
		$this->versions->expects($this->never())->method('versionFiles');
		$this->versions->expects($this->never())->method('forgetRecords');

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertContains('rmdir files/Forms/.formvox-uploads-42', $this->log);
		$this->assertContains('remove files/Forms/.formvox-uploads-42', $this->log);
		$this->assertNotContains('unlink files/Forms/.formvox-uploads-42', $this->log);
	}

	/** Refused and still there: it stays in the cache, for the next run to try again. */
	public function testADeleteTheStorageRefusesLeavesTheFileAsItWas(): void {
		$this->answers['unlink'] = false;

		$this->assertFalse($this->silent()->delete($this->file()));

		$this->assertNotContains('remove ' . self::PATH, $this->log);
		$this->assertSame('unlock X ' . self::PATH, end($this->log));
	}

	/** Gone from the storage already: the cache forgets it too, as Nextcloud does for a ghost. */
	public function testAFileAlreadyGoneIsForgotten(): void {
		$this->answers['unlink'] = false;
		$this->answers['file_exists'] = false;

		$this->assertTrue($this->silent()->delete($this->file()));

		$this->assertContains('remove ' . self::PATH, $this->log);
	}

	public function testAFileNobodyMayDeleteStays(): void {
		$this->expectException(NotPermittedException::class);
		try {
			$this->silent()->delete($this->file(deletable: false));
		} finally {
			$this->assertSame([], $this->log);
		}
	}

	/** @param list<string>|false $holds what is in it on the storage, emptied of what the file cache lists */
	private function folder(array|false $holds = []): Folder {
		$this->listings[self::FOLDER] = $holds;
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('.formvox-branding-42');
		$folder->method('getStorage')->willReturn($this->storage());
		$folder->method('getInternalPath')->willReturn(self::FOLDER);
		$folder->method('isDeletable')->willReturn(true);
		$this->placed($folder);
		$folder->expects($this->never())->method('delete');
		return $folder;
	}

	/** A storage removes a folder with all it holds: something the file cache never listed stays, and the folder with it. */
	public function testAFolderThatStillHoldsAnythingOnTheStorageStays(): void {
		$folder = $this->folder(['late-upload.pdf']);
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, []));

		$this->assertFalse($this->silent()->delete($folder));

		$this->assertSame([], array_values(array_filter($this->log, fn (string $line) => str_starts_with($line, 'rmdir ') || str_starts_with($line, 'remove '))));
		$this->assertSame('unlock X ' . self::FOLDER, end($this->log));
	}

	public function testAFolderThatCannotBeListedOnTheStorageStays(): void {
		$this->assertFalse($this->silent()->delete($this->folder(false)));

		$this->assertNotContains('rmdir ' . self::FOLDER, $this->log);
	}

	/**
	 * A share or an external storage put beside a form: Nextcloud's view only unmounts its root, while its storage would
	 * remove the folder or file for its owner, with all it holds.
	 *
	 * @return array<string, array{class-string<Node>, string, string}>
	 */
	public static function mountRoots(): array {
		return [
			'a shared folder' => [Folder::class, '', self::SHARE],
			'a shared file' => [File::class, '', '/owner/files/Forms/.formvox-uploads-42/notes.txt/'],
			'a mount whose root is no storage root' => [Folder::class, 'files/Projects', self::SHARE],
		];
	}

	/**
	 * @dataProvider mountRoots
	 * @param class-string<Node> $class
	 */
	public function testWhatIsMountedBesideAFormIsNeverRemoved(string $class, string $path, string $mount): void {
		$this->listings[$path] = [];
		$node = $this->createMock($class);
		$node->method('getName')->willReturn('Projects');
		$node->method('getStorage')->willReturn($this->storage());
		$node->method('getInternalPath')->willReturn($path);
		$node->method('isDeletable')->willReturn(true);
		$this->placed($node, $mount);
		$node->expects($this->never())->method('delete');
		$this->versions->expects($this->never())->method('versionFiles');
		$this->versions->expects($this->never())->method('forgetRecords');

		$this->assertFalse($this->silent()->delete($node));

		$this->assertSame([], $this->log, 'nothing reached its storage');
		$this->assertCount(1, $this->logged);
		$this->assertStringContainsString('Projects', $this->logged[0]);
	}

	/** Nothing at a storage's root is removed, also not as a version. */
	public function testAVersionAtAStoragesRootIsNotRemoved(): void {
		$file = $this->file();
		$version = $this->createMock(File::class);
		$version->method('getStorage')->willReturn($this->storage(['unlink' => true, 'rmdir' => true, 'file_exists' => false]));
		$version->method('getInternalPath')->willReturn('');
		$this->expectVersions($file, $version);

		$this->assertTrue($this->silent()->delete($file));

		$this->assertContains('unlink ' . self::PATH, $this->log);
		$this->assertNotContains('unlink ', $this->log);
		$this->assertNotContains('remove ', $this->log);
	}

	/**
	 * The folder only a node's versions are in, on a storage of its own, through which alone it may go.
	 *
	 * @param list<string>|false $holds what is in it on the storage; false where it cannot be listed
	 */
	private function versionsFolder(string $path, array|false $holds): Folder {
		$this->listings[$path] = $holds;
		$folder = $this->createMock(Folder::class);
		$folder->method('getStorage')->willReturn($this->storage(['unlink' => true, 'rmdir' => true, 'file_exists' => false]));
		$folder->method('getInternalPath')->willReturn($path);
		$folder->expects($this->never())->method('delete');
		return $folder;
	}

	/** A folder's mirror under files_versions is looked up while the folder is there, and goes after it, as silently. */
	public function testAFolderTakesItsEmptyVersionsFolderAlong(): void {
		$folder = $this->folder();
		$mirror = $this->versionsFolder(self::MIRROR, []);
		$this->versions->expects($this->once())->method('versionFolder')->with($folder)->willReturnCallback(function () use ($mirror): Folder {
			$this->log[] = 'versions folder';
			return $mirror;
		});

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertSame([
			'versions folder',
			'lock X ' . self::FOLDER, 'lock S files/Forms', 'lock S files',
			'rmdir ' . self::FOLDER,
			'remove ' . self::FOLDER,
			'unlock S files', 'unlock S files/Forms', 'unlock X ' . self::FOLDER,
			'lock X ' . self::MIRROR, 'lock S files_versions/Forms', 'lock S files_versions',
			'rmdir ' . self::MIRROR,
			'remove ' . self::MIRROR,
			'unlock S files_versions', 'unlock S files_versions/Forms', 'unlock X ' . self::MIRROR,
		], $this->log);
	}

	/** A storage removes a folder with what is in it: one that still holds a version stays, whole. */
	public function testAVersionsFolderThatHoldsAnythingStays(): void {
		$folder = $this->folder();
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, ['logo.png.v1600000000']));

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertContains('remove ' . self::FOLDER, $this->log);
		$this->assertNotContains('rmdir ' . self::MIRROR, $this->log);
		$this->assertNotContains('remove ' . self::MIRROR, $this->log);
		$this->assertSame('unlock X ' . self::MIRROR, end($this->log));
	}

	public function testAVersionsFolderThatCannotBeListedStays(): void {
		$folder = $this->folder();
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, false));

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertNotContains('rmdir ' . self::MIRROR, $this->log);
		$this->assertNotContains('remove ' . self::MIRROR, $this->log);
	}

	/** A storage may list what is no folder as empty: only a folder counts as empty, so nothing else goes. */
	public function testAVersionsPathThatIsNoFolderStays(): void {
		$folder = $this->folder();
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, []));
		$this->notFolders[self::MIRROR] = true;

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertContains('remove ' . self::FOLDER, $this->log);
		$this->assertNotContains('rmdir ' . self::MIRROR, $this->log);
		$this->assertNotContains('remove ' . self::MIRROR, $this->log);
	}

	/** Refused and still there: its versions folder stays with it. */
	public function testAFolderTheStorageRefusesKeepsItsVersionsFolder(): void {
		$this->answers['rmdir'] = false;
		$folder = $this->folder();
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, []));

		$this->assertFalse($this->silent()->delete($folder));

		$this->assertSame([], array_values(array_filter($this->log, fn (string $line) => str_contains($line, self::MIRROR))));
	}

	/** Someone works in the versions folder now: it stays, and the folder is gone all the same. */
	public function testAVersionsFolderSomeoneHoldsDoesNotUndoTheDelete(): void {
		$this->refuseLockOn = self::MIRROR;
		$folder = $this->folder();
		$this->versions->method('versionFolder')->willReturn($this->versionsFolder(self::MIRROR, []));

		$this->assertTrue($this->silent()->delete($folder));

		$this->assertContains('remove ' . self::FOLDER, $this->log);
		$this->assertNotContains('rmdir ' . self::MIRROR, $this->log);
	}

	/** A team folder keeps a file's versions in a folder named by its id: it goes once they are gone. */
	public function testAFileTakesItsVersionsFolderAlongAfterItsVersions(): void {
		$file = $this->file();
		$version = $this->createMock(File::class);
		$version->method('getStorage')->willReturn($this->storage(['unlink' => true, 'rmdir' => true, 'file_exists' => false]));
		$version->method('getInternalPath')->willReturn('42/1700000000');
		$version->expects($this->never())->method('delete');
		$this->expectVersions($file, $version);
		$this->versions->expects($this->once())->method('versionFolder')->with($file)->willReturn($this->versionsFolder('42', []));
		$this->versions->method('forgetRecords')->willReturnCallback(function (): void {
			$this->log[] = 'records';
		});

		$this->assertTrue($this->silent()->delete($file));

		$this->assertSame([
			'unlink 42/1700000000', 'remove 42/1700000000', 'unlock S 42', 'unlock X 42/1700000000',
			'records',
			'lock X 42', 'rmdir 42', 'remove 42', 'unlock X 42',
		], array_slice($this->log, -9));
	}
}
