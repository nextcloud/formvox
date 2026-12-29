<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

use OCP\IUser;
use OCP\Mail\IMailer;

/** The one test of whether a respondent's account has an address a confirmation can go to, for the page, the submit and the mail alike. */
final class AccountAddress {
	/** The address Nextcloud holds for the account, trimmed; '' when it has none, or one the mailer would refuse. */
	public static function of(IUser $user, IMailer $mailer): string {
		$address = trim((string)($user->getEMailAddress() ?? ''));
		return $address !== '' && $mailer->validateMailAddress($address) ? $address : '';
	}
}
