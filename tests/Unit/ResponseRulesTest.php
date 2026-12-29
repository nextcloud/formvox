<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\Service\AnswerValidator;
use OCA\FormVox\Service\IndexService;
use OCA\FormVox\Service\InvalidAnswerException;
use OCA\FormVox\Service\ResponseRefusedException;
use OCA\FormVox\Service\ResponseRules;
use OCA\FormVox\Service\UploadService;
use OCA\FormVox\Tests\Unit\Support\EnglishL10N;
use PHPUnit\Framework\TestCase;

/**
 * Whether a response may be written now, the same for every way in (Q7): the share dialog's dates,
 * the response limit, once per person and option capacity, for a new and for a changed response.
 */
class ResponseRulesTest extends TestCase {
	private IndexService $index;

	protected function setUp(): void {
		parent::setUp();
		$this->index = $this->createMock(IndexService::class);
	}

	private function rules(): ResponseRules {
		return new ResponseRules(new AnswerValidator($this->createMock(UploadService::class), new EnglishL10N()), $this->index);
	}

	private function refusal(callable $check): ?string {
		try {
			$check();
			return null;
		} catch (ResponseRefusedException|InvalidAnswerException $e) {
			return $e->getMessage();
		}
	}

	// ---- the share dialog's dates ------------------------------------------------

	/**
	 * @return array<string, array{array, ?string}>
	 */
	public static function dates(): array {
		return [
			'after the expiry date' => [['share_expires_at' => '2000-01-01T00:00:00Z'], 'This form has expired'],
			'before the opening date' => [['share_starts_at' => '2999-01-01T00:00:00Z'], 'This form is not yet open'],
			'an unreadable date closes the form' => [['share_expires_at' => 'tomorrow-ish'], 'This form has expired'],
			'inside the window' => [['share_starts_at' => '2000-01-01T00:00:00Z', 'share_expires_at' => '2999-01-01T00:00:00Z'], null],
			'the retired expires_at no longer closes' => [['expires_at' => '2000-01-01T00:00:00Z'], null],
			'no dates' => [[], null],
		];
	}

	/**
	 * @dataProvider dates
	 */
	public function testANewResponseFollowsTheShareDialogsDates(array $settings, ?string $refused): void {
		$this->assertSame($refused, $this->refusal(fn () => $this->rules()->assertNew(['settings' => $settings], ['answers' => []])));
	}

	/**
	 * @dataProvider dates
	 */
	public function testAChangedResponseFollowsTheSameDates(array $settings, ?string $refused): void {
		$this->assertSame($refused, $this->refusal(fn () => $this->rules()->assertChange(['settings' => $settings], ['answers' => []], ['answers' => []])));
	}

	// ---- the response limit -----------------------------------------------------

	public function testTheLimitRefusesWithItsOwnMessageOrTheDefault(): void {
		$this->index->method('getResponseCount')->willReturn(10);

		$this->assertSame('This form has reached its response limit', $this->refusal(fn () => $this->rules()->assertNew(['settings' => ['max_responses' => 10]], ['answers' => []])));
		$this->assertSame('Sold out!', $this->refusal(fn () => $this->rules()->assertNew(['settings' => ['max_responses' => 10, 'limit_message' => 'Sold out!']], ['answers' => []])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew(['settings' => ['max_responses' => 11]], ['answers' => []])));
	}

