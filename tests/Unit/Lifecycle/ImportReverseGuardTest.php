<?php

/**
 * Unit tests for ImportReverseGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Kernel\Contracts\ImportPeriodInterface;
use OCA\Shillinq\Lifecycle\ImportBatchGuard;
use OCA\Shillinq\Lifecycle\ImportReverseGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reversal is allowed only while the migration year is open; a failing period lookup refuses.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\ImportReverseGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\ImportBatchGuard::class)]
final class ImportReverseGuardTest extends TestCase {

	/**
	 * An open migration year allows the reversal and passes the batch fields to the period.
	 *
	 * @return void
	 */
	public function testOpenPeriodAllows(): void {
		$period = $this->createMock(ImportPeriodInterface::class);
		$period->expects($this->once())->method('isOpen')->with('adm-1', '2025-01-01')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$result = (new ImportReverseGuard(new ImportBatchGuard(), $period, $logger))
			->check(['administrationId' => 'adm-1', 'migrationDate' => '2025-01-01', 'status' => 'reversed'], 'reverse', 'u1');

		self::assertTrue($result->isAllowed());

	}//end testOpenPeriodAllows()

	/**
	 * A closed migration year denies with the correction hint.
	 *
	 * @return void
	 */
	public function testClosedPeriodDenies(): void {
		$period = $this->createMock(ImportPeriodInterface::class);
		$period->method('isOpen')->willReturn(false);

		$result = (new ImportReverseGuard(new ImportBatchGuard(), $period, $this->createMock(LoggerInterface::class)))
			->check([], 'reverse', 'u1');

		self::assertFalse($result->isAllowed());
		self::assertSame(
			'The year of the migration date is closed. Correct the import with a journal entry instead.',
			$result->getMessage()
		);

	}//end testClosedPeriodDenies()

	/**
	 * A throwing period lookup is logged and treated as a closed year.
	 *
	 * @return void
	 */
	public function testPeriodLookupFailureDeniesAndLogs(): void {
		$period = $this->createMock(ImportPeriodInterface::class);
		$period->method('isOpen')->willThrowException(new \RuntimeException('store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'ImportReverseGuard: period lookup failed, reversal refused',
			['exception' => 'store down']
		);

		$result = (new ImportReverseGuard(new ImportBatchGuard(), $period, $logger))
			->check(['administrationId' => 'adm-1', 'migrationDate' => '2025-01-01'], 'reverse', 'u1');

		self::assertFalse($result->isAllowed());

	}//end testPeriodLookupFailureDeniesAndLogs()
}//end class
