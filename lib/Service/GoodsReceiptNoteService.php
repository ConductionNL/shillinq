<?php

/**
 * Goods Receipt Note Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Server-authoritative GRN capture for the 3-way-match Purchase Order sub-ledger
 * (REQ-GRN-001 / REQ-PO3W-003). Implements member 04 of the
 * bookkeeping-purchase-order-3way chain: the GoodsReceiptNote + GoodsReceiptLine
 * registers were declared in member 01; this service drives the GRN lifecycle
 * (draft → received → quality_checked → accepted / rejected) and posts the
 * inventory-stock-movement-ledger StockMove that credits inventory for the
 * quantity_accepted at the PO-line gl_account.
 *
 * Every read/write goes through the real OpenRegister ObjectService API
 * (find / findAll / saveObject — the methods findObject / createFromArray /
 * deleteFromId do NOT exist and are never used, ADR-022). Every read/write is
 * scoped to the caller's administrationId, validated by
 * AdministrationContextService (ADR-005, ADR-031 IDOR-safe). receivedBy /
 * inspector identities are derived from the validated session — they are NEVER
 * trusted from the request body.
 *
 * Quantities use integer thousandths (multipleOf 0.001 on the GoodsReceiptLine
 * schema fields declared by slice 01) so partial-receipt arithmetic stays
 * bit-exact across the multi-PO allocator.
 *
 * StockMove posting on accept creates the receipt move as a draft and posts
 * it through OpenRegister's transition engine ({@see StockMovePosting}), the
 * way SalesDispatchStockIssueService posts issues, so the valuation listener
 * adds the receipt's cost layer (inventory-receipt-cost-layers REQ-IRCL-001);
 * without the engine it falls back to a posted, locked create. The move has
 * movementType=receipt, movementReason=normal, and referenceDocumentUri
 * pointing back at the originating PO (shillinq://purchase-order/<poId>). The
 * GL posting on accept is fired declaratively by the OR lifecycle once the
 * GR/IR clearing logic in member 09 lands — this slice only mutates inventory
 * and updates PO status; it never decrements stock for rejected quantities.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Service\Inventory\StockMoveNumber;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\GoodsReceiptNoteServiceInterface;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Member 04 of bookkeeping-purchase-order-3way: GRN lifecycle + inventory
 * credit on accept.
 *
 * Public methods:
 * - createGRN(): validates the originating PO list + receiver identity,
 *   generates a per-administration GRN number, persists the GoodsReceiptNote
 *   with lifecycle state "received";
 * - addGRNLine(): appends a GoodsReceiptLine — quantity_received /
 *   quantity_accepted / quantity_rejected, rejection_reason, batch_ref — and
 *   validates the receipt totals against the PO line's quantityOrdered;
 * - qualityCheckPass(): transitions the GRN to "quality_checked";
 * - acceptGRN(): finalises the GRN, posts a StockMove credit for every
 *   accepted line, updates the originating PO(s) lifecycle to
 *   partial_received / fully_received;
 * - uploadPhotos(): appends docudesk file-id references to the GRN's
 *   `photos` array (delivery-condition evidence per REQ-GRN-001).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Service touches multiple
 * registers (PurchaseOrder, PurchaseOrderLine, GoodsReceiptNote,
 * GoodsReceiptLine, StockMove); decomposing further would only obscure the
 * 3-way-match middle leg.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)   GRN lifecycle exposes the
 * five surfaces named above; each one corresponds 1:1 with a slice-04 task.
 *
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
 *
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * Pre-existing debt (issue #506): early-return refactor deferred pending
 * full behavioral verification of each branch.
 */
class GoodsReceiptNoteService implements GoodsReceiptNoteServiceInterface {
	/**
	 * StockMove movementType for the GRN-accept inventory credit.
	 *
	 * @var string
	 */
	private const STOCK_MOVE_TYPE_RECEIPT = 'receipt';

	/**
	 * StockMove movementReason recorded on the GRN-accept inventory credit.
	 *
	 * The inventory-stock-movement-ledger schema enumerates the allowed reason
	 * codes; "normal" is the canonical seed for an unremarkable supplier
	 * delivery. Rejection details are NOT stored on the StockMove (which is
	 * never written for rejected quantities) — they live on the
	 * GoodsReceiptLine.rejectionReason.
	 *
	 * @var string
	 */
	private const STOCK_MOVE_REASON_NORMAL = 'normal';

	/**
	 * URI scheme prefix for the StockMove.referenceDocumentUri back-pointer.
	 *
	 * @var string
	 */
	private const REFERENCE_DOCUMENT_URI_PREFIX = 'shillinq://purchase-order/';

