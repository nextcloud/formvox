<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Middleware;

use OCA\FormVox\Controller\PublicController;
use OCA\FormVox\Middleware\ExceptionMiddleware;
use OCA\FormVox\Service\ResponseRefusedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TooManyRequestsResponse;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/FormAccessMiddlewareTest.php';

/**
 * A refused public submission or upload leaves one debug line with the form and why; an accepted one leaves none, as
 * Nextcloud adds the address, browser and time to every line (#176).
 */
class RefusalLogTest extends TestCase {
	/** @var list<array{string, array}> */
	private array $lines = [];

	private function middleware(): ExceptionMiddleware {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key) => ['fileId' => '42', 'token' => 'SECRET-TOKEN', 'password' => 'hunter2'][$key] ?? null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(function (string $message, array $context = []): void {
			$this->lines[] = [$message, $context];
		});
		foreach (['info', 'notice', 'warning', 'error'] as $level) {
			$logger->expects($this->never())->method($level);
		}
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		return new ExceptionMiddleware($request, $this->createMock(IConfig::class), $l, $logger);
	}

	private function after(Response $response, string $method = 'submit', ?object $controller = null): Response {
		return $this->middleware()->afterController($controller ?? $this->createMock(PublicController::class), $method, $response);
	}

	/** @return array<string, array{Response, string}> refusals that end the attempt */
	public static function finalRefusals(): array {
		return [
			'not open yet' => [new JSONResponse(['error' => 'x', 'reason' => 'form_not_open', 'opensAt' => '2030-01-01'], Http::STATUS_FORBIDDEN), 'form_not_open'],
			'closed' => [new JSONResponse(['error' => 'x', 'reason' => 'form_closed'], Http::STATUS_GONE), 'form_closed'],
			'full' => [new JSONResponse(['error' => 'x', 'reason' => 'form_full'], Http::STATUS_CONFLICT), 'form_full'],
			'already answered' => [new JSONResponse(['error' => 'x', 'reason' => 'already_answered'], Http::STATUS_CONFLICT), 'already_answered'],
			'not allowed' => [new JSONResponse(['error' => 'x', 'reason' => 'forbidden'], Http::STATUS_FORBIDDEN), 'forbidden'],
		];
	}

	/** @dataProvider finalRefusals */
	public function testARefusalThatEndsTheAttemptLeavesOneDebugLineWithTheFormAndWhy(Response $response, string $reason): void {
		$this->assertSame($response, $this->after($response));

		$this->assertCount(1, $this->lines);
		[$message, $context] = $this->lines[0];
		$this->assertSame(['app' => 'formvox', 'form' => 42, 'reason' => $reason], $context, 'nothing but the form and the reason');
		$this->assertSame('FormVox: public submission to form {form} refused: {reason}', $message);
	}

	/** @return array<string, array{Response}> refusals an accepted answer often follows within seconds, matchable by time */
	public static function retriedRefusals(): array {
		return [
			'a wrong answer' => [new JSONResponse(['error' => 'x', 'reason' => 'invalid_answer', 'question' => 'q1'], Http::STATUS_BAD_REQUEST)],
			'a file too large or of the wrong type' => [new JSONResponse(['error' => 'x', 'reason' => 'invalid_input'], Http::STATUS_BAD_REQUEST)],
			'the anti-spam proof failed' => [new DataResponse(['error' => 'x', 'reason' => 'challenge_failed'], Http::STATUS_TOO_MANY_REQUESTS)],
			'the link password' => [new JSONResponse(['error' => 'x', 'reason' => 'password_required'], Http::STATUS_UNAUTHORIZED)],
			'an ended session, signed in again a minute later' => [new JSONResponse(['error' => 'x', 'reason' => 'login_required'], Http::STATUS_UNAUTHORIZED)],
			'Nextcloud\'s rate limit' => [new DataResponse([], Http::STATUS_TOO_MANY_REQUESTS)],
			'Nextcloud\'s brute-force protection' => [new TooManyRequestsResponse()],
			'no such form or link' => [new DataResponse(['error' => 'x', 'reason' => 'not_found'], Http::STATUS_NOT_FOUND)],
		];
	}

	/** @dataProvider retriedRefusals */
	public function testARefusalAnAnswerOftenFollowsLeavesNoLine(Response $response): void {
		$this->after($response);
		$this->after($response, 'uploadFile');

		$this->assertSame([], $this->lines);
	}

	public function testARefusedUploadIsNamedAsOne(): void {
		$this->after(new JSONResponse(['error' => 'x', 'reason' => 'forbidden'], Http::STATUS_FORBIDDEN), 'uploadFile');

		$this->assertSame([['FormVox: public upload to form {form} refused: {reason}', ['app' => 'formvox', 'form' => 42, 'reason' => 'forbidden']]], $this->lines);
	}

	/** An answer that was taken could be tied to its line: none is written, nor for a busy moment to retry. */
	public function testAnAcceptedOrBusySubmissionLeavesNoLine(): void {
		$this->after(new DataResponse(['success' => true, 'response' => ['id' => 'r1', 'submitted_at' => 'now']], Http::STATUS_CREATED));
		$this->after(new DataResponse(['tempResponseId' => 'abc'], Http::STATUS_CREATED), 'uploadFile');
		$this->after(new JSONResponse(['error' => 'x', 'reason' => 'busy'], Http::STATUS_SERVICE_UNAVAILABLE));

		$this->assertSame([], $this->lines);
	}

	/** Only the public way in: the form page, the editor and the API are not logged. */
	public function testOtherEndpointsLeaveNoLine(): void {
		$refused = new JSONResponse(['error' => 'x', 'reason' => 'forbidden'], Http::STATUS_FORBIDDEN);
		$this->after($refused, 'showForm');
		$this->after($refused, 'edit', new FakeFormController('formvox', $this->createMock(IRequest::class)));

		$this->assertSame([], $this->lines);
	}

	/** The line carries no answers, token, password or response: only what the context names. */
	public function testTheLineCarriesNothingOfTheRespondent(): void {
		$refusal = ResponseRefusedException::alreadyAnswered();
		$this->after(new JSONResponse(['error' => $refusal->getMessage(), 'reason' => $refusal->getReason(), 'question' => 'q1'], $refusal->getStatus()));

		$written = json_encode($this->lines);
		foreach (['SECRET-TOKEN', 'hunter2', 'q1', 'You have already'] as $secret) {
			$this->assertStringNotContainsString($secret, (string)$written);
		}
	}
}
