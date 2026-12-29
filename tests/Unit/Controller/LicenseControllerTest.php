<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Controller;

use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Controller\LicenseController;
use OCA\FormVox\Exception\ClientErrorException;
use OCA\FormVox\Service\LicenseService;
use OCA\FormVox\Tests\Unit\Support\AuditContract;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class LicenseControllerTest extends TestCase {
	private AuditLogger $auditLogger;

	private function controller(mixed $licenseKey, bool $admin = true): LicenseController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('licenseKey')->willReturn($licenseKey);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		return new LicenseController('formvox', $request, $this->createMock(LicenseService::class), $session, $groups, $this->auditLogger);
	}

	public function testANewLicenseKeyIsAuditLoggedWithoutIt(): void {
		$controller = $this->controller('KEY-123');
		$this->auditLogger->expects($this->once())->method('log')
			->with('formvox.license_key.updated', 'License key was changed', ['cleared' => false])
			->willReturnCallback(AuditContract::assertHolds(...));

		$controller->saveSettings();
	}

	public function testClearingTheLicenseKeyIsAuditLogged(): void {
		$controller = $this->controller('  ');
		$this->auditLogger->expects($this->once())->method('log')
			->with('formvox.license_key.updated', 'License key was removed', ['cleared' => true])
			->willReturnCallback(AuditContract::assertHolds(...));

		$controller->saveSettings();
	}

	public function testASaveWithoutAKeyIsNotAuditLogged(): void {
		$controller = $this->controller(null);
		$this->auditLogger->expects($this->never())->method('log');

		$controller->saveSettings();
	}

	public function testARefusedSaveIsNotAuditLogged(): void {
		$controller = $this->controller('KEY-123', false);
		$this->auditLogger->expects($this->never())->method('log');

		$this->expectException(ClientErrorException::class);
		$controller->saveSettings();
	}
}
