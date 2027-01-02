<?php

/**
 * Edge-case tests for GRIRClearingService: blank config fallbacks, empty
 * identifiers, malformed dates and a failing store.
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
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\GRIRClearingService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * Pins the fallbacks of GRIRClearingService that the happy-path suites miss.
 */
#[CoversClass(\OCA\Shillinq\Service\GRIRClearingService::class)]
#[UsesClass(\OCA\Shillinq\Service\GRIRClearingRun::class)]
#[UsesClass(\OCA\Shillinq\Service\GRIRSettlementRun::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Service\SchemaRecordStore::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterBinding::class)]
#[UsesClass(\OCA\Shillinq\Service\RecordStoreLog::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Service\PostedTransactionLookup::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class GRIRClearingEdgeCaseTest extends TestCase {

	/**
	 * In-memory object store.
	 *
	 * @var InMemoryObjectService
	 */
	private InMemoryObjectService $os;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service with every config key answering the given value.
	 *
	 * @param string|null                $configValue Fixed config answer, or null for the default.
	 * @param InMemoryObjectService|null $os          Store override.
	 *
	 * @return GRIRClearingService
	 */
	private function service(?string $configValue = null, ?InMemoryObjectService $os = null): GRIRClearingService {
		$this->os = ($os ?? new InMemoryObjectService());
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($configValue): string {
				if ($configValue === null || $key === 'register' || str_contains($key, 'register') === true) {
					return $default;
				}

				return $configValue;
			}
		);
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(true);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new GRIRClearingService(
			appConfig: $appConfig,
			administrationContext: $context,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($this->os),
		);

	}//end service()

	/**
	 * An empty invoice id is refused before any lookup.
	 *
	 * @return void
	 */
	public function testSettleForMatchedInvoiceRequiresInvoiceId(): void {
		self::assertSame(
			['posted' => false, 'message' => 'invoiceId is required'],
			$this->service()->settleGRIRForMatchedInvoice('adm-1', '')
		);

	}//end testSettleForMatchedInvoiceRequiresInvoiceId()

	/**
	 * Unset account keys take the RGS defaults, an invoice without number
	 * takes the match id, and a non-array PO-line list is ignored. (A key
	 * set to blank refuses the settlement: GRIRClearingSettlementTest.)
	 *
	 * @return void
	 */
	public function testUnsetConfigUsesDefaultAccountsAndMatchIdNumber(): void {
		$service = $this->service();
		$this->os->seed('SupplierInvoice', [[
			'id' => 'inv-9', 'administrationId' => 'adm-1',
			'totalExclVat' => 1000, 'totalVat' => 210, 'invoiceDate' => '2026-11-03',
		]]);

		$result = $service->settleGRIRPosting('adm-1', [
			'invoiceId' => 'inv-9',
			'id' => 'm-1',
			'matchedPoLineIds' => 'not-a-list',
		]);

		self::assertTrue($result['posted']);
		$txn = $this->os->setSchema('GLTransaction')->findAll()[0];
		self::assertSame('GRIR-SETTLE-m-1-M1', $txn['transactionNumber']);
		self::assertSame('2026-Q4', $txn['periodId']);
		$lines = $this->os->setSchema('GLLine')->findAll();
		self::assertSame(['2910', '2100', '4400'], array_column($lines, 'accountNumber'));

	}//end testUnsetConfigUsesDefaultAccountsAndMatchIdNumber()

	/**
	 * A clearing posting for a GRN without number and with a line id holding
	 * no alphanumerics yields the bare `GRIR-<lineId>` number; a malformed
	 * date falls back to today's year and month for the period.
	 *
	 * @return void
	 */
	public function testClearingNumberWithoutSuffixAndMalformedDatePeriod(): void {
		$service = $this->service();
		$this->os->seed('PurchaseOrderLine', [['id' => 'pol-1', 'administrationId' => 'adm-1', 'unitPrice' => 250, 'glAccount' => '7000']]);

		$result = $service->createGRIRPosting(
			'adm-1',
			['receivedAt' => 'xxxx-yy-zz'],
			['id' => '--', 'poLineId' => 'pol-1', 'quantityAccepted' => 2]
		);

		self::assertTrue($result['posted']);
		self::assertSame(500, $result['amountCents']);
		$txn = $this->os->setSchema('GLTransaction')->findAll()[0];
		self::assertSame('GRIR---', $txn['transactionNumber']);
		$expected = sprintf('%04d-Q%d', (int)date('Y'), (int)ceil((int)date('m') / 3));
		self::assertSame($expected, $txn['periodId']);

	}//end testClearingNumberWithoutSuffixAndMalformedDatePeriod()

	/**
	 * A non-RuntimeException store failure is logged and re-raised as a
	 * generic RuntimeException.
	 *
	 * @return void
	 */
	public function testStoreFailureIsWrappedInRuntimeException(): void {
		$failing = new class extends InMemoryObjectService {

			/**
			 * Fail every save on the GL schemas.
			 *
			 * @param array<string,mixed> $data Record body.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				throw new \LogicException('disk full');

			}//end saveObject()
		};
		$service = $this->service(null, $failing);
		$this->os->seed('PurchaseOrderLine', [['id' => 'pol-1', 'administrationId' => 'adm-1', 'unitPrice' => 100, 'glAccount' => '7000']]);
		$this->logger->expects(self::once())->method('error')->with(
			'GRIRClearingService: failed to persist GL posting',
			['transactionNumber' => 'GRIR-GRN1-L1', 'exception' => 'disk full']
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to persist GR/IR posting');
		$service->createGRIRPosting(
			'adm-1',
			['grnNumber' => 'GRN1', 'receivedAt' => '2026-01-02'],
			['id' => 'L1', 'poLineId' => 'pol-1', 'quantityAccepted' => 1]
		);

	}//end testStoreFailureIsWrappedInRuntimeException()

	/**
	 * A RuntimeException from the store is re-raised unchanged and not logged.
	 *
	 * @return void
	 */
	public function testStoreRuntimeExceptionIsReRaisedAsIs(): void {
		$failing = new class extends InMemoryObjectService {

			/**
			 * Fail every save with a RuntimeException.
			 *
			 * @param array<string,mixed> $data Record body.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				throw new RuntimeException('unique index violated');

			}//end saveObject()
		};
		$service = $this->service(null, $failing);
		$this->os->seed('PurchaseOrderLine', [['id' => 'pol-1', 'administrationId' => 'adm-1', 'unitPrice' => 100, 'glAccount' => '7000']]);
		$this->logger->expects(self::never())->method('error');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('unique index violated');
		$service->createGRIRPosting(
			'adm-1',
			['grnNumber' => 'GRN1', 'receivedAt' => '2026-01-02'],
			['id' => 'L1', 'poLineId' => 'pol-1', 'quantityAccepted' => 1]
		);

	}//end testStoreRuntimeExceptionIsReRaisedAsIs()
}//end class
