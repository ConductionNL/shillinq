<?php

/**
 * Unit test that every aggregation asking for more than the engine runs says so.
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
 * @spec openspec/specs/spend-analytics/spec.md (REQ-SPA-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * An `x-openregister-aggregations` declaration with a multi-field groupBy, or with an
 * aggregate, buckets or return projection, is inert in OpenRegister's engine. Its
 * description must say so and name openregister#432.
 */
final class BlockedAggregationsNotedTest extends TestCase {

	/**
	 * Every blocked aggregation in every register file carries the note.
	 *
	 * @return void
	 */
	public function testEveryBlockedAggregationSaysItIsInert(): void {
		$root     = dirname(__DIR__, 3) . '/lib/Settings';
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
		$missing  = [];
		$checked  = 0;
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'json') {
				continue;
			}

			$data = json_decode((string) file_get_contents($file->getPathname()), true);
			if (is_array($data) === false) {
				continue;
			}

			foreach ($this->aggregations($data) as $name => $aggregation) {
				if ($this->isBlocked($aggregation) === false) {
					continue;
				}

				$checked++;
				$description = (string) ($aggregation['description'] ?? '');
				if (str_contains($description, 'openregister#432') === false || str_contains($description, 'INERT') === false) {
					$missing[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $name;
				}
			}
		}

		self::assertGreaterThan(0, $checked, 'The register files declare blocked aggregations.');
		self::assertSame([], $missing, 'Blocked aggregations without the inert note.');
	}

	/**
	 * Tells whether an aggregation asks for more than a single-field groupBy.
	 *
	 * @param array<string,mixed> $aggregation One aggregation declaration.
	 *
	 * @return bool
	 */
	private function isBlocked(array $aggregation): bool {
		$groupBy = $aggregation['groupBy'] ?? null;
		if (is_array($groupBy) === true && count($groupBy) > 1) {
			return true;
		}

		foreach (['aggregate', 'buckets', 'return'] as $key) {
			if (array_key_exists($key, $aggregation) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Collects every aggregation declaration below a decoded register file.
	 *
	 * @param array<mixed> $node Decoded JSON node.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function aggregations(array $node): array {
		$found = [];
		foreach ($node as $key => $value) {
			if ($key === 'x-openregister-aggregations' && is_array($value) === true) {
				foreach ($value as $name => $aggregation) {
					if (is_array($aggregation) === true) {
						$found[$name . '#' . count($found)] = $aggregation;
					}
				}
			} elseif (is_array($value) === true) {
				$found = array_merge($found, $this->aggregations($value));
			}
		}

		return $found;
	}
}