	/**
	 * Schema slug for the GoodsReceiptNote register (declared in slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_GRN = 'GoodsReceiptNote';

	/**
	 * Schema slug for the GoodsReceiptLine register (declared in slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_GRN_LINE = 'GoodsReceiptLine';

	/**
	 * Schema slug for the PurchaseOrder register (declared in slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_PO = 'PurchaseOrder';

	/**
	 * Schema slug for the PurchaseOrderLine register (declared in slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_PO_LINE = 'PurchaseOrderLine';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param AdministrationContextService $administrationContext IDOR + tenant scope.
	 * @param LoggerInterface $logger Logger (no sensitive payloads).
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param ContainerInterface|null $container The container OpenRegister's transition engine is resolved from; null posts receipt moves directly.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly AdministrationContextService $administrationContext,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Create a GoodsReceiptNote against one or more PurchaseOrders.
	 *
	 * Server-authoritative:
	 *  - receivedBy is derived from the validated session — never trusted
	 *    from the request body (ADR-005);
	 *  - the grn_number is generated server-side (per-administration
	 *    sequence: GRN-{year}-{administrationCode}-{sequence});
	 *  - the supplied po_ids[] are validated for tenant scope; cross-tenant
	 *    refs are masked as 404;
	 *  - lifecycle starts at "received" (REQ-GRN-002 — the receiver has
	 *    physically signed for the goods).
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param array<string,mixed> $payload Caller payload (po_ids, received_at,
	 *                                     carrier, delivery_note_ref, costCenter,
	 *                                     projectCode).
	 *
	 * @return array<string,mixed> The persisted GoodsReceiptNote payload.
	 *
	 * @throws \RuntimeException When the caller lacks access, no valid PO is
	 *                           supplied, or a required field is missing.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	public function createGRN(string $administrationId, array $payload): array {
		$this->scope()->assertAccess(administrationId: $administrationId);
		$receivedBy = $this->scope()->requireSessionUser();

		$poIds = $this->input()->poIds(rawIds: ($payload['poIds'] ?? $payload['po_ids'] ?? []));
		if ($poIds === []) {
			throw new RuntimeException('At least one purchase order id is required');
		}

		$this->scope()->assertPurchaseOrdersAccessible(administrationId: $administrationId, poIds: $poIds);

		$grnNumber = $this->generateGrnNumber(administrationId: $administrationId);
		$receivedAt = trim((string)($payload['receivedAt'] ?? $payload['received_at'] ?? ''));
		if ($receivedAt === '') {
			$receivedAt = $this->nowIso();
		}

		$grn = [
			'grnNumber' => $grnNumber,
			'poIds' => $poIds,
			'receivedAt' => $receivedAt,
			'receivedBy' => $receivedBy,
			'deliveryNoteReference' => trim((string)($payload['deliveryNoteReference'] ?? $payload['delivery_note_ref'] ?? '')),
			'carrier' => trim((string)($payload['carrier'] ?? '')),
			'lotNumbers' => $this->input()->strings(input: ($payload['lotNumbers'] ?? [])),
			'serialNumbers' => $this->input()->strings(input: ($payload['serialNumbers'] ?? [])),
			'temperatureLog' => $this->temperatureLog(input: ($payload['temperatureLog'] ?? [])),
			'photos' => $this->input()->strings(input: ($payload['photos'] ?? [])),
			'costCenter' => trim((string)($payload['costCenter'] ?? '')),
			'projectCode' => trim((string)($payload['projectCode'] ?? '')),
			'statusCode' => 'received',
			'administrationId' => $administrationId,
		];

		return $this->records()->saveObject(schema: self::SCHEMA_GRN, object: $grn);
	}//end createGRN()

	/**
	 * Create a GoodsReceiptNote and its received lines in one call, all or nothing.
	 *
	 * Every line with a quantity received above 0 is validated before anything
	 * is stored, so a refused line leaves no note behind; the refusal names the
	 * row (1-based) and the reason. Lines with no quantity received are skipped.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param array<string,mixed> $payload The createGRN payload, with the lines (each an addGRNLine payload) under `lines`.
	 *
	 * @return array<string,mixed> The persisted note, with its stored lines under `lines`.
	 *
	 * @throws \RuntimeException When the note or a line is refused (a line refusal starts "Line {row}: ").
	 *
	 * @spec openspec/changes/grn-create-with-lines/specs/bookkeeping-purchase-order-3way/spec.md
	 */
	public function createGRNWithLines(string $administrationId, array $payload): array {
		$received = $this->receivedLines(administrationId: $administrationId, payload: $payload);
		$grn = $this->createGRN(administrationId: $administrationId, payload: $payload);
		$grnId = (string)($grn['id'] ?? ($grn['@self']['id'] ?? ''));

		$grn['lines'] = [];
		foreach ($received as $line) {
			$grn['lines'][] = $this->addGRNLine(administrationId: $administrationId, grnId: $grnId, payload: $line);
		}

		return $grn;
	}//end createGRNWithLines()

