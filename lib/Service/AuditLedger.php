<?php

/**
 * Audit Ledger.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The strictly-ordered list of lifecycle events of one supplier invoice
 * (purchase orders, goods receipts, the invoice, the three-way matches)
 * that the audit package carries as `ledger.json`: by timestamp ascending,
 * ties broken by event kind, so the auditor reads it top to bottom as the
 * lifecycle unfolded.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds the audit package's event ledger from a collected lifecycle bundle.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
 */
class AuditLedger {
	/**
	 * Schema slug for SupplierInvoice records (slice 01).
	 *
	 * @var string
	 */
	public const SCHEMA_SUPPLIER_INVOICE = 'SupplierInvoice';

	/**
	 * Schema slug for ThreeWayMatch records (slice 01).
	 *
	 * @var string
	 */
	public const SCHEMA_THREE_WAY_MATCH = 'ThreeWayMatch';

	/**
	 * Schema slug for PurchaseOrder records (slice 01).
	 *
	 * @var string
	 */
	public const SCHEMA_PURCHASE_ORDER = 'PurchaseOrder';

	/**
	 * Schema slug for GoodsReceiptNote records (slice 01).
	 *
	 * @var string
	 */
	public const SCHEMA_GOODS_RECEIPT_NOTE = 'GoodsReceiptNote';

	/**
	 * The approval step reader, made on first use.
	 *
	 * @var PurchaseOrderApprovalTaskEvents|null
	 */
	private ?PurchaseOrderApprovalTaskEvents $approvalTaskEvents = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The service container.
	 * @param LoggerInterface    $logger    Records an approval step that cannot be read.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ledger of a lifecycle bundle.
	 *
	 * @param array<string,mixed> $bundle The collected lifecycle bundle.
	 *
	 * @return array<string,mixed> The ledger payload (events list + summary).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
	 */
	public function build(array $bundle): array {
		$events = $this->bundleEvents(bundle: $bundle);
		usort($events, self::eventOrder(...));

		return [
			'events' => $events,
			'summary' => self::ledgerSummary(bundle: $bundle, eventCount: count($events)),
		];

	}//end build()

	/**
	 * Every event of the bundle, unsorted: purchase orders, goods receipts,
	 * the invoice, then the three-way matches.
	 *
	 * @param array<string,mixed> $bundle The collected lifecycle bundle.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function bundleEvents(array $bundle): array {
		$events = [];
		foreach ($bundle['purchaseOrders'] as $purchaseOrder) {
			$events = array_merge($events, $this->purchaseOrderEvents(purchaseOrder: $purchaseOrder));
		}

		foreach ($bundle['goodsReceiptNotes'] as $grn) {
			$events = array_merge($events, $this->goodsReceiptEvents(grn: $grn));
		}

		$events = array_merge($events, $this->supplierInvoiceEvents(invoice: $bundle['invoice']));
		foreach ($bundle['threeWayMatches'] as $match) {
			$events = array_merge($events, $this->threeWayMatchEvents(match: $match));
		}

		return $events;

	}//end bundleEvents()

	/**
	 * Ledger order: timestamp ascending, ties broken by event kind.
	 *
	 * @param array<string,mixed> $left  One event.
	 * @param array<string,mixed> $right The other.
	 *
	 * @return int
	 */
	private static function eventOrder(array $left, array $right): int {
		$leftAt = (string)($left['timestamp'] ?? '');
		$rightAt = (string)($right['timestamp'] ?? '');
		if ($leftAt === $rightAt) {
			return strcmp((string)($left['event'] ?? ''), (string)($right['event'] ?? ''));
		}

		return ($leftAt <=> $rightAt);

	}//end eventOrder()

	/**
	 * The ledger summary.
	 *
	 * @param array<string,mixed> $bundle     The collected lifecycle bundle.
	 * @param int                 $eventCount The number of ledger events.
	 *
	 * @return array<string,mixed>
	 */
	private static function ledgerSummary(array $bundle, int $eventCount): array {
		return [
			'invoiceId' => (string)($bundle['invoice']['id'] ?? ''),
			'invoiceNumber' => (string)($bundle['invoice']['invoiceNumber'] ?? ''),
			'supplierId' => (string)($bundle['invoice']['supplierId'] ?? ''),
			'totalInclVat' => (int)($bundle['invoice']['totalInclVat'] ?? 0),
			'currency' => (string)($bundle['invoice']['currency'] ?? 'EUR'),
			'eventCount' => $eventCount,
			'purchaseOrderIds' => array_values(
				array_filter(
					array_map(
						static fn (array $po): string => trim((string)($po['id'] ?? '')),
						$bundle['purchaseOrders']
					)
				)
			),
		];

	}//end ledgerSummary()

