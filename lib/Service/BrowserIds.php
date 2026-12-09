<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

/**
 * A random id the browser keeps, so a form that takes one response per person without sign-in tells apart people behind
 * one address: they often share the address and the browser version. One cookie serves every form; the fingerprint keys
 * it with the form, so responses to two forms cannot be linked through it.
 */
final class BrowserIds {
	public const COOKIE = 'formvox_browser';
	public const LIFETIME = '+1 year';

	/** The id as the browser sent it, or null when it sent none that this server could have issued. */
	public static function valid(mixed $id): ?string {
		return is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id) === 1 ? $id : null;
	}

	public static function generate(): string {
		return bin2hex(random_bytes(16));
	}
}