	/**
	 * The lines of a create payload that received something, each checked against the note's purchase orders.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param array<string,mixed> $payload The createGRN payload with its `lines`.
	 *
	 * @return array<int,array<string,mixed>> The lines to store.
	 *
	 * @throws \RuntimeException When the caller lacks access, no purchase order is given, or a line is refused.
	 */
	private function receivedLines(string $administrationId, array $payload): array {
		$grn = $this->noteScope(administrationId: $administrationId, payload: $payload);

		$received = [];
		foreach (array_values((array)($payload['lines'] ?? [])) as $index => $line) {
			$line = (array)$line;
			if ($this->input()->quantity(value: ($line['quantityReceived'] ?? $line['quantity_received'] ?? 0)) > 0.0) {
				$this->assertGrnLineValid(grn: $grn, line: ['row' => ($index + 1), 'payload' => $line]);
				$received[] = $line;
			}
		}

		return $received;
	}//end receivedLines()

	/**
	 * The note to be, checked for access: its administration and its purchase orders.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param array<string,mixed> $payload The createGRN payload.
	 *
	 * @return array{administrationId: string, poIds: array<int,string>}
	 *
	 * @throws \RuntimeException When the caller lacks access or no purchase order is given.
	 */
	private function noteScope(string $administrationId, array $payload): array {
		$this->scope()->assertAccess(administrationId: $administrationId);
		$poIds = $this->input()->poIds(rawIds: ($payload['poIds'] ?? $payload['po_ids'] ?? []));
		if ($poIds === []) {
			throw new RuntimeException('At least one purchase order id is required');
		}

		$this->scope()->assertPurchaseOrdersAccessible(administrationId: $administrationId, poIds: $poIds);

		return ['administrationId' => $administrationId, 'poIds' => $poIds];
	}//end noteScope()

	/**
	 * Check one line against the note's purchase orders and the quantity rules, without storing it.
	 *
	 * @param array<string,mixed> $grn The note to be: `administrationId` and `poIds`.
	 * @param array<string,mixed> $line The line: its 1-based `row` and its `payload`.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the line is refused, naming its row.
	 *
	 * @spec openspec/changes/grn-create-with-lines/specs/bookkeeping-purchase-order-3way/spec.md
	 */
	private function assertGrnLineValid(array $grn, array $line): void {
		$payload = $line['payload'];
		try {
			$this->requireGrnPoLineId(administrationId: $grn['administrationId'], grn: $grn, payload: $payload);
			$reason = trim((string)($payload['rejectionReason'] ?? $payload['rejection_reason'] ?? ''));
			$this->validateGrnLineQuantities(quantities: $this->lineQuantities(payload: $payload), rejectionReason: $reason);
		} catch (RuntimeException $refusal) {
			throw new RuntimeException('Line ' . $line['row'] . ': ' . $refusal->getMessage(), 0, $refusal);
		}
	}//end assertGrnLineValid()

	/**
	 * The received, accepted and rejected quantities of a line payload.
	 *
	 * @param array<string,mixed> $payload The line payload.
	 *
	 * @return array{received: float, accepted: float, rejected: float}
	 */
	private function lineQuantities(array $payload): array {
		$received = $this->input()->quantity(value: ($payload['quantityReceived'] ?? $payload['quantity_received'] ?? 0));

		return [
			'received' => $received,
			'accepted' => $this->input()->quantity(value: ($payload['quantityAccepted'] ?? $payload['quantity_accepted'] ?? $received)),
			'rejected' => $this->input()->quantity(value: ($payload['quantityRejected'] ?? $payload['quantity_rejected'] ?? 0)),
		];
	}//end lineQuantities()

