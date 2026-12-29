<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Integration\Store;

use OCA\FormVox\Controller\PublicController;
use OCA\FormVox\Service\FormFileLocator;
use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Service\OwnWrites;
use OCA\FormVox\Service\ResponsePersistenceService;
use OCA\FormVox\Service\ResponseRefusedException;
use OCA\FormVox\Service\ResponseService;
use OCA\FormVox\Store\FormConverter;
use OCA\FormVox\Store\FormStore;
use OCA\FormVox\Store\ResponseStore;
use OCA\FormVox\Store\StoreKey;
use OCA\FormVox\Tests\Integration\IntegrationTestCase;
use OCP\AppFramework\Http;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\Security\ICrypto;
use OCP\Server;

/**
 * Against a real database (#176): without login nothing of the network or browser is kept; where respondents of an
 * anonymous form sign in, one answer per account, recorded as a participant key that points at no response and no
 * time. What 1.6.0 stored stays as it was and still counts.
 *
 * @group DB
 */
class ParticipantsIntegrationTest extends IntegrationTestCase {
	private const TOKEN = 'fvit-participants';
	private const RESPONDENT = 'formvox-int-other';

	private FormRepository $repository;
	private IDBConnection $db;

	protected function setUp(): void {
		parent::setUp();
		$this->repository = Server::get(FormRepository::class);
		$this->db = Server::get(IDBConnection::class);
	}

	private function form(array $settings): int {
		return (int)$this->writeFormFile($this->userFolder, 'Participants ' . uniqid(), [
			'questions' => [['id' => 'q', 'type' => 'text', 'question' => 'Q']],
			'settings' => $settings + ['public_token' => self::TOKEN, 'notify_owner' => false],
		])->getId();
	}

	private function formId(int $fileId): int {
		$stored = Server::get(FormStore::class)->byFileId($fileId);
		$this->assertNotNull($stored);
		return $stored->id;
	}

