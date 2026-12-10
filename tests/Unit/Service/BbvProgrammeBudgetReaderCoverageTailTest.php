<?php

/**
 * Tail coverage for BbvProgrammeBudgetReader::spendByProgramme().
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\BbvProgrammeBudgetReader;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A posted transaction without a posting date is outside every fiscal-year
 * window, even one without a start date: with no transaction in the window
 * the GL lines are never read.
 *
 * @covers \OCA\Shillinq\Service\BbvProgrammeBudgetReader
 * @uses   \OCA\Shillinq\Service\RegisterQuery
 * @uses   \OCA\Shillinq\Service\ShillinqRegister
 * @uses   \OCA\Shillinq\Service\QueryFailureLog
 * @uses   \OCA\Shillinq\Support\RegisterSlug
 * @uses   \OCA\Shillinq\Util\ObjectRows
 */
final class BbvProgrammeBudgetReaderCoverageTailTest extends TestCase {

	/**
	 * An undated transaction yields no spend.
	 *
	 * @return void
	 */
	public function testAnUndatedTransactionIsOutsideTheWindow(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->expects(self::once())->method('setSchema')->with('GLTransaction')->willReturnSelf();
		$objects->expects(self::once())->method('findAll')->willReturn([
			['id' => 'tx-1', 'state' => 'posted', 'postingDate' => ''],
		]);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$reader = new BbvProgrammeBudgetReader($config, $this->createMock(LoggerInterface::class), $objects);
		$spend = $reader->spendByProgramme(['adm-1'], ['fiscalYear' => 2026, 'startDate' => '', 'endDate' => '2026-12-31']);

		self::assertSame(['byProgramme' => [], 'byMonth' => []], $spend);
	}//end testAnUndatedTransactionIsOutsideTheWindow()
}//end class
