<?php

/**
 * Unit tests for WbsoDocumentService.
 *
 * The Documents list reads the administration's quotes, invoices, payment
 * requests and payouts in the financial-documents row shape (REQ-WBSO-008).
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
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\FinancialDocumentRows;
use OCA\Shillinq\Service\WbsoDocumentService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class WbsoDocumentServiceTest extends TestCase {
	/**
	 * The in-memory store: schema => rows, and the reads it served.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * Build the service over an in-memory store.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $rows Per schema the rows.
	 *
	 * @return WbsoDocumentService
	 */
	private function service(array $rows): WbsoDocumentService {
		$this->store = new class($rows) {
			/**
			 * The schema set last.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * The reads served, as "schema filters".
			 *
			 * @var array<int,string>
			 */
			public array $reads = [];

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,array<string,mixed>>> $rows Per schema the rows.
			 */
			public function __construct(public array $rows) {
			}

			/**
			 * Fluent.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Fluent.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * The rows of the schema that match the filters.
			 *
			 * @param array<string,mixed> $query Query.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $query = []): array {
				$filters = ($query['filters'] ?? []);
				$this->reads[] = $this->schema . ' ' . json_encode($filters);
				return array_values(
					array_filter(
						($this->rows[$this->schema] ?? []),
						static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
					)
				);
			}
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new WbsoDocumentService(appConfig: $appConfig, objectService: new DuckObjectServiceAdapter($this->store), rows: new FinancialDocumentRows());

	}//end service()

	/**
	 * Documents of adm-1 in three schemas, and one of adm-2.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function documents(): array {
		return [
			'ARInvoice' => [
				['id' => 'inv-1', 'invoiceNumber' => 'INV-2026-0042', 'lifecycleState' => 'sent', 'grossAmount' => 121.0, 'currency' => 'EUR', 'invoiceDate' => '2026-04-02', 'administrationId' => 'adm-1'],
				['id' => 'cn-1', 'invoiceNumber' => 'CN-2026-0001', 'invoiceType' => 'credit-note', 'lifecycleState' => 'sent', 'grossAmount' => 21.0, 'currency' => 'EUR', 'invoiceDate' => '2026-04-03', 'administrationId' => 'adm-1'],
				['id' => 'inv-9', 'invoiceNumber' => 'INV-OTHER', 'lifecycleState' => 'sent', 'grossAmount' => 1.0, 'currency' => 'EUR', 'invoiceDate' => '2026-04-02', 'administrationId' => 'adm-2'],
			],
			'Quote' => [
				['id' => 'q-1', 'quoteNumber' => 'Q-7', 'status' => 'accepted', 'acceptedAt' => '2026-02-10T09:00:00Z', 'administrationId' => 'adm-1'],
			],
			'PaymentRequest' => [
				['id' => 'pr-1', 'paymentReference' => 'PAY-1', 'state' => 'captured', 'amount' => 35.0, 'currency' => 'EUR', 'requestedAt' => '2026-03-01', 'administrationId' => 'adm-1'],
			],
		];

	}//end documents()

	/**
	 * The list reads every financial-document schema of the administration
	 * and gives each in the list shape, with the invoice's page as its link.
	 *
	 * @return void
	 */
	public function testTheListReadsTheFinancialDocumentsOfTheAdministration(): void {
		$rows = $this->service(self::documents())->getDocumentsByAdministration('adm-1');

		self::assertSame(
			[
				'id' => 'inv-1',
				'documentNumber' => 'INV-2026-0042',
				'documentType' => 'invoice',
				'documentDate' => '2026-04-02',
				'status' => 'sent',
				'amount' => 121.0,
				'currency' => 'EUR',
				'fileReference' => '/apps/shillinq/bookkeeping/accounts-receivable/inv-1',
			],
			$rows[1]
		);
		self::assertSame(['q-1', 'inv-1', 'cn-1', 'pr-1'], array_column($rows, 'id'));
		self::assertSame(['quote', 'invoice', 'credit-note', 'payment-request'], array_column($rows, 'documentType'));
		self::assertSame(['', '2026-02-10', '2026-03-01'], [$rows[0]['fileReference'], $rows[0]['documentDate'], $rows[3]['documentDate']]);
		self::assertSame(
			[
				'Quote {"administrationId":"adm-1"}',
				'ARInvoice {"administrationId":"adm-1"}',
				'PaymentRequest {"administrationId":"adm-1"}',
				'InboundPayable {"administrationId":"adm-1"}',
			],
			$this->store->reads
		);

	}//end testTheListReadsTheFinancialDocumentsOfTheAdministration()

	/**
	 * A type narrows the list; an unknown type is refused.
	 *
	 * @return void
	 */
	public function testATypeNarrowsTheList(): void {
		$service = $this->service(self::documents());

		self::assertSame(['cn-1'], array_column($service->getDocumentsByType('adm-1', 'credit-note'), 'id'));
		self::assertSame([], $service->getDocumentsByType('adm-1', 'payout'));

		$this->expectException(InvalidArgumentException::class);
		$service->getDocumentsByType('adm-1', 'memo');

	}//end testATypeNarrowsTheList()

	/**
	 * One document is found by id or number, only in its administration.
	 *
	 * @return void
	 */
	public function testOneDocumentByIdOrNumber(): void {
		$service = $this->service(self::documents());

		self::assertSame('pr-1', $service->getDocument('adm-1', 'PAY-1')['id']);
		self::assertSame('Q-7', $service->getDocument('adm-1', 'q-1')['documentNumber']);
		self::assertNull($service->getDocument('adm-1', 'inv-9'), 'another administration\'s document is not found');
		self::assertNull($service->getDocument('adm-1', 'INV-OTHER'));

	}//end testOneDocumentByIdOrNumber()
}//end class
