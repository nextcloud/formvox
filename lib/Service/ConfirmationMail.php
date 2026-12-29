<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

use OCA\FormVox\AppInfo\Application;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * The confirmation a respondent asked for by filling in the form's email question (#103), in the language they filled
 * the form in: it is sent from a background job, long after their request. On a form that records who answered, a
 * signed-in respondent gets it at their account's address, unless they gave another one in the form's own email
 * question; one whose account has none that is valid (AccountAddress), at the address they typed. A form that stores
 * answers anonymously sends it only to the address typed in it, also for a signed-in respondent. Which is settled at
 * submit (target()).
 */
class ConfirmationMail {
	/** Above this the PDF stays behind: a mail server refuses a larger message for good, not just now. */
	public const MAX_PDF_BYTES = 8 * 1024 * 1024;
	/** Where a signed-in respondent's confirmation goes, as settled at submit: the account's address, or the typed one. */
	public const TO_ACCOUNT = 'account';
	public const TO_TYPED = 'typed';
	/** The typed address on an anonymous form, which was the account's own: the PDF goes as to the account's. */
	public const TO_OWN = 'own';

	public function __construct(
		private IMailer $mailer,
		private IFactory $l10nFactory,
		private LoggerInterface $logger,
		private \OCA\FormVox\Pdf\PdfMailPolicy $pdfPolicy,
		private IUserManager $users,
	) {
	}

	/**
	 * Where a signed-in respondent's confirmation goes, settled when they submit. On a form that records who answered: to
	 * their account when it has a valid address, also when they kept it in the form's own email question (any case) or
	 * left that empty; to the address they typed when it is another one, or when the account has none. On a form that
	 * stores answers anonymously always to the typed address: TO_OWN when it is the account's own (any case).
	 *
	 * @param string $accountAddress the account's address (AccountAddress::of), '' without a valid one
	 */
	public static function target(array $form, array $answers, string $accountAddress): string {
		if (!FormLogic::confirmsToAccount($form)) {
			// The account's address is only compared with the typed one, which is where the mail goes.
			$typed = self::typedAddress($form, $answers);
			return $accountAddress !== '' && $typed !== '' && mb_strtolower($typed) === mb_strtolower($accountAddress) ? self::TO_OWN : self::TO_TYPED;
		}
		if ($accountAddress === '') {
			return self::TO_TYPED;
		}
		$id = RespondentEmailField::ownAddressQuestionId($form);
		$typed = $id === null || !is_scalar($answers[$id] ?? null) ? '' : trim((string)$answers[$id]);
		if ($typed === '' || mb_strtolower($typed) === mb_strtolower($accountAddress)) {
			return self::TO_ACCOUNT;
		}
		// An answer to a question they could not see is not kept, so it names no address.
		return isset((new FormLogic())->analyse($form, $answers)['hidden'][$id]) ? self::TO_ACCOUNT : self::TO_TYPED;
	}

