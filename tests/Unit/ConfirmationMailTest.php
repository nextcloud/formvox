<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\Service\ConfirmationMail;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The confirmation a respondent asked for (#103), sent from a background job in the language they filled the form in
 * (7a, 3a-4); a mail server that fails is tried again, nothing to send is done. A signed-in respondent of a form that
 * records who answered is written to at their account's address; anyone else, and one whose account has none, at the
 * address they typed.
 */
class ConfirmationMailTest extends TestCase {
	private IMailer $mailer;
	private IMessage $message;
	/** @var list<?string> languages asked for */
	private array $languages = [];
	private ?\OCA\FormVox\Pdf\PdfMailPolicy $policy = null;
	private ?\OCA\FormVox\Tests\Unit\Support\Fake\Redis $cache = null;
	/** @var array<string, string> the accounts there are, with their addresses ('' for none) */
	private array $accounts = ['bob' => 'bob@school.example', 'carol' => '', 'dan' => 'dan at school'];
	/** @var list<string> what was logged as info */
	private array $logged = [];

	/** The real rule: signed-in respondents get the PDF; anonymous ones where the administrator allowed it, within limits. */
	private function policy(bool $anonymousAllowed = false): \OCA\FormVox\Pdf\PdfMailPolicy {
		$config = $this->createMock(\OCP\IConfig::class);
		$config->method('getAppValue')->willReturn($anonymousAllowed ? '1' : '0');
		// Redis, so the limits can hold.
		$config->method('getSystemValue')->willReturnCallback(fn (string $key, $default = '') => $key === 'memcache.distributed' ? '\\OC\\Memcache\\Redis' : $default);
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$this->cache = new \OCA\FormVox\Tests\Unit\Support\Fake\Redis();
		$factory->method('createDistributed')->willReturn($this->cache);
		return new \OCA\FormVox\Pdf\PdfMailPolicy($config, $factory, $this->createMock(LoggerInterface::class));
	}

	protected function setUp(): void {
		parent::setUp();
		$this->mailer = $this->createMock(IMailer::class);
		$this->mailer->method('validateMailAddress')->willReturnCallback(fn (string $address) => str_contains($address, '@'));
		$this->message = $this->createMock(IMessage::class);
		$this->message->method('setTo')->willReturnSelf();
		$this->message->method('setSubject')->willReturnSelf();
		$this->message->method('setPlainBody')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($this->message);
	}

	private function mail(): ConfirmationMail {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturnCallback(function (string $app, ?string $language) {
			$this->languages[] = $language;
			$l = $this->createMock(IL10N::class);
			$l->method('t')->willReturnCallback(fn (string $text, array $params = []) => '[' . $language . '] ' . vsprintf($text, $params));
			return $l;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if (!array_key_exists($uid, $this->accounts)) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getEMailAddress')->willReturn($this->accounts[$uid] === '' ? null : $this->accounts[$uid]);
			return $user;
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $message): void {
			$this->logged[] = $message;
		});
		return new ConfirmationMail($this->mailer, $factory, $logger, $this->policy ?? $this->policy(), $users);
	}

	private function form(array $settings = ['sendConfirmationEmail' => true]): array {
		return [
			'title' => 'Survey',
			'settings' => $settings,
			'questions' => [['id' => 'q1', 'type' => 'text', 'useAsRespondentEmail' => true]],
		];
	}

	/** @return array<string, array{array, array}> */
	public static function nothingToSend(): array {
		$withField = ['title' => 'S', 'settings' => ['sendConfirmationEmail' => true], 'questions' => [['id' => 'q1', 'type' => 'text', 'useAsRespondentEmail' => true]]];
		return [
			'not asked for' => [['settings' => [], 'questions' => $withField['questions']], ['q1' => 'a@b.com']],
			'no email question' => [['settings' => ['sendConfirmationEmail' => true], 'questions' => [['id' => 'q1', 'type' => 'text']]], ['q1' => 'a@b.com']],
			'no valid address' => [$withField, ['q1' => 'not an address']],
			'left empty' => [$withField, []],
		];
	}

	/**
	 * @dataProvider nothingToSend
	 */
	public function testNothingToSendIsDone(array $form, array $answers): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($form, $answers, 'nl'));
	}

	public function testSentInTheRespondentsLanguage(): void {
		$this->message->expects($this->once())->method('setTo')->with(['a@b.com']);
		$this->message->expects($this->once())->method('setSubject')->with('[nl] Confirmation: Survey');
		$this->mailer->expects($this->once())->method('send')->with($this->message)->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'a@b.com'], 'nl'));
		$this->assertSame(['nl'], $this->languages);
	}

	public function testTheFormsOwnTextIsUsedAsWritten(): void {
		$this->message->expects($this->once())->method('setSubject')->with('Thanks!');
		$this->message->expects($this->once())->method('setPlainBody')->with('See you.');
		$this->mailer->method('send')->willReturn([]);

		$this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailSubject' => 'Thanks!', 'confirmationEmailBody' => 'See you.']), ['q1' => 'a@b.com'], 'de');
	}

	/** Without a known language, Nextcloud's default. */
	public function testWithoutALanguageTheDefaultIsUsed(): void {
		$this->mailer->method('send')->willReturn([]);

		$this->mail()->send($this->form(), ['q1' => 'a@b.com'], '');

		$this->assertSame([null], $this->languages);
	}

	/** @return array<string, array{\Closure}> */
	public static function mailServerFailures(): array {
		return [
			'throws' => [fn () => throw new \RuntimeException('connection refused')],
			'refuses the address' => [fn () => ['a@b.com']],
		];
	}

	/**
	 * @dataProvider mailServerFailures
	 */
	public function testAMailServerThatFailsIsTriedAgain(\Closure $send): void {
		$this->mailer->method('send')->willReturnCallback($send);

		$this->assertFalse($this->mail()->send($this->form(), ['q1' => 'a@b.com'], 'nl'));
	}

	/** With the PDF where the form asks for it, named after the form. */
	public function testThePdfGoesWithItWhereTheFormAsks(): void {
		$attachment = $this->createMock(\OCP\Mail\IAttachment::class);
		$this->mailer->expects($this->once())->method('createAttachment')->with('%PDF-1.7', 'Survey_2026-11-10_r1.pdf', 'application/pdf')->willReturn($attachment);
		$this->message->expects($this->once())->method('attach')->with($attachment);
		$this->mailer->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', 'bob', 7, 'Survey_2026-11-10_r1.pdf'));
	}

	/** A signed-in respondent is written to at their account's address, whatever they typed: one email, the PDF along. */
	public function testASignedInRespondentGetsItAtTheirAccountsAddress(): void {
		$this->message->expects($this->once())->method('setTo')->with(['bob@school.example']);
		$this->mailer->expects($this->once())->method('createAttachment')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', 'bob', 7));
	}

	/** The question marked as their email may be left empty or missing: the account's address is what counts. */
	public function testASignedInRespondentNeedsNoEmailQuestion(): void {
		$this->message->expects($this->once())->method('setTo')->with(['bob@school.example']);
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send(['title' => 'S', 'settings' => ['sendConfirmationEmail' => true], 'questions' => [['id' => 'q1', 'type' => 'text']]], [], 'nl', null, 'bob', 7));
	}

	/** An account without an address: the address they typed, without the PDF by default, as for an anonymous respondent. */
	public function testASignedInRespondentWithoutAnAccountAddressGetsItAtTheTypedOne(): void {
		$this->message->expects($this->once())->method('setTo')->with(['typed@elsewhere.example']);
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => ' typed@elsewhere.example '], 'nl', fn () => '%PDF-1.7', 'carol', 7));
	}

	/** An account address that is not a valid e-mail address counts as none, as the form page counts it: the typed one, as anonymous. */
	public function testASignedInRespondentWhoseAccountAddressIsRefusedGetsItAtTheTypedOne(): void {
		$this->message->expects($this->once())->method('setTo')->with(['typed@elsewhere.example']);
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', 'dan', 7));
	}

	/** The typed address is not checked: where the administrator allows it, the PDF goes within the anonymous limits. */
	public function testATypedAddressOfASignedInRespondentGetsThePdfWithinTheAnonymousLimits(): void {
		$this->policy = $this->policy(true);
		$attached = 0;
		$this->mailer->method('createAttachment')->willReturnCallback(function () use (&$attached) {
			$attached++;
			return $this->createMock(\OCP\Mail\IAttachment::class);
		});
		$this->mailer->method('send')->willReturn([]);
		$mail = $this->mail();
		$form = $this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]);

		for ($i = 0; $i < 5; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', 'carol', 7));
		}
		$this->assertSame(\OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY, $attached, 'then the email goes without it');

		$attached = 0;
		for ($i = 0; $i < 5; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', 'bob', 7));
		}
		$this->assertSame(5, $attached, 'the account\'s own address counts against no limit');
	}

	/** A failed try to a typed address gives its place back, as for an anonymous respondent. */
	public function testAFailedTryToTheTypedAddressOfASignedInRespondentGivesItsPlaceBack(): void {
		$this->policy = $this->policy(true);
		$this->mailer->method('createAttachment')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->method('send')->willReturn(['typed@elsewhere.example']);

		$this->assertFalse($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', 'carol', 7));

		$this->assertSame(0, (int)$this->cache->get('form/7'));
		$this->assertSame(0, (int)$this->cache->get('address/' . hash('sha256', 'typed@elsewhere.example')));
	}

	/** @return array<string, array{array}> */
	public static function noValidTypedAddress(): array {
		return ['left empty' => [['q1' => '']], 'not an address' => [['q1' => 'not an address']], 'not answered' => [[]]];
	}

	/**
	 * Neither on the account nor in the form: no confirmation, logged as such.
	 *
	 * @dataProvider noValidTypedAddress
	 */
	public function testASignedInRespondentWithoutAnyValidAddressGetsNothing(array $answers): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($this->form(), $answers, 'nl', null, 'carol', 7), 'done: nothing to try again');
		$this->assertSame(['FormVox: no confirmation email of form 7: the signed-in respondent has no valid email address on their account or in the form'], $this->logged);
	}

	/** @return array<string, array{string}> */
	public static function accountsNotKnown(): array {
		return ['no such account' => ['nobody'], 'signed in, account not known' => ['']];
	}

	/**
	 * An account Nextcloud does not know, deleted since or never named, may have had an address: nothing goes to a typed one.
	 *
	 * @dataProvider accountsNotKnown
	 */
	public function testASignedInRespondentWhoseAccountIsNotKnownGetsNothing(string $account): void {
		$this->mailer->expects($this->never())->method('send');
		$this->mailer->expects($this->never())->method('createAttachment');

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'typed@elsewhere.example'], 'nl', fn () => '%PDF-1.7', $account, 7), 'done: nothing to try again');
		$this->assertSame(['FormVox: no confirmation email of form 7: the signed-in respondent\'s account is not known'], $this->logged);
	}

	/** @return array<string, array{array, array, string, string}> the form's questions, the answers, the account's address, where it goes */
	public static function targets(): array {
		$own = ['id' => 'own', 'type' => 'text', 'useAsRespondentEmail' => true, 'validation' => ['type' => 'email']];
		$generated = ['id' => 'g1', 'type' => 'text', 'required' => true, 'autoGenerated' => true, 'useAsRespondentEmail' => true, 'validation' => ['type' => 'email']];
		$hidden = ['showIf' => ['questionId' => 'q1', 'operator' => 'equals', 'value' => 'show']] + $own;
		$account = 'account';
		$typed = 'typed';
		return [
			'kept as it was put there' => [[$own], ['own' => 'bob@school.example'], 'bob@school.example', $account],
			'kept, in another case and with spaces' => [[$own], ['own' => ' Bob@School.EXAMPLE '], 'bob@school.example', $account],
			'emptied' => [[$own], ['own' => ''], 'bob@school.example', $account],
			'left out' => [[$own], [], 'bob@school.example', $account],
			'changed' => [[$own], ['own' => 'bob@home.example'], 'bob@school.example', $typed],
			'changed in a long-text question' => [[['type' => 'textarea'] + $own], ['own' => 'bob@home.example'], 'bob@school.example', $typed],
			'changed where a condition hides the question: not kept' => [[['id' => 'q1', 'type' => 'text'], $hidden], ['q1' => 'no', 'own' => 'bob@home.example'], 'bob@school.example', $account],
			'changed where the condition shows it' => [[['id' => 'q1', 'type' => 'text'], $hidden], ['q1' => 'show', 'own' => 'bob@home.example'], 'bob@school.example', $typed],
			'only the generated question, sent anyway' => [[$generated], ['g1' => 'bob@home.example'], 'bob@school.example', $account],
			'no question for an address' => [[['id' => 'q1', 'type' => 'text']], ['q1' => 'bob@home.example'], 'bob@school.example', $account],
			'no address on the account' => [[$own], ['own' => 'bob@home.example'], '', $typed],
			'no address on the account, none typed' => [[$own], [], '', $typed],
			'no address on the account, the generated question' => [[$generated], ['g1' => 'bob@home.example'], '', $typed],
		];
	}

	/** As a form file's outbox keeps them, so an email queued there is read the same later. */
	public function testTheTargetsAsKept(): void {
		$this->assertSame(['account', 'typed', 'own'], [ConfirmationMail::TO_ACCOUNT, ConfirmationMail::TO_TYPED, ConfirmationMail::TO_OWN]);
	}

	/**
	 * Settled at submit where the form records who answered: the account's address, also when the respondent kept it in
	 * the form's own e-mail question or emptied it; another one they gave there, or one typed by an account without an
	 * address, is a typed address.
	 *
	 * @dataProvider targets
	 */
	public function testWhereASignedInRespondentsConfirmationGoes(array $questions, array $answers, string $accountAddress, string $target): void {
		$form = ['settings' => ['anonymous' => false, 'sendConfirmationEmail' => true], 'questions' => $questions];

		$this->assertSame($target, ConfirmationMail::target($form, $answers, $accountAddress));
	}

	/** @return array<string, array{array, array, array, string, string}> settings, questions, answers, the account's address, where it goes */
	public static function anonymousTargets(): array {
		$own = ['id' => 'own', 'type' => 'text', 'useAsRespondentEmail' => true, 'validation' => ['type' => 'email']];
		$generated = ['id' => 'g1', 'type' => 'text', 'required' => true, 'autoGenerated' => true, 'useAsRespondentEmail' => true, 'validation' => ['type' => 'email']];
		$open = ['sendConfirmationEmail' => true];
		return [
			'the generated field, their own address' => [$open, [$generated], ['g1' => 'bob@school.example'], 'bob@school.example', 'own'],
			'their own address in another case, with spaces' => [$open, [$generated], ['g1' => ' Bob@School.EXAMPLE '], 'bob@school.example', 'own'],
			'the generated field, another address' => [$open, [$generated], ['g1' => 'bob@home.example'], 'bob@school.example', 'typed'],
			'the generated field left empty: never the account' => [$open, [$generated], ['g1' => ''], 'bob@school.example', 'typed'],
			'left out: never the account' => [$open, [$generated], [], 'bob@school.example', 'typed'],
			'the form\'s own question, their own address' => [$open, [$own], ['own' => 'bob@school.example'], 'bob@school.example', 'own'],
			'the form\'s own question, another address' => [$open, [$own], ['own' => 'bob@home.example'], 'bob@school.example', 'typed'],
			'the form\'s own question left empty' => [$open, [$own], ['own' => ''], 'bob@school.example', 'typed'],
			'no address on the account' => [$open, [$generated], ['g1' => 'bob@school.example'], '', 'typed'],
			'no question for an address' => [$open, [['id' => 'q1', 'type' => 'text']], ['q1' => 'bob@school.example'], 'bob@school.example', 'typed'],
			'not an answer' => [$open, [$generated], ['g1' => ['bob@school.example']], 'bob@school.example', 'typed'],
			'login required' => [$open + ['require_login' => true], [$generated], ['g1' => 'bob@school.example'], 'bob@school.example', 'own'],
			'login required, another address' => [$open + ['require_login' => true], [$generated], ['g1' => 'bob@home.example'], 'bob@school.example', 'typed'],
			'login required, left empty' => [$open + ['require_login' => true], [$own], [], 'bob@school.example', 'typed'],
			'restricted' => [$open + ['allowed_groups' => ['staff']], [$own], ['own' => 'bob@school.example'], 'bob@school.example', 'own'],
			'anonymous switched on' => [$open + ['anonymous' => true], [$own], ['own' => 'bob@home.example'], 'bob@school.example', 'typed'],
		];
	}

	/**
	 * A form that stores answers anonymously never sends to the account: always the typed address, which is the
	 * account's own (the PDF as to the account) only where the respondent typed exactly that.
	 *
	 * @dataProvider anonymousTargets
	 */
	public function testOnAnAnonymousFormTheConfirmationGoesOnlyToTheTypedAddress(array $settings, array $questions, array $answers, string $accountAddress, string $target): void {
		$this->assertSame($target, ConfirmationMail::target(['settings' => $settings, 'questions' => $questions], $answers, $accountAddress));
	}

	/** Their own address typed on an anonymous form: there, with the PDF as to the account, without looking the account up. */
	public function testSettledOnTheirOwnAddressItGoesThereWithThePdf(): void {
		$this->accounts = [];
		$this->message->expects($this->once())->method('setTo')->with(['Bob@School.example']);
		$this->mailer->expects($this->once())->method('createAttachment')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => ' Bob@School.example '], 'nl', fn () => '%PDF-1.7', null, 7, 'response.pdf', 'own'));
	}

	/** Their own address counts against no PDF limit, as the account's would not; another typed one does. */
	public function testTheirOwnAddressTypedCountsAgainstNoPdfLimit(): void {
		$this->policy = $this->policy(true);
		$attached = 0;
		$this->mailer->method('createAttachment')->willReturnCallback(function () use (&$attached) {
			$attached++;
			return $this->createMock(\OCP\Mail\IAttachment::class);
		});
		$this->mailer->method('send')->willReturn([]);
		$mail = $this->mail();
		$form = $this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]);

		for ($i = 0; $i < 5; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'bob@school.example'], 'nl', fn () => '%PDF-1.7', null, 7, 'response.pdf', 'own'));
		}
		$this->assertSame(5, $attached);
		$this->assertSame(0, (int)$this->cache->get('address/' . hash('sha256', 'bob@school.example')));

		$attached = 0;
		for ($i = 0; $i < 5; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'bob@school.example'], 'nl', fn () => '%PDF-1.7', null, 7));
		}
		$this->assertSame(\OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY, $attached, 'as anyone typing it');
	}

	/** Their own address settled, then nothing valid in the form: nothing, never the account's. */
	public function testSettledOnTheirOwnAddressThatIsNoneNothingGoes(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => ''], 'nl', null, null, 7, 'response.pdf', 'own'));
		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'not an address'], 'nl', null, 'bob', 7, 'response.pdf', 'own'));
	}

	/** Settled on the account: its address now, with the PDF, also where the address in the form was another one. */
	public function testSettledOnTheAccountItGoesToTheAccountsAddressNow(): void {
		$this->accounts['bob'] = 'bob@new-school.example';
		$this->message->expects($this->once())->method('setTo')->with(['bob@new-school.example']);
		$this->mailer->expects($this->once())->method('createAttachment')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'bob@school.example'], 'nl', fn () => '%PDF-1.7', 'bob', 7, 'response.pdf', 'account'));
	}

	/** Settled on the account, whose address is gone since: nothing, never the address typed in the form. */
	public function testSettledOnTheAccountWithoutAnAddressNowNothingGoes(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'typed@elsewhere.example'], 'nl', null, 'carol', 7, 'response.pdf', 'account'), 'done: nothing to try again');
		$this->assertSame(['FormVox: no confirmation email of form 7: the signed-in respondent\'s account has no valid email address'], $this->logged);
	}

	/** Settled on the typed address: there, without the PDF by default, also where the account has an address (since). */
	public function testSettledOnTheTypedAddressItGoesThereAsAnAnonymousOneWould(): void {
		$this->message->expects($this->once())->method('setTo')->with(['typed@elsewhere.example']);
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => ' typed@elsewhere.example '], 'nl', fn () => '%PDF-1.7', 'bob', 7, 'response.pdf', 'typed'));
	}

	/** Settled on the typed address, which is none: nothing, never the account's. */
	public function testSettledOnATypedAddressThatIsNoneNothingGoes(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'not an address'], 'nl', null, 'bob', 7, 'response.pdf', 'typed'));
		$this->assertSame(['FormVox: no confirmation email of form 7: the signed-in respondent typed no valid email address in the form'], $this->logged);
	}

	/** An account Nextcloud no longer knows gets nothing, wherever it was settled. */
	public function testSettledOrNotAnAccountNotKnownGetsNothing(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'typed@elsewhere.example'], 'nl', null, 'nobody', 7, 'response.pdf', 'typed'));
	}

	/** An anonymous respondent gets the email at the address they typed, without the PDF: that address is never checked. */
	public function testAnAnonymousRespondentGetsNoPdfByDefault(): void {
		$this->message->expects($this->once())->method('setTo')->with(['a@b.com']);
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', null, 7));
	}

	/** Where the administrator allowed it, anonymous respondents get it too, at most a few times per address. */
	public function testWhereTheAdministratorAllowsItAnonymousRespondentsGetItWithinLimits(): void {
		$this->policy = $this->policy(true);
		$attached = 0;
		$this->mailer->method('createAttachment')->willReturnCallback(function () use (&$attached) {
			$attached++;
			return $this->createMock(\OCP\Mail\IAttachment::class);
		});
		$this->mailer->method('send')->willReturn([]);
		$mail = $this->mail();

		for ($i = 0; $i < 5; $i++) {
			$this->assertTrue($mail->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'A@b.com '], 'nl', fn () => '%PDF-1.7', null, 7));
		}

		$this->assertSame(\OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY, $attached, 'then the email goes without it');
	}

	/** A PDF too large for a mail server to ever take stays behind: the confirmation goes without it and takes no place. */
	public function testAPdfTooLargeToAttachStaysBehind(): void {
		$this->policy = $this->policy(true);
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->expects($this->once())->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => str_repeat('x', ConfirmationMail::MAX_PDF_BYTES + 1), null, 7));
		$this->assertSame(0, (int)$this->cache->get('form/7'), 'its place is given back');
	}

	/** @return array<string, array{string}> */
	public static function failuresBeforeSending(): array {
		return ['mail server throws' => ['throws'], 'mail server refuses' => ['refuses'], 'PDF cannot be made' => ['pdf']];
	}

	/**
	 * A try that fails is retried later: it must not use up the respondent's few PDFs a day.
	 *
	 * @dataProvider failuresBeforeSending
	 */
	public function testAFailedTryDoesNotUseUpTheLimit(string $failure): void {
		$this->policy = $this->policy(true);
		$attached = 0;
		$this->mailer->method('createAttachment')->willReturnCallback(function () use (&$attached) {
			$attached++;
			return $this->createMock(\OCP\Mail\IAttachment::class);
		});
		$failing = true;
		$this->mailer->method('send')->willReturnCallback(function () use (&$failing, $failure) {
			if ($failing && $failure === 'throws') {
				throw new \RuntimeException('connection refused');
			}
			return $failing && $failure === 'refuses' ? ['a@b.com'] : [];
		});
		$mail = $this->mail();
		$form = $this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]);
		$pdf = function () use (&$failing, $failure) {
			if ($failing && $failure === 'pdf') {
				throw new \RuntimeException('out of memory');
			}
			return '%PDF-1.7';
		};

		for ($i = 0; $i < 5; $i++) {
			$this->assertFalse($mail->send($form, ['q1' => 'a@b.com'], 'nl', $pdf, null, 7));
		}
		$failing = false;
		$attached = 0;
		for ($i = 0; $i < \OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'a@b.com'], 'nl', $pdf, null, 7));
		}

		$this->assertSame(\OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY, $attached, 'every PDF the limit allows still goes out');
	}

	/** A failed email that went without a PDF took no place, so it gives none back: the limit holds. */
	public function testAFailureWithoutThePdfGivesNothingBack(): void {
		$this->policy = $this->policy(true);
		$attached = 0;
		$this->mailer->method('createAttachment')->willReturnCallback(function () use (&$attached) {
			$attached++;
			return $this->createMock(\OCP\Mail\IAttachment::class);
		});
		$up = true;
		$this->mailer->method('send')->willReturnCallback(function () use (&$up) {
			return $up ? [] : ['a@b.com'];
		});
		$mail = $this->mail();
		$form = $this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]);

		for ($i = 0; $i < \OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY; $i++) {
			$this->assertTrue($mail->send($form, ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', null, 7));
		}
		$up = false;
		for ($i = 0; $i < 3; $i++) {
			$this->assertFalse($mail->send($form, ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', null, 7));
		}
		$up = true;
		$this->assertTrue($mail->send($form, ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', null, 7));

		$this->assertSame(\OCA\FormVox\Pdf\PdfMailPolicy::PER_ADDRESS_PER_DAY, $attached, 'no fourth PDF');
	}

	/** The place a failed email gives back is the form's as well as the address's. */
	public function testAFailureGivesBackTheFormsPlaceToo(): void {
		$this->policy = $this->policy(true);
		$cache = $this->cache;
		$this->mailer->method('createAttachment')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->method('send')->willReturn(['a@b.com']);

		$this->assertFalse($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', null, 7));

		$this->assertSame(0, (int)$cache->get('form/7'));
		$this->assertSame(0, (int)$cache->get('address/' . hash('sha256', 'a@b.com')));
	}

	public function testNoPdfIsMadeWhereTheFormDoesNotAsk(): void {
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(), ['q1' => 'a@b.com'], 'nl', fn () => throw new \LogicException('not asked for')));
	}

	/** The option to attach it counts only on a form that keeps PDFs: left on after the switch went off, it attaches nothing. */
	public function testTheAttachmentNeedsAFormThatKeepsPdfs(): void {
		$this->mailer->expects($this->never())->method('createAttachment');
		$this->mailer->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => throw new \LogicException('no PDF to attach'), 'bob', 7));
	}

	/** Never without the PDF it promises: one that cannot be had holds the email for a later try. */
	public function testAPdfThatCannotBeHadHoldsTheEmail(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertFalse($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => throw new \RuntimeException('out of memory'), 'bob'));
	}

	public function testWithoutANameThePdfIsCalledResponse(): void {
		$this->mailer->expects($this->once())->method('createAttachment')->with('%PDF-1.7', 'response.pdf', 'application/pdf')->willReturn($this->createMock(\OCP\Mail\IAttachment::class));
		$this->mailer->method('send')->willReturn([]);

		$this->assertTrue($this->mail()->send($this->form(['sendConfirmationEmail' => true, 'confirmationEmailPdf' => true, 'keepResponsePdf' => true]), ['q1' => 'a@b.com'], 'nl', fn () => '%PDF-1.7', 'bob'));
	}
}
