<?php

/**
 * GrnAcceptanceTest — a goods-received acceptance keeps its administration, GRN and record id.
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

use OCA\Shillinq\Service\GrnAcceptance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\GrnAcceptance.
 */
#[CoversClass(GrnAcceptance::class)]
final class GrnAcceptanceTest extends TestCase {

	/**
	 * The administration, GRN body and record id passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$acceptance = new GrnAcceptance(administrationId: 'adm-1', grn: ['lines' => [['qty' => 3]]], grnRecordId: 'grn-7');

		self::assertSame(expected: 'adm-1', actual: $acceptance->administrationId);
		self::assertSame(expected: ['lines' => [['qty' => 3]]], actual: $acceptance->grn);
		self::assertSame(expected: 'grn-7', actual: $acceptance->grnRecordId);
	}//end testConstructedValuesAreKept()
}//end class