	/**
	 * Append a GoodsReceiptLine to an existing GRN.
	 *
	 * Validates that the PO line belongs to one of the GRN's po_ids[] and
	 * that quantity_received >= quantity_accepted + quantity_rejected (the
	 * GRN ledger cannot accept-or-reject more than was physically received).
	 * rejection_reason is mandatory once quantity_rejected is non-zero per
	 * REQ-PO3W-003.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param string $grnId Parent GRN id.
	 * @param array<string,mixed> $payload poLineId, quantityReceived,
	 *                                     quantityAccepted, quantityRejected,
	 *                                     rejectionReason, batchReference.
	 *
	 * @return array<string,mixed> The persisted GoodsReceiptLine payload.
	 *
	 * @throws \RuntimeException When the GRN or PO line is missing, or
	 *                           validation fails.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	public function addGRNLine(string $administrationId, string $grnId, array $payload): array {
		$this->scope()->assertAccess(administrationId: $administrationId);
		$inspector = $this->scope()->requireSessionUser();

		$grn = $this->requireGrn(administrationId: $administrationId, grnId: $grnId);

		$poLineId = $this->requireGrnPoLineId(administrationId: $administrationId, grn: $grn, payload: $payload);

		$quantityReceived = $this->input()->quantity(value: ($payload['quantityReceived'] ?? $payload['quantity_received'] ?? 0));
		$quantityAccepted = $this->input()->quantity(value: ($payload['quantityAccepted'] ?? $payload['quantity_accepted'] ?? $quantityReceived));
		$quantityRejected = $this->input()->quantity(value: ($payload['quantityRejected'] ?? $payload['quantity_rejected'] ?? 0));
		$rejectionReason = trim((string)($payload['rejectionReason'] ?? $payload['rejection_reason'] ?? ''));
		$batchReference = trim((string)($payload['batchReference'] ?? $payload['batch_ref'] ?? ''));

		$rejectedThousandths = $this->validateGrnLineQuantities(
			quantities: ['received' => $quantityReceived, 'accepted' => $quantityAccepted, 'rejected' => $quantityRejected],
			rejectionReason: $rejectionReason
		);

		$grnRecordId = (string)($grn['id'] ?? ($grn['@self']['id'] ?? $grnId));

		if ($rejectedThousandths > 0) {
			$rejectionReasonValue = $rejectionReason;
		} else {
			$rejectionReasonValue = null;
		}

		if ($batchReference !== '') {
			$batchReferenceValue = $batchReference;
		} else {
			$batchReferenceValue = null;
		}

		$line = [
			'grnId' => $grnRecordId,
			'poLineId' => $poLineId,
			'quantityReceived' => $quantityReceived,
			'quantityAccepted' => $quantityAccepted,
			'quantityRejected' => $quantityRejected,
			'rejectionReason' => $rejectionReasonValue,
			'inspector' => $inspector,
			'batchReference' => $batchReferenceValue,
			'administrationId' => $administrationId,
		];

		return $this->records()->saveObject(schema: self::SCHEMA_GRN_LINE, object: $line);
	}//end addGRNLine()

	/**
	 * Load a GRN within the administration.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param string $grnId Parent GRN id.
	 *
	 * @return array<string,mixed> The GRN record.
	 *
	 * @throws \RuntimeException When the GRN is missing.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	private function requireGrn(string $administrationId, string $grnId): array {
		$grn = $this->records()->findOne(
			schema: self::SCHEMA_GRN,
			filters: [
				'id' => $grnId,
				'administrationId' => $administrationId,
			]
		);
		if ($grn === null) {
			throw new RuntimeException('Goods receipt note not found');
		}

		return $grn;
	}//end requireGrn()

	/**
	 * Resolve the payload's PO line id and require that line to belong to one of the GRN's po_ids.
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param array<string,mixed> $grn The parent GRN record.
	 * @param array<string,mixed> $payload The GRN line payload.
	 *
	 * @return string The PO line id.
	 *
	 * @throws \RuntimeException When the id is missing, the line is missing, or it belongs elsewhere.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	private function requireGrnPoLineId(string $administrationId, array $grn, array $payload): string {
		$poLineId = trim((string)($payload['poLineId'] ?? $payload['po_line_id'] ?? ''));
		if ($poLineId === '') {
			throw new RuntimeException('poLineId is required');
		}

		$poLine = $this->records()->findOne(
			schema: self::SCHEMA_PO_LINE,
			filters: [
				'id' => $poLineId,
				'administrationId' => $administrationId,
			]
		);
		if ($poLine === null) {
			throw new RuntimeException('Purchase order line not found');
		}

		// Cross-validate: the PO line MUST belong to one of the GRN's po_ids.
		$parentPoId = (string)($poLine['poId'] ?? '');
		$grnPoIds = $this->input()->strings(input: ($grn['poIds'] ?? []));
		if ($parentPoId === '' || in_array($parentPoId, $grnPoIds, true) === false) {
			throw new RuntimeException('Purchase order line does not belong to this GRN');
		}

		return $poLineId;
	}//end requireGrnPoLineId()

	/**
	 * Validate the received/accepted/rejected quantities of a GRN line.
	 *
	 * @param array{received: float, accepted: float, rejected: float} $quantities      Quantities received, accepted and rejected.
	 * @param string                                                   $rejectionReason Rejection reason.
	 *
	 * @return int The rejected quantity in thousandths.
	 *
	 * @throws \RuntimeException When validation fails.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	private function validateGrnLineQuantities(array $quantities, string $rejectionReason): int {
		if ($quantities['received'] <= 0.0) {
			throw new RuntimeException('quantityReceived must be positive');
		}

		// Accepted + rejected may NOT exceed received (integer-thousandths
		// arithmetic so rounding noise never creeps in).
		$receivedThousandths = $this->thousandths(value: $quantities['received']);
		$acceptedThousandths = $this->thousandths(value: $quantities['accepted']);
		$rejectedThousandths = $this->thousandths(value: $quantities['rejected']);
		if (($acceptedThousandths + $rejectedThousandths) > $receivedThousandths) {
			throw new RuntimeException('quantityAccepted + quantityRejected may not exceed quantityReceived');
		}

		if ($rejectedThousandths > 0 && $rejectionReason === '') {
			throw new RuntimeException('rejectionReason is required when quantityRejected > 0');
		}

		return $rejectedThousandths;
	}//end validateGrnLineQuantities()

	/**
	 * Transition the GRN to "quality_checked" (REQ-GRN-002).
	 *
	 * Only callable from the "received" state; any other source state is a
	 * conflict and surfaces a RuntimeException so the controller maps it to
	 * a 409.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $grnId GRN id.
	 *
	 * @return array<string,mixed> The persisted GoodsReceiptNote payload.
	 *
	 * @throws \RuntimeException When the GRN is missing or the source state is
	 *                           not "received".
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	public function qualityCheckPass(string $administrationId, string $grnId): array {
		$this->scope()->assertAccess(administrationId: $administrationId);

		$grn = $this->records()->findOne(
			schema: self::SCHEMA_GRN,
			filters: [
				'id' => $grnId,
				'administrationId' => $administrationId,
			]
		);
		if ($grn === null) {
			throw new RuntimeException('Goods receipt note not found');
		}

		$statusCode = (string)($grn['statusCode'] ?? '');
		if ($statusCode !== 'received') {
			throw new RuntimeException('Quality check requires statusCode=received');
		}

		$grn['statusCode'] = 'quality_checked';
		$grn['qualityCheckPassed'] = true;

		return $this->records()->saveObject(schema: self::SCHEMA_GRN, object: $grn);
	}//end qualityCheckPass()

	/**
	 * Accept the GRN, post StockMove credits, and update originating PO(s)
	 * lifecycle (REQ-PO3W-003 / REQ-GRN-001).
	 *
	 * Side effects:
	 *  - lifecycle transitions to "accepted" (callable from "received" or
	 *    "quality_checked"; the quality-check step is optional per REQ-GRN-002);
	 *  - for every GoodsReceiptLine whose quantity_accepted > 0, a StockMove
	 *    row is persisted with lifecycleState=posted, movementType=receipt,
	 *    movementReason=normal, referenceDocumentUri pointing at the
	 *    originating PO, and unitCost copied from the PO line (so downstream
	 *    valuation in member 09 + inventory-valuation has the data it needs);
	 *  - rejected quantities NEVER produce a StockMove — they are recorded on
	 *    the GoodsReceiptLine.rejectionReason but do not mutate stock;
	 *  - the originating PO(s) lifecycle is recomputed: if every line is
	 *    fully received the PO transitions to "fully_received" otherwise to
	 *    "partial_received".
	 *
	 * The GR/IR clearing GL posting on accept is specified in member 09; this
	 * service merely fires the lifecycle transition so the chain stays atomic
	 * per member.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $grnId GRN id.
	 *
	 * @return array<string,mixed> The persisted GoodsReceiptNote payload.
	 *
	 * @throws \RuntimeException When the GRN is missing or the source state is
	 *                           terminal.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	public function acceptGRN(string $administrationId, string $grnId): array {
		$this->scope()->assertAccess(administrationId: $administrationId);
		$grn = $this->findGrn(administrationId: $administrationId, grnId: $grnId);
		$this->assertNotTerminal(grn: $grn);

		$acceptance = new GrnAcceptance(
			administrationId: $administrationId,
			grn: $grn,
			grnRecordId: (string)($grn['id'] ?? ($grn['@self']['id'] ?? $grnId))
		);
		$this->postAcceptedLineMoves(acceptance: $acceptance);

		$grn['statusCode'] = 'accepted';
		$persisted = $this->records()->saveObject(schema: self::SCHEMA_GRN, object: $grn);
		$this->updateReceivedPurchaseOrders(acceptance: $acceptance, persisted: $persisted);

		return $persisted;
	}//end acceptGRN()

	/**
	 * Load a GRN of the administration.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $grnId GRN id.
	 *
	 * @return array<string,mixed> The GoodsReceiptNote.
	 *
	 * @throws \RuntimeException When the GRN is missing.
	 */
	private function findGrn(string $administrationId, string $grnId): array {
		$grn = $this->records()->findOne(
			schema: self::SCHEMA_GRN,
			filters: [
				'id' => $grnId,
				'administrationId' => $administrationId,
			]
		);
		if ($grn === null) {
			throw new RuntimeException('Goods receipt note not found');
		}

		return $grn;
	}//end findGrn()

