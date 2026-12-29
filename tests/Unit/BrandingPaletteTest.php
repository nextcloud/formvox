<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\Service\BrandingPalette;
use PHPUnit\Framework\TestCase;

/**
 * The password page draws the colours the form draws: the server runs the same table as the browser
 * (tests/fixtures/branding-tokens-cases.json; the browser side is tests-js/utils/brandingTokens.spec.js).
 */
class BrandingPaletteTest extends TestCase {
	/**
	 * @return array<string, array{array, array<string, string>}>
	 */
	public static function cases(): array {
		$table = json_decode((string)file_get_contents(__DIR__ . '/../fixtures/branding-tokens-cases.json'), true, 512, JSON_THROW_ON_ERROR);
		$out = [];
		foreach ($table['cases'] as $case) {
			$out[$case['name']] = [$case['globalStyles'], $case['expect']];
		}
		return $out;
	}

	/**
	 * @return array<string, array{array, array<string, string>}>
	 */
	public static function brandedCases(): array {
		return array_filter(self::cases(), static fn (array $case): bool => $case[1] !== []);
	}

	/**
	 * @dataProvider cases
	 */
	public function testTheTokensAreTheBrowsers(array $globalStyles, array $expect): void {
		$tokens = BrandingPalette::tokens($globalStyles);
		ksort($tokens);
		ksort($expect);
		$this->assertSame($expect, $tokens);
	}

	/**
	 * @dataProvider brandedCases
	 */
	public function testEveryTextReadsOnWhatIsBehindIt(array $globalStyles): void {
		$tokens = BrandingPalette::tokens($globalStyles);
		$pairs = [
			['--formvox-accent-text', '--formvox-accent'],
			['--formvox-text-primary', '--formvox-bg-primary'],
			['--formvox-text-secondary', '--formvox-bg-primary'],
			['--formvox-page-text', '--formvox-page-bg'],
		];
		foreach ($pairs as [$text, $surface]) {
			if (isset($tokens[$surface])) {
				$this->assertGreaterThanOrEqual(4.5, BrandingPalette::contrast($tokens[$text], $tokens[$surface]), "$text on $surface");
			}
		}
	}

	/**
	 * @dataProvider brandedCases
	 */
	public function testEveryDerivedMarkReadsOnTheCard(array $globalStyles): void {
		$tokens = BrandingPalette::tokens($globalStyles);
		if (!isset($tokens['--formvox-bg-primary'])) {
			$this->assertArrayNotHasKey('--formvox-accent-ink', $tokens);
			return;
		}
		foreach (['--formvox-bg-primary', '--formvox-bg-secondary', '--formvox-bg-hover'] as $surface) {
			$this->assertGreaterThanOrEqual(4.5, BrandingPalette::contrast($tokens['--formvox-required'], $tokens[$surface]), "required on $surface");
			$this->assertGreaterThanOrEqual(3.0, BrandingPalette::contrast($tokens['--formvox-border-strong'], $tokens[$surface]), "border on $surface");
			if (isset($tokens['--formvox-accent-ink'])) {
				$this->assertGreaterThanOrEqual(4.5, BrandingPalette::contrast($tokens['--formvox-accent-ink'], $tokens[$surface]), "ink on $surface");
			}
		}
	}

	/**
	 * @dataProvider brandedCases
	 */
	public function testOnlyColoursReachTheStylesheet(array $globalStyles): void {
		foreach (BrandingPalette::tokens($globalStyles) as $name => $value) {
			$this->assertMatchesRegularExpression('/^--formvox-[a-z-]+$/D', $name);
			$this->assertMatchesRegularExpression('/^(#[0-9a-f]{3}|#[0-9a-f]{6}|light|dark)$/iD', $value, $name);
		}
	}

	public function testTheOwnersColoursStayAsChosen(): void {
		$tokens = BrandingPalette::tokens(['primaryColor' => '#ffeb3b', 'backgroundColor' => '#808080']);

		$this->assertSame('#ffeb3b', $tokens['--formvox-accent']);
		$this->assertSame('#808080', $tokens['--formvox-bg-primary']);
	}

	public function testAWrongValueIsNoColour(): void {
		$this->assertSame([], BrandingPalette::tokens(['primaryColor' => ['#fff'], 'backgroundColor' => new \stdClass()]));
	}
}
