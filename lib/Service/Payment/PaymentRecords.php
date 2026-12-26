<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Payment request and invoice records of the portal pay-now flow
 *
 * The record rules (who owns a request or an invoice, whether it is payable,
 * which amount is charged, what a new PaymentRequest carries) and the
 * OpenRegister reads and writes of those records. PortalPaymentSessionService
 * only orchestrates: ownership chain, provider call, uniform refusal.
 * Portal reads and writes bypass per-user RBAC like the service itself: the
 * ownership checks are the security boundary (ADR-005).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Payment
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Payment;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;
use Throwable;

/**
 * Rules and OpenRegister access for payment requests and ARInvoices.
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
 */
class PaymentRecords {

	/**
	 * ARInvoice states a debtor may still pay against (REQ-SPPI-003).
	 *
	 * @var array<int, string>
	 */
	public const PAYABLE_STATES = ['issued', 'partially-paid', 'overdue'];

	/**
	 * The OpenRegister register slug shillinq's objects live under.
	 */
	private const REGISTER = 'shillinq';

	/**
	 * The ARInvoice schema slug.
	 */
	private const SCHEMA_AR_INVOICE = 'ARInvoice';

	/**
	 * The PaymentRequest schema slug.
	 */
	private const SCHEMA_PAYMENT_REQUEST = 'PaymentRequest';

