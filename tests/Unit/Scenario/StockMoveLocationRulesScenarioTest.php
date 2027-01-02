<?php

/**
 * Scenario test: a stock movement's type decides which of its two locations it may carry.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the StockMove schema declares the create-time rules that refuse a receipt with a
 * source location and an issue with a destination location, with the spec's messages.
 */
class StockMoveLocationRulesScenarioTest extends TestCase {

	/**
	 * The create-time validations the StockMove schema declares.
	 *
	 * @return array<string,array<string,string>>
	 */
	private function createRules(): array {
		$schema = RegisterSchema::schema(slug: 'StockMove');

		return $schema['x-openregister-lifecycle']['validations']['onCreate'];
	}//end createRules()

	/**
	 * A draft receipt that names a source location is refused with the receipt message.
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-sourcelocationid-and-destinationlocationid-are-mutually-exclusive-with-type
	 *
	 * @return void
	 */
	public function testAReceiptWithASourceLocationIsRefused(): void {
		$rule = $this->createRules()['receiptHasNoSource'];

		self::assertSame(expected: "movementType == 'receipt' AND sourceLocationId IS NOT NULL", actual: $rule['condition']);
		self::assertSame(expected: 'Receipt movement requires null sourceLocationId.', actual: $rule['message']);
	}//end testAReceiptWithASourceLocationIsRefused()

	/**
	 * A draft issue that names a destination location is refused with the issue message.
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-sourcelocationid-and-destinationlocationid-are-mutually-exclusive-with-type
	 *
	 * @return void
	 */
	public function testAnIssueWithADestinationLocationIsRefused(): void {
		$rule = $this->createRules()['issueHasNoDestination'];

		self::assertSame(expected: "movementType == 'issue' AND destinationLocationId IS NOT NULL", actual: $rule['condition']);
		self::assertSame(expected: 'Issue movement requires null destinationLocationId.', actual: $rule['message']);
	}//end testAnIssueWithADestinationLocationIsRefused()
}//end class
