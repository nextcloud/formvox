<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Settings;

use OCA\FormVox\Pdf\PdfMailPolicy;
use OCA\FormVox\Service\BrandingService;
use OCA\FormVox\Service\ExternalImagesPolicy;
use OCA\FormVox\Service\MicrosoftFormsAuthService;
use OCA\FormVox\Service\StatisticsService;
use OCA\FormVox\Service\TelemetryService;
use OCA\FormVox\Settings\AdminSettings;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class AdminSettingsTest extends TestCase {
	/**
	 * @return array<string, array{?string, bool}>
	 */
	public static function storedSwitch(): array {
		return ['never set' => [null, false], 'switched off' => ['false', false], 'switched on' => ['true', true]];
	}

	/**
	 * @dataProvider storedSwitch
	 */
	public function testTheSwitchShowsWhatIsStored(?string $stored, bool $shown): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => $key === 'allow_external_images' ? ($stored ?? $default) : $default
		);
		$state = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(function (string $key, $value) use (&$state): void {
			$state[$key] = $value;
		});
		$settings = new AdminSettings(
			$config,
			$initialState,
			$this->createMock(BrandingService::class),
			$this->createMock(StatisticsService::class),
			$this->createMock(TelemetryService::class),
			$this->createMock(MicrosoftFormsAuthService::class),
			$this->createMock(PdfMailPolicy::class),
			new ExternalImagesPolicy($config),
		);

		$settings->getForm();

		$this->assertSame($shown, $state['externalImages'] ?? null);
	}
}
