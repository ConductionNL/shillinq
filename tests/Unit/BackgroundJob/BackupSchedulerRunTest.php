<?php

/**
 * BackupSchedulerRunTest — a backup scheduler run keeps its store and clock.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Shillinq\BackgroundJob\AdministrationBackupStore;
use OCA\Shillinq\BackgroundJob\BackupSchedulerRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers OCA\Shillinq\BackgroundJob\BackupSchedulerRun.
 */
#[CoversClass(BackupSchedulerRun::class)]
#[UsesClass(AdministrationBackupStore::class)]
final class BackupSchedulerRunTest extends TestCase {

	/**
	 * The store and the moment passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$store = new AdministrationBackupStore(
			objectService: new \stdClass(),
			register: 'books',
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$now = new DateTimeImmutable('2026-12-22T10:00:00+00:00');

		$run = new BackupSchedulerRun(store: $store, now: $now);

		self::assertSame(expected: $store, actual: $run->store);
		self::assertSame(expected: $now, actual: $run->now);
	}//end testConstructedValuesAreKept()
}//end class
