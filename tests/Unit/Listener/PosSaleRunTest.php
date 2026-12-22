<?php

/**
 * PosSaleRunTest — the POS transaction and administration are kept as given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\PosSaleRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Listener\PosSaleRun.
 */
#[CoversClass(PosSaleRun::class)]
final class PosSaleRunTest extends TestCase {

	/**
	 * The constructed POS transaction id and administration id are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheTransactionAndAdministration(): void {
		$run = new PosSaleRun(posTxnId: 'pos-7', administrationId: 'adm-1');

		self::assertSame(expected: 'pos-7', actual: $run->posTxnId);
		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
	}//end testKeepsTheTransactionAndAdministration()
}//end class
