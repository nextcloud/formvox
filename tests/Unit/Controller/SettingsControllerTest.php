<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Controller;

use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Controller\SettingsController;
use OCA\FormVox\Pdf\PdfMailPolicy;
use OCA\FormVox\Service\AiFormGeneratorService;
use OCA\FormVox\Service\ExternalImagesPolicy;
use OCA\FormVox\Service\MicrosoftFormsAuthService;
use OCA\FormVox\Service\TemplateService;
use OCA\FormVox\Tests\Unit\Support\AuditContract;
use OCA\FormVox\Tests\Unit\Support\EnglishL10N;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase {
	/** @var array<string, string> */
	private array $saved = [];
	/** @var list<array{string, array}> operation and parameters of each audit log entry */
	private array $logged = [];
	private ?MicrosoftFormsAuthService $msForms = null;

	private function controller(bool $shared = false): SettingsController {
		$config = $this->createMock(IConfig::class);
		$config->method('setAppValue')->willReturnCallback(function (string $app, string $key, string $value): void {
			$this->saved[$key] = $value;
		});
		$policy = $this->createMock(PdfMailPolicy::class);
		$policy->method('sharedCache')->willReturn($shared);
		$auditLogger = $this->createMock(AuditLogger::class);
		$auditLogger->method('log')->willReturnCallback(function (string $operation, string $message, array $parameters): void {
			AuditContract::assertHolds($operation, $message, $parameters);
			$this->logged[] = [$operation, $parameters];
		});
		return new SettingsController(
			$this->createMock(IRequest::class),
			$config,
			$this->msForms ?? $this->createMock(MicrosoftFormsAuthService::class),
			$this->createMock(AiFormGeneratorService::class),
			$this->createMock(TemplateService::class),
			$policy,
			new EnglishL10N(),
			new ExternalImagesPolicy($config),
			$auditLogger,
		);
	}

	public function testThePdfForAnonymousRespondentsIsSwitchedOnWithASharedCache(): void {
		$response = $this->controller(true)->savePdf(true);

		$this->assertSame(['anonymous' => true], $response->getData());
		$this->assertSame('1', $this->saved[PdfMailPolicy::ANONYMOUS_SETTING]);
	}

	public function testWithoutOneItStaysOff(): void {
		$response = $this->controller(false)->savePdf(true);

		$this->assertSame(['anonymous' => false], $response->getData());
		$this->assertSame('0', $this->saved[PdfMailPolicy::ANONYMOUS_SETTING]);
	}

	public function testSavingTheEmbedDomainsIsAuditLoggedCommaJoined(): void {
		$this->controller()->saveEmbed("a.example.com, b.example.com\nc.example.com");

		$this->assertSame([['formvox.embed_domains.updated', ['allowedDomains' => 'a.example.com,b.example.com,c.example.com']]], $this->logged);
	}

	public function testSavingMicrosoftFormsWithANewSecretIsAuditLoggedWithoutIt(): void {
		$this->msForms = $this->createMock(MicrosoftFormsAuthService::class);
		$this->msForms->expects($this->once())->method('setClientSecret')->with('s3cret');

		$this->controller()->saveMsForms('client', 'tenant', 's3cret');

		$this->assertSame([['formvox.ms_forms_config.updated', ['clientId' => 'client', 'tenantId' => 'tenant', 'secretChanged' => true]]], $this->logged);
	}

	public function testSavingMicrosoftFormsWithoutASecretKeepsIt(): void {
		$this->msForms = $this->createMock(MicrosoftFormsAuthService::class);
		$this->msForms->expects($this->never())->method('setClientSecret');

		$this->controller()->saveMsForms('client', 'common', '');

		$this->assertSame([['formvox.ms_forms_config.updated', ['clientId' => 'client', 'tenantId' => 'common', 'secretChanged' => false]]], $this->logged);
	}

	public function testTheAdminSwitchesExternalImagesOnAndOff(): void {
		$controller = $this->controller(false);

		$this->assertSame(['success' => true, 'enabled' => true], $controller->saveExternalImages(true)->getData());
		$this->assertSame('true', $this->saved['allow_external_images']);
		$this->assertSame(['success' => true, 'enabled' => false], $controller->saveExternalImages(false)->getData());
		$this->assertSame('false', $this->saved['allow_external_images']);
	}

	public function testSwitchingExternalImagesIsAuditLogged(): void {
		$controller = $this->controller();

		$controller->saveExternalImages(true);
		$controller->saveExternalImages(false);

		$this->assertSame([
			['formvox.external_images.updated', ['enabled' => true]],
			['formvox.external_images.updated', ['enabled' => false]],
		], $this->logged);
	}

	/**
	 * @return array<string, array{bool, bool, bool}>
	 */
	public static function pdfSaves(): array {
		return [
			'switched on with a shared cache' => [true, true, true],
			'switched off' => [true, false, false],
			'asked on without a shared cache: logged as saved, off' => [false, true, false],
		];
	}

	/**
	 * @dataProvider pdfSaves
	 */
	public function testSavingThePdfSettingIsAuditLoggedAsSaved(bool $shared, bool $asked, bool $saved): void {
		$this->controller($shared)->savePdf($asked);

		$this->assertSame([['formvox.pdf_settings.updated', ['anonymous' => $saved]]], $this->logged);
	}
}