	/**
	 * One ledger event.
	 *
	 * @param array{event: string, timestamp: string, actor: string, objectType: string, objectId: string} $head    The event head.
	 * @param array<string,mixed>                                                                         $details Its details.
	 *
	 * @return array<string,mixed>
	 */
	private static function ledgerEvent(array $head, array $details): array {
		return $head + ['details' => $details];

	}//end ledgerEvent()

	/**
	 * A record's id, from `id` or else `@self.id`.
	 *
	 * @param array<string,mixed> $record The OR record.
	 *
	 * @return string
	 */
	private static function recordId(array $record): string {
		return (string)($record['id'] ?? ($record['@self']['id'] ?? ''));

	}//end recordId()

	/**
	 * The events that apply, in order.
	 *
	 * @param array<int,array<string,mixed>|null> $events Events, null where not applicable.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function presentEvents(array $events): array {
		return array_values(array_filter($events, static fn (?array $event): bool => $event !== null));

	}//end presentEvents()

	/**
	 * Extract every lifecycle event from a PurchaseOrder record:
	 *  - po_created             (timestamp = createdAt; actor = requesterId)
	 *  - po_approval_decision*  (one per non-pending chain entry; actor = userId)
	 *  - po_sent_to_supplier    (timestamp = peppolSentAt; actor = transmitter)
	 *
	 * @param array<string,mixed> $purchaseOrder PurchaseOrder OR record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function purchaseOrderEvents(array $purchaseOrder): array {
		$events = [];
		$createdAt = (string)($purchaseOrder['createdAt'] ?? '');
		if ($createdAt !== '') {
			$events[] = self::purchaseOrderCreatedEvent(purchaseOrder: $purchaseOrder);
		}

		$events = array_merge($events, self::approvalDecisionEvents(purchaseOrder: $purchaseOrder));
		// Decisions taken on OpenRegister's approval steps, with decider, on behalf of and mandate (REQ-PAD-003).
		$events = array_merge($events, $this->approvalTaskEvents()->events(orderId: self::recordId(record: $purchaseOrder)));

		if ((string)($purchaseOrder['peppolSentAt'] ?? '') !== '') {
			$events[] = self::ledgerEvent(
				head: array_replace(
					self::purchaseOrderHead(event: 'po_sent_to_supplier', purchaseOrder: $purchaseOrder),
					[
						'timestamp' => (string)$purchaseOrder['peppolSentAt'],
						'actor' => 'peppol_transmitter',
					]
				),
				details: ['peppolMessageId' => (string)($purchaseOrder['peppolMessageId'] ?? '')]
			);
		}

		return $events;
	}//end purchaseOrderEvents()

	/**
	 * The reader of a purchase order's decided OpenRegister approval steps.
	 *
	 * @return PurchaseOrderApprovalTaskEvents
	 *
	 * @spec openspec/changes/archive/2026-11-30-purchasing-approval-delegation/tasks.md#task-3.1
	 */
	private function approvalTaskEvents(): PurchaseOrderApprovalTaskEvents {
		$this->approvalTaskEvents ??= new PurchaseOrderApprovalTaskEvents(container: $this->container, logger: $this->logger);

		return $this->approvalTaskEvents;
	}//end approvalTaskEvents()

	/**
	 * The `po_created` event of a purchase order with a createdAt.
	 *
	 * @param array<string,mixed> $purchaseOrder PurchaseOrder OR record.
	 *
	 * @return array<string,mixed>
	 */
	private static function purchaseOrderCreatedEvent(array $purchaseOrder): array {
		return self::ledgerEvent(
			head: array_replace(
					self::purchaseOrderHead(event: 'po_created', purchaseOrder: $purchaseOrder),
					[
					'timestamp' => (string)($purchaseOrder['createdAt'] ?? ''),
					'actor' => (string)($purchaseOrder['requesterId'] ?? ''),
					]
				),
			details: [
				'poNumber' => (string)($purchaseOrder['poNumber'] ?? ''),
				'supplierId' => (string)($purchaseOrder['supplierId'] ?? ''),
				'totalAmount' => (float)($purchaseOrder['totalAmount'] ?? 0.0),
				'currency' => (string)($purchaseOrder['currency'] ?? 'EUR'),
				'costCenter' => (string)($purchaseOrder['costCenter'] ?? ''),
				'projectCode' => (string)($purchaseOrder['projectCode'] ?? ''),
			]
		);

	}//end purchaseOrderCreatedEvent()

