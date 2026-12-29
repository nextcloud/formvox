<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Support;

use PHPUnit\Framework\Assert;

/**
 * What admin_audit needs of an entry: it fills the message's %s from the parameters' values in order (vsprintf), and
 * a server that takes an operation id refuses one of another shape.
 */
final class AuditContract {
	/** The shape the server's CriticalActionPerformedEvent accepts. */
	public const OPERATION = '/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/';

	public static function assertHolds(string $operation, string $message, array $parameters): void {
		Assert::assertMatchesRegularExpression(self::OPERATION, $operation);
		$placeholders = substr_count($message, '%s');
		Assert::assertSame($placeholders, substr_count($message, '%'), "only %s placeholders in: $message");
		Assert::assertLessThanOrEqual(count($parameters), $placeholders, "more placeholders than parameters in: $message");
		foreach ($parameters as $key => $value) {
			Assert::assertIsString($key);
			Assert::assertTrue(is_string($value) || is_int($value) || is_bool($value), "parameter $key of $operation is a string, number or boolean");
		}
		$values = array_values($parameters);
		$rendered = vsprintf($message, $values);
		foreach (array_slice($values, 0, $placeholders) as $value) {
			Assert::assertStringContainsString((string)$value, $rendered);
		}
		if (array_key_exists('fileId', $parameters)) {
			Assert::assertStringContainsString((string)$parameters['fileId'], $rendered, "$operation names its form");
			Assert::assertLessThan($placeholders, array_search('fileId', array_keys($parameters), true), "$operation renders its form's file id");
		}
	}
}
