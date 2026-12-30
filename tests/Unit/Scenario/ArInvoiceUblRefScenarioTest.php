<?php

/**
 * Scenario test for the declared UBL reference field of an ARInvoice.
 *
 * The test reads the real merged register schema, so removing or tightening
 * the field fails here.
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
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the ARInvoice schema declares an optional `ublRef` and accepts an issued invoice without one.
 */
class ArInvoiceUblRefScenarioTest extends TestCase {

	/**
	 * Scenario: UBL ref field exists but is unused in T2.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-ubl-ref-field-exists-but-is-unused-in-t2
	 *
	 * @return void
	 */
	public function testTheUblRefFieldIsDeclaredOptionalAndNullable(): void {
		$schema = RegisterSchema::schema(slug: 'ARInvoice');

		self::assertArrayHasKey('ublRef', $schema['properties'], 'the schema declares ublRef');
		self::assertSame('string', $schema['properties']['ublRef']['type']);
		self::assertTrue($schema['properties']['ublRef']['nullable'], 'an invoice may carry no UBL reference');
		self::assertNotContains('ublRef', ($schema['required'] ?? []), 'an invoice without a UBL reference is valid');
	}//end testTheUblRefFieldIsDeclaredOptionalAndNullable()
}//end class