	/**
	 * A record read by the target id, given that id when it carries none.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string $targetId The target id.
	 *
	 * @return array<string, mixed>
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function withTargetId(array $record, string $targetId): array {
		if ((string)($record['id'] ?? '') === '') {
			$record['id'] = $targetId;
		}

		return $record;
	}//end withTargetId()

	/**
	 * Whether the request is the subject's own pending request without an invoice.
	 *
	 * @param array<string, mixed> $request The PaymentRequest.
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return bool
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function isPayableRequestOf(array $request, string $customerMasterId): bool {
		$owner = (string)($request['customerId'] ?? ($request['debtor']['customerMasterId'] ?? ''));
		if ($owner !== $customerMasterId
			|| (string)($request['invoiceReference'] ?? '') !== ''
			|| (string)($request['state'] ?? '') !== 'pending'
		) {
			return false;
		}

		return true;
	}//end isPayableRequestOf()

	/**
	 * The request's amount, refused when it is not a positive number.
	 *
	 * @param array<string, mixed> $request The PaymentRequest.
	 *
	 * @return float
	 *
	 * @throws RuntimeException When the request carries no chargeable amount.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function chargeableAmount(array $request): float {
		$amount = ($request['amount'] ?? null);
		if (is_bool($amount) === true || is_numeric($amount) === false || (float)$amount <= 0.0) {
			throw new RuntimeException('This payment request carries no amount that can be charged, so no payment session was opened.');
		}

		return (float)$amount;
	}//end chargeableAmount()

	/**
	 * The request's description, or "Payment request" when it has none.
	 *
	 * @param array<string, mixed> $request The PaymentRequest.
	 *
	 * @return string
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function requestDescription(array $request): string {
		$description = trim((string)($request['description'] ?? ''));
		if ($description === '') {
			$description = 'Payment request';
		}

		return $description;
	}//end requestDescription()

	/**
	 * The session metadata of a request without an invoice.
	 *
	 * @param array<string, mixed> $request The PaymentRequest, with its id.
	 *
	 * @return array<string, string>
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function requestMetadata(array $request): array {
		return [
			'paymentRequestId' => (string)$request['id'],
			'administrationId' => (string)($request['administrationId'] ?? ''),
			'correlationId' => (string)$request['id'],
		];
	}//end requestMetadata()

	/**
	 * Whether the invoice is owned by the verified customer and in a payable state.
	 *
	 * ARInvoice's lifecycle field is `lifecycleState`; `state` is not a
	 * property it declares, so reading only `state` found no invoice
	 * payable at all (REQ-SCON-010).
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return bool
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function isPayableInvoiceOf(array $invoice, string $customerMasterId): bool {
		if ((string)($invoice['customerId'] ?? '') !== $customerMasterId) {
			return false;
		}

		$state = (string)($invoice['lifecycleState'] ?? ($invoice['state'] ?? ''));
		return in_array($state, self::PAYABLE_STATES, true);
	}//end isPayableInvoiceOf()

	/**
	 * A new pending PaymentRequest for the invoice's server-side amount.
	 *
	 * @param array<string, mixed> $invoice The owned, payable ARInvoice row.
	 * @param string               $gateway The payment gateway the request is for.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the invoice carries no chargeable amount.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function newPaymentRequest(array $invoice, string $gateway): array {
		$amount = $this->chargeableInvoiceAmount(invoice: $invoice);

		return [
			'invoiceReference' => (string)($invoice['id'] ?? ''),
			'amount' => (float)$amount,
			'currency' => (string)($invoice['currency'] ?? 'EUR'),
			'paymentGateway' => $gateway,
			'state' => 'pending',
			'administrationId' => (string)($invoice['administrationId'] ?? ''),
		];
	}//end newPaymentRequest()

	/**
	 * 🔴 NEVER MINT A REQUEST FOR AN AMOUNT NOBODY COULD READ. A missing or
	 * malformed `totalAmount` must not become 0.00 and send the citizen to a
	 * checkout for nothing: a payment page for zero euro is worse than a page
	 * that says the payment could not be started, because the person believes
	 * they have paid. ARInvoice declares `grossAmount`; `totalAmount` is kept
	 * first for the rows that carry it (REQ-SCON-010).
	 *
	 * @param array<string, mixed> $invoice The owned, payable ARInvoice row.
	 *
	 * @return mixed The numeric amount above zero.
	 *
	 * @throws RuntimeException When the invoice carries no chargeable amount.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function chargeableInvoiceAmount(array $invoice): mixed {
		$amount = ($invoice['totalAmount'] ?? ($invoice['grossAmount'] ?? null));
		if (is_bool($amount) === true || is_numeric($amount) === false || (float)$amount <= 0.0) {
			throw new RuntimeException(
				'This invoice carries no amount that can be charged, so no payment session was opened.'
			);
		}

		return $amount;
	}//end chargeableInvoiceAmount()

	/**
	 * A fresh request for a school contribution (the raised one failed or
	 * expired) keeps the reference to the chargeable, or the settled signal
	 * would no longer name the owning app (REQ-SCON-010).
	 *
	 * @param array<string, mixed> $paymentRequest The new PaymentRequest.
	 * @param array<string, mixed> $invoice        The owned, payable ARInvoice row.
	 *
	 * @return array<string, mixed>
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function withContribution(array $paymentRequest, array $invoice): array {
		$contribution = ($invoice['contribution'] ?? null);
		if (is_array($contribution) === true && is_array($contribution['chargeable'] ?? null) === true) {
			$paymentRequest += [
				'subjectKind' => 'object',
				'subject' => $contribution['chargeable'],
				'beneficiary' => ($contribution['beneficiary'] ?? null),
				'requestType' => 'contribution',
				'voluntary' => (($contribution['voluntary'] ?? false) === true),
				'raiseBatchId' => (string)($contribution['raiseBatchId'] ?? ''),
				'debtor' => ['customerMasterId' => (string)($invoice['customerId'] ?? '')],
			];
		}

		return $paymentRequest;
	}//end withContribution()

	/**
	 * Resolve the target ARInvoice: id/slug match AND owned by the verified
	 * customerMasterId AND in a payable state. A foreign owner, a non-payable
	 * state and a non-existent id all collapse to the SAME null (no existence
	 * oracle, REQ-SPPI-003).
	 *
	 * @param PaymentTargetLookup $lookup The target lookup (the client-supplied opaque id/slug).
	 * @param string $customerMasterId The verified owner (never from the request).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003)
	 * @spec openspec/changes/billing-inherited-defects/specs/portal-payment-initiation/spec.md (REQ-SPPI-011)
	 */
	public function findOwnedPayableInvoice(PaymentTargetLookup $lookup, string $customerMasterId): ?array {
		$invoice = $this->invoiceById(lookup: $lookup) ?? $this->invoiceBySlug(lookup: $lookup, customerMasterId: $customerMasterId);
		if ($invoice === null) {
			return null;
		}

		$invoice = $this->withTargetId(record: $invoice, targetId: $lookup->targetId);
		if ($this->isPayableInvoiceOf(invoice: $invoice, customerMasterId: $customerMasterId) === false) {
			return null;
		}

		return $invoice;
	}//end findOwnedPayableInvoice()

