<?php

/**
 * Unit tests for VatCodeTable and the seeded VAT codes.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use InvalidArgumentException;
use OCA\Shillinq\Service\Ledger\Booking\BookingJournal;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * VAT codes are configuration and only book once their ledgers are linked (REQ-LBT-004).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(VatCodeTable::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingJournal::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\BookingType::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\JournalBalance::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatSplit::class)]
final class VatCodeTableTest extends TestCase {

	/**
	 * The seeded VatCode objects from the register fragment.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function seeded(): array {
		$path     = __DIR__.'/../../../../../lib/Settings/register.d/ledger-booking-types.json';
		$fragment = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['objects'];
	}

	/**
	 * The seed ships the Dutch defaults, every one a VatCode with a statutory tariff.
	 *
	 * @return void
	 */
	public function testTheSeedShipsTheDutchDefaults(): void {
		$codes = array_column(self::seeded(), 'code');
		$defaults = [
			'high-sales', 'low-sales', 'zero-sales', 'exempt', 'high-purchase', 'low-purchase',
			'reverse-charge-domestic', 'reverse-charge-sales', 'eu-goods-supply', 'eu-services-supply', 'eu-distance-sales',
			'eu-purchase', 'non-eu-export', 'non-eu-import',
		];
		foreach ($defaults as $code) {
			$this->assertContains($code, $codes);
		}

		foreach (self::seeded() as $object) {
			$this->assertSame('VatCode', $object['@self']['schema']);
			$this->assertArrayHasKey('tariffCode', $object);
			$this->assertNull($object['ledgerId'], 'a seed cannot know an administration\'s ledger');
		}
	}

	/**
	 * Unlinked seed codes that carry VAT are reported, codes without VAT can book at once.
	 *
	 * @return void
	 */
	public function testUnlinkedCodesWithVatCannotBook(): void {
		$table = VatCodeTable::fromObjects(self::seeded());

		$withoutVat = ['zero-sales', 'exempt', 'reverse-charge-sales', 'eu-services-supply', 'eu-distance-sales', 'eu-goods-supply', 'non-eu-export'];
		$this->assertEqualsCanonicalizing($withoutVat, array_keys($table['codes']));
		$this->assertContains('high-sales', $table['unlinked']);
		$this->assertContains('eu-purchase', $table['unlinked']);
		$this->assertNotContains('exempt', $table['unlinked']);
	}

	/**
	 * A tariff only an unlinked code applies is refused naming the code; a linked code for the tariff, or nothing waiting, books on.
	 *
	 * @return void
	 */
	public function testATariffOnlyAnUnlinkedCodeAppliesIsRefusedNamingIt(): void {
		$use   = ['tariffCode' => 'high', 'direction' => 'output'];
		$table = VatCodeTable::fromObjects([['code' => 'high-sales', 'tariffCode' => 'high', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null]]);
		$this->assertSame(['high-sales'], array_keys($table['awaitingLink']));
		$this->assertSame('high', $table['awaitingLink']['high-sales']['tariffCode']);

		VatCodeTable::refuseUnlinked(['codes' => $table['codes']], $use);
		VatCodeTable::refuseUnlinked(['codes' => ['own' => ['tariffCode' => 'high', 'direction' => 'output']]] + $table, $use);
		VatCodeTable::refuseUnlinked($table, ['tariffCode' => 'low', 'direction' => 'output']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('VAT code high-sales applies tariff "high" for output but is not linked to a VAT ledger yet: link it before booking.');
		VatCodeTable::refuseUnlinked($table, $use);
	}

	/**
	 * A reverse-charge code needs both ledgers before it can book.
	 *
	 * @return void
	 */
	public function testAReverseChargeCodeNeedsBothLedgers(): void {
		$object = ['code' => 'rc', 'rate' => 21, 'direction' => 'input', 'reverseCharge' => true, 'ledgerId' => 'vat-in', 'reverseChargeLedgerId' => ''];
		$this->assertSame(['rc'], VatCodeTable::fromObjects([$object])['unlinked']);

		$object['reverseChargeLedgerId'] = 'vat-owed';
		$table = VatCodeTable::fromObjects([$object]);
		$this->assertSame([], $table['unlinked']);
		$this->assertSame('vat-owed', $table['codes']['rc']['reverseChargeLedgerId']);
	}

	/**
	 * An administration's own code replaces the default of the same code, and inactive codes drop out.
	 *
	 * @return void
	 */
	public function testALaterCodeReplacesTheDefaultAndInactiveDropsOut(): void {
		$table = VatCodeTable::fromObjects([
			['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null],
			['code' => 'high-sales', 'rate' => 21, 'direction' => 'output', 'ledgerId' => 'vat-out'],
			['code' => 'old', 'rate' => 19, 'direction' => 'output', 'ledgerId' => 'vat-out', 'active' => false],
		]);

		$this->assertSame([], $table['unlinked']);
		$this->assertSame(['high-sales'], array_keys($table['codes']));
		$this->assertSame('vat-out', $table['codes']['high-sales']['ledgerId']);
		$this->assertSame(21.0, $table['codes']['high-sales']['rate']);
	}

	/**
	 * The table drives BookingJournal: a linked seed code generates its VAT line.
	 *
	 * @return void
	 */
	public function testALinkedSeedCodeGeneratesTheVatLine(): void {
		$objects = array_map(
			static fn (array $o): array => array_merge($o, ['ledgerId' => 'vat-'.$o['direction'], 'reverseChargeLedgerId' => 'vat-owed']),
			self::seeded()
		);
		$journal = new BookingJournal(VatCodeTable::fromObjects($objects)['codes']);

		$lines = $journal->lines([
			'type'         => 2,
			'mainLedgerId' => 'ar',
			'inExVat'      => 'ex',
			'lines'        => [['ledgerId' => 'revenue', 'amount' => 1000000, 'vatCode' => 'high-sales']],
		]);

		$flat = array_map(static fn (array $l): string => $l['ledgerId'].' '.$l['side'].' '.$l['amount'], $lines);
		$this->assertSame(['revenue credit 1000000', 'vat-output credit 210000', 'ar debit 1210000'], $flat);
	}

	/**
	 * A native line's tariff and direction find the one linked seed code; exempt books no VAT and applies both ways.
	 *
	 * @return void
	 */
	public function testATariffAndDirectionFindTheirCode(): void {
		$codes = VatCodeTable::fromObjects(self::linkedSeed())['codes'];

		$this->assertSame('high-sales', VatCodeTable::codeFor($codes, ['tariffCode' => 'high', 'direction' => 'output']));
		$this->assertSame('high-purchase', VatCodeTable::codeFor($codes, ['tariffCode' => 'high', 'direction' => 'input']));
		$this->assertSame('exempt', VatCodeTable::codeFor($codes, ['tariffCode' => 'exempt', 'direction' => 'input']));
	}

	/**
	 * An unlinked tariff is refused, naming it.
	 *
	 * @return void
	 */
	public function testAnUnlinkedTariffIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No linked VAT code applies tariff "high" for output.');

		VatCodeTable::codeFor(VatCodeTable::fromObjects(self::seeded())['codes'], ['tariffCode' => 'high', 'direction' => 'output']);
	}

	/**
	 * A tariff with two codes in one direction is refused, naming both.
	 *
	 * @return void
	 */
	public function testATariffWithTwoCodesIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('(eu-services-supply, eu-goods-supply)');

		VatCodeTable::codeFor(VatCodeTable::fromObjects(self::linkedSeed())['codes'], ['tariffCode' => 'intra-eu-supply', 'direction' => 'output']);
	}

	/**
	 * The seed with every code linked to a VAT ledger.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function linkedSeed(): array {
		return array_map(
			static fn (array $o): array => array_merge($o, ['ledgerId' => 'vat-'.$o['direction'], 'reverseChargeLedgerId' => 'vat-owed']),
			self::seeded()
		);
	}
}