	/**
	 * One `po_approval_decision` event per decided approval-chain entry; a
	 * decision without a decidedAt is stamped with the order's createdAt.
	 *
	 * @param array<string,mixed> $purchaseOrder PurchaseOrder OR record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function approvalDecisionEvents(array $purchaseOrder): array {
		$events = [];
		foreach ((array)($purchaseOrder['approvalChain'] ?? []) as $entry) {
			$decision = '';
			if (is_array($entry) === true) {
				$decision = (string)($entry['decision'] ?? '');
			}

			if ($decision === 'pending' || $decision === '') {
				continue;
			}

			$events[] = self::ledgerEvent(
				head: array_replace(
					self::purchaseOrderHead(event: 'po_approval_decision', purchaseOrder: $purchaseOrder),
					[
						'timestamp' => (string)($entry['decidedAt'] ?? ($purchaseOrder['createdAt'] ?? '')),
						'actor' => (string)($entry['userId'] ?? ''),
					]
				),
				details: ['decision' => $decision, 'comment' => (string)($entry['comment'] ?? '')]
			);
		}

		return $events;

	}//end approvalDecisionEvents()

	/**
	 * The head of a purchase-order event, in ledger key order, with an empty
	 * timestamp and actor for the caller to fill in.
	 *
	 * @param string              $event         The event kind.
	 * @param array<string,mixed> $purchaseOrder PurchaseOrder OR record.
	 *
	 * @return array<string,string>
	 */
	private static function purchaseOrderHead(string $event, array $purchaseOrder): array {
		return [
			'event' => $event,
			'timestamp' => '',
			'actor' => '',
			'objectType' => self::SCHEMA_PURCHASE_ORDER,
			'objectId' => self::recordId(record: $purchaseOrder),
		];

	}//end purchaseOrderHead()

