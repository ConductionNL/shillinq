<?php

/**
 * Extraction Correction Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who may confirm an extraction draft and whether the correction may go
 * ahead: a receipt by its submitter or an approver, a supplier invoice
 * while it awaits review and without a duplicate number. Split out of
 * {@see \OCA\Shillinq\Controller\ExtractionRequestController}.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Extraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/receipt-extraction-consume/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Extraction;

use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ExtractionPrefillServiceInterface;
use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The refusals of an extraction correction.
 *
 * @spec openspec/specs/receipt-extraction-consume/spec.md
 */
class ExtractionCorrectionGuard {
	private const REGISTER_SLUG = 'shillinq';

	private const RECEIPT_APPROVER_ROLES = ['eigenaar', 'controller', 'boekhouder'];

	/**
	 * Constructor.
	 *
	 * @param SupplierInvoiceChecksInterface        $invoiceChecks         The duplicate-invoice rule.
	 * @param AdministrationContextServiceInterface $administrationContext Server-resolved tenant scope.
	 * @param IUserSession                          $session               The caller's session.
	 * @param ContainerInterface                    $container             Resolves the OpenRegister object service.
	 */
	public function __construct(
		private readonly SupplierInvoiceChecksInterface $invoiceChecks,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly IUserSession $session,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Refuse a receipt change by anyone but its submitter or a receipt approver.
	 *
	 * @param string               $schema   The draft's schema.
	 * @param string               $id       The draft id.
	 * @param array<string, mixed> $existing The stored draft.
	 *
	 * @return JSONResponse|null The 403 refusal, or null when the change may go ahead.
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 */
	public function receiptRefusal(string $schema, string $id, array $existing): ?JSONResponse {
		if ($schema !== ExtractionPrefillServiceInterface::SCHEMA_RECEIPT) {
			return null;
		}

		if ($this->mayEditReceipt(id: $id, administrationId: (string)($existing['administrationId'] ?? '')) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Only the employee who submitted this receipt, or a bookkeeper, can change it.'], Http::STATUS_FORBIDDEN);

	}//end receiptRefusal()

	/**
	 * A receipt is changed by the employee who submitted it, or by someone
	 * who approves receipts in its administration.
	 *
	 * @param string $id               The receipt id.
	 * @param string $administrationId The receipt's administration.
	 *
	 * @return bool
	 */
	private function mayEditReceipt(string $id, string $administrationId): bool {
		$userId = (string)($this->session->getUser()?->getUID() ?? '');
		if ($userId === '') {
			return false;
		}

		foreach (($this->administrationContext->buildContext()['administrations'] ?? []) as $membership) {
			if ((string)($membership['administrationId'] ?? '') === $administrationId
				&& in_array((string)($membership['role'] ?? ''), self::RECEIPT_APPROVER_ROLES, true) === true
			) {
				return true;
			}
		}

		return $this->ownerOf(schema: ExtractionPrefillServiceInterface::SCHEMA_RECEIPT, id: $id) === $userId;

	}//end mayEditReceipt()

	/**
	 * The user who created a record.
	 *
	 * @param string $schema The schema.
	 * @param string $id     The record id.
	 *
	 * @return string The owner's user id; empty when it cannot be read.
	 */
	private function ownerOf(string $schema, string $id): string {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$found         = ObjectIdentifier::findScoped(
				scoped: $objectService->setRegister(self::REGISTER_SLUG)->setSchema($schema),
				id: $id
			);
		} catch (Throwable $e) {
			return '';
		}

		if (is_object($found) === true && method_exists($found, 'getOwner') === true) {
			return (string)($found->getOwner() ?? '');
		}

		if (is_array($found) === true) {
			return (string)($found['@self']['owner'] ?? ($found['owner'] ?? ''));
		}

		return '';

	}//end ownerOf()

	/**
	 * A supplier invoice is confirmed once, from its review draft, and the
	 * correction may not turn it into a duplicate of another invoice.
	 *
	 * @param string              $schema         The draft's schema.
	 * @param array<string,mixed> $existing       The stored draft.
	 * @param array<string,mixed> $incomingFields The correctable fields sent.
	 *
	 * @return JSONResponse|null The refusal, or null when the confirm may go ahead.
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 */
	public function invoiceRefusal(string $schema, array $existing, array $incomingFields): ?JSONResponse {
		if ($schema !== ExtractionPrefillServiceInterface::SCHEMA_SUPPLIER_INVOICE) {
			return null;
		}

		if (($existing['extractionStatus'] ?? '') !== ExtractionPrefillService::STATUS_PENDING_REVIEW) {
			return new JSONResponse(['error' => 'This invoice is already confirmed.'], Http::STATUS_CONFLICT);
		}

		$merged    = array_merge($existing, $incomingFields);
		$duplicate = $this->invoiceChecks->duplicateOf(
			administrationId: (string)($merged['administrationId'] ?? ''),
			supplierId: (string)($merged['supplierId'] ?? ''),
			invoiceNumber: (string)($merged['invoiceNumber'] ?? ''),
			ignoreIds: [(string)($existing['id'] ?? '')]
		);
		if ($duplicate !== null) {
			return new JSONResponse(['error' => 'This invoice number already exists for this supplier'], Http::STATUS_CONFLICT);
		}

		return null;

	}//end invoiceRefusal()

	/**
	 * Load a draft by id and, when found, guard that the caller may access
	 * its administration (IDOR guard, ADR-005). Returns a masking 404
	 * JSONResponse when access is denied or the draft is missing/malformed,
	 * or NULL when the caller may proceed.
	 *
	 * @param string $schema OR schema slug.
	 * @param string $id OR object id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 */
	public function guardDraftAccess(string $schema, string $id): ?JSONResponse {
		if ($schema === '' || $id === '') {
			return new JSONResponse(['error' => 'Draft not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->tenantRefusal(existing: $this->findById(schema: $schema, id: $id));
	}//end guardDraftAccess()

	/**
	 * The masked 404 for a missing draft or one in an administration the caller may not access.
	 *
	 * @param array<string, mixed>|null $existing The draft, null when missing.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 */
	public function tenantRefusal(?array $existing): ?JSONResponse {
		if ($existing === null) {
			return new JSONResponse(['error' => 'Draft not found'], Http::STATUS_NOT_FOUND);
		}

		$administrationId = (string)($existing['administrationId'] ?? '');
		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			// Masked 404, never 403 — never disclose that another tenant's
			// draft exists (REQ-MA-001).
			return new JSONResponse(['error' => 'Draft not found'], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end tenantRefusal()

	/**
	 * Find an object by id via the real ObjectService API.
	 *
	 * @param string $schema OR schema slug.
	 * @param string $id OR object id.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/receipt-extraction-consume/spec.md
	 */
	public function findById(string $schema, string $id): ?array {
		try {
			// NOT findAll(['filters' => ['id' => …]]) — `filters` addresses
			// JSON properties and the entity's `id` is not one, so that shape
			// matched nothing for every value and this resolver returned null
			// for every object it was asked for.
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			return ObjectIdentifier::findOne(
				scoped: $objectService
					->setRegister(self::REGISTER_SLUG)
					->setSchema($schema),
				id: $id
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end findById()
}//end class
