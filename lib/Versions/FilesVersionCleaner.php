<?php

declare(strict_types=1);

namespace OCA\FormVox\Versions;

use OCA\Files_Versions\Versions\INeedSyncVersionBackend;
use OCA\Files_Versions\Versions\IVersionManager;
use OCA\Files_Versions\Versions\LegacyVersionsBackend;
use OCA\FormVox\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Deletes file versions via the files_versions app's IVersionManager.
 *
 * The IVersionManager is resolved lazily through the server container and
 * guarded by class_exists, because files_versions is optional: when it is
 * disabled, {@see NullVersionCleaner} is bound instead of this class, so in
 * practice this class only runs when the app IS present. The lazy get is kept
 * defensive anyway.
 *
 * IUserSession + IUserManager are injected (not fetched statically as the code
 * used to) so this is unit-testable: a public submission has no session, so the
 * file owner is resolved through IUserManager instead.
 */
class FilesVersionCleaner implements IFormVersionCleaner {
	public function __construct(
		private IUserSession $userSession,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private IRootFolder $rootFolder,
	) {
	}

	public function deleteVersionsForFile(File $file): void {
		try {
			$versionsBackend = \OCP\Server::get(\OCA\Files_Versions\Versions\IVersionManager::class);
			$user = $this->userSession->getUser();

			if ($user === null) {
				// Try to get user from file owner for public submissions
				$owner = $file->getOwner();
				if ($owner === null) {
					return;
				}
				// Get IUser object from owner
				$user = $this->userManager->get($owner->getUID());
				if ($user === null) {
					return;
				}
			}

			// Get all versions for this file
			$versions = $versionsBackend->getVersionsForFile($user, $file);

			// Delete each version
			foreach ($versions as $version) {
				$versionsBackend->deleteVersion($version);
			}
		} catch (\Exception $e) {
			// Versions app might not be available or other error, ignore
		}
	}

	public function versionFiles(File $file): array {
		try {
			$versions = \OCP\Server::get(IVersionManager::class);
			// As the owner, whom the versions belong to: in the background no one is logged in.
			$owner = $file->getOwner();
			$files = [];
			foreach ($owner === null ? [] : $versions->getVersionsForFile($owner, $file) as $version) {
				try {
					$files[] = $versions->getVersionFile($owner, $file, $version->getRevisionId());
				} catch (NotFoundException) {
					// The current one: the file itself.
				}
			}
			return $files;
		} catch (\Throwable $e) {
			$this->logger->debug('FormVox: could not find the versions of a file it removes: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return [];
		}
	}

	public function forgetRecords(File $file): void {
		try {
			$versions = \OCP\Server::get(IVersionManager::class);
			if ($versions instanceof INeedSyncVersionBackend) {
				$versions->deleteVersionsEntity($file);
			}
		} catch (\Throwable $e) {
			$this->logger->debug('FormVox: could not remove the version records of a file it removed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
		}
	}

	public function versionFolder(Node $node): ?Folder {
		try {
			$owner = $node->getOwner();
			if ($owner === null) {
				return null;
			}
			$backend = \OCP\Server::get(IVersionManager::class)->getBackendForStorage($node->getStorage());
			if ($backend instanceof LegacyVersionsBackend) {
				return $node instanceof Folder ? $this->mirror($node, $owner->getUID()) : null;
			}
			// Team folders keep a file's versions in a folder named by its id, which looking them up has made already.
			if ($node instanceof File && method_exists($backend, 'getVersionFolderForFile')) {
				$folder = $backend->getVersionFolderForFile($node, $owner);
				return $folder instanceof Folder && $folder->getName() === (string)$node->getId() ? $folder : null;
			}
			return null;
		} catch (NotFoundException) {
			return null;
		} catch (\Throwable $e) {
			$this->logger->debug('FormVox: could not find the versions folder of what it removes: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return null;
		}
	}

	/** Where the legacy backend keeps the versions of what is in a folder: the owner's files_versions, at the same path. */
	private function mirror(Folder $folder, string $uid): ?Folder {
		$files = $this->rootFolder->getUserFolder($uid);
		$own = $files->getFirstNodeById((int)$folder->getId());
		$relative = $own === null ? '' : trim((string)$files->getRelativePath($own->getPath()), '/');
		if ($relative === '') {
			return null;
		}
		$mirror = $files->getParent()->get('files_versions/' . $relative);
		return $mirror instanceof Folder ? $mirror : null;
	}

	public function keepCurrentRecord(File $file): void {
		try {
			$versions = \OCP\Server::get(IVersionManager::class);
			if (!$versions instanceof INeedSyncVersionBackend || !method_exists($versions, 'getRevision')) {
				return;
			}
			// The node a write was given still holds the size and time from before it.
			$file = $this->rootFolder->get($file->getPath());
			if (!$file instanceof File) {
				return;
			}
			try {
				$versions->updateVersionEntity($file, $versions->getRevision($file), ['size' => $file->getSize()]);
			} catch (DoesNotExistException) {
				$versions->createVersionEntity($file);
			}
		} catch (\Throwable $e) {
			$this->logger->debug('FormVox: could not keep the version record of a file it wrote: ' . $e->getMessage(), ['app' => Application::APP_ID]);
		}
	}
}
