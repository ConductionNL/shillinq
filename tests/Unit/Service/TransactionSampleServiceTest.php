<?php

/**
 * The steekproef of the rekenkamer audit pack (REQ-REK-002).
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Relation\RelationRecords;
use OCA\Shillinq\Service\TransactionSampleService;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 */
final class TransactionSampleServiceTest extends TestCase {

	/**
	 * Posted transactions tx-1 .. tx-n.
	 *
	 * @param int $count How many.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function posted(int $count): array {
		$rows = [];
		for ($i = 1; $i <= $count; $i++) {
			$rows[] = ['id' => 'tx-' . $i, 'transactionNumber' => 'T' . $i, 'postingDate' => '2025-03-01', 'state' => 'posted'];
		}

		return $rows;
	}

	private static function ids(array $sample): array {
		return array_column($sample, 'id');
	}

	public function testTheSameSeedDrawsTheSameTransactionsInTheSameOrder(): void {
		$rows   = self::posted(1500);
		$first  = TransactionSampleService::draw($rows, 25, 'audit-2025-q1');
		$second = TransactionSampleService::draw(array_reverse($rows), 25, 'audit-2025-q1');

		$this->assertCount(25, $first);
		$this->assertSame(self::ids($first), self::ids($second));
		$this->assertSame(range(1, 25), array_column($first, 'position'));
		$this->assertCount(25, array_unique(self::ids($first)));
	}

	public function testAnotherSeedDrawsAnotherSample(): void {
		$rows = self::posted(1500);
		$this->assertNotSame(
			self::ids(TransactionSampleService::draw($rows, 25, 'audit-2025-q1')),
			self::ids(TransactionSampleService::draw($rows, 25, 'audit-2025-q2'))
		);
	}

	public function testALaterPostingNeverReordersTheTransactionsDrawnAheadOfIt(): void {
		$before = self::ids(TransactionSampleService::draw(self::posted(100), 10, 'seed'));
		$after  = self::ids(TransactionSampleService::draw(self::posted(101), 10, 'seed'));

		$kept = array_values(array_filter($after, static fn (string $id): bool => $id !== 'tx-101'));
		$this->assertSame(array_slice($before, 0, count($kept)), $kept);
	}

	public function testASampleLargerThanThePopulationDrawsEveryTransactionOnce(): void {
		$sample = TransactionSampleService::draw(self::posted(3), 10, 'seed');
		$ids    = self::ids($sample);
		sort($ids);
		$this->assertSame(['tx-1', 'tx-2', 'tx-3'], $ids);
	}

	public function testARowWithoutAnIdIsLeftOut(): void {
		$sample = TransactionSampleService::draw([['transactionNumber' => 'T0'], ['id' => 'tx-1']], 5, 'seed');
		$this->assertSame(['tx-1'], self::ids($sample));
	}

	public function testOnlyThePostedTransactionsOfThePeriodAreRead(): void {
		$records = $this->createMock(RelationRecords::class);
		$records->expects($this->once())->method('rows')
			->with('GLTransaction', 'adm-1', ['periodId' => 'p-2025-q1', 'state' => 'posted'])
			->willReturn(self::posted(40));

		$result = (new TransactionSampleService($records))->sample('adm-1', 'p-2025-q1', 5, 'audit-2025-q1');

		$this->assertSame(40, $result['population']);
		$this->assertCount(5, $result['results']);
		$this->assertSame('audit-2025-q1', $result['seed']);
		$this->assertSame(
			hash('sha256', "p-2025-q1\nadm-1\n5\naudit-2025-q1"),
			$result['seedHash']
		);
	}
}
