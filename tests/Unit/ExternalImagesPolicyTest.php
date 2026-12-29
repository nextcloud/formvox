<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\Service\ExternalImagesPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class ExternalImagesPolicyTest extends TestCase {
	private function imgSrc(string $stored): string {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->with('formvox', 'allow_external_images', 'false')->willReturn($stored);
		$response = new TemplateResponse('formvox', 'editor');
		(new ExternalImagesPolicy($config))->applyTo($response);
		preg_match('/img-src [^;]*/', $response->getContentSecurityPolicy()->buildPolicy(), $m);
		return $m[0];
	}

	public function testLeavesPolicyAloneByDefault(): void {
		$this->assertStringNotContainsString(' https:', $this->imgSrc('false'));
	}

	public function testAllowsHttpsImagesWhenEnabled(): void {
		$this->assertStringContainsString(' https:', $this->imgSrc('true'));
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function storedValues(): array {
		return [
			'true' => ['true', true], 'TRUE' => ['TRUE', true], '1' => ['1', true], 'yes' => ['yes', true],
			'on' => ['On', true], 'with spaces' => [' true ', true],
			'false' => ['false', false], '0' => ['0', false], 'no' => ['no', false], 'off' => ['off', false],
			'empty' => ['', false], 'anything else' => ['enabled', false],
		];
	}

	/**
	 * @dataProvider storedValues
	 */
	public function testTheUsualWordsForOnTurnItOn(string $stored, bool $on): void {
		$this->assertSame($on, str_contains($this->imgSrc($stored), ' https:'));
	}

	public function testTheSwitchIsStoredAsTrueOrFalse(): void {
		$saved = [];
		$config = $this->createMock(IConfig::class);
		$config->method('setAppValue')->willReturnCallback(function (string $app, string $key, string $value) use (&$saved): void {
			$saved[] = [$app, $key, $value];
		});
		$policy = new ExternalImagesPolicy($config);

		$policy->setEnabled(true);
		$policy->setEnabled(false);

		$this->assertSame([['formvox', 'allow_external_images', 'true'], ['formvox', 'allow_external_images', 'false']], $saved);
	}
}
