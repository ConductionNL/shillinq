<?php

/**
 * Tests for CashflowBufferAssessor.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md#requirement-req-cf-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CashflowBufferAssessor;
use PHPUnit\Framework\TestCase;

/**
 * The buffer status and alert of a forecast week.
 */
final class CashflowBufferAssessorTest extends TestCase {

	/**
	 * A week below 50% of the buffer is a crisis with a red alert.
	 *
	 * @return void
	 */
	public function testAWeekBelowHalfTheBufferIsACrisisWithARedAlert(): void {
		$weeks = (new CashflowBufferAssessor())->assess(weeks: [['weekNumber' => 24, 'closingBalance' => 2000.0]], buffer: 5200.0);

		self::assertSame('CRISIS', $weeks[0]['bufferStatus']);
		self::assertSame('BUFFER_SHORTFALL', $weeks[0]['alerts'][0]['type']);
		self::assertSame('RED', $weeks[0]['alerts'][0]['severity']);
		self::assertNotEmpty($weeks[0]['alerts'][0]['suggestedActions']);

	}//end testAWeekBelowHalfTheBufferIsACrisisWithARedAlert()

	/**
	 * A balance of EUR 4,800 against a EUR 5,200 buffer is above the 50% line, so it is a pre-alert.
	 *
	 * @return void
	 */
	public function testFourThousandEightHundredAgainstAFiftyTwoHundredBufferIsAPreAlert(): void {
		$weeks = (new CashflowBufferAssessor())->assess(weeks: [['weekNumber' => 24, 'closingBalance' => 4800.0]], buffer: 5200.0);

		self::assertSame('PRE_ALERT', $weeks[0]['bufferStatus']);
		self::assertSame('YELLOW', $weeks[0]['alerts'][0]['severity']);

	}//end testFourThousandEightHundredAgainstAFiftyTwoHundredBufferIsAPreAlert()

	/**
	 * A balance between the buffer and 150% of it is a pre-alert; at 150% it is above the buffer and has no alert.
	 *
	 * @return void
	 */
	public function testBetweenTheBufferAndItsPreAlertLevelIsAPreAlert(): void {
		$assessor = new CashflowBufferAssessor();
		self::assertSame(['alertOndergrens' => 2600.0, 'alertVooralarm' => 7800.0], $assessor->thresholds(buffer: 5200.0));

		$weeks = $assessor->assess(
			weeks: [['closingBalance' => 7500.0], ['closingBalance' => 7800.0], ['closingBalance' => 12000.0]],
			buffer: 5200.0
		);

		self::assertSame(['PRE_ALERT', 'ABOVE_BUFFER', 'ABOVE_BUFFER'], array_column($weeks, 'bufferStatus'));
		self::assertSame([], $weeks[1]['alerts']);
		self::assertSame([], $weeks[2]['alerts']);

	}//end testBetweenTheBufferAndItsPreAlertLevelIsAPreAlert()
}//end class
