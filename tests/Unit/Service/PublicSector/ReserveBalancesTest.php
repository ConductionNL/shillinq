<?php

/**
 * Unit tests for ReserveBalances: the multi-year chain of a reserve, its balance
 * on 1 January, and the journal a realised mutation posts.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\PublicSector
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

namespace OCA\Shillinq\Tests\Unit\Service\PublicSector;

use DomainException;
use OCA\Shillinq\Service\PublicSector\PublicSectorRecords;
use OCA\Shillinq\Service\PublicSector\ReserveBalances;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The balances and journals of a reserve.
 */
#[CoversClass(ReserveBalances::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class ReserveBalancesTest extends TestCase {

	/**
	 * Mock record access.
	 *
	 * @var PublicSectorRecords&MockObject
	 */
	private PublicSectorRecords&MockObject $records;

	/**
	 * Build the service on a fresh record mock.
	 *
	 * @return ReserveBalances
	 */
	private function service(): ReserveBalances {
		$this->records = $this->createMock(PublicSectorRecords::class);

		return new ReserveBalances($this->records);
	}//end service()

	/**
	 * A reserve opening at 1 000 euro in 2026, with a floor and a ceiling.
	 *
	 * @return array<string, mixed>
	 */
	private static function reserve(): array {
		return [
			'id'                   => 'res-1',
			'name'                 => 'Algemene reserve',
			'openingBalanceYear'   => 2026,
			'openingBalance'       => 1000,
			'floorCents'           => 90000,
			'plafondCents'         => 130000,
			'balanceAccountNumber' => '0500',
			'resultAccountNumber'  => '8500',
		];
	}//end reserve()

	/**
	 * Mutations of the reserve: an addition in 2026, a planned withdrawal in 2027.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mutations(): array {
		return [
			['year' => 2026, 'kind' => 'addition', 'amount' => 500, 'status' => 'realised'],
			['year' => 2027, 'kind' => 'withdrawal', 'amount' => 700, 'status' => 'planned'],
		];
	}//end mutations()

	/**
	 * The chain carries each year's closing balance into the next opening and flags the floor.
	 *
	 * @return void
	 */
	public function testChainCarriesTheClosingBalanceForward(): void {
		$rows = $this->service()->chain(reserve: self::reserve(), mutations: self::mutations(), fromYear: 2026);

		$this->assertCount(ReserveBalances::OVERVIEW_YEARS, $rows);
		$this->assertSame(1000.0, (float)$rows[0]['opening']);
		$this->assertSame(1500.0, (float)$rows[0]['closing']);
		$this->assertTrue($rows[0]['aboveCeiling']);
		$this->assertFalse($rows[0]['planned']);
		$this->assertSame(1500.0, (float)$rows[1]['opening']);
		$this->assertSame(800.0, (float)$rows[1]['closing']);
		$this->assertTrue($rows[1]['belowFloor']);
		$this->assertTrue($rows[1]['planned']);
		$this->assertSame(800.0, (float)$rows[2]['opening']);
	}//end testChainCarriesTheClosingBalanceForward()

	/**
	 * A reserve holds nothing before its opening year, and the chain starts at the year asked for.
	 *
	 * @return void
	 */
	public function testChainStartsAtTheYearAskedFor(): void {
		$rows = $this->service()->chain(reserve: self::reserve(), mutations: self::mutations(), fromYear: 2027);

		$this->assertSame(2027, $rows[0]['year']);
		$this->assertSame(1500.0, (float)$rows[0]['opening']);

		$early = $this->service()->chain(reserve: self::reserve(), mutations: [], fromYear: 2024);
		$this->assertSame(0.0, (float)$early[0]['opening']);
		$this->assertSame(0.0, (float)$early[1]['closing']);
		$this->assertSame(1000.0, (float)$early[2]['opening']);
	}//end testChainStartsAtTheYearAskedFor()

	/**
	 * The balance on 1 January counts realised mutations of earlier years only.
	 *
	 * @return void
	 */
	public function testBalanceOnFirstJanuaryCountsRealisedMutations(): void {
		$service = $this->service();
		$this->records->method('records')->willReturn(self::mutations());

		$this->assertSame(0.0, $service->balanceOnFirstJanuary(reserve: self::reserve(), year: 2025));
		$this->assertSame(1000.0, $service->balanceOnFirstJanuary(reserve: self::reserve(), year: 2026));
		$this->assertSame(1500.0, $service->balanceOnFirstJanuary(reserve: self::reserve(), year: 2027));
		$this->assertSame(1500.0, $service->balanceOnFirstJanuary(reserve: self::reserve(), year: 2028));
	}//end testBalanceOnFirstJanuaryCountsRealisedMutations()

	/**
	 * An addition credits the reserve and debits the result; a withdrawal does the reverse.
	 *
	 * @return void
	 */
	public function testJournalSidesFollowTheKindOfMutation(): void {
		$service = $this->service();

		$addition = $service->journalFor(
			mutation: ['id' => 'm-1', 'year' => 2025, 'kind' => 'addition', 'amount' => 250.456, 'councilResolution' => 'B-12'],
			reserve: self::reserve()
		);
		$this->assertSame('Toevoeging 2025: Algemene reserve (raadsbesluit B-12)', $addition['description']);
		$this->assertSame('2025-12-31', $addition['entryDate']);
		$this->assertSame('draft', $addition['state']);
		$this->assertStringStartsWith('RES-', $addition['journalNumber']);
		$this->assertSame(['8500', 'debit', 250.46], [$addition['lines'][0]['accountNumber'], $addition['lines'][0]['side'], $addition['lines'][0]['amount']]);
		$this->assertSame(['0500', 'credit'], [$addition['lines'][1]['accountNumber'], $addition['lines'][1]['side']]);

		$withdrawal = $service->journalFor(
			mutation: ['id' => 'm-2', 'year' => 2025, 'kind' => 'withdrawal', 'amount' => 100],
			reserve: self::reserve()
		);
		$this->assertStringStartsWith('Onttrekking 2025:', $withdrawal['description']);
		$this->assertSame('credit', $withdrawal['lines'][0]['side']);
		$this->assertSame('debit', $withdrawal['lines'][1]['side']);
		$this->assertNotSame($addition['journalNumber'], $withdrawal['journalNumber']);
	}//end testJournalSidesFollowTheKindOfMutation()

	/**
	 * A mutation without a positive amount, or a reserve without accounts, is refused.
	 *
	 * @return void
	 */
	public function testJournalRefusesAnAmountOrAccountsThatAreMissing(): void {
		$service = $this->service();

		try {
			$service->journalFor(mutation: ['id' => 'm-3', 'year' => 2025, 'amount' => 0], reserve: self::reserve());
			$this->fail('A zero amount must be refused.');
		} catch (DomainException $exception) {
			$this->assertStringContainsString('more than zero', $exception->getMessage());
		}

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('reserve account and the result account');
		$service->journalFor(mutation: ['id' => 'm-4', 'year' => 2025, 'amount' => 5], reserve: ['name' => 'Leeg'] + ['balanceAccountNumber' => ' ']);
	}//end testJournalRefusesAnAmountOrAccountsThatAreMissing()

	/**
	 * Realising posts the journal once; a mutation already posted is returned untouched.
	 *
	 * @return void
	 */
	public function testRealisePostsTheJournalOnce(): void {
		$service = $this->service();
		$this->records->method('find')->with('Reserve', 'res-1')->willReturn(self::reserve());
		$this->records->expects($this->once())->method('postJournal')->willReturn('je-9');

		$done = $service->realise(mutation: ['id' => 'm-5', 'reserveId' => 'res-1', 'year' => 2025, 'amount' => 40]);
		$this->assertSame('je-9', $done['journalEntryId']);
		$this->assertSame('Algemene reserve', $done['reserveName']);

		$this->assertSame($done, $service->realise(mutation: $done));
	}//end testRealisePostsTheJournalOnce()

	/**
	 * A mutation of an unknown reserve is refused.
	 *
	 * @return void
	 */
	public function testRealiseRefusesAnUnknownReserve(): void {
		$service = $this->service();
		$this->records->method('find')->willReturn(null);

		$this->expectException(DomainException::class);
		$service->realise(mutation: ['id' => 'm-6', 'reserveId' => 'gone', 'amount' => 40]);
	}//end testRealiseRefusesAnUnknownReserve()
}//end class