	/**
	 * Refuse a GRN that is already accepted or rejected.
	 *
	 * @param array<string,mixed> $grn The GoodsReceiptNote.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the GRN is in a terminal state.
	 */
	private function assertNotTerminal(array $grn): void {
		$statusCode = (string)($grn['statusCode'] ?? '');
		if (in_array($statusCode, ['accepted', 'rejected'], true) === true) {
			throw new RuntimeException('Goods receipt note is in a terminal state');
		}

	}//end assertNotTerminal()

	/**
	 * Post a StockMove credit per accepted line of the GRN.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 *
	 * @return void
	 */
	private function postAcceptedLineMoves(GrnAcceptance $acceptance): void {
		$grnLines = ObjectRows::all(rows: $this->records()->findAll(
			schema: self::SCHEMA_GRN_LINE,
			filters: [
				'grnId' => $acceptance->grnRecordId,
				'administrationId' => $acceptance->administrationId,
			]
		));

		// Post a StockMove credit per accepted line (rejected quantities never
		// mutate stock per the slice-04 design D3).
		foreach ($grnLines as $line) {
			if ((float)($line['quantityAccepted'] ?? 0) > 0.0) {
				$this->postReceiptStockMove(acceptance: $acceptance, grnLine: $line);
			}
		}

	}//end postAcceptedLineMoves()

