<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\AuditLog;

use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Tests\Unit\Support\AuditContract;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AuditLoggerTest extends TestCase {
	public function testDispatchesACriticalActionWithTheOperationWhereTheServerHasIt(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$event = null;
		$dispatcher->expects($this->once())->method('dispatchTyped')
			->willReturnCallback(function (CriticalActionPerformedEvent $dispatched) use (&$event): void {
				$event = $dispatched;
			});

		(new AuditLogger($dispatcher, $this->createMock(LoggerInterface::class)))->log('formvox.webhook.deleted', 'Webhook %s of form %s was deleted', ['webhookId' => 'w1', 'fileId' => 7]);

		$this->assertInstanceOf(CriticalActionPerformedEvent::class, $event);
		$this->assertSame('Webhook %s of form %s was deleted', $event->getLogMessage());
		$this->assertSame(['webhookId' => 'w1', 'fileId' => 7], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		if (method_exists($event, 'getOperation')) {
			$this->assertSame('formvox.webhook.deleted', $event->getOperation());
		}
	}

	/** The action was saved before the entry is written: a failing listener or event must not fail the request. */
	public function testAFailingAuditListenerIsLoggedAndDoesNotBubbleUp(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$failure = new \InvalidArgumentException('Invalid operation');
		$dispatcher->method('dispatchTyped')->willThrowException($failure);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Audit log entry failed', $this->callback(fn (array $context) => $context['operation'] === 'formvox.api_key.created' && $context['exception'] === $failure));

		(new AuditLogger($dispatcher, $logger))->log('formvox.api_key.created', 'API key %s was created', ['keyId' => 'k1']);
	}

	/**
	 * Every operation id in lib/, as the server's event checks it where it takes one: a wrong id would be refused.
	 */
	public function testEveryOperationIdInTheAppHasTheServersShape(): void {
		[$calls, $ids] = self::operationsInLib();

		$this->assertGreaterThan(10, $calls);
		$this->assertCount($calls, $ids, 'every audit call names its operation as a literal');
		foreach ($ids as $id) {
			$this->assertMatchesRegularExpression(AuditContract::OPERATION, $id);
			$this->assertStringStartsWith('formvox.', $id);
		}
	}

	/** Each operation is written in a unit test, where AuditContract checks its message and parameters. */
	public function testEveryOperationIdIsCoveredByAUnitTest(): void {
		$tests = '';
		foreach (self::phpFiles(__DIR__ . '/..') as $path) {
			if (!str_ends_with($path, 'AuditLoggerTest.php')) {
				$tests .= (string)file_get_contents($path);
			}
		}

		foreach (array_unique(self::operationsInLib()[1]) as $id) {
			$this->assertStringContainsString("'$id'", $tests, "$id has no unit test");
		}
	}

	/** @return array{int, list<string>} how many audit calls lib/ makes, and the operation ids they name */
	private static function operationsInLib(): array {
		$calls = 0;
		$ids = [];
		foreach (self::phpFiles(__DIR__ . '/../../../lib') as $path) {
			if (str_contains($path, '/Vendor/')) {
				continue;
			}
			$source = (string)file_get_contents($path);
			$calls += substr_count($source, 'auditLogger->log(');
			preg_match_all("/auditLogger->log\\(\\s*'([^']*)'/", $source, $found);
			$ids = [...$ids, ...$found[1]];
		}
		return [$calls, $ids];
	}

	/** @return list<string> */
	private static function phpFiles(string $dir): array {
		$paths = [];
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
				$paths[] = $file->getPathname();
			}
		}
		return $paths;
	}
}
