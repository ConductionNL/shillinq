<?php

/**
 * The register's aggregations name only classes that exist and no operation the engine is known not to run.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/remove-unrunnable-aggregations/specs/missing-lifecycle-guards/spec.md
 *
 * @spec openspec/specs/missing-lifecycle-guards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Loads the base register and every register.d fragment and checks each aggregation.
 */
final class RegisterAggregationReferencesTest extends TestCase {

	/**
	 * Operations and keys OpenRegister's aggregation engine does not run (checked 27 Dec 2026).
	 *
	 * @var array<string, string>
	 */
	private const UNRUN = [
		'operation:deterministic-sample' => 'no seeded sampling in the engine; TransactionSampleService draws the sample',
		'key:tierPrecedence'             => 'no tier precedence in the engine; RateCardResolver resolves a rate',
	];

	/**
	 * Every aggregation of the base register and the fragments, keyed "file schema.name".
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function aggregations(): array {
		$settings = dirname(__DIR__, 3).'/lib/Settings';
		$files    = array_merge([$settings.'/shillinq_register.json'], glob($settings.'/register.d/*.json') ?: []);
		$out      = [];
		foreach ($files as $file) {
			$register = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($register['components']['schemas'] ?? []) as $schema => $definition) {
				foreach (($definition['x-openregister-aggregations'] ?? []) as $name => $aggregation) {
					$out[basename($file).' '.$schema.'.'.$name] = (array) $aggregation;
				}
			}
		}

		return $out;
	}

	/**
	 * Every string in a value, with the key it sits under.
	 *
	 * @param mixed  $value The value to walk.
	 * @param string $key   The key the value sits under.
	 *
	 * @return \Generator<int, array{0: string, 1: mixed}>
	 */
	private static function entries(mixed $value, string $key=''): \Generator {
		yield [$key, $value];
		if (is_array($value) === true) {
			foreach ($value as $childKey => $child) {
				yield from self::entries($child, (string) $childKey);
			}
		}
	}

	/**
	 * The test reads the real register: it finds the aggregations it checks.
	 *
	 * @return void
	 */
	public function testTheRegisterHasAggregationsToCheck(): void {
		self::assertGreaterThan(50, count(self::aggregations()));
	}

	/**
	 * No aggregation names a shillinq class that does not exist, as a guard, a fallback or anywhere else.
	 *
	 * @return void
	 */
	public function testNoAggregationNamesAMissingClass(): void {
		$missing = [];
		foreach (self::aggregations() as $where => $aggregation) {
			foreach (self::entries($aggregation) as [$key, $value]) {
				if ($key === 'description' || is_string($value) === false) {
					continue;
				}

				if (preg_match('/^\\\\?(OCA\\\\Shillinq\\\\[A-Za-z0-9_\\\\]+?)(?:::\w+)?$/', $value, $match) !== 1) {
					continue;
				}

				$path = dirname(__DIR__, 3).'/lib/'.str_replace('\\', '/', substr($match[1], strlen('OCA\\Shillinq\\'))).'.php';
				if (file_exists($path) === false) {
					$missing[] = $where.' '.$key.' '.$value;
				}
			}
		}

		self::assertSame([], $missing);
	}

	/**
	 * No aggregation uses an operation or a key the engine is known not to run.
	 *
	 * @return void
	 */
	public function testNoAggregationUsesWhatTheEngineDoesNotRun(): void {
		$unrun = [];
		foreach (self::aggregations() as $where => $aggregation) {
			foreach (self::entries($aggregation) as [$key, $value]) {
				$found = [];
				if ($key === 'operation' && is_string($value) === true) {
					$found[] = 'operation:'.$value;
				}

				if ($key !== '') {
					$found[] = 'key:'.$key;
				}

				foreach (array_intersect($found, array_keys(self::UNRUN)) as $hit) {
					$unrun[] = $where.' '.$hit.' ('.self::UNRUN[$hit].')';
				}
			}
		}

		self::assertSame([], $unrun);
	}
}
