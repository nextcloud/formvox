<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

/**
 * The colours a branding draws, worked out as brandingTokens() in src/utils/contrast.js does; one table of cases
 * (tests/fixtures/branding-tokens-cases.json) keeps the two the same.
 */
final class BrandingPalette {
	private const HEX = '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD';
	private const DARK_FOREGROUND = '#1a1a1a';
	private const LIGHT_FOREGROUND = '#ffffff';
	private const BLACK = '#000000';
	private const AA_TEXT = 4.5;
	private const AA_NON_TEXT = 3.0;
	private const REQUIRED_RED = '#e53935';

	/**
	 * @param array<array-key, mixed> $globalStyles the branding's primaryColor and backgroundColor; anything but #rgb or #rrggbb leaves the theme
	 * @return array<string, string> custom property name to a hex colour, or to light or dark for --formvox-color-scheme
	 */
	public static function tokens(array $globalStyles): array {
		$tokens = [];
		$primary = $globalStyles['primaryColor'] ?? null;
		$background = $globalStyles['backgroundColor'] ?? null;

		if (self::isHex($primary)) {
			$tokens['--formvox-accent'] = $primary;
			$tokens['--formvox-accent-hover'] = $primary;
			$tokens['--formvox-accent-text'] = self::blackOrWhite($primary);
		}

		if (self::isHex($background)) {
			$palette = self::palette($background);
			$tokens += [
				'--formvox-bg-primary' => $background,
				'--formvox-text-primary' => $palette['text'],
				'--formvox-bg-secondary' => $palette['backgroundSecondary'],
				'--formvox-bg-hover' => $palette['backgroundHover'],
				'--formvox-border' => $palette['border'],
				'--formvox-border-dark' => $palette['borderDark'],
				'--formvox-text-secondary' => $palette['textSecondary'],
				'--formvox-text-muted' => $palette['textSecondary'],
				'--formvox-page-bg' => $palette['page'],
				'--formvox-page-text' => $palette['pageText'],
				'--formvox-border-strong' => $palette['borderStrong'],
				'--formvox-required' => $palette['required'],
				'--formvox-color-scheme' => $palette['text'] === self::LIGHT_FOREGROUND ? 'dark' : 'light',
			];
			// The browser also shades the accent against the theme's card; the server only knows the branded card.
			if (self::isHex($primary)) {
				$ink = self::shadeUntilReadable($primary, $palette['text'], $palette['card'], self::AA_TEXT);
				$tokens['--formvox-accent-ink'] = $ink;
				$tokens['--formvox-accent-ink-text'] = self::blackOrWhite($ink);
			}
		}

		return $tokens;
	}

	/** @psalm-assert-if-true string $colour */
	public static function isHex(mixed $colour): bool {
		return is_string($colour) && preg_match(self::HEX, $colour) === 1;
	}

	public static function contrast(string $a, string $b): float {
		$la = self::luminance($a);
		$lb = self::luminance($b);
		return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
	}

	/**
	 * brandingPalette() in src/utils/contrast.js, for the colours the tokens need.
	 *
	 * @return array{text: string, backgroundSecondary: string, backgroundHover: string, border: string, borderDark: string, textSecondary: string, page: string, pageText: string, borderStrong: string, required: string, card: list<string>}
	 */
	private static function palette(string $background): array {
		$text = self::readableText($background);
		$backgroundSecondary = self::surfaceShade($background, $text, 0.06);
		$backgroundHover = self::surfaceShade($background, $text, 0.04);
		$page = self::luminance($background) > 0.5 ? self::mix($background, self::BLACK, 0.06) : self::mix($background, self::LIGHT_FOREGROUND, 0.12);
		$card = [$background, $backgroundSecondary, $backgroundHover];
		$surfaces = [...$card, $page];

		// The softest mix of text into the card that still reads on every surface; else the text itself.
		$textSecondary = $text;
		for ($step = 9; $step > 0; $step--) {
			$candidate = self::mix($text, $background, $step * 0.05);
			if (self::readsOnAll($candidate, $surfaces, self::AA_TEXT)) {
				$textSecondary = $candidate;
				break;
			}
		}

		return [
			'text' => $text,
			'backgroundSecondary' => $backgroundSecondary,
			'backgroundHover' => $backgroundHover,
			'border' => self::mix($background, $text, 0.12),
			'borderDark' => self::mix($background, $text, 0.2),
			'textSecondary' => $textSecondary,
			'page' => $page,
			'pageText' => self::readableText($page),
			'borderStrong' => self::shadeUntilReadable($background, $text, $card, self::AA_NON_TEXT),
			'required' => self::shadeUntilReadable(self::REQUIRED_RED, $text, $card, self::AA_TEXT),
			'card' => $card,
		];
	}

	/** The usual text colour where it reaches 4.5:1, else pure black or white. */
	private static function readableText(string $background): string {
		$usual = self::contrast($background, self::DARK_FOREGROUND) >= self::contrast($background, self::LIGHT_FOREGROUND)
			? self::DARK_FOREGROUND
			: self::LIGHT_FOREGROUND;
		return self::contrast($usual, $background) >= self::AA_TEXT ? $usual : self::blackOrWhite($background);
	}

	/** The card shaded towards its text, or away where towards would leave the text under 4.5:1. */
	private static function surfaceShade(string $background, string $text, float $amount): string {
		$towards = self::mix($background, $text, $amount);
		if (self::contrast($text, $towards) >= self::AA_TEXT) {
			return $towards;
		}
		return self::mix($background, $text === self::LIGHT_FOREGROUND ? self::BLACK : self::LIGHT_FOREGROUND, $amount);
	}

	/**
	 * The first shade from a colour towards a target that reaches the ratio on every surface, else the target.
	 *
	 * @param list<string> $surfaces
	 */
	private static function shadeUntilReadable(string $colour, string $target, array $surfaces, float $minimum): string {
		for ($step = 0; $step < 20; $step++) {
			$candidate = self::mix($colour, $target, $step * 0.05);
			if (self::readsOnAll($candidate, $surfaces, $minimum)) {
				return $candidate;
			}
		}
		return $target;
	}

	/** @param list<string> $surfaces */
	private static function readsOnAll(string $colour, array $surfaces, float $minimum): bool {
		foreach ($surfaces as $surface) {
			if (self::contrast($colour, $surface) < $minimum) {
				return false;
			}
		}
		return true;
	}

	private static function blackOrWhite(string $colour): string {
		return self::contrast($colour, self::BLACK) >= self::contrast($colour, self::LIGHT_FOREGROUND) ? self::BLACK : self::LIGHT_FOREGROUND;
	}

	/** @return array{int, int, int} */
	private static function channels(string $colour): array {
		$hex = substr($colour, 1);
		if (strlen($hex) === 3) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return [(int)hexdec(substr($hex, 0, 2)), (int)hexdec(substr($hex, 2, 2)), (int)hexdec(substr($hex, 4, 2))];
	}

	private static function luminance(string $colour): float {
		$linear = array_map(static function (int $channel): float {
			$c = $channel / 255;
			return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
		}, self::channels($colour));
		return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
	}

	private static function mix(string $colour, string $target, float $amount): string {
		$to = self::channels($target);
		$mixed = array_map(
			// floor(x + 0.5) is Math.round, so a channel at .5 rounds as in the browser.
			static fn (int $channel, int $goal): string => str_pad(dechex((int)floor($channel + ($goal - $channel) * $amount + 0.5)), 2, '0', STR_PAD_LEFT),
			self::channels($colour),
			$to,
		);
		return '#' . implode('', $mixed);
	}
}