	private function submit(int $fileId, string $answer, ?string $account = null): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('192.0.2.7');
		$request->method('getHeader')->willReturn('One browser for the whole school');
		return Server::get(ResponseService::class)->submitAnonymousWithForm($fileId, $this->repository->loadPublic($fileId), ['q' => $answer], $request, $account);
	}

	private function refusal(\Closure $submit): ?string {
		try {
			$submit();
			return null;
		} catch (ResponseRefusedException $e) {
			return $e->getReason();
		}
	}

	/** As the server keys an account, the same as before #176. */
	private function accountKey(int $fileId, string $account): string {
		return 'v2:' . bin2hex(Server::get(ICrypto::class)->calculateHMAC($fileId . '|account|' . $account));
	}

	/** @return list<array<string, mixed>> */
	private function rows(string $table, int $formId, ?string $kind = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($table)->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)));
		if ($kind !== null) {
			$qb->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter($kind)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	/** @return list<array> the respondents as the response rows hold them */
	private function respondents(int $formId): array {
		return array_map(function (array $row): array {
			$data = is_resource($row['data']) ? stream_get_contents($row['data']) : $row['data'];
			return json_decode((string)$data, true)['respondent'] ?? [];
		}, $this->rows(ResponseStore::TABLE, $formId));
	}

	/** Puts a response back as 1.6.0 stored it on such a form: its account key beside it, no participant. */
	private function asBefore(int $formId, string $rid, string $key): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('data')->from(ResponseStore::TABLE)
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('rid', $qb->createNamedParameter($rid)));
		$response = json_decode((string)$qb->executeQuery()->fetchOne(), true);
		$response['respondent']['fingerprint'] = $key;
		$qb = $this->db->getQueryBuilder();
		$qb->update(ResponseStore::TABLE)->set('data', $qb->createNamedParameter(json_encode($response)))
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('rid', $qb->createNamedParameter($rid)))
			->executeStatement();
		// Hashed where too long for the column, as an account's HMAC always was.
		$this->db->insertIgnoreConflict(ResponseStore::KEYS, ['form_id' => $formId, 'kind' => ResponseStore::PERSON, 'k' => StoreKey::fit('f:' . $key, 128), 'rid' => $rid, 'created' => 1700000000]);
		$qb = $this->db->getQueryBuilder();
		$qb->delete(ResponseStore::KEYS)
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(ResponseStore::PARTICIPANT)))
			->andWhere($qb->expr()->eq('k', $qb->createNamedParameter(StoreKey::fit($key, 128))))
			->executeStatement();
	}

	public function testWithoutLoginColleaguesBehindOneAddressAllAnswerAndNothingOfThemIsKept(): void {
		$fileId = $this->form(['anonymous' => true, 'allow_multiple' => false]);

		$this->submit($fileId, 'Ann');
		$this->submit($fileId, 'Bob');

		$formId = $this->formId($fileId);
		$this->assertSame([['type' => 'anonymous'], ['type' => 'anonymous']], $this->respondents($formId));
		$this->assertSame([], $this->rows(ResponseStore::KEYS, $formId, ResponseStore::PERSON));
		$this->assertSame([], $this->rows(ResponseStore::KEYS, $formId, ResponseStore::PARTICIPANT));
	}

	/** Through the real public controller: the second answer of one account is refused, and nothing ties it to its answer. */
	public function testWithLoginOneAnswerPerAccountAndItsKeyPointsAtNoResponseOrTime(): void {
		$fileId = $this->form(['anonymous' => true, 'allow_multiple' => false, 'require_login' => true]);
		$this->ensureUser(self::RESPONDENT);
		$this->loginAs(self::RESPONDENT);

		$this->assertSame(Http::STATUS_CREATED, Server::get(PublicController::class)->submit($fileId, self::TOKEN, ['q' => 'first'])->getStatus());
		$this->assertSame('already_answered', $this->refusal(fn () => Server::get(PublicController::class)->submit($fileId, self::TOKEN, ['q' => 'again'])));

		$this->loginAs($this->ownerUid);
		$formId = $this->formId($fileId);
		$this->assertSame([['type' => 'anonymous']], $this->respondents($formId), 'no key beside the answer');
		$this->assertSame([], $this->rows(ResponseStore::KEYS, $formId, ResponseStore::PERSON), 'no key with the response id and time');
		$participants = $this->rows(ResponseStore::KEYS, $formId, ResponseStore::PARTICIPANT);
		$this->assertCount(1, $participants);
		$this->assertSame(StoreKey::fit($this->accountKey($fileId, self::RESPONDENT), 128), $participants[0]['k'], 'the key as before, so earlier respondents stay recognised');
		$this->assertSame(['-', 0], [$participants[0]['rid'], (int)$participants[0]['created']], 'no response and no time');
	}

	/**
	 * Answers from before 1.6.1 keep their key, and it still counts. One deleted answer frees no account counted apart;
	 * an old answer takes its own key along, as in 1.6.0. All deleted free everyone.
	 */
	public function testAKeyFromBeforeStillCountsUntilAllAnswersGo(): void {
		$fileId = $this->form(['anonymous' => true, 'allow_multiple' => false, 'require_login' => true]);
		$anna = $this->submit($fileId, 'Anna', 'anna');
		$bob = $this->submit($fileId, 'Bob', 'bob');
		$formId = $this->formId($fileId);
		$this->asBefore($formId, $anna['id'], $this->accountKey($fileId, 'anna'));

		$this->assertSame('already_answered', $this->refusal(fn () => $this->submit($fileId, 'Anna again', 'anna')));
		$this->assertContains(['type' => 'anonymous', 'fingerprint' => $this->accountKey($fileId, 'anna')], $this->respondents($formId), 'left as it was');

		$file = Server::get(FormFileLocator::class)->getFileById($fileId);
		Server::get(ResponsePersistenceService::class)->delete($file, $bob['id']);
		$this->assertSame('already_answered', $this->refusal(fn () => $this->submit($fileId, 'Bob again', 'bob')), 'a deleted answer frees no account counted apart');
		Server::get(ResponsePersistenceService::class)->delete($file, $anna['id']);
		$this->assertNull($this->refusal(fn () => $this->submit($fileId, 'Anna again', 'anna')), 'an old answer took its key along, as in 1.6.0');

		Server::get(ResponsePersistenceService::class)->deleteAll($file);
		$this->assertSame([], $this->rows(ResponseStore::KEYS, $formId));
		$this->assertNull($this->refusal(fn () => $this->submit($fileId, 'Bob again', 'bob')));
	}

	/** A form file from before 1.6 comes in as 1.6.0 took it, and who answered there stays recognised. */
	public function testAFormFileComesInAsBeforeAndItsAccountsStayRecognised(): void {
		$file = $this->writeFormFile($this->userFolder, 'Legacy participants ' . uniqid(), [
			'questions' => [['id' => 'q', 'type' => 'text', 'question' => 'Q']],
			'settings' => ['anonymous' => true, 'allow_multiple' => false, 'require_login' => true, 'public_token' => self::TOKEN],
			'responses' => [],
		]);
		$fileId = (int)$file->getId();
		$content = json_decode($file->getContent(), true);
		$content['responses'] = [
			['id' => 'r1', 'submitted_at' => '2026-10-01T10:00:00+00:00', 'respondent' => ['type' => 'anonymous', 'fingerprint' => $this->accountKey($fileId, 'anna')], 'answers' => ['q' => 'Anna']],
		];
		// As FormVox writes it, so it is not taken in as a new form from outside.
		Server::get(OwnWrites::class)->during(fn () => $file->putContent(json_encode($content)));

		$formId = Server::get(FormConverter::class)->convert($file)->id;

		$this->assertSame([['type' => 'anonymous', 'fingerprint' => $this->accountKey($fileId, 'anna')]], $this->respondents($formId));
		$this->assertSame('already_answered', $this->refusal(fn () => $this->submit($fileId, 'Anna again', 'anna')));
		$this->assertNull($this->refusal(fn () => $this->submit($fileId, 'Bob', 'bob')));
	}
}