	/**
	 * Extract every lifecycle event from a GoodsReceiptNote record.
	 *
	 * @param array<string,mixed> $grn GRN OR record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function goodsReceiptEvents(array $grn): array {
		return self::presentEvents(events: [self::goodsReceivedEvent(grn: $grn), self::goodsReceiptStateEvent(grn: $grn)]);
	}//end goodsReceiptEvents()

	/**
	 * The `grn_received` event, or null without a receivedAt.
	 *
	 * @param array<string,mixed> $grn GoodsReceiptNote OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function goodsReceivedEvent(array $grn): ?array {
		if ((string)($grn['receivedAt'] ?? '') === '') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'grn_received',
				'timestamp' => (string)$grn['receivedAt'],
				'actor' => (string)($grn['receivedBy'] ?? ''),
				'objectType' => self::SCHEMA_GOODS_RECEIPT_NOTE,
				'objectId' => self::recordId(record: $grn),
			],
			details: [
				'grnNumber' => (string)($grn['grnNumber'] ?? ''),
				'photoCount' => count((array)($grn['photos'] ?? [])),
			]
		);

	}//end goodsReceivedEvent()

	/**
	 * The `grn_lifecycle_state` event, or null for a draft or status-less note.
	 *
	 * @param array<string,mixed> $grn GoodsReceiptNote OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function goodsReceiptStateEvent(array $grn): ?array {
		$statusCode = (string)($grn['statusCode'] ?? '');
		if ($statusCode === '' || $statusCode === 'draft') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'grn_lifecycle_state',
				'timestamp' => (string)($grn['receivedAt'] ?? ''),
				'actor' => (string)($grn['receivedBy'] ?? 'system'),
				'objectType' => self::SCHEMA_GOODS_RECEIPT_NOTE,
				'objectId' => self::recordId(record: $grn),
			],
			details: [
				'statusCode' => $statusCode,
				'qualityCheckPassed' => (bool)($grn['qualityCheckPassed'] ?? false),
			]
		);

	}//end goodsReceiptStateEvent()

	/**
	 * Extract every lifecycle event from a SupplierInvoice record.
	 *
	 * @param array<string,mixed> $invoice SI OR record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function supplierInvoiceEvents(array $invoice): array {
		return self::presentEvents(events: [self::invoiceReceivedEvent(invoice: $invoice), self::invoiceStateEvent(invoice: $invoice)]);
	}//end supplierInvoiceEvents()

	/**
	 * The `invoice_received` event, or null without a peppolReceivedAt.
	 *
	 * @param array<string,mixed> $invoice SupplierInvoice OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function invoiceReceivedEvent(array $invoice): ?array {
		if ((string)($invoice['peppolReceivedAt'] ?? '') === '') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'invoice_received',
				'timestamp' => (string)$invoice['peppolReceivedAt'],
				'actor' => 'peppol_receiver',
				'objectType' => self::SCHEMA_SUPPLIER_INVOICE,
				'objectId' => self::recordId(record: $invoice),
			],
			details: [
				'invoiceNumber' => (string)($invoice['invoiceNumber'] ?? ''),
				'supplierId' => (string)($invoice['supplierId'] ?? ''),
				'totalInclVat' => (int)($invoice['totalInclVat'] ?? 0),
				'currency' => (string)($invoice['currency'] ?? 'EUR'),
			]
		);

	}//end invoiceReceivedEvent()

	/**
	 * The `invoice_lifecycle_state` event, or null without a statusCode.
	 *
	 * @param array<string,mixed> $invoice SupplierInvoice OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function invoiceStateEvent(array $invoice): ?array {
		$statusCode = (string)($invoice['statusCode'] ?? '');
		if ($statusCode === '') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'invoice_lifecycle_state',
				'timestamp' => (string)($invoice['peppolReceivedAt'] ?? ''),
				'actor' => 'system',
				'objectType' => self::SCHEMA_SUPPLIER_INVOICE,
				'objectId' => self::recordId(record: $invoice),
			],
			details: [
				'statusCode' => $statusCode,
			]
		);

	}//end invoiceStateEvent()

	/**
	 * Extract every lifecycle event from a ThreeWayMatch record.
	 *
	 * @param array<string,mixed> $match 3WM OR record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function threeWayMatchEvents(array $match): array {
		return self::presentEvents(events: [self::matchEvaluatedEvent(match: $match), self::matchResolvedEvent(match: $match)]);
	}//end threeWayMatchEvents()

	/**
	 * The `match_evaluated` event, or null without a createdAt.
	 *
	 * @param array<string,mixed> $match ThreeWayMatch OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function matchEvaluatedEvent(array $match): ?array {
		if ((string)($match['createdAt'] ?? '') === '') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'match_evaluated',
				'timestamp' => (string)$match['createdAt'],
				'actor' => 'matching_engine',
				'objectType' => self::SCHEMA_THREE_WAY_MATCH,
				'objectId' => self::recordId(record: $match),
			],
			details: [
				'matchStatus' => (string)($match['matchStatus'] ?? ''),
				'matchedPoIds' => (array)($match['matchedPoIds'] ?? []),
				'matchedGrnIds' => (array)($match['matchedGrnIds'] ?? []),
				'divergenceDetails' => (array)($match['divergenceDetails'] ?? []),
			]
		);

	}//end matchEvaluatedEvent()

	/**
	 * The `match_resolved` event, or null without a resolvedAt.
	 *
	 * @param array<string,mixed> $match ThreeWayMatch OR record.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function matchResolvedEvent(array $match): ?array {
		if ((string)($match['resolvedAt'] ?? '') === '') {
			return null;
		}

		return self::ledgerEvent(
			head: [
				'event' => 'match_resolved',
				'timestamp' => (string)$match['resolvedAt'],
				'actor' => (string)($match['resolvedBy'] ?? ''),
				'objectType' => self::SCHEMA_THREE_WAY_MATCH,
				'objectId' => self::recordId(record: $match),
			],
			details: [
				'resolutionAction' => (string)($match['resolutionAction'] ?? ''),
				'resolutionNotes' => (string)($match['resolutionNotes'] ?? ''),
			]
		);

	}//end matchResolvedEvent()
}//end class
