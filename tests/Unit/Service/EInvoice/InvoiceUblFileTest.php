<?php

/**
 * Tests for InvoiceUblFile
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper;
use OCA\Shillinq\Service\EInvoice\InvoiceUblFile;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SimpleXMLElement;

/**
 * A sent invoice's UBL file is stored and shared on it; a draft gets none.
 *
 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
 */
final class InvoiceUblFileTest extends TestCase {
	/**
	 * A sales invoice in the given lifecycle state.
	 *
	 * @param string $state The lifecycle state.
	 *
	 * @return array<string, mixed>
	 */
	private function invoice(string $state): array {
		return [
			'id' => 'inv-uuid-42',
			'invoiceNumber' => '2026-0042',
			'invoiceDate' => '2026-06-10',
			'dueDate' => '2026-07-10',
			'netAmount' => 1000.0,
			'vatAmount' => 210.0,
			'grossAmount' => 1210.0,
			'currency' => 'EUR',
			'lifecycleState' => $state,
			'sellerName' => 'Shillinq Consultancy B.V.',
			'sellerVatId' => 'NL809876543B01',
			'sellerCountryCode' => 'NL',
			'buyerVatId' => 'NL001234567B01',
			'vatBreakdown' => [['category' => 'S', 'taxableAmount' => 1000.0, 'taxAmount' => 210.0, 'rate' => 21]],
			'invoiceLines' => [
				['lineId' => '1', 'quantity' => 2.0, 'unitCode' => 'EA', 'netAmount' => 1000.0, 'itemName' => 'Consultancy hours', 'netPrice' => 500.0, 'vatCategory' => 'S', 'vatRate' => 0.21],
			],
		];
	}//end invoice()

	/**
	 * A container whose file service records addFile calls and answers a file with id 917.
	 *
	 * @param array<int, array<string, mixed>> $calls  Filled with the addFile arguments.
	 * @param \Throwable|null                  $throws What addFile throws, if anything.
	 *
	 * @return ContainerInterface
	 */
	private function container(array &$calls, ?\Throwable $throws=null): ContainerInterface {
		$service = new class($calls, $throws) {
			/**
			 * @param array<int, array<string, mixed>> $calls  The calls.
			 * @param \Throwable|null                  $throws What to throw.
			 */
			public function __construct(private array &$calls, private ?\Throwable $throws) {
			}

			/**
			 * @param string $objectEntity The object id.
			 * @param string $fileName     The file name.
			 * @param string $content      The content.
			 * @param bool   $share        Whether to share.
			 *
			 * @return object
			 */
			public function addFile(string $objectEntity, string $fileName, string $content, bool $share=false): object {
				$this->calls[] = ['object' => $objectEntity, 'name' => $fileName, 'content' => $content, 'share' => $share];
				if ($this->throws !== null) {
					throw $this->throws;
				}

				return new class {
					/** @return int */
					public function getId(): int {
						return 917;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\FileService')->willReturn($service);

		return $container;
	}//end container()

	/**
	 * Sending an invoice stores its UBL file, shared, on the invoice and answers its id as `ublRef`.
	 *
	 * @return void
	 */
	public function testASentInvoiceStoresItsSharedUblFileAndNamesIt(): void {
		$calls = [];
		$file  = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), container: $this->container(calls: $calls));

		self::assertSame('917', $file->store(invoice: $this->invoice(state: 'issued')));
		self::assertCount(1, $calls);
		self::assertSame('inv-uuid-42', $calls[0]['object']);
		self::assertSame('Factuur-2026-0042.xml', $calls[0]['name']);
		self::assertTrue($calls[0]['share']);

		$xml = new SimpleXMLElement($calls[0]['content']);
		$xml->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
		self::assertSame('Invoice', $xml->getName());
		self::assertSame('2026-0042', (string) $xml->xpath('/*/cbc:ID')[0]);
		self::assertSame(ArInvoiceUblMapper::PROFILE_ID, (string) $xml->xpath('/*/cbc:ProfileID')[0]);
		self::assertStringContainsString('1210.00</cbc:PayableAmount>', $calls[0]['content']);
	}//end testASentInvoiceStoresItsSharedUblFileAndNamesIt()

	/**
	 * Overdue, disputed and paid invoices are sent ones: they get a file too, rendered as issued.
	 *
	 * @return void
	 */
	public function testLaterSentStatesGetAFileRenderedAsIssued(): void {
		foreach (['overdue', 'disputed', 'paid'] as $state) {
			$calls = [];
			$file  = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), container: $this->container(calls: $calls));

			self::assertSame('917', $file->store(invoice: $this->invoice(state: $state)), $state);
			self::assertCount(1, $calls, $state);
			self::assertStringContainsString('<cbc:ID>2026-0042</cbc:ID>', $calls[0]['content'], $state);
		}
	}//end testLaterSentStatesGetAFileRenderedAsIssued()

	/**
	 * A draft or an invoice waiting for approval gets no file.
	 *
	 * @return void
	 */
	public function testADraftOrPendingInvoiceWritesNoFile(): void {
		foreach (['draft', 'pendingApproval', ''] as $state) {
			$calls = [];
			$file  = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), container: $this->container(calls: $calls));

			self::assertSame('', $file->store(invoice: $this->invoice(state: $state)), $state);
			self::assertSame([], $calls, $state);
			self::assertFalse($file->isSent(invoice: $this->invoice(state: $state)), $state);
		}
	}//end testADraftOrPendingInvoiceWritesNoFile()

	/**
	 * An invoice that already names its UBL file keeps it: no second file.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithAUblRefKeepsIt(): void {
		$calls   = [];
		$file    = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), container: $this->container(calls: $calls));
		$invoice = $this->invoice(state: 'issued');
		$invoice['ublRef'] = '512';

		self::assertSame('512', $file->store(invoice: $invoice));
		self::assertSame([], $calls);
	}//end testAnInvoiceWithAUblRefKeepsIt()

	/**
	 * A failed store is logged and leaves `ublRef` empty; so does a missing id or OpenRegister.
	 *
	 * @return void
	 */
	public function testAFailedStoreAnswersNothingAndIsLogged(): void {
		$calls  = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Shillinq: invoice UBL file not stored', self::anything());
		$file = new InvoiceUblFile(
			ublMapper: new ArInvoiceUblMapper(),
			container: $this->container(calls: $calls, throws: new RuntimeException('disk full')),
			logger: $logger
		);

		self::assertSame('', $file->store(invoice: $this->invoice(state: 'issued')));

		$noId = $this->invoice(state: 'issued');
		unset($noId['id']);
		self::assertSame('', $file->store(invoice: $noId));
		self::assertSame('', (new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper()))->store(invoice: $this->invoice(state: 'issued')));
	}//end testAFailedStoreAnswersNothingAndIsLogged()
}//end class
