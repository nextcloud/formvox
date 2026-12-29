<?php

declare(strict_types=1);

namespace OCA\FormVox\AuditLog;

use OCA\FormVox\AppInfo\Application;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;

/**
 * Writes FormVox actions to the admin audit log.
 */
class AuditLogger {
	public function __construct(
		private IEventDispatcher $eventDispatcher,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Writes an entry to the admin audit log.
	 *
	 * @param string $operation operation id in the form app.entity.action, passed where the server's event supports it
	 * @param string $message message with %s placeholders, filled from $parameters in order
	 * @param array<string, string|int|bool> $parameters named parameters
	 */
	public function log(string $operation, string $message, array $parameters = []): void {
		$arguments = [$message, $parameters, false];
		if (method_exists(CriticalActionPerformedEvent::class, 'getOperation')) {
			$arguments[] = $operation;
		}
		try {
			$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(...$arguments));
		} catch (\Throwable $e) {
			// The action is saved already: a failing audit listener must not report it as failed.
			$this->logger->warning('Audit log entry failed', ['app' => Application::APP_ID, 'operation' => $operation, 'exception' => $e]);
		}
	}
}
