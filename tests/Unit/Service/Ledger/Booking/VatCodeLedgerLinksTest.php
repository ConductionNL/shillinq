<?php

/**
 * Unit tests for VatCodeLedgerLinks.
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\VatCodeLedgerLinks;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A seeded sales code links to the one VAT control account its hint names, never by guess (design D7a).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(VatCodeLedgerLinks::class)]
#[UsesClass(VatCodeTable::class)]
final class VatCodeLedgerLinksTest extends TestCase {

	/**
	 * The shipped seed codes on the shipped chart: the sales codes that book VAT link to 2110, the purchase codes to 1230.
	 *
	 * @return void
	 */
	public function testTheSeededCodesLinkToTheShippedChartsVatLedgers(): void {
		$plan = VatCodeLedgerLinks::plan(['shared' => self::seededCodes(), 'own' => []], self::chart());

		self::assertSame(['high-sales', 'low-sales', 'high-purchase', 'low-purchase'], array_column($plan['link'], 'code'));
		self::assertSame(['acc-2110', 'acc-2110', 'acc-1230', 'acc-1230'], array_column($plan['link'], 'ledgerId'));
		self::assertSame([], $plan['unlinked']);
	}//end testTheSeededCodesLinkToTheShippedChartsVatLedgers()

	/**
	 * Each shipped Dutch chart links the codes whose VAT ledger it carries as it is seeded, without
	 * a backfill. The ZZP chart keeps its input VAT at 1210, so its purchase codes stay listed.
	 *
	 * @param string             $chart    The seed file under lib/Settings/seeds.
	 * @param list<string>       $linked   The codes it links.
	 * @param array<string,string> $unlinked The codes it lists, with the reason.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\TestWith(['rgs-3.5-mkb.json', ['high-sales', 'low-sales', 'high-purchase', 'low-purchase'], []])]
	#[\PHPUnit\Framework\Attributes\TestWith(['rgs-3.5-zzp.json', ['high-sales', 'low-sales'], ['high-purchase' => 'no VAT ledger carries account number 1230', 'low-purchase' => 'no VAT ledger carries account number 1230']])]
	public function testEveryShippedChartLinksTheCodesItHasALedgerFor(string $chart, array $linked, array $unlinked): void {
		$seed     = json_decode((string) file_get_contents(__DIR__.'/../../../../../lib/Settings/seeds/'.$chart), true);
		$accounts = array_map(static fn (array $account): array => $account + ['id' => 'acc-'.$account['accountNumber']], $seed['accounts']);
		$plan     = VatCodeLedgerLinks::plan(['shared' => self::seededCodes(), 'own' => []], $accounts);

		self::assertSame($linked, array_column($plan['link'], 'code'));
		self::assertSame($unlinked, $plan['unlinked']);
	}//end testEveryShippedChartLinksTheCodesItHasALedgerFor()

	/**
	 * A linked copy carries the seed's fields, no identity or metadata, and then books.
	 *
	 * @return void
	 */
	public function testALinkedCopyIsANewObjectThatBooks(): void {
		$seed = self::code(['id' => 'seed-1', 'uuid' => 'seed-1', '@self' => ['slug' => 'vat-high-sales']]);
		$plan = VatCodeLedgerLinks::plan(['shared' => [$seed], 'own' => []], self::chart());

		$copy = $plan['link'][0];
		self::assertArrayNotHasKey('id', $copy);
		self::assertArrayNotHasKey('uuid', $copy);
		self::assertArrayNotHasKey('@self', $copy);
		$fields = ['code', 'name', 'rate', 'direction', 'ledgerId', 'tariffCode', 'ledgerHint'];
		$values = array_map(static fn (string $field): mixed => $copy[$field], $fields);
		self::assertSame(['high-sales', 'Hoog', 21, 'output', 'acc-2110', 'high', '2110'], $values);
		self::assertSame(['high-sales'], array_keys(VatCodeTable::fromObjects([$seed, $copy])['codes']));
	}//end testALinkedCopyIsANewObjectThatBooks()

	/**
	 * A code the administration already has its own copy of is never touched, linked or not.
	 *
	 * @return void
	 */
	public function testACodeTheAdministrationAlreadyHasIsLeftAlone(): void {
		$own  = [self::code(['ledgerId' => 'acc-own', 'administrationId' => 'adm-1']), self::code(['code' => 'low-sales', 'administrationId' => 'adm-1'])];
		$plan = VatCodeLedgerLinks::plan(['shared' => [self::code([]), self::code(['code' => 'low-sales'])], 'own' => $own], self::chart());

		self::assertSame(['link' => [], 'unlinked' => []], $plan);
	}//end testACodeTheAdministrationAlreadyHasIsLeftAlone()

	/**
	 * Reverse-charge codes, codes without VAT, inactive codes and codes with a ledger are not planned.
	 *
	 * @return void
	 */
	public function testOnlyActiveCodesThatBookVatOnOneLedgerWithoutALedgerArePlanned(): void {
		$shared = [
			self::code(['code' => 'reverse-charge-domestic', 'direction' => 'input', 'ledgerHint' => '1230', 'reverseCharge' => true]),
			self::code(['code' => 'zero-sales', 'rate' => 0, 'ledgerHint' => null]),
			self::code(['code' => 'old-sales', 'active' => false]),
			self::code(['code' => 'set-sales', 'ledgerId' => 'acc-x']),
		];

		self::assertSame(['link' => [], 'unlinked' => []], VatCodeLedgerLinks::plan(['shared' => $shared, 'own' => []], self::chart()));
	}//end testOnlyActiveCodesThatBookVatOnOneLedgerWithoutALedgerArePlanned()

	/**
	 * A hint no VAT control account carries, an account that is not a VAT ledger, two VAT
	 * ledgers on one number and no hint at all each leave the code unlinked, with the reason.
	 *
	 * @return void
	 */
	public function testACodeThatCannotBeLinkedIsListedWithItsReason(): void {
		$shared = [
			self::code(['code' => 'a', 'ledgerHint' => '1512']),
			self::code(['code' => 'b', 'ledgerHint' => '1520']),
			self::code(['code' => 'c', 'ledgerHint' => '1600']),
			self::code(['code' => 'd', 'ledgerHint' => '']),
		];
		$accounts = array_merge(
			self::chart(),
			[
				['id' => 'acc-1520', 'accountNumber' => '1520', 'name' => 'Computers'],
				['id' => 'acc-1600a', 'accountNumber' => '1600', 'controlAccountFor' => 'vat'],
				['id' => 'acc-1600b', 'accountNumber' => '1600', 'controlAccountFor' => 'vat'],
			]
		);

		$plan = VatCodeLedgerLinks::plan(['shared' => $shared, 'own' => []], $accounts);

		self::assertSame([], $plan['link']);
		self::assertSame(
			[
				'a' => 'no VAT ledger carries account number 1512',
				'b' => 'no VAT ledger carries account number 1520',
				'c' => 'more than one VAT ledger carries account number 1600',
				'd' => 'the code names no ledger hint',
			],
			$plan['unlinked']
		);
	}//end testACodeThatCannotBeLinkedIsListedWithItsReason()

	/**
	 * An account known only by its uuid links by that uuid; one without any identity is listed.
	 *
	 * @return void
	 */
	public function testTheLedgerIsLinkedByIdentity(): void {
		$account = ['uuid' => 'u-2110', 'accountNumber' => '2110', 'controlAccountFor' => 'vat'];
		$byUuid  = VatCodeLedgerLinks::plan(['shared' => [self::code([])], 'own' => []], [$account]);
		$none   = VatCodeLedgerLinks::plan(['shared' => [self::code([])], 'own' => []], [['accountNumber' => ' 2110 ', 'controlAccountFor' => 'vat']]);

		self::assertSame('u-2110', $byUuid['link'][0]['ledgerId']);
		self::assertSame(['high-sales' => 'the VAT ledger has no identity'], $none['unlinked']);
	}//end testTheLedgerIsLinkedByIdentity()

	/**
	 * A sales VatCode like the seed, with overrides.
	 *
	 * @param array<string,mixed> $override Fields to change.
	 *
	 * @return array<string,mixed>
	 */
	private static function code(array $override): array {
		return array_merge(
			[
				'code'             => 'high-sales',
				'name'             => 'Hoog',
				'rate'             => 21,
				'direction'        => 'output',
				'ledgerId'         => null,
				'reverseCharge'    => false,
				'tariffCode'       => 'high',
				'ledgerHint'       => '2110',
				'administrationId' => null,
				'active'           => true,
			],
			$override
		);
	}//end code()

	/**
	 * The shipped chart's VAT accounts as BackfillControlAccountRoles marks them, plus a namesake.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function chart(): array {
		return [
			['id' => 'acc-2110', 'accountNumber' => '2110', 'name' => 'BTW-schuld', 'controlAccountFor' => 'vat'],
			['id' => 'acc-1230', 'accountNumber' => '1230', 'name' => 'BTW-vordering', 'controlAccountFor' => 'vat'],
			['id' => 'acc-1100', 'accountNumber' => '1100', 'name' => 'Debiteuren', 'controlAccountFor' => 'receivables'],
		];
	}//end chart()

	/**
	 * The VatCode seed objects as the register fragment ships them.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function seededCodes(): array {
		$fragment = json_decode((string) file_get_contents(__DIR__.'/../../../../../lib/Settings/register.d/ledger-booking-types.json'), true);

		return array_values(array_filter($fragment['objects'], static fn (array $object): bool => $object['@self']['schema'] === 'VatCode'));
	}//end seededCodes()
}//end class