	/**
	 * Update the lifecycle of every PO the accepted GRN references.
	 *
	 * Every PO referenced by the GRN (multi-PO supported per REQ-GRN-001) is
	 * set to partial_received or fully_received depending on whether every
	 * PO-line has now been fully received.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param array<string,mixed> $persisted The persisted, accepted GRN.
	 *
	 * @return void
	 */
	private function updateReceivedPurchaseOrders(GrnAcceptance $acceptance, array $persisted): void {
		$poIds = $this->input()->strings(input: ($persisted['poIds'] ?? $acceptance->grn['poIds'] ?? []));
		foreach ($poIds as $poId) {
			$this->updatePurchaseOrderReceiptLifecycle(
				administrationId: $acceptance->administrationId,
				poId: $poId
			);
		}

	}//end updateReceivedPurchaseOrders()

	/**
	 * Append docudesk file-id references to the GRN's photos[] array.
	 *
	 * Photos are stored in docudesk with the receiving user's context (slice
	 * 04 design — Security/ADR-005); this service only persists the FK array.
	 * Existing photos are preserved.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $grnId GRN id.
	 * @param array<int,string> $photoFileIds File ids returned by docudesk.
	 *
	 * @return array<string,mixed> The persisted GoodsReceiptNote payload.
	 *
	 * @throws \RuntimeException When the GRN is missing.
	 *
	 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-003
	 */
	public function uploadPhotos(string $administrationId, string $grnId, array $photoFileIds): array {
		$this->scope()->assertAccess(administrationId: $administrationId);
		$grn = $this->findGrn(administrationId: $administrationId, grnId: $grnId);

		$existing = $this->input()->strings(input: ($grn['photos'] ?? []));
		$incoming = $this->input()->strings(input: $photoFileIds);
		$merged = array_values(array_unique(array_merge($existing, $incoming)));

		$grn['photos'] = $merged;

		return $this->records()->saveObject(schema: self::SCHEMA_GRN, object: $grn);
	}//end uploadPhotos()

	/**
	 * Persist a posted StockMove credit for one accepted GoodsReceiptLine.
	 *
	 * The StockMove is created in the `posted` state (locked=true) so it
	 * counts immediately against the inventory-stock-movement-ledger
	 * aggregation (REQ-SM-005) — receiving warehouse stock is "credited"
	 * straight away the moment a GRN is accepted. The movementNumber is a
	 * deterministic concatenation of the GRN number + the line id so a
	 * double-accept is rejected by the (administrationId, movementNumber)
	 * unique index on StockMove.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param array<string,mixed> $grnLine The GRN line being credited.
	 *
	 * @return void
	 */
	private function postReceiptStockMove(GrnAcceptance $acceptance, array $grnLine): void {
		$poLineId = trim((string)($grnLine['poLineId'] ?? ''));
		if ($poLineId === '') {
			return;
		}

		$poLine = $this->findReceiptPoLine(acceptance: $acceptance, poLineId: $poLineId);
		if ($poLine === null) {
			$this->warnMissingPoLine(acceptance: $acceptance, poLineId: $poLineId);
			return;
		}

		$stockMove = $this->receiptStockMove(acceptance: $acceptance, line: new GrnLineReceipt(grnLine: $grnLine, poLine: $poLine));
		$this->stockMovePosting()->post(move: $stockMove);

	}//end postReceiptStockMove()

	/**
	 * Load the PO line an accepted GRN line receives against.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param string $poLineId PO line id.
	 *
	 * @return array<string,mixed>|null The PurchaseOrderLine, or null.
	 */
	private function findReceiptPoLine(GrnAcceptance $acceptance, string $poLineId): ?array {
		return $this->records()->findOne(
			schema: self::SCHEMA_PO_LINE,
			filters: [
				'id' => $poLineId,
				'administrationId' => $acceptance->administrationId,
			]
		);
	}//end findReceiptPoLine()

	/**
	 * Log a PO line that is missing on accept.
	 *
	 * Defensive: a missing PO line at this point should not happen —
	 * addGRNLine already validated. Skip the StockMove rather than
	 * crashing the accept transaction; the caller still sees a logged
	 * warning so the divergence surfaces.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param string $poLineId The missing PO line id.
	 *
	 * @return void
	 */
	private function warnMissingPoLine(GrnAcceptance $acceptance, string $poLineId): void {
		$this->logger->warning(
			'GoodsReceiptNoteService: PO line missing on accept; StockMove skipped',
			[
				'poLineId' => $poLineId,
				'grnId' => ($acceptance->grn['id'] ?? null),
			]
		);

	}//end warnMissingPoLine()

