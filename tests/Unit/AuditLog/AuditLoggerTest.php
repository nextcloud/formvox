<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\AuditLog;

use OCA\FormVox\AuditLog\AuditLogger;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;

class AuditLoggerTest extends TestCase {
	public function testDispatchesACriticalActionWithTheOperationWhereTheServerHasIt(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$event = null;
		$dispatcher->expects($this->once())->method('dispatchTyped')
			->willReturnCallback(function (CriticalActionPerformedEvent $dispatched) use (&$event): void {
				$event = $dispatched;
			});

		(new AuditLogger($dispatcher))->log('formvox.webhook.deleted', 'Webhook %s of form %s was deleted', ['webhookId' => 'w1', 'fileId' => 7]);

		$this->assertInstanceOf(CriticalActionPerformedEvent::class, $event);
		$this->assertSame('Webhook %s of form %s was deleted', $event->getLogMessage());
		$this->assertSame(['webhookId' => 'w1', 'fileId' => 7], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		if (method_exists($event, 'getOperation')) {
			$this->assertSame('formvox.webhook.deleted', $event->getOperation());
		}
	}
}
