<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Store;

use OCA\FormVox\Service\AnswerValidator;
use OCA\FormVox\Service\IndexService;
use OCA\FormVox\Service\ResponseRefusedException;
use OCA\FormVox\Service\ResponseRules;
use OCA\FormVox\Service\UploadService;
use OCA\FormVox\Store\ResponseStore;
use OCA\FormVox\Store\StoredForm;
use OCA\FormVox\Store\StoreKey;
use OCA\FormVox\Tests\Unit\Support\EnglishL10N;
use OCA\FormVox\Tests\Unit\Support\MemoryDatabase;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * #176: without login nothing recognises a repeat, and nothing of the network or browser is kept. Where respondents
 * of an anonymous form sign in, one answer per account, recorded as a participant key that points at no response and
 * no time. What 1.6.0 stored stays as it was and still counts. A form that records who answered works as before.
 */
class ResponseStoreParticipantsTest extends TestCase {
	use MemoryDatabase;

	private const FORM = 5;

	private ResponseStore $store;
	private StoredForm $stored;

	protected function setUp(): void {
		parent::setUp();
		$this->tables['formvox_forms'] = [['id' => self::FORM, 'n' => 0, 'state' => 0]];
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1700000000);
		$index = new IndexService();
		$rules = new ResponseRules(new AnswerValidator($this->createMock(UploadService::class), new EnglishL10N()), $index);
		$this->store = new ResponseStore($this->memoryDb(), $time, $index, $rules);
		$this->stored = new StoredForm(self::FORM, 'uuid-5', 1005, 1);
	}

	private static function form(array $settings): array {
		return ['settings' => $settings, 'questions' => [['id' => 'q', 'type' => 'text', 'question' => 'Q']]];
	}

	private static function response(string $id, array $respondent = ['type' => 'anonymous']): array {
		return ['id' => $id, 'submitted_at' => '2026-12-01T10:00:00+00:00', 'respondent' => $respondent, 'answers' => ['q' => $id]];
	}

	/** As long as a real one: 'v2:' and an HMAC-SHA512 in hex, more than the key column holds. */
	private static function key(string $who): string {
		return 'v2:' . hash('sha512', $who);
	}

	/** @return string|null the refusal's reason, or null when it was stored */
	private function add(array $form, array $response, ?string $participant = null): ?string {
		try {
			$this->store->add($this->stored, $form, $response, null, null, true, $participant);
			return null;
		} catch (ResponseRefusedException $e) {
			return $e->getReason();
		}
	}

	/** @return list<array> the stored responses as their rows hold them */
	private function stored(): array {
		return array_map(fn (array $row) => json_decode((string)$row['data'], true), $this->tables['formvox_resp'] ?? []);
	}

	/** @return list<array> the keys of one kind */
	private function keys(string $kind): array {
		return array_values(array_filter($this->tables['formvox_keys'] ?? [], fn (array $row) => $row['kind'] === $kind));
	}

	/** A response and its person key as 1.6.0 stored them: the key hashed where too long for its column. */
	private function storedBefore(string $rid, string $fingerprint): void {
		$this->tables['formvox_resp'][] = ['id' => count($this->tables['formvox_resp'] ?? []) + 100, 'form_id' => self::FORM, 'rid' => $rid, 'created' => 1600000000,
			'data' => json_encode(self::response($rid, ['type' => 'anonymous', 'fingerprint' => $fingerprint]))];
		$this->tables['formvox_keys'][] = ['form_id' => self::FORM, 'kind' => ResponseStore::PERSON, 'k' => StoreKey::fit('f:' . $fingerprint, 128), 'rid' => $rid, 'created' => 1600000000];
	}

	// ---- without login ----------------------------------------------------------

	public function testWithoutLoginTwoAnswersFromOneBrowserAreBothStoredAndNothingOfItIsKept(): void {
		$form = self::form(['anonymous' => true, 'allow_multiple' => false]);

		$this->assertSame([null, null], [$this->add($form, self::response('r1')), $this->add($form, self::response('r2'))]);
		$this->assertSame([['type' => 'anonymous'], ['type' => 'anonymous']], array_column($this->stored(), 'respondent'));
		$this->assertSame([], $this->keys(ResponseStore::PERSON));
		$this->assertSame([], $this->keys(ResponseStore::PARTICIPANT));
	}

	/** A network key 1.6.0 kept stays where it was, and refuses nobody. */
	public function testAnOldNetworkKeyRefusesNobody(): void {
		$this->storedBefore('r0', self::key('192.0.2.7|Firefox'));

		$this->assertNull($this->add(self::form(['anonymous' => true, 'allow_multiple' => false]), self::response('r1')));
		$this->assertCount(1, $this->keys(ResponseStore::PERSON), 'left where it was');
		$this->assertSame(self::key('192.0.2.7|Firefox'), $this->stored()[0]['respondent']['fingerprint']);
	}

	// ---- anonymous, with login or for some people only ---------------------------

	/** @return array<string, array{array}> */
	public static function countedPerAccount(): array {
		return [
			'login required' => [['anonymous' => true, 'require_login' => true, 'allow_multiple' => false]],
			'for some people only' => [['anonymous' => true, 'allowed_groups' => ['staff'], 'allow_multiple' => false]],
		];
	}

	/** @dataProvider countedPerAccount */
	public function testASecondAnswerOfOneAccountIsRefusedAndItsKeyPointsAtNoResponseOrTime(array $settings): void {
		$form = self::form($settings);

		$this->assertNull($this->add($form, self::response('r1'), self::key('anna')));
		$this->assertSame('already_answered', $this->add($form, self::response('r2'), self::key('anna')));
		$this->assertNull($this->add($form, self::response('r3'), self::key('bob')));

		$this->assertSame(['r1', 'r3'], array_column($this->stored(), 'id'));
		$this->assertSame([['type' => 'anonymous'], ['type' => 'anonymous']], array_column($this->stored(), 'respondent'), 'no key beside the answer');
		$this->assertSame([], $this->keys(ResponseStore::PERSON), 'no key with the response id and time');
		$this->assertSame([
			['form_id' => self::FORM, 'kind' => 'a', 'k' => StoreKey::fit(self::key('anna'), 128), 'rid' => '-', 'created' => 0],
			['form_id' => self::FORM, 'kind' => 'a', 'k' => StoreKey::fit(self::key('bob'), 128), 'rid' => '-', 'created' => 0],
		], $this->keys(ResponseStore::PARTICIPANT));
	}

	/** Recorded also where several answers are allowed, so a form that stops allowing them knows who answered. */
	public function testTheParticipantIsKeptWhereSeveralAnswersAreAllowed(): void {
		$many = self::form(['anonymous' => true, 'require_login' => true, 'allow_multiple' => true]);
		$this->assertNull($this->add($many, self::response('r1'), self::key('anna')));
		$this->assertNull($this->add($many, self::response('r2'), self::key('anna')));

		$this->assertSame('already_answered', $this->add(self::form(['anonymous' => true, 'require_login' => true]), self::response('r3'), self::key('anna')));
		$this->assertCount(1, $this->keys(ResponseStore::PARTICIPANT));
	}

	/** Who answered before 1.6.1 stays recognised by the key beside their answer, which stays as it was. */
	public function testAnAccountKeyBesideAnAnswerFromBeforeStillCounts(): void {
		$this->storedBefore('r0', self::key('anna'));
		$form = self::form(['anonymous' => true, 'require_login' => true]);

		$this->assertSame('already_answered', $this->add($form, self::response('r1'), self::key('anna')));
		$this->assertNull($this->add($form, self::response('r2'), self::key('bob')));
		$this->assertSame(self::key('anna'), $this->stored()[0]['respondent']['fingerprint'], 'not touched');
		$this->assertCount(1, $this->keys(ResponseStore::PERSON));
	}

	/** One response removed: its account cannot be told from the participants, so that account stays counted. */
	public function testRemovingOneResponseLeavesItsAccountCounted(): void {
		$form = self::form(['anonymous' => true, 'require_login' => true]);
		$this->add($form, self::response('r1'), self::key('anna'));

		$this->store->remove($this->stored, $form, 'r1', fn () => null);

		$this->assertSame([], $this->stored());
		$this->assertSame('already_answered', $this->add($form, self::response('r2'), self::key('anna')));
	}

	/** A response whose id is the participants' rid, as a hand-edited file could give it, takes no participant along. */
	public function testRemovingAResponseNamedLikeAParticipantsRidLeavesTheParticipants(): void {
		$form = self::form(['anonymous' => true, 'require_login' => true]);
		$this->add($form, self::response('-'), self::key('anna'));
		$this->add($form, self::response('r2'), self::key('bob'));

		$this->store->remove($this->stored, $form, '-', fn () => null);

		$this->assertCount(2, $this->keys(ResponseStore::PARTICIPANT));
		$this->assertSame('already_answered', $this->add($form, self::response('r3'), self::key('bob')));
	}

	/** All responses removed: everyone may answer again, also who answered before 1.6.1. */
	public function testRemovingAllResponsesLetsEveryoneAnswerAgain(): void {
		$form = self::form(['anonymous' => true, 'require_login' => true]);
		$this->storedBefore('r0', self::key('bob'));
		$this->add($form, self::response('r1'), self::key('anna'));

		$this->store->removeAll($this->stored, fn () => null);

		$this->assertSame([], $this->tables['formvox_keys']);
		$this->assertNull($this->add($form, self::response('r2'), self::key('anna')));
		$this->assertNull($this->add($form, self::response('r3'), self::key('bob')));
	}

	// ---- a form that records who answered ---------------------------------------

	public function testAFormThatRecordsWhoAnsweredWorksAsBefore(): void {
		$form = self::form(['anonymous' => false, 'allow_multiple' => false]);
		$anna = ['type' => 'user', 'user_id' => 'anna', 'display_name' => 'Anna'];

		$this->assertNull($this->add($form, self::response('r1', $anna)));
		$this->assertSame('already_answered', $this->add($form, self::response('r2', $anna)));

		$this->assertSame([['form_id' => self::FORM, 'kind' => 'p', 'k' => 'u:anna', 'rid' => 'r1', 'created' => 1700000000]], $this->keys(ResponseStore::PERSON));
		$this->assertSame([], $this->keys(ResponseStore::PARTICIPANT));
	}

	// ---- a form file copied in --------------------------------------------------------

	/** A form file from before 1.6 comes in as 1.6.0 took it: its answers and keys as they were, and they still count. */
	public function testAFormFileComesInAsBeforeAndItsAccountsStayRecognised(): void {
		$this->tables['formvox_forms'] = [['id' => self::FORM, 'n' => 0, 'state' => 2]];
		$document = self::form(['anonymous' => true, 'require_login' => true]) + ['responses' => [
			self::response('r1', ['type' => 'anonymous', 'fingerprint' => self::key('anna')]),
		]];

		$this->assertTrue($this->store->mirror(self::FORM, $document));
		$this->assertSame(self::key('anna'), $this->stored()[0]['respondent']['fingerprint']);
		$this->assertSame([StoreKey::fit('f:' . self::key('anna'), 128)], array_column($this->keys(ResponseStore::PERSON), 'k'));

		$this->tables['formvox_forms'] = [['id' => self::FORM, 'n' => 1, 'state' => 0]];
		$this->assertSame('already_answered', $this->add($document, self::response('r2'), self::key('anna')));
	}

	/** Copying a draft again leaves a participant alone: it comes from no response in the file. */
	public function testACopyLeavesParticipantsAlone(): void {
		$this->tables['formvox_forms'] = [['id' => self::FORM, 'n' => 0, 'state' => 2]];
		$this->tables['formvox_keys'][] = ['form_id' => self::FORM, 'kind' => 'a', 'k' => 'v2:x', 'rid' => '-', 'created' => 0];

		$this->assertTrue($this->store->mirror(self::FORM, self::form(['anonymous' => true, 'require_login' => true]) + ['responses' => []]));

		$this->assertCount(1, $this->keys(ResponseStore::PARTICIPANT));
	}
}
