<?php

/**
 * Unit tests for AdministrationVatCodeLinker.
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

use OCA\Shillinq\Service\Ledger\Booking\AdministrationVatCodeLinker;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Lifecycle\Action\InMemoryObjectStore;
use PHPUnit\Framework\TestCase;

/**
 * One administration gets its own linked copies once, only from its own accounts.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class AdministrationVatCodeLinkerTest extends TestCase {

	/**
	 * Links from the administration's own chart only, reads the codes itself, and is idempotent.
	 *
	 * @return void
	 */
	public function testLinksOneAdministrationOnce(): void {
		$store = self::store();
		$linker = new AdministrationVatCodeLinker($this->settings(), $store->mock($this));

		$first = $linker->link('adm-1');
		$second = $linker->link('adm-1');

		self::assertSame(['linked' => 3, 'unlinked' => []], $first);
		self::assertSame(0, $second['linked'], 'the copies saved on the first run are the administration\'s own');
		$label = static fn (array $code): string => $code['administrationId'].':'.$code['code'].'@'.$code['ledgerId'];
		$expected = ['adm-1:high-sales@acc-1-2110', 'adm-1:low-sales@acc-1-2110', 'adm-1:high-purchase@acc-1-1230'];
		self::assertSame($expected, array_map($label, $store->savedOf('VatCode')));
	}//end testLinksOneAdministrationOnce()

	/**
	 * An administration whose chart has no VAT ledger under the hint is reported, not linked.
	 *
	 * @return void
	 */
	public function testAnAdministrationWithoutTheLedgerIsReported(): void {
		$store = self::store();
		$linker = new AdministrationVatCodeLinker($this->settings(), $store->mock($this));

		$result = $linker->link('adm-2', $linker->codes());

		self::assertSame(0, $result['linked']);
		self::assertSame('no VAT ledger carries account number 2110', $result['unlinked']['high-sales']);
		self::assertSame([], $store->savedOf('VatCode'));
	}//end testAnAdministrationWithoutTheLedgerIsReported()

	/**
	 * Two seeded sales codes, one purchase code, and two charts: one with both VAT ledgers, one with neither.
	 *
	 * @return InMemoryObjectStore
	 */
	private static function store(): InMemoryObjectStore {
		$store = new InMemoryObjectStore();
		$code = static fn (array $override): array => array_merge(
			['name' => 'Code', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null, 'ledgerHint' => '2110'],
			['administrationId' => null, 'active' => true],
			$override
		);
		$store->rows['VatCode'] = [
			$code(['id' => 'seed-high', 'code' => 'high-sales']),
			$code(['id' => 'seed-low', 'code' => 'low-sales', 'rate' => 9]),
			$code(['id' => 'seed-purchase', 'code' => 'high-purchase', 'direction' => 'input', 'ledgerHint' => '1230']),
		];
		$store->rows['Account'] = [
			['id' => 'acc-1-2110', 'administrationId' => 'adm-1', 'accountNumber' => '2110', 'controlAccountFor' => 'vat'],
			['id' => 'acc-1-1230', 'administrationId' => 'adm-1', 'accountNumber' => '1230', 'controlAccountFor' => 'vat'],
			['id' => 'acc-2-1512', 'administrationId' => 'adm-2', 'accountNumber' => '1512'],
		];
		return $store;
	}//end store()

	/**
	 * Register location answering the shillinq slug.
	 *
	 * @return RegisterLocation
	 */
	private function settings(): RegisterLocation {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		return $settings;
	}//end settings()
}//end class