	/**
	 * Read the target invoice by id with `find()`: a `findAll()` filter on
	 * `id` addresses a JSON property, matches nothing in OpenRegister, and made
	 * every invoice addressed by its uuid unpayable. A miss
	 * (DoesNotExistException) is null; any other read failure propagates as a
	 * downstream error.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return array<string, mixed>|null
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function invoiceById(PaymentTargetLookup $lookup): ?array {
		try {
			return ObjectIdentifier::recordWithId(
				candidate: ObjectIdentifier::findScoped(
					scoped: $lookup->objectService->setRegister(self::REGISTER)->setSchema(self::SCHEMA_AR_INVOICE),
					id: $lookup->targetId,
					named: ['_rbac' => false, '_multitenancy' => false]
				)
			);
		} catch (DoesNotExistException $notFound) {
			return null;
		}
	}//end invoiceById()

	/**
	 * Fall through to the invoice's `slug` property, restricted to the verified owner.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return array<string, mixed>|null
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function invoiceBySlug(PaymentTargetLookup $lookup, string $customerMasterId): ?array {
		$rows = $this->invoiceSlugRows(lookup: $lookup, customerMasterId: $customerMasterId);
		if (is_array($rows) === true && empty($rows) === false) {
			return ObjectIdentifier::recordWithId(candidate: $rows[0]);
		}

		return null;
	}//end invoiceBySlug()

	/**
	 * Query the owner's invoices by slug (at most one).
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 * @param string $customerMasterId The verified owner.
	 *
	 * @return mixed The ObjectService result.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function invoiceSlugRows(PaymentTargetLookup $lookup, string $customerMasterId): mixed {
		return $lookup->objectService
			->setRegister(self::REGISTER)
			->setSchema(self::SCHEMA_AR_INVOICE)
			->findAll(
				config: $lookup->invoiceSlugQuery(customerMasterId: $customerMasterId),
				_rbac: false,
				_multitenancy: false,
			);
	}//end invoiceSlugRows()

	/**
	 * Load the target payment request, with its id.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return array<string, mixed>|null Null when missing.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function loadPaymentRequest(PaymentTargetLookup $lookup): ?array {
		$request = ObjectIdentifier::recordWithId(candidate: $this->findPaymentRequest(lookup: $lookup));
		if ($request === null) {
			return null;
		}

		return $this->withTargetId(record: $request, targetId: $lookup->targetId);
	}//end loadPaymentRequest()

	/**
	 * Read the target payment request with `find()` by uuid: a `findAll()`
	 * filter on `id` addresses a JSON property and matches nothing.
	 *
	 * @param PaymentTargetLookup $lookup The target lookup.
	 *
	 * @return mixed The found object, or null when the read fails.
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function findPaymentRequest(PaymentTargetLookup $lookup): mixed {
		try {
			return ObjectIdentifier::findScoped(
				scoped: $lookup->objectService->setRegister(self::REGISTER)->setSchema(self::SCHEMA_PAYMENT_REQUEST),
				id: $lookup->targetId,
				named: ['_rbac' => false, '_multitenancy' => false]
			);
		} catch (Throwable $notFound) {
			return null;
		}
	}//end findPaymentRequest()

	/**
	 * Mint a new PaymentRequest for the invoice, or reuse an existing pending
	 * one (REQ-SPPI-002 idempotent initiation). Amount/currency are read from
	 * the SERVER invoice, never from client input (REQ-SPPI-004).
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $invoice The owned, payable ARInvoice row.
	 * @param string $gateway The payment gateway a new request is for.
	 *
	 * @return array<string, mixed> The (possibly newly persisted) PaymentRequest row.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002, REQ-SPPI-004)
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-010)
	 */
	public function mintOrReusePaymentRequest(object $objectService, array $invoice, string $gateway): array {
		$pending = $this->pendingPaymentRequest(objectService: $objectService, invoiceKey: (string)($invoice['id'] ?? ''));
		if ($pending !== null) {
			return $pending;
		}

		$paymentRequest = $this->withContribution(paymentRequest: $this->newPaymentRequest(invoice: $invoice, gateway: $gateway), invoice: $invoice);

		$saved = $objectService->saveObject(
			object: $paymentRequest,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA_PAYMENT_REQUEST)),
			_rbac: false,
			_multitenancy: false
		);

		// The saved ObjectEntity cast to an array would carry its protected
		// properties, not the request's fields and id.
		return (ObjectIdentifier::recordWithId(candidate: $saved) ?? (array)$saved);
	}//end mintOrReusePaymentRequest()

	/**
	 * The invoice's existing pending PaymentRequest, or null when there is none.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $invoiceKey    The ARInvoice id.
	 *
	 * @return array<string, mixed>|null
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-003, REQ-SPPI-004)
	 */
	public function pendingPaymentRequest(object $objectService, string $invoiceKey): array|null {
		$pending = $objectService
			->setRegister(self::REGISTER)
			->setSchema(self::SCHEMA_PAYMENT_REQUEST)
			->findAll(
				config: ['filters' => ['invoiceReference' => $invoiceKey, 'state' => 'pending'], 'limit' => 1],
				_rbac: false,
				_multitenancy: false,
			);

		// OpenRegister answers with ObjectEntity rows; the caller reads the
		// request's fields and id from a plain record (portal-employer-invoices task 2 live walk).
		if (is_array($pending) === true && empty($pending) === false) {
			return ObjectIdentifier::recordWithId(candidate: reset($pending));
		}

		return null;
	}//end pendingPaymentRequest()

	/**
	 * Persist the provider-assigned paymentIntentId onto the PaymentRequest,
	 * stripping OR metadata keys before the roundtrip (mirrors the
	 * fleet-reference receiver's normalise-then-save pattern). A live session
	 * also stores its checkout link, the provider payment id and until when
	 * the checkout can be used (receivables-payment-links D2); a dormant one
	 * stores no link.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $paymentRequest The minted/reused PaymentRequest row.
	 * @param string $paymentIntentId The provider-assigned intent id.
	 * @param PaymentSessionResult|null $session The provider session, when its link is to be stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-002)
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-1.3
	 */
	public function persistPaymentIntentId(
		object $objectService,
		array $paymentRequest,
		string $paymentIntentId,
		?PaymentSessionResult $session=null
	): void {
		$uuid = (string)($paymentRequest['id'] ?? '');

		$data = [];
		foreach ($paymentRequest as $key => $value) {
			if ($key === 'id' || str_starts_with((string)$key, '@') === true) {
				continue;
			}

			$data[$key] = $value;
		}

		$data['paymentIntentId'] = $paymentIntentId;
		if ($session !== null) {
			$data = array_merge($data, PaymentLinkCreator::fieldsOf(session: $session));
		}

		$saveUuid = null;
		if ($uuid !== '') {
			$saveUuid = $uuid;
		}

		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA_PAYMENT_REQUEST),
				uuid: $saveUuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end persistPaymentIntentId()
}//end class
