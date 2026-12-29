<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Controller;

use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Controller\StatisticsController;
use OCA\FormVox\Service\StatisticsService;
use OCA\FormVox\Service\TelemetryService;
use OCA\FormVox\Tests\Unit\Support\AuditContract;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class StatisticsControllerTest extends TestCase {
	/**
	 * @return array<string, array{bool}>
	 */
	public static function states(): array {
		return ['on' => [true], 'off' => [false]];
	}

	/**
	 * @dataProvider states
	 */
	public function testSwitchingTelemetryIsAuditLogged(bool $enabled): void {
		$telemetry = $this->createMock(TelemetryService::class);
		$telemetry->expects($this->once())->method('setEnabled')->with($enabled);
		$auditLogger = $this->createMock(AuditLogger::class);
		$auditLogger->expects($this->once())->method('log')
			->with('formvox.telemetry.updated', $enabled ? 'Telemetry was turned on' : 'Telemetry was turned off', ['enabled' => $enabled])
			->willReturnCallback(AuditContract::assertHolds(...));

		(new StatisticsController($this->createMock(IRequest::class), $this->createMock(StatisticsService::class), $telemetry, $auditLogger))->setTelemetry($enabled);
	}
}
