<?php

/**
 * InvoicingTailRateChecksTest — the EN 16931 rate predicates of the invoicing tail checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

use OCA\Shillinq\Standards\Checks\InvoicingTailRateChecks;
use PHPUnit\Framework\TestCase;

/**
 * Covers the trait OCA\Shillinq\Standards\Checks\InvoicingTailRateChecks.
 */
final class InvoicingTailRateChecksTest extends TestCase {

	/**
	 * A host class that provides the `lines()` helper the trait expects and exposes its predicates.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class() {

			use InvoicingTailRateChecks;

			/**
			 * The invoice lines.
			 *
			 * @param array<string, mixed> $o The invoice.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			private static function lines(array $o): array {
				return $o['lines'] ?? [];
			}//end lines()

			/**
			 * Calls a private static predicate.
			 *
			 * @param string $name The predicate.
			 * @param mixed  ...$args The arguments.
			 *
			 * @return bool
			 */
			public function call(string $name, mixed ...$args): bool {
				return self::$name(...$args);
			}//end call()
		};
	}//end host()

	/**
	 * A line rate must be above zero for a standard-rated category, and other categories are ignored.
	 *
	 * @return void
	 */
	public function testLineRatePositiveForCategory(): void {
		$host = $this->host();
		$ok   = ['lines' => [['vatCategory' => 'S', 'vatRate' => 21], ['vatCategory' => 'Z', 'vatRate' => 0]]];
		$this->assertTrue($host->call('lineRatePositiveForCategory', $ok, 'S'));
		$this->assertTrue($host->call('lineRatePositiveForCategory', $ok, 'AE'));
		$zero = ['lines' => [['vatCategory' => 'S', 'vatRate' => 0]]];
		$this->assertFalse($host->call('lineRatePositiveForCategory', $zero, 'S'));
		$missing = ['lines' => [['vatCategory' => 'S']]];
		$this->assertFalse($host->call('lineRatePositiveForCategory', $missing, 'S'));
	}//end testLineRatePositiveForCategory()

	/**
	 * A line rate must be exactly zero for a zero-rated category.
	 *
	 * @return void
	 */
	public function testLineRateZeroForCategory(): void {
		$host = $this->host();
		$this->assertTrue($host->call('lineRateZeroForCategory', ['lines' => [['vatCategory' => 'Z', 'vatRate' => '0']]], 'Z'));
		$this->assertFalse($host->call('lineRateZeroForCategory', ['lines' => [['vatCategory' => 'Z', 'vatRate' => 9]]], 'Z'));
		$this->assertFalse($host->call('lineRateZeroForCategory', ['lines' => [['vatCategory' => 'Z']]], 'Z'));
		$this->assertTrue($host->call('lineRateZeroForCategory', ['lines' => [['vatCategory' => 'S', 'vatRate' => 21]]], 'Z'));
		$this->assertTrue($host->call('lineRateZeroForCategory', ['lines' => []], 'Z'));
	}//end testLineRateZeroForCategory()

	/**
	 * A line of the not-subject category carries no rate at all, not even an empty-looking one with a value.
	 *
	 * @return void
	 */
	public function testLineRateAbsentForCategory(): void {
		$host = $this->host();
		$this->assertTrue($host->call('lineRateAbsentForCategory', ['lines' => [['vatCategory' => 'O']]], 'O'));
		$this->assertTrue($host->call('lineRateAbsentForCategory', ['lines' => [['vatCategory' => 'O', 'vatRate' => ' ']]], 'O'));
		$this->assertFalse($host->call('lineRateAbsentForCategory', ['lines' => [['vatCategory' => 'O', 'vatRate' => 0]]], 'O'));
		$this->assertTrue($host->call('lineRateAbsentForCategory', ['lines' => [['vatCategory' => 'S', 'vatRate' => 21]]], 'O'));
	}//end testLineRateAbsentForCategory()

	/**
	 * The same three rules hold for document allowances and charges.
	 *
	 * @return void
	 */
	public function testCollectionRatePredicates(): void {
		$host = $this->host();
		$this->assertTrue($host->call('collectionRatePositiveForCategory', [['vatCategory' => 'S', 'vatRate' => 9]], 'S'));
		$this->assertFalse($host->call('collectionRatePositiveForCategory', [['vatCategory' => 'S', 'vatRate' => 0]], 'S'));
		$this->assertTrue($host->call('collectionRatePositiveForCategory', [['vatCategory' => 'Z', 'vatRate' => 0]], 'S'));

		$this->assertTrue($host->call('collectionRateZeroForCategory', [['vatCategory' => 'E', 'vatRate' => 0]], 'E'));
		$this->assertFalse($host->call('collectionRateZeroForCategory', [['vatCategory' => 'E', 'vatRate' => 6]], 'E'));
		$this->assertFalse($host->call('collectionRateZeroForCategory', [['vatCategory' => 'E']], 'E'));

		$this->assertTrue($host->call('collectionRateAbsentForCategory', [['vatCategory' => 'O']], 'O'));
		$this->assertFalse($host->call('collectionRateAbsentForCategory', [['vatCategory' => 'O', 'vatRate' => 0]], 'O'));
		$this->assertTrue($host->call('collectionRateAbsentForCategory', [], 'O'));
	}//end testCollectionRatePredicates()
}//end class
