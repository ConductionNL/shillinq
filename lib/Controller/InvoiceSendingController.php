<?php

/**
 * Shillinq Invoice Sending Controller
 *
 * Send by email: one issued sales invoice to its customer, routed by the
 * customer's delivery method.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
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

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\InvoiceSendingServiceInterface;
use OCA\Shillinq\Kernel\Exception\InvoiceBatchRefusedException;
use OCA\Shillinq\Kernel\Exception\InvoiceSendRefusedException;
use OCA\Shillinq\Service\InvoiceBatchSendService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OutOfBoundsException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The send mails a real customer, so the administration is checked before
 * anything is read (ADR-005): an invoice of another administration is 404.
 *
 * @spec openspec/changes/sales-invoice-sending/tasks.md#task-2.3
 */
class InvoiceSendingController extends Controller {

	/**
	 * The administration id shape.
	 */
	private const ID_PATTERN = '/^[A-Za-z0-9_.\-]{1,64}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request The request.
	 * @param InvoiceSendingServiceInterface        $sending The send.
	 * @param AdministrationContextServiceInterface $context Whether the user may act on the administration.
	 * @param LoggerInterface                       $logger  An unexpected failure, never shown in full.
	 * @param InvoiceBatchSendService|null          $batches Queues a send of selected invoices (REQ-SIS-003).
	 * @param IUserSession|null                     $session Who asked for a batch, to tell them when it is done.
	 */
	public function __construct(
		IRequest $request,
		private readonly InvoiceSendingServiceInterface $sending,
		private readonly AdministrationContextServiceInterface $context,
		private readonly LoggerInterface $logger,
		private readonly ?InvoiceBatchSendService $batches = null,
		private readonly ?IUserSession $session = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Send one invoice.
	 *
	 * POST /api/ar-invoices/{id}/send with `{administrationId, via?}`; `via`
	 * `email` mails the PDF whatever the customer's delivery method is.
	 *
	 * @param string $id               The ARInvoice id.
	 * @param string $administrationId The administration it belongs to.
	 * @param string $via              `''` for the customer's method, or `email`.
	 *
	 * @return JSONResponse 200 `{status, sending, error}` (status sent, recorded,
	 *                      fallback or failed); 400 for a bad request; 404 for
	 *                      an invoice the user may not see; 409 for an invoice
	 *                      that is not issued.
	 *
	 * @spec openspec/changes/sales-invoice-sending/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-an-issued-invoice-is-sent-by-email-with-its-pdf-attached-req-sis-001
	 * @spec openspec/changes/sales-invoice-sending/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-a-send-follows-the-customers-delivery-method-req-sis-002
	 */
	#[NoAdminRequired]
	public function send(string $id, string $administrationId = '', string $via = ''): JSONResponse {
		$administrationId = trim($administrationId);
		$refusal = $this->administrationRefusal(administrationId: $administrationId, notFound: 'ARInvoice not found');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($via !== '' && $via !== 'email') {
			return new JSONResponse(['error' => 'via is empty or email'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$outcome = $this->sending->send(administrationId: $administrationId, invoiceId: $id, via: $via);
		} catch (OutOfBoundsException $e) {
			return new JSONResponse(['error' => 'ARInvoice not found'], Http::STATUS_NOT_FOUND);
		} catch (InvoiceSendRefusedException $refusal) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $refusal->getMessage(), 'error' => $refusal->slug], Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			$this->logger->error('InvoiceSendingController: send failed', ['id' => $id, 'exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The invoice could not be sent.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($outcome);
	}//end send()

	/**
	 * Send the selected invoices in a queued batch.
	 *
	 * POST /api/ar-invoices/send-batch with `{administrationId, invoiceIds,
	 * resend?}`. The batch is recorded and queued; each invoice then goes out
	 * by its customer's delivery method, and an invoice already sent is
	 * skipped unless `resend` is true.
	 *
	 * @param string            $administrationId The administration the invoices belong to.
	 * @param array<int, mixed> $invoiceIds       The selected ARInvoice ids, 1 to 200.
	 * @param bool              $resend           Whether an invoice already sent goes again.
	 *
	 * @return JSONResponse 202 with the queued InvoiceBatch; 400 for a bad
	 *                      request; 404 for an administration the user may not see.
	 *
	 * @spec openspec/changes/sales-invoice-sending/tasks.md#task-3.2
	 * @spec openspec/changes/sales-invoice-sending/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-selected-invoices-are-sent-in-one-action-req-sis-003
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `resend` is a field of the request body, bound by the framework.
	 */
	#[NoAdminRequired]
	public function sendBatch(string $administrationId = '', array $invoiceIds = [], bool $resend = false): JSONResponse {
		$administrationId = trim($administrationId);
		$refusal = $this->administrationRefusal(administrationId: $administrationId, notFound: 'Administration not found');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->batches === null) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$batch = $this->batches->queue(
				administrationId: $administrationId,
				invoiceIds: $invoiceIds,
				options: ['resend' => $resend, 'requestedBy' => (string)$this->session?->getUser()?->getUID()]
			);
		} catch (OutOfBoundsException $e) {
			return new JSONResponse(['error' => 'Administration not found'], Http::STATUS_NOT_FOUND);
		} catch (InvoiceBatchRefusedException $refusal) {
			// Only the service's own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $refusal->getMessage(), 'error' => $refusal->slug], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('InvoiceSendingController: batch not queued', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The batch could not be queued.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($batch, Http::STATUS_ACCEPTED);
	}//end sendBatch()

	/**
	 * A 400 for a malformed administration id, a 404 for one the caller may not use; null when it may.
	 *
	 * @param string $administrationId The trimmed administration id.
	 * @param string $notFound         The 404 message.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/sales-invoice-sending/tasks.md
	 */
	private function administrationRefusal(string $administrationId, string $notFound): ?JSONResponse {
		if (preg_match(self::ID_PATTERN, $administrationId) !== 1) {
			return new JSONResponse(['error' => 'administrationId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->context->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => $notFound], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end administrationRefusal()
}//end class
