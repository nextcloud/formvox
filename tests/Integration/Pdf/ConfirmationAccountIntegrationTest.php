<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Integration\Pdf;

use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Service\ResponseService;
use OCA\FormVox\Store\FormStore;
use OCA\FormVox\Store\OutboxStore;
use OCA\FormVox\Store\ResponseStore;
use OCA\FormVox\Tests\Integration\IntegrationTestCase;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\Server;

/**
 * A signed-in respondent of a form that records who answered is written to at their account's address, from the
 * background job: the account travels with what the submission sets off, through the database. A form that stores
 * answers anonymously never uses the account, so nothing of it goes into the outbox or the response.
 *
 * @group DB
 */
class ConfirmationAccountIntegrationTest extends IntegrationTestCase {
	private function form(bool $anonymous): int {
		$file = $this->writeFormFile($this->userFolder, 'Account ' . uniqid(), [
			'settings' => ['allow_multiple' => true, 'anonymous' => $anonymous, 'public_token' => 'tok', 'sendConfirmationEmail' => true, 'notify_owner' => false],
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Email', 'useAsRespondentEmail' => true]],
		]);
		return $file->getId();
	}

	/** @return list<array{int, ?string}> each outbox row's signed_in and account, as the table holds them */
	private function rows(int $fileId): array {
		$stored = Server::get(FormStore::class)->byFileId($fileId);
		$this->assertNotNull($stored, 'the form is in the database');
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select('signed_in', 'account')->from(ResponseStore::OUTBOX)->where($qb->expr()->eq('form_id', $qb->createNamedParameter($stored->id)))->orderBy('id');
		$result = $qb->executeQuery();
		$rows = array_map(fn (array $row): array => [(int)$row['signed_in'], $row['account'] === null ? null : (string)$row['account']], $result->fetchAll());
		$result->closeCursor();
		return $rows;
	}

	public function testTheSignedInRespondentsAccountTravelsWithTheOutboxEntryOnly(): void {
		$fileId = $this->form(false);
		$repository = Server::get(FormRepository::class);

		$response = Server::get(ResponseService::class)->submitAuthenticated($fileId, $repository->loadPublic($fileId), ['q1' => 'typed@example.org'], 'formvox-int-respondent', 'Respondent');

		$stored = Server::get(FormStore::class)->byFileId($fileId);
		$this->assertNotNull($stored, 'the form is in the database');
		$entries = Server::get(OutboxStore::class)->entries($stored->id);
		$this->assertCount(1, $entries);
		$this->assertTrue($entries[0]['signedIn'] ?? false);
		$this->assertSame('formvox-int-respondent', $entries[0]['account'] ?? null, 'the account is with the entry');
		$this->assertSame('user', $response['respondent']['type']);
	}

	/** On an anonymous form the account only tells a repeat, as before: neither the outbox nor the response names it. */
	public function testAnAnonymousFormQueuesNoAccount(): void {
		$fileId = $this->form(true);
		$repository = Server::get(FormRepository::class);
		$service = Server::get(ResponseService::class);

		$service->submitAnonymousWithForm($fileId, $repository->loadPublic($fileId), ['q1' => 'own@example.org'], Server::get(IRequest::class), 'formvox-int-respondent', null, null, 'own');
		$response = $service->submitAnonymousWithForm($fileId, $repository->loadPublic($fileId), ['q1' => 'typed@example.org'], Server::get(IRequest::class), 'formvox-int-respondent', null, null, 'typed');

		$stored = Server::get(FormStore::class)->byFileId($fileId);
		$this->assertNotNull($stored);
		$entries = Server::get(OutboxStore::class)->entries($stored->id);
		$this->assertSame([[false, null, 'own'], [false, null, null]], array_map(fn (array $entry) => [$entry['signedIn'] ?? false, $entry['account'] ?? null, $entry['target'] ?? null], $entries));
		$this->assertSame([[4, null], [0, null]], $this->rows($fileId), 'the table holds no account either');
		$this->assertStringNotContainsString('formvox-int-respondent', json_encode($entries) . json_encode($repository->load($fileId)['responses']));
		$this->assertSame('anonymous', $response['respondent']['type']);
	}

	/** Where each confirmation goes comes back from the database as it was settled; an entry without it as before. */
	public function testWhereTheConfirmationGoesTravelsThroughTheDatabase(): void {
		$recorded = $this->form(false);
		$anonymous = $this->form(true);
		$service = Server::get(ResponseService::class);
		$repository = Server::get(FormRepository::class);
		$request = Server::get(IRequest::class);

		$service->submitAuthenticated($recorded, $repository->loadPublic($recorded), ['q1' => 'a@example.org'], 'formvox-int-a', 'A', null, null, 'account');
		$service->submitAuthenticated($recorded, $repository->loadPublic($recorded), ['q1' => 'b@example.org'], 'formvox-int-b', 'B', null, null, 'typed');
		$service->submitAuthenticated($recorded, $repository->loadPublic($recorded), ['q1' => 'c@example.org'], 'formvox-int-c', 'C');
		$service->submitAnonymousWithForm($anonymous, $repository->loadPublic($anonymous), ['q1' => 'd@example.org'], $request, null, null, null, 'own');
		$service->submitAnonymousWithForm($anonymous, $repository->loadPublic($anonymous), ['q1' => 'e@example.org'], $request);

		$read = function (int $fileId): array {
			$stored = Server::get(FormStore::class)->byFileId($fileId);
			$this->assertNotNull($stored);
			return array_map(fn (array $entry) => [$entry['signedIn'] ?? false, $entry['target'] ?? null], Server::get(OutboxStore::class)->entries($stored->id));
		};
		$this->assertSame([[true, 'account'], [true, 'typed'], [true, null]], $read($recorded));
		$this->assertSame([[false, 'own'], [false, null]], $read($anonymous));
		$this->assertSame([[2, 'formvox-int-a'], [3, 'formvox-int-b'], [1, 'formvox-int-c']], $this->rows($recorded));
	}
}
