<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\SaftFileGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that every party in the SAF-T Customers and Suppliers master files needs each required field.
 *
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\SaftFileGroups::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoiceParts::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
final class SaftFileGroupsPartiesTest extends TestCase {

	/**
	 * A complete party of the given kind.
	 *
	 * @param string $idKey The id field.
	 *
	 * @return array<string, mixed>
	 */
	private static function party(string $idKey): array {
		return [
			$idKey => 'P1',
			'name' => 'Acme',
			'vatNumber' => 'NL123',
			'address' => 'Street 1',
			'openingBalance' => 0,
			'closingBalance' => '12.50',
		];

	}//end party()

	/**
	 * Fields whose absence makes a party incomplete.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function requiredFields(): array {
		return [
			'id' => ['id'],
			'name' => ['name'],
			'vatNumber' => ['vatNumber'],
			'address' => ['address'],
			'openingBalance' => ['openingBalance'],
			'closingBalance' => ['closingBalance'],
		];

	}//end requiredFields()

	/**
	 * Complete customers and suppliers pass; empty lists fail.
	 *
	 * @return void
	 */
	public function testCompletePartiesPassAndEmptyListsFail(): void {
		$ok = [
			'customers' => [self::party(idKey: 'customerId')],
			'suppliers' => [self::party(idKey: 'supplierId')],
		];
		$this->assertTrue(condition: SaftFileGroups::partiesGroupComplete(o: $ok));
		$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: ['customers' => [self::party(idKey: 'customerId')]]));
		$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: ['suppliers' => [self::party(idKey: 'supplierId')]]));

	}//end testCompletePartiesPassAndEmptyListsFail()

	/**
	 * A missing required field on any party of either list fails the group.
	 *
	 * @param string $field The field to remove.
	 *
	 * @return void
	 */
	#[DataProvider('requiredFields')]
	public function testMissingFieldFails(string $field): void {
		foreach (['customers' => 'customerId', 'suppliers' => 'supplierId'] as $key => $idKey) {
			$o = [
				'customers' => [self::party(idKey: 'customerId')],
				'suppliers' => [self::party(idKey: 'supplierId')],
			];
			$remove = $field;
			if ($field === 'id') {
				$remove = $idKey;
			}

			unset($o[$key][0][$remove]);
			$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: $o), message: "$key without $field");
		}

	}//end testMissingFieldFails()

}//end class
