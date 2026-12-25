<?php

/**
 * Scenario tests for the contract register fragment of contract-lifecycle-management.
 *
 * The test reads the register fragment the app ships.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The contract counterparty is a Nextcloud contact, not a schema of the app.
 */
final class ContractCounterpartyScenariosTest extends TestCase {

	/**
	 * Scenario: Counterparty is a Nextcloud contact, not an invented schema.
	 *
	 * @return void
	 */
	public function testCounterpartyIsANextcloudContactNotAnInventedSchema(): void {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/contract-lifecycle-management.json';
		$fragment = json_decode((string)file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
		$schemas  = $fragment['components']['schemas'];

		$this->assertSame(expected: ['Contract', 'ContractObligation'], actual: array_keys($schemas));
		foreach (array_keys($schemas) as $slug) {
			$this->assertDoesNotMatchRegularExpression(pattern: '/^(Party|Customer|Supplier)$/', string: $slug);
		}

		$reference = $schemas['Contract']['properties']['counterpartyReference'];
		$this->assertSame(expected: 'string', actual: $reference['type']);
		$this->assertArrayNotHasKey(key: '$ref', array: $reference);
		$this->assertStringContainsString(needle: 'Nextcloud addressbook contact reference', haystack: $reference['description']);
	}//end testCounterpartyIsANextcloudContactNotAnInventedSchema()
}//end class
