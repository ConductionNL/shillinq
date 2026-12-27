<?php

/**
 * Tests for InvoiceSendingController (sales-invoice-sending task 2.3).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/sales-invoice-sending/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use DomainException;
use OCA\Shillinq\Controller\InvoiceSendingController;
use OCA\Shillinq\Kernel\Exception\InvoiceBatchRefusedException;
use OCA\Shillinq\Kernel\Exception\InvoiceSendRefusedException;
use InvalidArgumentException;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\InvoiceBatchSendService;
use OCA\Shillinq\Service\InvoiceSendingService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OutOfBoundsException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The administration is checked first; the service's refusals become 404 and 409.
 *
 * @spec openspec/changes/sales-invoice-sending/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-an-issued-invoice-is-sent-by-email-with-its-pdf-attached-req-sis-001
 */
class InvoiceSendingControllerTest extends TestCase {

	private InvoiceSendingService&MockObject $sending;

	private AdministrationContextService&MockObject $context;

	private InvoiceSendingController $controller;

	private InvoiceBatchSendService&MockObject $batches;

	protected function setUp(): void {
		$this->sending = $this->createMock(InvoiceSendingService::class);
		$this->context = $this->createMock(AdministrationContextService::class);
		$this->context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === 'adm-1');
		$this->batches = $this->createMock(InvoiceBatchSendService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bookkeeper');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->controller = new InvoiceSendingController(
			request: $this->createMock(IRequest::class),
			sending: $this->sending,
			context: $this->context,
			logger: new NullLogger(),
			batches: $this->batches,
			session: $session
		);
	}//end setUp()

	public function testASendAnswersTheOutcome(): void {
		$outcome = ['status' => 'sent', 'sending' => ['sentVia' => 'email', 'sentTo' => 'a@b.example', 'sentAt' => '2026-10-01T08:30:00Z'], 'error' => ''];
		$this->sending->expects($this->once())->method('send')->with('adm-1', 'inv-1', 'email')->willReturn($outcome);

		$response = $this->controller->send(id: 'inv-1', administrationId: 'adm-1', via: 'email');

		$this->assertSame([Http::STATUS_OK, $outcome], [$response->getStatus(), $response->getData()]);
	}//end testASendAnswersTheOutcome()

	public function testAnotherAdministrationIsNotFoundAndNothingIsSent(): void {
		$this->sending->expects($this->never())->method('send');

		$response = $this->controller->send(id: 'inv-1', administrationId: 'adm-2');

		$this->assertSame([Http::STATUS_NOT_FOUND, ['error' => 'ARInvoice not found']], [$response->getStatus(), $response->getData()]);
	}//end testAnotherAdministrationIsNotFoundAndNothingIsSent()

	public function testAMissingAdministrationOrAnUnknownChannelIsABadRequest(): void {
		$this->sending->expects($this->never())->method('send');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->send(id: 'inv-1', administrationId: '')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->send(id: 'inv-1', administrationId: '../adm')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->send(id: 'inv-1', administrationId: 'adm-1', via: 'fax')->getStatus());
	}//end testAMissingAdministrationOrAnUnknownChannelIsABadRequest()

	public function testAnInvoiceTheServiceDoesNotFindIsNotFound(): void {
		$this->sending->method('send')->willThrowException(new OutOfBoundsException('ARInvoice not found'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->send(id: 'inv-9', administrationId: 'adm-1')->getStatus());
	}//end testAnInvoiceTheServiceDoesNotFindIsNotFound()

	public function testADraftIsAConflictWithTheReason(): void {
		$this->sending->method('send')->willThrowException(
			new InvoiceSendRefusedException(slug: 'invoice-not-issued', message: 'Only an issued invoice can be sent.')
		);

		$response = $this->controller->send(id: 'inv-1', administrationId: 'adm-1');

		$this->assertSame([Http::STATUS_CONFLICT, ['message' => 'Only an issued invoice can be sent.', 'error' => 'invoice-not-issued']], [$response->getStatus(), $response->getData()]);
	}//end testADraftIsAConflictWithTheReason()

	public function testAnUnexpectedFailureIsAServerErrorWithoutItsDetail(): void {
		$this->sending->method('send')->willThrowException(new RuntimeException('database password wrong'));

		$response = $this->controller->send(id: 'inv-1', administrationId: 'adm-1');

		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'The invoice could not be sent.']], [$response->getStatus(), $response->getData()]);
	}//end testAnUnexpectedFailureIsAServerErrorWithoutItsDetail()

	public function testAForeignDomainExceptionIsAServerErrorWithoutItsDetail(): void {
		$this->sending->method('send')->willThrowException(new DomainException('SMTP relay smtp.internal:25 refused'));

		$response = $this->controller->send(id: 'inv-1', administrationId: 'adm-1');

		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'The invoice could not be sent.']], [$response->getStatus(), $response->getData()]);
	}//end testAForeignDomainExceptionIsAServerErrorWithoutItsDetail()

	public function testASendBatchIsQueuedForTheSignedInUser(): void {
		$batch = ['id' => 'batch-1', 'batchId' => 'SEND-1', 'state' => 'queued'];
		$this->batches->expects($this->once())->method('queue')
			->with('adm-1', ['inv-1', 'inv-2'], ['resend' => true, 'requestedBy' => 'bookkeeper'])
			->willReturn($batch);

		$response = $this->controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1', 'inv-2'], resend: true);

		$this->assertSame([Http::STATUS_ACCEPTED, $batch], [$response->getStatus(), $response->getData()]);
	}//end testASendBatchIsQueuedForTheSignedInUser()

	public function testASendBatchForAnotherAdministrationIsNotFoundAndNothingIsQueued(): void {
		$this->batches->expects($this->never())->method('queue');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->sendBatch(administrationId: 'adm-2', invoiceIds: ['inv-1'])->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->sendBatch(administrationId: '', invoiceIds: ['inv-1'])->getStatus());
	}//end testASendBatchForAnotherAdministrationIsNotFoundAndNothingIsQueued()

	public function testARefusedSelectionIsABadRequestWithTheReason(): void {
		$this->batches->method('queue')->willThrowException(
			new InvoiceBatchRefusedException(slug: 'invoice-batch-too-many', message: 'A batch sends at most 200 invoices.')
		);

		$response = $this->controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1']);

		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'A batch sends at most 200 invoices.', 'error' => 'invoice-batch-too-many']], [$response->getStatus(), $response->getData()]);
	}//end testARefusedSelectionIsABadRequestWithTheReason()

	public function testAForeignInvalidArgumentOnTheBatchIsAServerErrorWithoutItsDetail(): void {
		$this->batches->method('queue')->willThrowException(new InvalidArgumentException('Invalid job class OCA\\Shillinq\\X'));

		$response = $this->controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1']);

		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'The batch could not be queued.']], [$response->getStatus(), $response->getData()]);
	}//end testAForeignInvalidArgumentOnTheBatchIsAServerErrorWithoutItsDetail()

	public function testASendBatchWithoutTheBatchServiceIsNotFound(): void {
		$controller = new InvoiceSendingController(
			request: $this->createMock(IRequest::class),
			sending: $this->sending,
			context: $this->context,
			logger: new NullLogger(),
		);

		$response = $controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1']);

		$this->assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Administration not found']], [$response->getStatus(), $response->getData()]);
	}//end testASendBatchWithoutTheBatchServiceIsNotFound()

	public function testASendBatchTheServiceMasksOrFailsOnAnswersWithoutTheDetail(): void {
		$this->batches->method('queue')->willReturnOnConsecutiveCalls(
			$this->throwException(new OutOfBoundsException('Administration not found')),
			$this->throwException(new RuntimeException('database password wrong'))
		);

		$masked = $this->controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1']);
		$failed = $this->controller->sendBatch(administrationId: 'adm-1', invoiceIds: ['inv-1']);

		$this->assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Administration not found']], [$masked->getStatus(), $masked->getData()]);
		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'The batch could not be queued.']], [$failed->getStatus(), $failed->getData()]);
	}//end testASendBatchTheServiceMasksOrFailsOnAnswersWithoutTheDetail()
}//end class