	/**
	 * Sent when the form asks for it: to a signed-in respondent on a form that records who answered at their account's
	 * address; to anyone else, and to such a respondent who gave another address or whose account has no valid one, at the
	 * valid address they filled in on the question marked as their email.
	 *
	 * @param (\Closure(): string)|null $pdf the response's PDF, asked for only when the email goes out with it
	 * @param string|null $account the respondent's account when they were signed in: the email goes to its address,
	 *                             and only then does the PDF go along by default (PdfMailPolicy); without an address
	 *                             on it, to the typed one under the anonymous PDF rules; '' when signed in but not
	 *                             known, and an account deleted since, get nothing
	 * @param string $pdfName the name the PDF goes by everywhere (ResponsePdf::fileName)
	 * @param string|null $target where the submit settled it goes (target()): TO_ACCOUNT never falls back to a typed
	 *                            address, TO_TYPED never goes to the account; TO_OWN goes to the typed address with the
	 *                            PDF as to the account's, without looking the account up; null, as queued before it was
	 *                            settled there, the account's address when it has one, else the typed one
	 * @return bool false only when sending failed and is worth trying again; true when sent or there is nothing to send
	 */
	public function send(array $form, array $answers, string $language, ?\Closure $pdf = null, ?string $account = null, int $fileId = 0, string $pdfName = 'response.pdf', ?string $target = null): bool {
		if (empty($form['settings']['sendConfirmationEmail'])) {
			return true;
		}
		$own = $target === self::TO_OWN;
		$accountAddress = $account === null || $own ? '' : $this->accountAddress($account);
		if ($accountAddress === null) {
			$this->logger->info('FormVox: no confirmation email of form ' . $fileId . ': the signed-in respondent\'s account is not known', ['app' => Application::APP_ID]);
			return true;
		}
		$toAccount = !$own && $account !== null && $target !== self::TO_TYPED && ($accountAddress !== '' || $target === self::TO_ACCOUNT);
		$to = $toAccount ? $accountAddress : self::typedAddress($form, $answers);
		// Nextcloud holds the account's address, also where it was typed as it; any other typed one is unchecked.
		$asAccount = $toAccount || $own;
		if ($to === '' || !$this->mailer->validateMailAddress($to)) {
			if ($account !== null) {
				$why = match (true) {
					$toAccount => 'the signed-in respondent\'s account has no valid email address',
					$target === self::TO_TYPED => 'the signed-in respondent typed no valid email address in the form',
					default => 'the signed-in respondent has no valid email address on their account or in the form',
				};
				$this->logger->info('FormVox: no confirmation email of form ' . $fileId . ': ' . $why, ['app' => Application::APP_ID]);
			}
			return true;
		}

		$l = $this->l10nFactory->get(Application::APP_ID, $language !== '' ? $language : null);
		$formTitle = $form['title'] ?? $l->t('Form');
		$subject = trim((string)($form['settings']['confirmationEmailSubject'] ?? ''));
		if ($subject === '') {
			// TRANSLATORS: Subject of the confirmation email to a respondent; %s is the form title
			$subject = $l->t('Confirmation: %s', [$formTitle]);
		}
		$body = trim((string)($form['settings']['confirmationEmailBody'] ?? ''));
		if ($body === '') {
			// TRANSLATORS: Body of the confirmation email to a respondent; %s is the form title
			$body = $l->t("Thank you for filling in \"%s\".\n\nWe have received your response.", [$formTitle]);
		}

		$withPdf = false;
		try {
			$message = $this->mailer->createMessage();
			$message->setTo([$to]);
			$message->setSubject($subject);
			$message->setPlainBody($body);
			if ($pdf !== null && \OCA\FormVox\Pdf\ResponsePdf::attachedFor($form) && $this->pdfPolicy->allows($fileId, $to, $asAccount)) {
				$withPdf = true;
				// Not without the PDF it promises: one that cannot be had now holds the email for a later try.
				$bytes = $pdf();
				if (strlen($bytes) > self::MAX_PDF_BYTES) {
					// Too large for a mail server to ever take: the confirmation goes, the PDF stays in FormVox.
					$this->pdfPolicy->release($fileId, $to, $asAccount);
					$withPdf = false;
					$this->logger->info('FormVox: the PDF of a response of form ' . $fileId . ' is too large to attach (' . strlen($bytes) . ' bytes); the confirmation goes without it', ['app' => Application::APP_ID]);
				} else {
					$message->attach($this->mailer->createAttachment($bytes, $pdfName, 'application/pdf'));
				}
			}
			$failed = $this->mailer->send($message);
		} catch (\Throwable $e) {
			if ($withPdf) {
				$this->pdfPolicy->release($fileId, $to, $asAccount);
			}
			$this->logger->warning('FormVox: a confirmation email could not be sent: ' . $e->getMessage(), ['app' => Application::APP_ID, 'exception' => $e]);
			return false;
		}
		if (!empty($failed)) {
			if ($withPdf) {
				$this->pdfPolicy->release($fileId, $to, $asAccount);
			}
			$this->logger->warning('FormVox: a confirmation email was refused by the mail server', ['app' => Application::APP_ID]);
			return false;
		}
		return true;
	}

	/** The question marked as the respondent's email, as they filled it in. */
	private static function typedAddress(array $form, array $answers): string {
		$id = RespondentEmailField::addressQuestionId($form);
		return $id === null || !is_scalar($answers[$id] ?? null) ? '' : trim((string)$answers[$id]);
	}

	/** The account's address (AccountAddress); '' without a valid one, null for an account Nextcloud does not know. */
	private function accountAddress(string $account): ?string {
		$user = $account === '' ? null : $this->users->get($account);
		return $user === null ? null : AccountAddress::of($user, $this->mailer);
	}
}
