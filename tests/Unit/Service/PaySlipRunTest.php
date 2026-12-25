<?php

/**
 * PaySlipRunTest — a pay slip run keeps its administration and employee and starts at zero.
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

use OCA\Shillinq\Service\PaySlipRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\PaySlipRun.
 */
#[CoversClass(PaySlipRun::class)]
final class PaySlipRunTest extends TestCase {

	/**
	 * Administration and employee are kept; every amount starts at zero and every list empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$run = new PaySlipRun(administrationId: 'adm-1', employee: ['id' => 'emp-1']);

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: ['id' => 'emp-1'], actual: $run->employee);
		self::assertSame(expected: [], actual: $run->werkgever);
		self::assertSame(expected: [], actual: $run->period);
		self::assertSame(expected: '', actual: $run->periodType);
		self::assertSame(expected: [], actual: $run->tableRules);
		self::assertSame(expected: 0.0, actual: $run->basissalaris);
		self::assertSame(expected: 0.0, actual: $run->thuiswerkvergoeding);
		self::assertSame(expected: [], actual: $run->grossComponents);
		self::assertSame(expected: 0.0, actual: $run->belastingvrijTotaal);
		self::assertSame(expected: 0.0, actual: $run->fiscalPay);
		self::assertSame(expected: 0.0, actual: $run->payrollTax);
	}//end testConstructedValuesAndDefaults()
}//end class
