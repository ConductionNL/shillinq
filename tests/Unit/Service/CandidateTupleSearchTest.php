<?php

/**
 * CandidateTupleSearchTest — the candidate tuple search builds a PO/GRN match tuple.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CandidateTupleSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CandidateTupleSearch.
 */
#[CoversClass(CandidateTupleSearch::class)]
final class CandidateTupleSearchTest extends TestCase {

	/**
	 * Administration and product are kept; supplier POs and window start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$search = new CandidateTupleSearch(administrationId: 'adm-1', productCode: 'SKU-1');

		self::assertSame(expected: 'adm-1', actual: $search->administrationId);
		self::assertSame(expected: 'SKU-1', actual: $search->productCode);
		self::assertSame(expected: [], actual: $search->supplierPoIds);
		self::assertSame(expected: ['from' => null, 'to' => null], actual: $search->window);
	}//end testConstructedValuesAndDefaults()

	/**
	 * The tuple takes PO fields from the base and GRN fields from the GRN, dropping the rest.
	 *
	 * @return void
	 */
	public function testTupleTakesPoFieldsFromBaseAndGrnFieldsFromGrn(): void {
		$search = new CandidateTupleSearch(administrationId: 'adm-1', productCode: 'SKU-1');

		$tuple = $search->tuple(
			base: [
				'poLineId' => 'pol-1',
				'poId' => 'po-1',
				'productCode' => 'SKU-1',
				'expectedDeliveryDate' => '2026-12-01',
				'unrelated' => 'x',
			],
			grn: ['grnLineId' => 'gl-1', 'grnId' => 'grn-1', 'matchSource' => 'exact', 'qty' => 3]
		);

		self::assertSame(
			expected: [
				'poLineId' => 'pol-1',
				'poId' => 'po-1',
				'grnLineId' => 'gl-1',
				'grnId' => 'grn-1',
				'productCode' => 'SKU-1',
				'expectedDeliveryDate' => '2026-12-01',
				'matchSource' => 'exact',
			],
			actual: $tuple
		);
	}//end testTupleTakesPoFieldsFromBaseAndGrnFieldsFromGrn()
}//end class
