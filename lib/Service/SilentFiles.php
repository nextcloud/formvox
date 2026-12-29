<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

use OCA\FormVox\AppInfo\Application;
use OCA\FormVox\Versions\IFormVersionCleaner;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ILockingStorage;
use OCP\Files\Storage\IStorage;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * FormVox's own housekeeping in a user's files (tidying a form file, clearing the folders beside it once they are in
 * app data) goes to the storage itself, below Nextcloud's file events: nobody did anything, so there is nothing to tell
 * of it as an activity, a notification, a mail, a push or a version. Nextcloud's lock on the file and its file cache
 * are kept as a write through Files keeps them; the storage's own wrappers (encryption, quota, team folder rights,
 * trash) still apply.
 */
class SilentFiles {
	public function __construct(
		private ILockingProvider $locking,
		private IFormVersionCleaner $versions,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param int|null $mtime the file's time to keep, as a touch sets it
	 * @throws NotPermittedException
	 * @throws LockedException someone reads or writes the file now
	 * @throws GenericFileException the storage refused the write (quota, rights, a full disk)
	 */
	public function write(File $file, #[\SensitiveParameter] string $bytes, ?int $mtime = null): void {
		if (!$file->isUpdateable()) {
			throw new NotPermittedException('No permission to write ' . $file->getName());
		}
		$storage = $file->getStorage();
		$path = $file->getInternalPath();
		$this->locked($storage, $path, function () use ($file, $storage, $path, $bytes, $mtime): void {
			if ($storage->file_put_contents($path, $bytes) === false) {
				throw new GenericFileException('Could not write ' . $file->getName());
			}
			$updater = $storage->getUpdater();
			$updater->update($path);
			// Apart from the write: in the same scan the old time would keep the old etag, and clients the old bytes.
			if ($mtime !== null && $this->touch($storage, $path, $mtime)) {
				$updater->update($path, $mtime, 0);
			} elseif ($mtime !== null) {
				$storage->getCache()->update((int)$file->getId(), ['mtime' => $mtime]);
			}
		});
		$this->versions->keepCurrentRecord($file);
	}

	/** Some storages throw where others return false; either way the cache keeps the time, as Nextcloud's touch does. */
	private function touch(IStorage $storage, string $path, int $mtime): bool {
		try {
			return $storage->touch($path, $mtime);
		} catch (\Exception $e) {
			$this->logger->debug('FormVox: the storage could not set the time of a file it tidied: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return false;
		}
	}

	/**
	 * For good, with its versions: what the trash would keep is in app data already. A folder goes only once it is empty
	 * on the storage, which would remove it with all it holds: empty it first. What is mounted there from elsewhere (a
	 * share, an external storage) is not FormVox's own and stays.
	 *
	 * @return bool whether it is gone; false when the storage refused, a folder still holds anything or it is mounted
	 *              there, and it is still there with its versions
	 * @throws NotPermittedException
	 * @throws LockedException someone reads or writes it now
	 */
	public function delete(Node $node): bool {
		if (!$node->isDeletable()) {
			throw new NotPermittedException('No permission to delete ' . $node->getName());
		}
		if ($this->isMountRoot($node)) {
			$this->logger->info('FormVox: left ' . $node->getName() . ' where it is: it is mounted there from elsewhere, not FormVox\'s own', ['app' => Application::APP_ID]);
			return false;
		}
		// Looked up while the file is there to look them up by, also through a share; removed only once it is gone.
		$versions = $node instanceof File ? $this->versions->versionFiles($node) : [];
		$versionFolder = $this->versions->versionFolder($node);
		if (!$this->remove($node, onlyEmpty: $node instanceof Folder)) {
			return false;
		}
		if ($node instanceof File) {
			foreach ($versions as $version) {
				try {
					$this->remove($version);
				} catch (\Exception $e) {
					$this->logger->debug('FormVox: could not remove a version of a file it removed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
				}
			}
			$this->versions->forgetRecords($node);
		}
		if ($versionFolder !== null) {
			try {
				$this->remove($versionFolder, onlyEmpty: true);
			} catch (\Exception $e) {
				$this->logger->debug('FormVox: could not remove the versions folder of what it removed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			}
		}
		return true;
	}

	/**
	 * @param bool $onlyEmpty leave it when anything is in it: a storage removes a folder with all it holds
	 * @throws LockedException
	 */
	private function remove(Node $node, bool $onlyEmpty = false): bool {
		$storage = $node->getStorage();
		$path = $node->getInternalPath();
		// A storage's root is what a mount shows: Nextcloud only unmounts it, its storage would remove it for its owner.
		if ($path === '') {
			return false;
		}
		return $this->locked($storage, $path, function () use ($node, $storage, $path, $onlyEmpty): bool {
			if ($onlyEmpty && !$this->isEmpty($storage, $path)) {
				return false;
			}
			$gone = false;
			UploadService::withoutTrash(function () use ($node, $storage, $path, &$gone): void {
				$gone = $node instanceof Folder ? $storage->rmdir($path) : $storage->unlink($path);
			});
			if (!$gone && $storage->file_exists($path)) {
				return false;
			}
			$storage->getUpdater()->remove($path);
			return true;
		});
	}

	/** The root of a mount: at its storage's root, or on another mount than the folder it is in. */
	private function isMountRoot(Node $node): bool {
		if ($node->getInternalPath() === '') {
			return true;
		}
		try {
			return $node->getMountPoint()->getMountPoint() !== $node->getParent()->getMountPoint()->getMountPoint();
		} catch (NotFoundException) {
			return true;
		}
	}

	/** On the storage itself, not the cache, and anything unreadable counts as something in it. */
	private function isEmpty(IStorage $storage, string $path): bool {
		if ($path === '' || !$storage->is_dir($path)) {
			return false;
		}
		$handle = $storage->opendir($path);
		if (!is_resource($handle)) {
			return false;
		}
		try {
			while (($entry = readdir($handle)) !== false) {
				if ($entry !== '.' && $entry !== '..') {
					return false;
				}
			}
			return true;
		} finally {
			closedir($handle);
		}
	}

	/**
	 * Under Nextcloud's lock, as a write through Files takes it: the path itself exclusively, the folders above it shared.
	 *
	 * @template T
	 * @param callable(): T $run
	 * @return T
	 * @throws LockedException
	 */
	private function locked(IStorage $storage, string $path, callable $run): mixed {
		if (!$storage instanceof ILockingStorage) {
			return $run();
		}
		$locks = [[$path, ILockingProvider::LOCK_EXCLUSIVE]];
		for ($parent = dirname($path); $parent !== '.' && $parent !== '/' && $parent !== ''; $parent = dirname($parent)) {
			$locks[] = [$parent, ILockingProvider::LOCK_SHARED];
		}
		$held = [];
		try {
			foreach ($locks as [$lockPath, $type]) {
				$storage->acquireLock($lockPath, $type, $this->locking);
				$held[] = [$lockPath, $type];
			}
			return $run();
		} finally {
			foreach (array_reverse($held) as [$lockPath, $type]) {
				$storage->releaseLock($lockPath, $type, $this->locking);
			}
		}
	}
}