	public function testChangingAResponseDoesNotCountAgainstTheLimit(): void {
		$this->index->method('getResponseCount')->willReturn(10);

		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange(['settings' => ['max_responses' => 10]], ['answers' => []], ['answers' => []])));
	}

	// ---- once per person --------------------------------------------------------

	public function testOncePerPersonByAccountKeyOrAccountNotForTheApi(): void {
		$this->index->method('hasFingerprint')->willReturnCallback(fn (array $form, string $fp) => $fp === 'v2:seen');
		$this->index->method('hasUserResponse')->willReturnCallback(fn (array $form, string $uid) => $uid === 'anna');
		$once = ['settings' => ['allow_multiple' => false]];

		$this->assertSame('You have already submitted a response to this form', $this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'anonymous']], 'v2:seen')));
		$this->assertSame('You have already submitted a response to this form', $this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'user', 'user_id' => 'anna']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'anonymous']], 'v2:new')));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'user', 'user_id' => 'bob']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'api', 'key_id' => 'k1']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew(['settings' => ['allow_multiple' => true]], ['respondent' => ['type' => 'user', 'user_id' => 'anna']])));
	}

	/** Without an account nothing recognises a repeat: a fingerprint a response still carries from before counts for nothing (#176). */
	public function testAnAnonymousRespondentWithoutAnAccountIsNeverRefusedAsARepeat(): void {
		$this->index->method('hasFingerprint')->willReturn(true);
		$once = ['settings' => ['allow_multiple' => false]];

		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'anonymous']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($once, ['respondent' => ['type' => 'anonymous', 'fingerprint' => 'v2:seen']])));
	}

	// ---- capacity ---------------------------------------------------------------

	private function slots(int $takenA): array {
		return [
			'questions' => [['id' => 'q', 'type' => 'choice', 'question' => 'Slot', 'options' => [
				['value' => 'a', 'label' => 'Slot A', 'capacity' => 2],
				['value' => 'b', 'label' => 'Slot B', 'capacity' => 2],
			]]],
			'_index' => ['answer_counts' => ['q' => ['a' => $takenA, 'b' => 0]]],
		];
	}

	public function testANewResponseNeedsRoomInTheChosenOption(): void {
		$this->assertSame("The option 'Slot A' is no longer available — capacity reached", $this->refusal(fn () => $this->rules()->assertNew($this->slots(2), ['answers' => ['q' => 'a']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertNew($this->slots(1), ['answers' => ['q' => 'a']])));
	}

	/** A response that already holds a place in a full option keeps it when it is changed (Q7). */
	public function testAChangedResponseKeepsItsOwnPlaceButCannotMoveIntoAFullOption(): void {
		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($this->slots(2), ['answers' => ['q' => 'a']], ['answers' => ['q' => 'a']])));
		$this->assertSame("The option 'Slot A' is no longer available — capacity reached", $this->refusal(fn () => $this->rules()->assertChange($this->slots(2), ['answers' => ['q' => 'b']], ['answers' => ['q' => 'a']])));
		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($this->slots(2), ['answers' => ['q' => 'a']], ['answers' => ['q' => 'b']])));
	}

	// ---- erasing an old address -------------------------------------------------

	/** A form whose generated e-mail field g1 no confirmation goes to any more, g3 the one it goes to now. */
	private static function retiredEmail(array $settings): array {
		$generated = fn (string $id, bool $flagged) => ['id' => $id, 'type' => 'text', 'question' => 'Your email address', 'autoGenerated' => true,
			'validation' => ['type' => 'email'], 'useAsRespondentEmail' => $flagged];
		return [
			'settings' => $settings,
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Name'], $generated('g1', false), $generated('g2', false), $generated('g3', true)],
		];
	}

	/**
	 * @return array<string, array{array, ?string}>
	 */
	public static function closedDates(): array {
		return [
			'expired' => [['share_expires_at' => '2000-01-01T00:00:00Z'], 'This form has expired'],
			'not yet open' => [['share_starts_at' => '2999-01-01T00:00:00Z'], 'This form is not yet open'],
		];
	}

	/**
	 * Someone may have an address they once gave erased, also after the form closed (GDPR); nothing else changes then.
	 *
	 * @dataProvider closedDates
	 */
	public function testAnOldAddressIsErasedAlsoOnAClosedForm(array $settings): void {
		$form = self::retiredEmail($settings);
		$old = ['answers' => ['q1' => 'Anna', 'g1' => 'old@school.example', 'g2' => 'other@school.example', 'g3' => 'anna@school.example']];

		foreach ([null, '', []] as $empty) {
			$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['g1' => $empty] + $old['answers']])));
		}
		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['g1' => null, 'g2' => ''] + $old['answers']])), 'both old ones');
		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($form, ['answers' => ['g2' => ''] + $old['answers']], ['answers' => ['g1' => null, 'g2' => null] + $old['answers']])), 'one held nothing already');
	}

	/**
	 * Any other change waits for the form to open, as before.
	 *
	 * @dataProvider closedDates
	 */
	public function testOnAClosedFormAnythingButErasingAnOldAddressIsRefused(array $settings, string $refused): void {
		$form = self::retiredEmail($settings);
		$old = ['answers' => ['q1' => 'Anna', 'g1' => 'old@school.example', 'g2' => '', 'g3' => 'anna@school.example']];
		$changes = [
			'erased, and another answer changed' => ['g1' => null, 'q1' => 'Ann'] + $old['answers'],
			'erased, and another answer erased' => ['g1' => null, 'q1' => null] + $old['answers'],
			'erased, and another answer gone' => array_diff_key(['g1' => null] + $old['answers'], ['q1' => true]),
			'erased, and an answer added' => ['g1' => null, 'q9' => 'new'] + $old['answers'],
			'a new address in the old field' => ['g1' => 'new@school.example'] + $old['answers'],
			'an address where there was none' => ['g2' => 'new@school.example'] + $old['answers'],
			'the address in use erased' => ['g3' => null] + $old['answers'],
			'nothing erased' => ['g2' => null] + $old['answers'],
			'nothing changed' => $old['answers'],
		];

		foreach ($changes as $what => $answers) {
			$this->assertSame($refused, $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => $answers])), $what);
		}
	}

	/** An answer as it was stays as it was, whatever order its parts are stored in. */
	public function testAnAnswerAsItWasIsNoChange(): void {
		$form = self::retiredEmail(['share_expires_at' => '2000-01-01T00:00:00Z']);
		$old = ['answers' => ['q1' => ['r1' => 'a', 'r2' => 'b'], 'q2' => ['x', 'y'], 'g1' => 'old@school.example']];

		$this->assertNull($this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q2' => ['x', 'y'], 'q1' => ['r2' => 'b', 'r1' => 'a'], 'g1' => null]])));
		$this->assertSame('This form has expired', $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q1' => ['r1' => 'a', 'r2' => 'b'], 'q2' => ['y', 'x'], 'g1' => null]])), 'another order of choices');
		$this->assertSame('This form has expired', $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q1' => ['r1' => 'a', 'r2' => 'b'], 'q2' => ['x', 'y'], 'g1' => null, 'g9' => null]])), 'an answer added, also an empty one');
	}

	/** An answer sent back as stored is no change, though its check renewed it: an upload under another file id by now. */
	public function testAnAnswerSentBackAsStoredIsNoChange(): void {
		$form = self::retiredEmail(['share_expires_at' => '2000-01-01T00:00:00Z']);
		$stored = ['fileId' => 3, 'filename' => 'cv.pdf', 'size' => 14, 'mimeType' => 'application/octet-stream'];
		$fresh = ['fileId' => 19, 'mimeType' => 'application/pdf'] + $stored;
		$old = ['answers' => ['q1' => $stored, 'g1' => 'old@school.example']];
		$new = ['answers' => ['q1' => $fresh, 'g1' => null]];
		$erase = fn (array $sent) => $this->refusal(fn () => $this->rules()->assertChange($form, $old, $new, $sent));

		$this->assertNull($erase(['q1' => array_reverse($stored, true), 'g1' => null]));
		$this->assertSame('This form has expired', $erase(['q1' => $fresh, 'g1' => null]), 'sent as Nextcloud has it now');
		$this->assertSame('This form has expired', $erase(['g1' => null]), 'left out');
		$this->assertSame('This form has expired', $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['g1' => null]], ['q1' => $stored, 'g1' => null])), 'sent, yet not kept');
		$this->assertSame('This form has expired', $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q1' => $fresh] + $old['answers']], ['q1' => $stored])), 'nothing erased');
	}

	/**
	 * @return array<string, array{array, ?string}>
	 */
	public static function whoSignsIn(): array {
		return [
			'who answered is recorded' => [['anonymous' => false], null],
			'who answered is recorded, login required too' => [['anonymous' => false, 'require_login' => true], null],
			'login alone keeps answers anonymous: the field is asked again' => [['require_login' => true], 'This form has expired'],
			'anyone may answer: the field is asked again' => [['require_login' => false], 'This form has expired'],
		];
	}

	/**
	 * Where the form records who answered the confirmation goes to the account, so an address given before is asked of
	 * nobody now: it may be erased after the form closed, a file answer sent back as stored and all.
	 *
	 * @dataProvider whoSignsIn
	 */
	public function testAnAddressGivenBeforeLoginWasRequiredIsErasedAlsoOnAClosedForm(array $signIn, ?string $refused): void {
		$form = self::retiredEmail(['share_expires_at' => '2000-01-01T00:00:00Z', 'sendConfirmationEmail' => true] + $signIn);
		$stored = ['fileId' => 3, 'filename' => 'cv.pdf', 'size' => 14, 'mimeType' => 'application/octet-stream'];
		$old = ['answers' => ['q1' => $stored, 'g3' => 'anna@school.example']];

		$this->assertSame($refused, $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q1' => ['fileId' => 19] + $stored, 'g3' => null]], ['q1' => $stored, 'g3' => null])));
		$this->assertSame('This form has expired', $this->refusal(fn () => $this->rules()->assertChange($form, $old, ['answers' => ['q1' => $stored, 'g3' => 'anna.b@school.example']])), 'a new address');
	}
}
