<?php

/**
 * VbarFlagTest — the assignment and invoice are kept; the rest starts empty.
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

use OCA\Shillinq\Service\VbarFlag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\VbarFlag.
 */
#[CoversClass(VbarFlag::class)]
final class VbarFlagTest extends TestCase {

	/**
	 * A new flag keeps its ids and starts with empty context and zero amounts.
	 *
	 * @return void
	 */
	public function testKeepsIdsAndStartsEmpty(): void {
		$flag = new VbarFlag(assignmentId: 'asg-1', invoiceId: 'inv-1');

		self::assertSame(expected: 'asg-1', actual: $flag->assignmentId);
		self::assertSame(expected: 'inv-1', actual: $flag->invoiceId);
		self::assertSame(expected: '', actual: $flag->administrationId);
		self::assertSame(expected: 0, actual: $flag->hourlyRateCents);
		self::assertSame(expected: 0, actual: $flag->vbarGrensCents);
		self::assertSame(expected: '', actual: $flag->register);
	}//end testKeepsIdsAndStartsEmpty()
}//end class
