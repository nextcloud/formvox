<?php

declare(strict_types=1);

namespace OCA\FormVox\Versions;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;

/**
 * Removes the file versions that a response/form write would otherwise create.
 *
 * Every .fvform write goes through the shared lock, and each write would leave a
 * version behind — for a busy form that is one version per submission, bloating
 * version history with noise. The lock path deletes them immediately after a
 * successful write.
 *
 * Behind an interface for two reasons: the real implementation depends on the
 * optional files_versions app (which may be disabled), and injecting the
 * dependency removes the unmockable static \OCP\Server::get() calls the logic
 * used to make. When files_versions is unavailable, {@see NullVersionCleaner}
 * is bound instead.
 */
interface IFormVersionCleaner {
	/**
	 * Delete all stored versions of $file. Best-effort: never throws — a
	 * failure here must not fail the write that just succeeded.
	 */
	public function deleteVersionsForFile(File $file): void;

	/**
	 * The version files of a file about to be deleted below Nextcloud's file events, which would otherwise outlive it.
	 * Needs no one logged in. Best-effort: never throws, and finds none where it cannot look.
	 *
	 * @return list<File>
	 */
	public function versionFiles(File $file): array;

	/** The version records of a file deleted below Nextcloud's file events. Best-effort: never throws. */
	public function forgetRecords(File $file): void;

	/** The folder only this node's versions go in, which outlives them: a folder's mirror, a team folder file's own. Never throws. */
	public function versionFolder(Node $node): ?Folder;

	/**
	 * After a write below Nextcloud's file events: the record of the current version as Nextcloud keeps it after a
	 * write that leaves no version, with the file's size now. Best-effort: never throws.
	 */
	public function keepCurrentRecord(File $file): void;
}
