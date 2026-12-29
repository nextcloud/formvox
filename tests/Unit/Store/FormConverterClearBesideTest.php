<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Store;

use OCA\FormVox\Security\FormSecrets;
use OCA\FormVox\Service\FormFileLocator;
use OCA\FormVox\Service\FormLock;
use OCA\FormVox\Service\FormLockManager;
use OCA\FormVox\Service\SilentFiles;
use OCA\FormVox\Store\FormConverter;
use OCA\FormVox\Store\FormFolders;
use OCA\FormVox\Store\FormStore;
use OCA\FormVox\Store\ResponseStore;
use OCA\FormVox\Store\SecretStore;
use OCA\FormVox\Store\StoredForm;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * After the stamp, what is still beside a form goes once app data has it, silently. Only FormVox's own: a share or an
 * external storage someone put in a folder beside the form is neither copied nor removed, and the folder goes only once
 * nothing is left in it.
 */
class FormConverterClearBesideTest extends TestCase {
	private const HOME = '/owner/';
	private const SHARE = '/owner/files/Forms/.formvox-uploads-7/Projects/';

	/** @var list<string> what happened, in order */
	private array $log = [];
	/** @var list<string> */
	private array $logged = [];
	/** @var array<string, true> the names of what is removed */
	private array $gone = [];
	private SilentFiles&MockObject $silent;
	/** @var array<string, Folder> the folders beside the form, by name */
	private array $beside = [];
	private bool $silentRemovesFolders = true;

	protected function setUp(): void {
		parent::setUp();
		$this->silent = $this->createMock(SilentFiles::class);
		$this->silent->method('delete')->willReturnCallback(function (Node $node): bool {
			$this->log[] = 'delete ' . $node->getName();
			if ($node instanceof File || $this->silentRemovesFolders) {
				$this->gone[$node->getName()] = true;
				return true;
			}
			return false;
		});
	}

	private function mount(string $at): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getMountPoint')->willReturn($at);
		return $mount;
	}

	private function file(string $name, string $mount = self::HOME): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMountPoint')->willReturn($this->mount($mount));
		$file->method('fopen')->willReturnCallback(function () use ($name) {
			$this->log[] = 'read ' . $name;
			return fopen('php://memory', 'r');
		});
		return $file;
	}

	/** @param list<Node> $holds what the file cache lists in it, until it is removed */
	private function folder(string $name, array $holds, string $mount = self::HOME): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getMountPoint')->willReturn($this->mount($mount));
		$folder->method('getDirectoryListing')->willReturnCallback(function () use ($name, &$holds): array {
			$this->log[] = 'list ' . $name;
			return array_values(array_filter($holds, fn (Node $node) => !isset($this->gone[$node->getName()])));
		});
		return $folder;
	}

	/** App data, where what is brought over lands. */
	private function appData(): Folder {
		$to = $this->createMock(Folder::class);
		$to->method('nodeExists')->willReturn(false);
		$to->method('newFile')->willReturnCallback(function (string $name): File {
			$this->log[] = 'copy ' . $name;
			return $this->createMock(File::class);
		});
		$to->method('newFolder')->willReturnCallback(function (string $name): Folder {
			$this->log[] = 'app data folder ' . $name;
			return $this->appData();
		});
		return $to;
	}

	/** Settles a stamped form whose file is in a folder of the owner's home, with $this->beside next to it. */
	private function settle(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $message): void {
			$this->logged[] = $message;
		});
		$parent = $this->createMock(Folder::class);
		$parent->method('getMountPoint')->willReturn($this->mount(self::HOME));
		$parent->method('get')->willReturnCallback(fn (string $name): Folder => $this->beside[$name] ?? throw new NotFoundException($name));
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(7);
		$file->method('getParent')->willReturn($parent);
		$locator = $this->createMock(FormFileLocator::class);
		$locator->method('getFileByIdPublic')->willReturn($file);
		$folders = $this->createMock(FormFolders::class);
		$folders->method('kind')->willReturnCallback(fn (): Folder => $this->appData());
		$converter = new FormConverter($this->createMock(FormStore::class), $this->createMock(ResponseStore::class), $this->createMock(SecretStore::class),
			$this->createMock(FormSecrets::class), $folders, $this->createMock(FormLock::class), $this->createMock(FormLockManager::class), $locator, $logger,
			$this->silent);

		$converter->settle($file, new StoredForm(1, 'u', 7, 3, 0, '', null, false, true, true, 1700000000));
	}

	public function testWhatIsFormVoxsOwnIsBroughtOverAndGoesWithItsFolder(): void {
		$this->beside['.formvox-uploads-7'] = $this->folder('.formvox-uploads-7', [$this->folder('r1', [$this->file('cv.pdf')])]);

		$this->settle();

		$this->assertSame(['list .formvox-uploads-7', 'app data folder r1', 'list r1', 'read cv.pdf', 'copy cv.pdf', 'delete cv.pdf', 'list r1', 'delete r1', 'list .formvox-uploads-7', 'delete .formvox-uploads-7'], $this->log);
		$this->assertSame([], $this->logged);
	}

	/** A shared folder someone put in a folder beside the form: not looked into, not copied, not removed; nor the folder it is in. */
	public function testAShareInAFolderBesideTheFormIsLeftAlone(): void {
		$share = $this->folder('Projects', [$this->file('plan.odt', self::SHARE)], self::SHARE);
		$share->expects($this->never())->method('getDirectoryListing');
		$this->beside['.formvox-uploads-7'] = $this->folder('.formvox-uploads-7', [$this->file('cv.pdf'), $share, $this->file('notes.txt', '/owner/files/Forms/.formvox-uploads-7/notes.txt/')]);

		$this->settle();

		$this->assertSame(['list .formvox-uploads-7', 'read cv.pdf', 'copy cv.pdf', 'delete cv.pdf', 'list .formvox-uploads-7'], $this->log);
		$this->assertCount(2, $this->logged);
		$this->assertStringContainsString('Projects', $this->logged[0]);
		$this->assertStringContainsString('notes.txt', $this->logged[1]);
	}

	/** A folder beside the form that is itself a share: what is in it is someone else's. */
	public function testAFolderBesideTheFormThatIsMountedThereIsLeftAlone(): void {
		$share = $this->folder('.formvox-uploads-7', [$this->file('plan.odt', '/owner/files/Forms/.formvox-uploads-7/')], '/owner/files/Forms/.formvox-uploads-7/');
		$share->expects($this->never())->method('getDirectoryListing');
		$this->beside['.formvox-uploads-7'] = $share;

		$this->settle();

		$this->assertSame([], $this->log);
		$this->assertCount(1, $this->logged);
		$this->assertStringContainsString('.formvox-uploads-7', $this->logged[0]);
	}

	/** Emptied as far as Files knows, but the storage still holds something: the folder stays, and says so. */
	public function testAFolderTheStorageStillHoldsSomethingInStays(): void {
		$this->silentRemovesFolders = false;
		$this->beside['.formvox-uploads-7'] = $this->folder('.formvox-uploads-7', [$this->file('cv.pdf')]);

		$this->settle();

		$this->assertSame(['list .formvox-uploads-7', 'read cv.pdf', 'copy cv.pdf', 'delete cv.pdf', 'list .formvox-uploads-7', 'delete .formvox-uploads-7'], $this->log);
		$this->assertCount(1, $this->logged);
		$this->assertStringContainsString('.formvox-uploads-7', $this->logged[0]);
	}
}