	/**
	 * Build the draft StockMove credit of one accepted GRN line.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param GrnLineReceipt $line The GRN line with its PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function receiptStockMove(GrnAcceptance $acceptance, GrnLineReceipt $line): array {
		return $this->receivedGoods(acceptance: $acceptance, line: $line) + $this->draftMoveState(administrationId: $acceptance->administrationId);
	}//end receiptStockMove()

	/**
	 * The goods part of a receipt StockMove: what moved, how many, at what cost, to where and why.
	 *
	 * UnitCost is integer cents on the PO line (ADR-022) — converted back
	 * to euro for the StockMove which uses multipleOf 0.01.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param GrnLineReceipt $line The GRN line with its PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function receivedGoods(GrnAcceptance $acceptance, GrnLineReceipt $line): array {
		$grnNumber = (string)($acceptance->grn['grnNumber'] ?? '');

		return [
			'movementNumber' => $this->buildMovementNumber(grnNumber: $grnNumber, grnLineId: $line->grnLineId()),
			'itemId' => (string)($line->poLine['productOrServiceCode'] ?? ''),
			'quantity' => (float)($line->grnLine['quantityAccepted'] ?? 0),
			'unitCost' => ((float)(int)($line->poLine['unitPrice'] ?? 0)) / 100.0,
			'movementType' => self::STOCK_MOVE_TYPE_RECEIPT,
			'sourceLocationId' => null,
			'destinationLocationId' => $this->receiptDestination(acceptance: $acceptance, line: $line),
			'referenceDocumentUri' => self::REFERENCE_DOCUMENT_URI_PREFIX . (string)($line->poLine['poId'] ?? ''),
			'movementReason' => self::STOCK_MOVE_REASON_NORMAL,
			'notes' => 'Receipt for ' . $grnNumber . ' / PO line ' . $line->poLineId(),
		];
	}//end receivedGoods()

	/**
	 * The state part of a receipt StockMove: a draft, which the `post`
	 * transition posts and locks (REQ-IRCL-001).
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-inventory-receipt-cost-layers/specs/inventory-valuation-fifo-avg/spec.md#requirement-an-accepted-receipt-adds-its-cost-layer-req-ircl-001
	 */
	private function draftMoveState(string $administrationId): array {
		return [
			'draftedAt' => $this->nowIso(),
			'postedAt' => null,
			'cancelledAt' => null,
			'administrationId' => $administrationId,
			'locked' => false,
			'glTransactionId' => null,
			'offsetOfMoveId' => null,
			'lifecycleState' => 'draft',
		];
	}//end draftMoveState()

	/**
	 * The destination location of a receipt: the line's, else the GRN's, else none.
	 *
	 * @param GrnAcceptance $acceptance The GRN being accepted.
	 * @param GrnLineReceipt $line The GRN line with its PO line.
	 *
	 * @return string|null
	 */
	private function receiptDestination(GrnAcceptance $acceptance, GrnLineReceipt $line): ?string {
		$destinationCode = trim((string)($line->grnLine['destinationLocationId'] ?? ($acceptance->grn['destinationLocationId'] ?? '')));
		if ($destinationCode === '') {
			return null;
		}

		return $destinationCode;
	}//end receiptDestination()

	/**
	 * Update a single PurchaseOrder's lifecycle after a GRN accept.
	 *
	 * Looks up every PurchaseOrderLine + the cumulative quantityAccepted from
	 * every GoodsReceiptLine across every GRN that targets this PO; if every
	 * line has been fully received the PO transitions to "fully_received"
	 * otherwise "partial_received".
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $poId PurchaseOrder id.
	 *
	 * @return void
	 */
	private function updatePurchaseOrderReceiptLifecycle(string $administrationId, string $poId): void {
		$po = $this->records()->findOne(
			schema: self::SCHEMA_PO,
			filters: [
				'id' => $poId,
				'administrationId' => $administrationId,
			]
		);
		if ($po === null) {
			return;
		}

		$poLines = $this->records()->findAll(
			schema: self::SCHEMA_PO_LINE,
			filters: [
				'poId' => $poId,
				'administrationId' => $administrationId,
			]
		);
		$lifecycle = $this->receivedQuantities(administrationId: $administrationId)->lifecycleFor(po: $po, poLines: $poLines);
		if ($lifecycle !== null) {
			$po['statusCode'] = $lifecycle;
			$this->records()->saveObject(schema: self::SCHEMA_PO, object: $po);
		}

	}//end updatePurchaseOrderReceiptLifecycle()

	/**
	 * Total accepted per PO-line across every GRN line that targets it.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return ReceivedQuantities The accepted quantities.
	 */
	private function receivedQuantities(string $administrationId): ReceivedQuantities {
		$received = new ReceivedQuantities();
		$allGrnLines = ObjectRows::all(rows: $this->records()->findAll(
			schema: self::SCHEMA_GRN_LINE,
			filters: [
				'administrationId' => $administrationId,
			]
		));
		foreach ($allGrnLines as $grnLine) {
			$received->add(poLineId: (string)($grnLine['poLineId'] ?? ''), quantityAccepted: ($grnLine['quantityAccepted'] ?? 0));
		}

		return $received;
	}//end receivedQuantities()

