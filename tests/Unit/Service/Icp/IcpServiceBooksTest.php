<?php

/**
 * Unit tests for IcpService reading the books: ICP supplies from posted
 * invoices and box 3b from the VAT return prepared from the books.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Icp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Icp;

use OCA\Shillinq\Service\Icp\IcpInvoiceSupplies;
use OCA\Shillinq\Service\IcpCalculator;
use OCA\Shillinq\Service\IcpService;
use OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction;
use OCA\Shillinq\Service\Tax\ReverseChargeNotice;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The ledger and the reconciliation read the books (REQ-ICR-002).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(IcpService::class)]
#[UsesClass(IcpCalculator::class)]
#[UsesClass(IcpInvoiceSupplies::class)]
#[UsesClass(ReverseChargeNotice::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class IcpServiceBooksTest extends TestCase {

	use IcpObjectStore;

	/**
	 * The service over the rows.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $rows Rows per schema.
	 *
	 * @return IcpService
	 */
	private function service(array $rows): IcpService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');

		return new IcpService(
			appConfig: $config,
			calculator: new IcpCalculator(),
			objectService: $this->objectStore(rows: $rows),
			jurisdiction: $this->createMock(AdministrationJurisdiction::class),
		);
	}//end service()

	/**
	 * A posted intra-EU invoice.
	 *
	 * @param string $number The invoice number.
	 * @param float  $amount The net amount.
	 *
	 * @return array<string,mixed>
	 */
	private static function invoice(string $number, float $amount): array {
		return [
			'@self' => ['id' => 'uuid-' . $number],
			'invoiceNumber' => $number,
			'administrationId' => 'adm-1',
			'invoiceDate' => '2026-08-03',
			'lifecycleState' => 'paid',
			'buyerVatId' => 'BE0123456749',
			'invoiceLines' => [['netAmount' => $amount, 'vatCategory' => 'K']],
		];
	}//end invoice()

	/**
	 * Posted invoices join the recorded supplies; an invoice a supply already
	 * names, by number or by id, is not counted twice.
	 *
	 * @return void
	 */
	public function testPostedInvoicesJoinTheRecordedSuppliesOnce(): void {
		$rows = [
			'IcpSupply' => [
				['administrationId' => 'adm-1', 'invoiceId' => '2026-0101', 'supplyDate' => '2026-08-03', 'buyerVatId' => 'BE0123456749', 'supplyType' => 'L', 'amountExclVat' => 12000.0],
				['administrationId' => 'adm-1', 'invoiceId' => 'uuid-2026-0102', 'supplyDate' => '2026-08-04', 'buyerVatId' => 'BE0123456749', 'supplyType' => 'L', 'amountExclVat' => 50.0],
			],
			'ARInvoice' => [
				self::invoice('2026-0101', 12000.0),
				self::invoice('2026-0102', 7000.0),
				self::invoice('2026-0103', 300.0),
				array_merge(self::invoice('2026-0104', 1.0), ['administrationId' => 'adm-2']),
			],
		];

		$ledger = $this->service(rows: $rows)->ledger(administrationId: 'adm-1', period: '2026-Q3');

		$this->assertSame(3, $ledger['supplyCount']);
		$this->assertSame(12350.0, $ledger['total']);
		$this->assertSame([['buyerVatId' => 'BE0123456749', 'supplyType' => 'L', 'amountExclVat' => 12350.0]], $ledger['lines']);
	}//end testPostedInvoicesJoinTheRecordedSuppliesOnce()

	/**
	 * Without a VatReturn, box 3b comes from the declarations of the filed
	 * return prepared from the books, before a draft one.
	 *
	 * @return void
	 */
	public function testBox3bComesFromTheReturnPreparedFromTheBooks(): void {
		$rows = [
			'ARInvoice' => [self::invoice('2026-0101', 12000.0)],
			'BtwAangifte' => [
				['id' => 'ret-draft', 'administrationId' => 'adm-1', 'period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3, 'statusCode' => 'draft'],
				['@self' => ['id' => 'ret-filed'], 'administrationId' => 'adm-1', 'period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3, 'statusCode' => 'filed'],
				['id' => 'ret-q2', 'administrationId' => 'adm-1', 'period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 2, 'statusCode' => 'filed'],
			],
			'VATDeclaration' => [
				['returnId' => 'ret-filed', 'returnBox' => '3b', 'totalTaxableAmount' => 11000.0],
				['returnId' => 'ret-filed', 'returnBox' => '3b', 'totalTaxableAmount' => '999.50'],
				['returnId' => 'ret-filed', 'returnBox' => '1a', 'totalTaxableAmount' => 5000.0],
				['returnId' => 'ret-draft', 'returnBox' => '3b', 'totalTaxableAmount' => 12000.0],
			],
		];

		$outcome = $this->service(rows: $rows)->reconcile(administrationId: 'adm-1', period: '2026-Q3');

		$this->assertSame(11999.5, $outcome['rubriek3b']);
		$this->assertTrue($outcome['matches']);
		$this->assertFalse($outcome['missing']);
		$this->assertSame(0.5, $outcome['difference']);
	}//end testBox3bComesFromTheReturnPreparedFromTheBooks()

	/**
	 * With only draft returns for the period, the first one is read.
	 *
	 * @return void
	 */
	public function testTheFirstDraftReturnIsReadWhenNoneIsFiled(): void {
		$rows = [
			'ARInvoice' => [self::invoice('2026-0101', 12000.0)],
			'BtwAangifte' => [
				['id' => 'ret-first', 'administrationId' => 'adm-1', 'period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3, 'statusCode' => 'draft'],
				['id' => 'ret-second', 'administrationId' => 'adm-1', 'period' => 'quarter', 'periodYear' => 2026, 'periodNumber' => 3],
			],
			'VATDeclaration' => [
				['returnId' => 'ret-first', 'returnBox' => '3b', 'totalTaxableAmount' => 12000.0],
				['returnId' => 'ret-second', 'returnBox' => '3b', 'totalTaxableAmount' => 1.0],
			],
		];

		$outcome = $this->service(rows: $rows)->reconcile(administrationId: 'adm-1', period: '2026-Q3');

		$this->assertSame(12000.0, $outcome['rubriek3b']);
	}//end testTheFirstDraftReturnIsReadWhenNoneIsFiled()

	/**
	 * A monthly period reads the month's draft return; with none, box 3b is missing.
	 *
	 * @return void
	 */
	public function testAMonthReadsTheMonthsReturnAndNoReturnIsMissing(): void {
		$rows = [
			'ARInvoice' => [self::invoice('2026-0101', 12000.0)],
			'BtwAangifte' => [['id' => 'ret-aug', 'administrationId' => 'adm-1', 'period' => 'month', 'periodYear' => 2026, 'periodNumber' => 8]],
			'VATDeclaration' => [['returnId' => 'ret-aug', 'returnBox' => '3b', 'totalTaxableAmount' => 10000.0]],
		];
		$service = $this->service(rows: $rows);

		$august = $service->reconcile(administrationId: 'adm-1', period: '2026-08');
		$september = $service->reconcile(administrationId: 'adm-1', period: '2026-09');

		$this->assertSame(10000.0, $august['rubriek3b']);
		$this->assertFalse($august['matches']);
		$this->assertSame(2000.0, $august['difference']);
		$this->assertNull($september['rubriek3b']);
		$this->assertTrue($september['missing']);
	}//end testAMonthReadsTheMonthsReturnAndNoReturnIsMissing()

	/**
	 * Invoices answered as entities are read through jsonSerialize(); one that does not serialise to a record is skipped.
	 *
	 * @return void
	 */
	public function testInvoiceEntitiesAreReadThroughTheirSerialisation(): void {
		$entity = static fn (mixed $payload): \JsonSerializable => new class($payload) implements \JsonSerializable {
			/**
			 * Construct.
			 *
			 * @param mixed $payload What jsonSerialize() answers.
			 */
			public function __construct(private mixed $payload) {
			}//end __construct()

			/**
			 * The payload.
			 *
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->payload;
			}//end jsonSerialize()
		};
		$schema  = '';
		$objects = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			static function (string|int $name) use (&$schema, $objects): object {
				$schema = (string)$name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function () use (&$schema, $entity): array {
				if ($schema !== 'ARInvoice') {
					return [];
				}

				return [$entity(self::invoice('2026-0101', 500.0)), $entity('not a record')];
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$service = new IcpService(
			appConfig: $config,
			calculator: new IcpCalculator(),
			objectService: $objects,
			jurisdiction: $this->createMock(AdministrationJurisdiction::class),
		);

		$ledger = $service->ledger(administrationId: 'adm-1', period: '2026-Q3');

		$this->assertSame(1, $ledger['supplyCount']);
		$this->assertSame(500.0, $ledger['total']);
	}//end testInvoiceEntitiesAreReadThroughTheirSerialisation()

	/**
	 * A period that is neither a quarter nor a month has no return prepared from the books.
	 *
	 * @return void
	 */
	public function testAnUnknownPeriodShapeHasNoBox3bFromTheBooks(): void {
		$rows = [
			'BtwAangifte' => [['id' => 'ret-2026', 'administrationId' => 'adm-1', 'period' => 'year', 'periodYear' => 2026, 'periodNumber' => 1]],
			'VATDeclaration' => [['returnId' => 'ret-2026', 'returnBox' => '3b', 'totalTaxableAmount' => 10.0]],
		];

		$outcome = $this->service(rows: $rows)->reconcile(administrationId: 'adm-1', period: '2026');

		$this->assertNull($outcome['rubriek3b']);
		$this->assertTrue($outcome['missing']);
	}//end testAnUnknownPeriodShapeHasNoBox3bFromTheBooks()
}//end class
