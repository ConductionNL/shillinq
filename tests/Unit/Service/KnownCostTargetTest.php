<?php

/**
 * KnownCostTargetTest — a known-cost target defaults to empty and keeps assigned values.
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

use OCA\Shillinq\Service\KnownCostTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\KnownCostTarget.
 */
#[CoversClass(KnownCostTarget::class)]
final class KnownCostTargetTest extends TestCase {

	/**
	 * A fresh target names nothing and holds no derivation.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$target = new KnownCostTarget();

		self::assertSame(expected: '', actual: $target->administrationId);
		self::assertSame(expected: '', actual: $target->annualBudgetId);
		self::assertSame(expected: '', actual: $target->ledgerGroupId);
		self::assertSame(expected: '', actual: $target->sourceType);
		self::assertSame(expected: [], actual: $target->monthlyCents);
		self::assertSame(expected: [], actual: $target->contributingRecurIds);
		self::assertNull(actual: $target->derivation);
		self::assertNull(actual: $target->budgetLine);
	}//end testDefaults()

	/**
	 * Assigned values are kept.
	 *
	 * @return void
	 */
	public function testKeepsAssignedValues(): void {
		$target = new KnownCostTarget();
		$target->sourceType = 'recurring';
		$target->monthlyCents = ['01' => 100];
		$target->derivation = ['id' => 'd-1'];

		self::assertSame(expected: 'recurring', actual: $target->sourceType);
		self::assertSame(expected: ['01' => 100], actual: $target->monthlyCents);
		self::assertSame(expected: ['id' => 'd-1'], actual: $target->derivation);
	}//end testKeepsAssignedValues()
}//end class