	/**
	 * Build the per-line StockMove movement number for the GRN-accept credit.
	 *
	 * Format: GRN number with the "GRN" prefix replaced by "SM" + the GRN
	 * line id suffix. Deterministic so re-accepting the same GRN line yields
	 * the same movementNumber and is rejected by the (administrationId,
	 * movementNumber) unique index on StockMove.
	 *
	 * @param string $grnNumber GRN number (e.g. GRN-2026-adm-1-000001).
	 * @param string $grnLineId GRN line record id.
	 *
	 * @return string
	 */
	private function buildMovementNumber(string $grnNumber, string $grnLineId): string {
		return (new StockMoveNumber())->forReceiptLine(grnNumber: $grnNumber, grnLineId: $grnLineId);
	}//end buildMovementNumber()

	/**
	 * Posts a receipt StockMove through the transition engine, so the
	 * valuation listener adds its cost layer.
	 *
	 * @return StockMovePosting The posting.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inventory-receipt-cost-layers/specs/inventory-valuation-fifo-avg/spec.md#requirement-an-accepted-receipt-adds-its-cost-layer-req-ircl-001
	 */
	private function stockMovePosting(): StockMovePosting {
		return new StockMovePosting(
			records: $this->records(),
			container: $this->container,
			logger: $this->logger,
			source: 'GoodsReceiptNoteService'
		);
	}//end stockMovePosting()

	/**
	 * The receipt input normalisers.
	 *
	 * @return ReceiptInput The normalisers.
	 */
	private function input(): ReceiptInput {
		return new ReceiptInput();

	}//end input()

	/**
	 * The administration, caller and purchase order checks.
	 *
	 * @return ReceiptScope The scope.
	 */
	private function scope(): ReceiptScope {
		return new ReceiptScope(administrationContext: $this->administrationContext, records: $this->records());

	}//end scope()

	/**
	 * The record store on the app's register, logging as this service.
	 *
	 * @return SchemaRecordStore The record store.
	 */
	private function records(): SchemaRecordStore {
		return new SchemaRecordStore(
			binding: new RegisterBinding(objectService: $this->objectService, appConfig: $this->appConfig),
			log: new RecordStoreLog(logger: $this->logger, source: 'GoodsReceiptNoteService')
		);
	}//end records()

	/**
	 * Generate a per-administration GRN number for the current year.
	 *
	 * Format: GRN-{year}-{administrationCode}-{6-digit-sequence}.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return string
	 */
	private function generateGrnNumber(string $administrationId): string {
		$year = (int)date('Y');
		$existing = ObjectRows::all(rows: $this->records()->findAll(
			schema: self::SCHEMA_GRN,
			filters: ['administrationId' => $administrationId]
		));

		$thisYear = 0;
		foreach ($existing as $row) {
			$receivedAt = (string)($row['receivedAt'] ?? '');
			if ($receivedAt !== '' && (int)substr($receivedAt, 0, 4) === $year) {
				$thisYear++;
			}
		}

		$sequence = str_pad((string)($thisYear + 1), 6, '0', STR_PAD_LEFT);

		return sprintf('GRN-%d-%s-%s', $year, $administrationId, $sequence);
	}//end generateGrnNumber()

	/**
	 * Validate + normalise the cold-chain temperature log entries.
	 *
	 * Each entry must carry a recordedAt timestamp + temperatureC reading;
	 * malformed entries are silently dropped (the GRN ledger is best-effort
	 * cold-chain evidence, not a hard guard).
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return array<int,array{recordedAt:string,temperatureC:float}>
	 */
	private function temperatureLog(mixed $input): array {
		if (is_array($input) === false) {
			return [];
		}

		$out = [];
		foreach ($input as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$recordedAt = trim((string)($entry['recordedAt'] ?? ''));
			if ($recordedAt === '') {
				continue;
			}

			$out[] = [
				'recordedAt' => $recordedAt,
				'temperatureC' => (float)($entry['temperatureC'] ?? 0),
			];
		}

		return $out;
	}//end temperatureLog()

	/**
	 * Convert a quantity float to integer thousandths (multipleOf 0.001) so
	 * the partial-receipt allocator stays bit-exact.
	 *
	 * @param float $value Quantity value.
	 *
	 * @return int Thousandths.
	 */
	private function thousandths(float $value): int {
		return (int)round(($value * 1000.0), 0, PHP_ROUND_HALF_UP);
	}//end thousandths()

	/**
	 * Current timestamp in ISO-8601 (Y-m-d\TH:i:sP) — server-authoritative
	 * for receivedAt / postedAt.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return date('c');
	}//end nowIso()
}//end class
