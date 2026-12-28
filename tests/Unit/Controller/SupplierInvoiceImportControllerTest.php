<?php

/**
 * Unit tests for SupplierInvoiceImportController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/shillinq-bill-import-modal/specs/shillinq-bill-import-modal/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\Shillinq\Controller\SupplierInvoiceImportController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\Purchasing\SupplierInvoiceChecks;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\SupplierInvoiceService;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the dashboard supplier-invoice import controller.
 *
 * Covers REQ-BIM-001 (UBL + CSV ingest), REQ-BIM-002 (honest PDF-OCR
 * deferral 422), REQ-BIM-005 (duplicate 409), server-resolved admin id
 * (ADR-005) and the anon 401 path.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SupplierInvoiceImportControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock SupplierInvoiceService.
	 *
	 * @var SupplierInvoiceService&MockObject
	 */
	private SupplierInvoiceService&MockObject $service;

	/**
	 * Mock AdministrationContextService.
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $administrationContext;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller under test.
	 *
	 * @var SupplierInvoiceImportController
	 */
	private SupplierInvoiceImportController $controller;

	/**
	 * Captured ObjectService stub findAll filters (proves admin is
	 * server-resolved, never client-supplied).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $capturedFilters = [];

	/**
	 * Rows the ObjectService stub returns from findAll.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $stubRows = [];

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->service = $this->createMock(SupplierInvoiceService::class);
		$this->service->method('resolveSupplier')->willReturnArgument(1);
		$this->administrationContext = $this->createMock(AdministrationContextService::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// Authenticated session by default.
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);

		// Server-resolved administration id (ADR-005).
		$this->administrationContext->method('buildContext')->willReturn(
			[
				'userId' => 'alice',
				'administrations' => [],
				'activeAdministrationId' => 'adm-1',
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);

		$this->controller = new SupplierInvoiceImportController(
			request: $this->request,
			supplierInvoiceService: $this->service,
			administrationContext: $this->administrationContext,
			session: $this->session,
			logger: $this->logger,
			objectService: $objectService = $this->makeObjectServiceStub(),
			checks: $this->checksOver($objectService),
		);

	}//end setUp()

	/**
	 * Build an ObjectService double over the real contract.
	 *
	 * @return ObjectServiceInterface
	 */
	private function makeObjectServiceStub(): ObjectServiceInterface {
		// ADR-084: this file's own duck-typed stub reached the controller through a
		// ContainerInterface mock, while `objectService:` got a bare createMock() —
		// so the controller read an EMPTY double, recorded no filters, and its
		// saveObject() helper returned its own input. createMock() of the real
		// interface is regenerated from the contract, so a signature that moves
		// upstream breaks this double instead of quietly answering the old shape.
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$filters = (array)($config['filters'] ?? []);
				$this->recordFilters($filters);
				// Answer only rows that match every filter, as OpenRegister does.
				return array_values(
					array_filter(
						$this->stubRowsForTest(),
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object): ObjectEntityInterface {
				$object['id'] = 'created-id';
				return new ObjectEntityStub(payload: $object);
			}
		);

		return $objectService;

	}//end makeObjectServiceStub()

	/**
	 * Record the filters passed to the ObjectService stub.
	 *
	 * @param array<string,mixed> $filters Filters.
	 *
	 * @return void
	 */
	public function recordFilters(array $filters): void {
		$this->capturedFilters[] = $filters;

	}//end recordFilters()

	/**
	 * Expose the stub rows to the anonymous ObjectService stub.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function stubRowsForTest(): array {
		return $this->stubRows;
	}//end stubRowsForTest()

	/**
	 * Configure the request to deliver a JSON body (no uploaded file).
	 *
	 * @param string $contents File contents.
	 * @param string $format Format hint.
	 *
	 * @return void
	 */
	private function withJsonBody(string $contents, string $format): void {
		$this->request->method('getUploadedFile')->willReturn([]);
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($format): mixed {
				if ($key === 'format') {
					return $format;
				}

				return $default;
			}
		);
		$this->request->method('getParams')->willReturn(
			['contents' => $contents, 'format' => $format]
		);

	}//end withJsonBody()

	/**
	 * An anonymous request is rejected with HTTP 401.
	 *
	 * @return void
	 */
	public function testAnonymousReturns401(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$controller = new SupplierInvoiceImportController(
			request: $this->request,
			supplierInvoiceService: $this->service,
			administrationContext: $this->administrationContext,
			session: $session,
			logger: $this->logger,
			objectService: $this->createMock(ObjectServiceInterface::class),
			checks: $this->checksOver($this->createMock(ObjectServiceInterface::class)),
		);

		$response = $controller->import();
		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testAnonymousReturns401()

	/**
	 * A UBL upload ingests and returns the created record (REQ-BIM-001).
	 *
	 * @return void
	 */
	public function testUblImportReturnsRecord(): void {
		$this->withJsonBody('<Invoice/>', 'ubl');
		$this->stubRows = [];
		$this->service->method('parseUblInvoice')->willReturn(
			['invoiceNumber' => 'INV-1', 'supplierId' => 'SUP-1']
		);
		$this->service->expects(self::once())
			->method('ingestUBLInvoice')
			->with('adm-1', '<Invoice/>')
			->willReturn(['id' => 'si-1', 'invoiceNumber' => 'INV-1', 'supplierId' => 'SUP-1']);

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		self::assertSame(1, $data['imported']);
		self::assertSame('si-1', $data['record']['id']);

		// ADR-005: the duplicate pre-check filtered on the server-resolved
		// adm-1, never a client value.
		self::assertNotEmpty($this->capturedFilters);
		self::assertSame('adm-1', $this->capturedFilters[0]['administrationId']);

	}//end testUblImportReturnsRecord()

	/**
	 * A duplicate UBL invoice returns HTTP 409 (REQ-BIM-005).
	 *
	 * @return void
	 */
	public function testDuplicateUblReturns409(): void {
		$this->withJsonBody('<Invoice/>', 'ubl');
		$this->service->method('parseUblInvoice')->willReturn(
			['invoiceNumber' => 'INV-DUP', 'supplierId' => 'SUP-1']
		);
		// The pre-check finds an existing record.
		$this->stubRows = [['id' => 'existing', 'invoiceNumber' => 'INV-DUP', 'supplierId' => 'SUP-1', 'administrationId' => 'adm-1']];
		$this->service->expects(self::never())->method('ingestUBLInvoice');

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(
			'This invoice number already exists for this supplier',
			$response->getData()['error']
		);

	}//end testDuplicateUblReturns409()

	/**
	 * A service "already exists" RuntimeException maps to 409 (REQ-BIM-005).
	 *
	 * @return void
	 */
	public function testServiceAlreadyExistsMapsTo409(): void {
		$this->withJsonBody('<Invoice/>', 'ubl');
		$this->stubRows = [];
		$this->service->method('parseUblInvoice')->willReturn(
			['invoiceNumber' => 'INV-2', 'supplierId' => 'SUP-1']
		);
		$this->service->method('ingestUBLInvoice')->willThrowException(
			new RuntimeException('This invoice already exists')
		);

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());

	}//end testServiceAlreadyExistsMapsTo409()

	/**
	 * Malformed UBL maps to HTTP 422 (REQ-BIM-001).
	 *
	 * @return void
	 */
	public function testMalformedUblReturns422(): void {
		$this->withJsonBody('<bad', 'ubl');
		$this->service->method('parseUblInvoice')->willThrowException(
			new RuntimeException('UBL Invoice XML is malformed')
		);

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());

	}//end testMalformedUblReturns422()

	/**
	 * A PDF upload is honestly deferred with HTTP 422 + deferred marker
	 * (REQ-BIM-002) — never a fabricated extraction.
	 *
	 * @return void
	 */
	public function testPdfImportIsDeferred422(): void {
		$this->withJsonBody('%PDF-1.7 binary', 'pdf');

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());

		$data = $response->getData();
		self::assertSame('pdf-ocr', $data['deferred']);
		self::assertStringContainsString('PDF OCR extraction is not yet available', $data['error']);
		self::assertSame(['error', 'deferred'], array_keys($data), 'a deferred PDF carries no extracted fields');

	}//end testPdfImportIsDeferred422()

	/**
	 * A CSV upload parses rows and creates one SupplierInvoice per row
	 * (REQ-BIM-001).
	 *
	 * @return void
	 */
	public function testCsvImportParsesRows(): void {
		$csv = "supplier,invoiceNumber,invoiceDate,amount,vatAmount\n"
			. "SUP-1,INV-100,2026-01-01,121.00,21.00\n"
			. "SUP-2,INV-101,2026-01-02,242.00,42.00\n";
		$this->withJsonBody($csv, 'csv');
		$this->stubRows = [];

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		self::assertSame(2, $data['imported']);
		self::assertCount(2, $data['records']);
		// Cents conversion: 121.00 EUR -> 12100 cents.
		self::assertSame(12100, $data['records'][0]['totalInclVat']);
		self::assertSame('received', $data['records'][0]['statusCode']);
		self::assertSame('csv', $data['records'][0]['sourceFormat']);
		// ADR-005: rows carry the server-resolved admin id.
		self::assertSame('adm-1', $data['records'][0]['administrationId']);

	}//end testCsvImportParsesRows()

	/**
	 * A duplicate CSV row is skipped, not re-created (REQ-BIM-005).
	 *
	 * @return void
	 */
	public function testCsvImportSkipsDuplicateRow(): void {
		$csv = "supplier,invoiceNumber,invoiceDate,amount,vatAmount\n"
			. "SUP-1,INV-DUP,2026-01-01,121.00,21.00\n";
		$this->withJsonBody($csv, 'csv');
		// Pre-check finds the row already exists: same number, same stated supplier.
		$this->stubRows = [['id' => 'existing', 'invoiceNumber' => 'INV-DUP', 'supplierIdentifier' => 'SUP-1', 'administrationId' => 'adm-1']];

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		self::assertSame(0, $data['imported']);
		self::assertSame(1, $data['skipped']);
		// REQ-PSII-003: the skipped row is reported by its number.
		self::assertSame([['invoiceNumber' => 'INV-DUP', 'reason' => 'duplicate', 'duplicateOfId' => 'existing']], $data['skippedRows']);

	}//end testCsvImportSkipsDuplicateRow()

	/**
	 * An empty upload returns HTTP 422 (REQ-BIM-001).
	 *
	 * @return void
	 */
	public function testEmptyUploadReturns422(): void {
		$this->withJsonBody('', 'ubl');

		$response = $this->controller->import();
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());

	}//end testEmptyUploadReturns422()

	/**
	 * The shared checks over the controller's object service stub.
	 *
	 * @param ObjectServiceInterface $objectService The stub.
	 *
	 * @return SupplierInvoiceChecks
	 */
	private function checksOver(ObjectServiceInterface $objectService): SupplierInvoiceChecks {
		$settings = $this->createStub(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');

		return new SupplierInvoiceChecks($objectService, $settings);

	}//end checksOver()
	/**
	 * F2-S7: an import from the review dialog lands as a draft awaiting confirmation.
	 *
	 * @return void
	 */
	public function testCsvImportForReviewIsADraft(): void {
		$this->withReviewBody("supplier,invoiceNumber,invoiceDate,amount,vatAmount\nSUP-1,INV-100,2026-01-01,121.00,21.00\n", 'csv');

		$data = $this->controller->import()->getData();

		self::assertSame('pending-review', $data['records'][0]['extractionStatus']);
		self::assertSame('received', $data['records'][0]['statusCode']);

	}//end testCsvImportForReviewIsADraft()

	/**
	 * F2-S7: a UBL import from the review dialog asks the service for a draft.
	 *
	 * @return void
	 */
	public function testUblImportForReviewAsksForADraft(): void {
		$this->withReviewBody('<Invoice/>', 'ubl');
		$this->service->method('parseUblInvoice')->willReturn(['invoiceNumber' => 'INV-1', 'supplierId' => 'SUP-1']);
		$this->service->expects(self::once())
			->method('ingestUBLInvoice')
			->with('adm-1', '<Invoice/>', ['reviewDraft' => true])
			->willReturn(['id' => 'si-1']);

		self::assertSame(Http::STATUS_OK, $this->controller->import()->getStatus());

	}//end testUblImportForReviewAsksForADraft()

	/**
	 * F2-S7: the importer discards their own unconfirmed import.
	 *
	 * @return void
	 */
	public function testDiscardDeletesYourOwnDraft(): void {
		$deleted = [];
		$controller = $this->discardController(
			['id' => 'si-1', 'administrationId' => 'adm-1', 'extractionStatus' => 'pending-review', 'owner' => 'alice'],
			$deleted
		);

		self::assertSame(Http::STATUS_NO_CONTENT, $controller->discard('si-1')->getStatus());
		self::assertSame([['si-1', 'shillinq', 'SupplierInvoice']], $deleted);

	}//end testDiscardDeletesYourOwnDraft()

	/**
	 * F2-S7: someone else's draft, or a confirmed invoice, is not discarded.
	 *
	 * @return void
	 */
	public function testDiscardRefusesAnotherOwnerOrAConfirmedInvoice(): void {
		$deleted = [];
		$others = $this->discardController(
			['id' => 'si-1', 'administrationId' => 'adm-1', 'extractionStatus' => 'pending-review', 'owner' => 'bob'],
			$deleted
		);
		self::assertSame(Http::STATUS_CONFLICT, $others->discard('si-1')->getStatus());

		$confirmed = $this->discardController(
			['id' => 'si-2', 'administrationId' => 'adm-1', 'extractionStatus' => 'confirmed', 'owner' => 'alice'],
			$deleted
		);
		self::assertSame(Http::STATUS_CONFLICT, $confirmed->discard('si-2')->getStatus());
		self::assertSame([], $deleted);

	}//end testDiscardRefusesAnotherOwnerOrAConfirmedInvoice()

	/**
	 * F2-S7: an invoice of another administration reads as not found.
	 *
	 * @return void
	 */
	public function testDiscardMasksAnotherAdministration(): void {
		$deleted = [];
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturn(false);
		$controller = $this->discardController(
			['id' => 'si-1', 'administrationId' => 'adm-2', 'extractionStatus' => 'pending-review', 'owner' => 'alice'],
			$deleted,
			$context
		);

		self::assertSame(Http::STATUS_NOT_FOUND, $controller->discard('si-1')->getStatus());
		self::assertSame([], $deleted);

	}//end testDiscardMasksAnotherAdministration()

	/**
	 * F2-S7: an anonymous caller is refused, an unreadable invoice reads as not found, and a failed delete is a logged 500.
	 *
	 * @return void
	 */
	public function testDiscardRefusesAnonymousUnreadableAndFailedDeletes(): void {
		$deleted = [];
		$draft   = ['id' => 'si-1', 'administrationId' => 'adm-1', 'extractionStatus' => 'pending-review', 'owner' => 'alice'];

		$unreadable = $this->discardController($draft, $deleted, null, new RuntimeException('db down'));
		self::assertSame(Http::STATUS_NOT_FOUND, $unreadable->discard('si-1')->getStatus());

		$this->logger->expects(self::once())->method('error')->with('SupplierInvoiceImportController.discard failed: locked');
		$failing  = $this->discardController($draft, $deleted, null, null, new RuntimeException('locked'));
		$response = $failing->discard('si-1');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The import could not be discarded.'], $response->getData());

		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn(null);
		$anonymous = $this->discardController($draft, $deleted);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->discard('si-1')->getStatus());
		self::assertSame([], $deleted);

	}//end testDiscardRefusesAnonymousUnreadableAndFailedDeletes()

	/**
	 * Request params for an upload from the review dialog.
	 *
	 * @param string $contents The file contents.
	 * @param string $format   ubl or csv.
	 *
	 * @return void
	 */
	private function withReviewBody(string $contents, string $format): void {
		$this->request->method('getUploadedFile')->willReturn([]);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => match ($key) {
				'format' => $format,
				'review' => 'true',
				default => $default,
			}
		);
		$this->request->method('getParams')->willReturn(['contents' => $contents, 'format' => $format, 'review' => 'true']);

	}//end withReviewBody()

	/**
	 * A controller over one stored invoice that records deletes.
	 *
	 * @param array<string,mixed>                         $invoice The stored invoice.
	 * @param list<string>                                $deleted Deleted ids (by reference).
	 * @param AdministrationContextService&MockObject|null $context The administration context.
	 * @param \Throwable|null                             $lookup  What find() throws, null to find the invoice.
	 * @param \Throwable|null                             $delete  What deleteObject() throws, null to delete.
	 *
	 * @return SupplierInvoiceImportController
	 */
	private function discardController(
		array $invoice,
		array &$deleted,
		?AdministrationContextService $context=null,
		?\Throwable $lookup=null,
		?\Throwable $delete=null
	): SupplierInvoiceImportController {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		if ($lookup !== null) {
			$objectService->method('find')->willThrowException($lookup);
		} else {
			$objectService->method('find')->willReturn(new ObjectEntityStub(payload: $invoice));
		}

		$objectService->method('deleteObject')->willReturnCallback(
			static function (ObjectDeletion $deletion) use (&$deleted, $delete): bool {
				if ($delete !== null) {
					throw $delete;
				}

				$deleted[] = [$deletion->uuid, $deletion->target->register, $deletion->target->schema];
				return true;
			}
		);

		return new SupplierInvoiceImportController(
			request: $this->request,
			supplierInvoiceService: $this->service,
			administrationContext: ($context ?? $this->administrationContext),
			session: $this->session,
			logger: $this->logger,
			objectService: $objectService,
			checks: $this->checksOver($objectService),
		);

	}//end discardController()
}//end class
