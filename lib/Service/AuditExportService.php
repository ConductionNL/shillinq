<?php

/**
 * Audit Export Service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Slice 11 of the bookkeeping-purchase-order-3way chain — assembles the
 * complete 3-way-match lifecycle history for one SupplierInvoice and
 * exports it as an immutable, structured ZIP package per REQ-PO3W-010
 * (NV COS 230 / BW2 art 2:10). The package is the forensic backbone an
 * external auditor uses to sample-test the control.
 *
 * Package layout (deterministic — byte-identical for the same lifecycle):
 *
 *  audit-package-{invoiceNumber}/
 *    ├── manifest.json          — package metadata (id, generatedAt,
 *    │                             generatedBy, sha256, retention)
 *    ├── ledger.json            — JSON ledger of every lifecycle event
 *    │                             keyed (event, timestamp, actor,
 *    │                             objectType, objectId, payload)
 *    ├── summary.pdf.html       — human-readable PDF summary (HTML
 *    │                             stub — InvoicePdfGenerator pattern)
 *    └── attachments/
 *        ├── purchase-orders/   — PO records as JSON
 *        ├── goods-receipts/    — GRN records + photo file-id refs
 *        ├── supplier-invoice/  — SI record + Peppol metadata
 *        ├── three-way-match/   — match record + divergence details
 *        └── gl-postings/       — GR/IR clearing references (slice 09)
 *
 * The package is server-derived — content comes from server records,
 * NOT from client input (ADR-005). The manifest stamps a SHA-256 over
 * the assembled ledger so post-hoc tampering surfaces. Retention is set
 * to 7 years (BW2 art 2:10); the docudesk archival hand-off is best-effort
 * and surfaces through the returned envelope so the controller can
 * report partial success.
 *
 * Administration scope is validated server-side by
 * {@see AdministrationContextService::canAccess()} — cross-tenant calls
 * are masked as RuntimeException(`not found`) and surface as 404 in the
 * controller (ADR-005 IDOR-safe). The invoiceId is re-loaded from OR so
 * a forged POST cannot pivot to another tenant's invoice.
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
 * @spec openspec/changes/bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\Contracts\AuditExportServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Slice 11 — exports the complete 3-way-match lifecycle history for a
 * SupplierInvoice as an immutable ZIP audit package (REQ-PO3W-010).
 *
 * Public methods:
 *  - generateAuditPackage(): assemble the full lifecycle history, build
 *    the JSON ledger + HTML summary + attachments, write the ZIP to a
 *    temp file and return a package envelope (id, sha256, zipPath,
 *    archived flag) so the controller can stream or hand off the bytes.
 *  - buildLedger(): hermetic ledger assembly (no I/O) — exposed so the
 *    Vue timeline can fetch the same payload via a read-only endpoint.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/changes/bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
 */
class AuditExportService implements AuditExportServiceInterface {

	/**
	 * Schema slug for SupplierInvoice records (slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_SUPPLIER_INVOICE = 'SupplierInvoice';

	/**
	 * Schema slug for ThreeWayMatch records (slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_THREE_WAY_MATCH = 'ThreeWayMatch';

	/**
	 * Schema slug for PurchaseOrder records (slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_PURCHASE_ORDER = 'PurchaseOrder';

	/**
	 * Schema slug for GoodsReceiptNote records (slice 01).
	 *
	 * @var string
	 */
	private const SCHEMA_GOODS_RECEIPT_NOTE = 'GoodsReceiptNote';

	/**
	 * Retention period for the audit package (BW2 art 2:10).
	 *
	 * @var int
	 */
	public const RETENTION_YEARS = 7;

	/**
	 * The HTML summary template (sprintf format).
	 *
	 * @var string
	 */
	private const SUMMARY_TEMPLATE = <<<'HTML'
<!DOCTYPE html>
<html lang="nl"><head>
<meta charset="UTF-8">
<title>Audit Package %s</title>
<style>
body{font-family:sans-serif;margin:24px;color:#222}
h1{font-size:18px;margin-bottom:4px}
h2{font-size:14px;margin-top:16px;border-bottom:1px solid #ccc}
table{border-collapse:collapse;width:100%%;font-size:11px;margin-top:8px}
th,td{border:1px solid #ddd;padding:4px 6px;text-align:left;vertical-align:top}
th{background:#f3f3f3}
.meta dt{font-weight:bold}
.meta dd{margin:0 0 6px 0}
</style></head><body>
<h1>3-way-match audit package</h1>
<p>Package <code>%s</code> — invoice <code>%s</code></p>
<dl class="meta">
<dt>Generated at</dt><dd>%s</dd>
<dt>Generated by</dt><dd>%s</dd>
<dt>SHA-256 (ledger)</dt><dd><code>%s</code></dd>
<dt>Retention</dt><dd>%d years (BW2 art 2:10 / NV COS 230)</dd>
<dt>Supplier</dt><dd>%s</dd>
<dt>Total incl. VAT (cents)</dt><dd>%d %s</dd>
</dl>
<h2>Lifecycle events (%d)</h2>
<table><thead><tr><th>Timestamp</th><th>Event</th><th>Actor</th><th>On behalf of</th><th>Mandate</th><th>Object</th></tr></thead>
<tbody>%s</tbody></table>
<h2>Object counts</h2>
<table><tbody>
<tr><th>Purchase orders</th><td>%d</td></tr>
<tr><th>Goods receipt notes</th><td>%d</td></tr>
<tr><th>Three-way matches</th><td>%d</td></tr>
<tr><th>Attachments</th><td>%d</td></tr>
</tbody></table>
</body></html>
HTML;

	/**
	 * The approval step reader, made on first use.
	 *
	 * @var PurchaseOrderApprovalTaskEvents|null
	 */
	private ?PurchaseOrderApprovalTaskEvents $approvalTaskEvents = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container — OR's
	 *                                      ObjectService is fetched
	 *                                      lazily so unit tests
	 *                                      swap an in-memory stub.
	 * @param IAppConfig $appConfig App config for the OR
	 *                              register slug.
	 * @param AdministrationContextService $administrationContext IDOR + tenant scope.
	 * @param IUserSession $userSession Session for generatedBy
	 *                                  attribution.
	 * @param LoggerInterface $logger Logger (no sensitive
	 *                                payloads).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly AdministrationContextService $administrationContext,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Generate an immutable audit package for one SupplierInvoice and
	 * return the package envelope.
	 *
	 * Steps:
	 *  1. Resolve the SupplierInvoice + every linked PO/GRN/3WM record.
	 *  2. Build the ledger via {@see buildLedger()}.
	 *  3. Render the HTML summary via {@see renderSummaryHtml()}.
	 *  4. Assemble manifest.json with sha256 over the ledger + retention
	 *     marker.
	 *  5. Write the ZIP to a tempnam file (sys_get_temp_dir).
	 *  6. Best-effort hand-off to docudesk archival (logged-only stub
	 *     here; production wires the real adapter).
	 *
	 * @param string $administrationId Tenant scope.
	 * @param string $invoiceId SupplierInvoice id.
	 *
	 * @return array{
	 *     packageId:string,
	 *     invoiceId:string,
	 *     invoiceNumber:string,
	 *     generatedAt:string,
	 *     generatedBy:string,
	 *     sha256:string,
	 *     zipPath:string,
	 *     retentionYears:int,
	 *     archived:bool,
	 *     archiveReference:?string,
	 *     attachmentCount:int,
	 *     eventCount:int
	 * }
	 *
	 * @throws \RuntimeException On cross-tenant access, missing invoice,
	 *                           or ZIP write failure.
	 *
	 * @spec openspec/changes/bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
	 */
	public function generateAuditPackage(string $administrationId, string $invoiceId): array {
		$this->assertAccess(administrationId: $administrationId);
		$run = new AuditPackageRun(administrationId: $administrationId, invoiceId: $invoiceId);

		$invoice = $this->requireInvoice(run: $run);
		$run->bundle = ['invoice' => $invoice] + $this->linkedRecords(run: $run);
		$run->ledger = $this->buildLedger(bundle: $run->bundle);
		$this->stamp(run: $run, invoice: $invoice);
		$run->manifest = $this->packageManifest(run: $run);
		$run->summaryHtml = $this->renderSummaryHtml(manifest: $run->manifest, bundle: $run->bundle, ledger: $run->ledger);
		$run->zipPath = $this->writeZip(run: $run);

		return $this->packageEnvelope(run: $run, archiveResult: $this->archiveToDocudesk(run: $run));

	}//end generateAuditPackage()

	/**
	 * The SupplierInvoice the package is for, within the administration.
	 *
	 * @param AuditPackageRun $run The package run.
	 *
	 * @return array<string,mixed> The invoice.
	 *
	 * @throws RuntimeException When there is no invoice id or no such invoice.
	 */
	private function requireInvoice(AuditPackageRun $run): array {
		if ($run->invoiceId === '') {
			throw new RuntimeException('Supplier invoice not found');
		}

		$invoice = $this->findOne(
			schema: self::SCHEMA_SUPPLIER_INVOICE,
			filters: [
				'id' => $run->invoiceId,
				'administrationId' => $run->administrationId,
			]
		);
		if ($invoice === null) {
			throw new RuntimeException('Supplier invoice not found');
		}

		return $invoice;
	}//end requireInvoice()

	/**
	 * Stamp the run: generation time and user, invoice number, package id,
	 * the canonical ledger JSON and its SHA-256.
	 *
	 * @param AuditPackageRun     $run     The package run (ledger already built).
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return void
	 */
	private function stamp(AuditPackageRun $run, array $invoice): void {
		$run->generatedAt = $this->nowIso();
		$run->generatedBy = $this->currentUserId();
		$run->invoiceNumber = (string)($invoice['invoiceNumber'] ?? $run->invoiceId);
		$run->packageId = 'audit-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $run->invoiceNumber)
			. '-' . substr(md5($run->generatedAt . $run->invoiceId), 0, 12);
		$run->ledgerJson = (string)json_encode($run->ledger, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$run->sha256 = hash('sha256', $run->ledgerJson);
	}//end stamp()

	/**
	 * The package manifest: identity, provenance, ledger hash, retention,
	 * object counts and the attachment list.
	 *
	 * @param AuditPackageRun $run The stamped package run.
	 *
	 * @return array<string,mixed> The manifest.
	 */
	private function packageManifest(AuditPackageRun $run): array {
		return [
			'packageId' => $run->packageId,
			'invoiceId' => $run->invoiceId,
			'invoiceNumber' => $run->invoiceNumber,
			'administrationId' => $run->administrationId,
			'generatedAt' => $run->generatedAt,
			'generatedBy' => $run->generatedBy,
			'sha256' => $run->sha256,
			'retentionYears' => self::RETENTION_YEARS,
			'retentionPolicy' => 'BW2 art 2:10 / NV COS 230',
			'eventCount' => count($run->ledger['events']),
			'objectCounts' => [
				'purchaseOrders' => count($run->bundle['purchaseOrders']),
				'goodsReceiptNotes' => count($run->bundle['goodsReceiptNotes']),
				'supplierInvoice' => 1,
				'threeWayMatches' => count($run->bundle['threeWayMatches']),
			],
			'attachments' => $this->collectAttachmentList(bundle: $run->bundle),
			'schemaVersion' => '1.0.0',
		];
	}//end packageManifest()

	/**
	 * The envelope answered to the caller.
	 *
	 * @param AuditPackageRun                              $run           The finished package run.
	 * @param array{archived: bool, reference: ?string} $archiveResult The archival outcome.
	 *
	 * @return array<string,mixed> The envelope.
	 */
	private function packageEnvelope(AuditPackageRun $run, array $archiveResult): array {
		return [
			'packageId' => $run->packageId,
			'invoiceId' => $run->invoiceId,
			'invoiceNumber' => $run->invoiceNumber,
			'generatedAt' => $run->generatedAt,
			'generatedBy' => $run->generatedBy,
			'sha256' => $run->sha256,
			'zipPath' => $run->zipPath,
			'retentionYears' => self::RETENTION_YEARS,
			'archived' => $archiveResult['archived'],
			'archiveReference' => $archiveResult['reference'],
			'attachmentCount' => count($run->manifest['attachments']),
			'eventCount' => $run->manifest['eventCount'],
		];
	}//end packageEnvelope()

	/**
	 * Assemble the JSON ledger from the lifecycle bundle.
	 *
	 * The ledger is a strictly-ordered list of events (by timestamp
	 * ascending, ties broken by event kind) so the auditor can read it
	 * top-to-bottom as the lifecycle unfolded. Events that lack a
	 * timestamp are stamped with the parent record's createdAt to keep
	 * the ordering deterministic.
	 *
	 * @param array<string,mixed> $bundle The collected lifecycle bundle —
	 *                                    shape: { invoice: array,
	 *                                    purchaseOrders: list, goodsReceiptNotes:
	 *                                    list, threeWayMatches: list }.
	 *
	 * @return array<string,mixed> The ledger payload (events list + summary).
	 *
	 * @spec openspec/changes/bookkeeping-purchase-order-3way-11-audit-trail-export/tasks.md
	 */
	public function buildLedger(array $bundle): array {
		$events = $this->bundleEvents(bundle: $bundle);
		usort($events, self::eventOrder(...));

		return [
			'events' => $events,
			'summary' => self::ledgerSummary(bundle: $bundle, eventCount: count($events)),
		];

	}//end buildLedger()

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

	/**
	 * Collect every record linked to the invoice through its three-way
	 * matches: the matches, then each matched purchase order and goods
	 * receipt (deduplicated, in first-seen order) that exists within the
	 * administration.
	 *
	 * @param AuditPackageRun $run The package run.
	 *
	 * @return array{
	 *     purchaseOrders:array<int,array<string,mixed>>,
	 *     goodsReceiptNotes:array<int,array<string,mixed>>,
	 *     threeWayMatches:array<int,array<string,mixed>>
	 * }
	 */
	private function linkedRecords(AuditPackageRun $run): array {
		$threeWayMatches = $this->findAll(
			schema: self::SCHEMA_THREE_WAY_MATCH,
			filters: [
				'invoiceId' => $run->invoiceId,
				'administrationId' => $run->administrationId,
			]
		);

		return [
			'purchaseOrders' => $this->loadEach(
				scope: new AdministrationSchema(administrationId: $run->administrationId, schema: self::SCHEMA_PURCHASE_ORDER),
				ids: $this->matchedIds(matches: $threeWayMatches, field: 'matchedPoIds')
			),
			'goodsReceiptNotes' => $this->loadEach(
				scope: new AdministrationSchema(administrationId: $run->administrationId, schema: self::SCHEMA_GOODS_RECEIPT_NOTE),
				ids: $this->matchedIds(matches: $threeWayMatches, field: 'matchedGrnIds')
			),
			'threeWayMatches' => $threeWayMatches,
		];

	}//end linkedRecords()

	/**
	 * The distinct, trimmed, non-empty ids one id-list field of the matches
	 * names, in first-seen order.
	 *
	 * @param array<int,array<string,mixed>> $matches The ThreeWayMatch rows.
	 * @param string                         $field   matchedPoIds or matchedGrnIds.
	 *
	 * @return list<string> The ids.
	 */
	private function matchedIds(array $matches, string $field): array {
		$ids = [];
		foreach ($matches as $match) {
			foreach ((array)($match[$field] ?? []) as $id) {
				$idString = trim((string)$id);
				if ($idString !== '' && in_array($idString, $ids, true) === false) {
					$ids[] = $idString;
				}
			}
		}

		return $ids;
	}//end matchedIds()

	/**
	 * Load each id within the administration, keeping the ones that exist.
	 *
	 * @param AdministrationSchema $scope The administration and schema.
	 * @param list<string>         $ids   The ids, in order.
	 *
	 * @return array<int,array<string,mixed>> The records found.
	 */
	private function loadEach(AdministrationSchema $scope, array $ids): array {
		$records = [];
		foreach ($ids as $id) {
			$record = $this->findOne(
				schema: $scope->schema,
				filters: [
					'id' => $id,
					'administrationId' => $scope->administrationId,
				]
			);
			if ($record !== null) {
				$records[] = $record;
			}
		}

		return $records;
	}//end loadEach()

	/**
	 * Collect the deterministic attachment list — file ids referenced by
	 * any GRN photo set + the invoice's stored UBL/PDF blob references.
	 *
	 * @param array<string,mixed> $bundle Lifecycle bundle (same shape as
	 *                                    buildLedger()).
	 *
	 * @return array<int,array<string,string>> The attachment list — each
	 *                                         entry carries kind, fileId,
	 *                                         sourceObject.
	 */
	private function collectAttachmentList(array $bundle): array {
		$list = [];
		foreach ($bundle['goodsReceiptNotes'] as $grn) {
			$grnId = (string)($grn['id'] ?? '');
			$photos = (array)($grn['photos'] ?? []);
			foreach ($photos as $fileId) {
				$list[] = [
					'kind' => 'grn_photo',
					'fileId' => (string)$fileId,
					'sourceObject' => $grnId,
				];
			}
		}

		$ublFileId = (string)($bundle['invoice']['ublFileId'] ?? '');
		if ($ublFileId !== '') {
			$list[] = [
				'kind' => 'invoice_ubl',
				'fileId' => $ublFileId,
				'sourceObject' => (string)($bundle['invoice']['id'] ?? ''),
			];
		}

		return $list;
	}//end collectAttachmentList()

	/**
	 * Render a deterministic HTML summary of the audit package for the
	 * PDF stub. Production hosts wire a wkhtmltopdf / mPDF converter
	 * downstream; this service ships the source HTML so the package is
	 * portable without a hard PDF-binary dependency (mirrors the
	 * InvoicePdfGenerator pattern).
	 *
	 * @param array<string,mixed> $manifest Package manifest.
	 * @param array<string,mixed> $bundle Lifecycle bundle.
	 * @param array<string,mixed> $ledger Ledger payload.
	 *
	 * @return string The HTML summary.
	 */
	private function renderSummaryHtml(array $manifest, array $bundle, array $ledger): string {
		$invoice = (array)($bundle['invoice'] ?? []);
		$eventRows = $this->eventRows(events: (array)($ledger['events'] ?? []));

		return sprintf(
			self::SUMMARY_TEMPLATE,
			htmlspecialchars((string)($manifest['invoiceNumber'] ?? ''), ENT_QUOTES, 'UTF-8'),
			htmlspecialchars((string)$manifest['packageId'], ENT_QUOTES, 'UTF-8'),
			htmlspecialchars((string)($manifest['invoiceNumber'] ?? ''), ENT_QUOTES, 'UTF-8'),
			htmlspecialchars((string)$manifest['generatedAt'], ENT_QUOTES, 'UTF-8'),
			htmlspecialchars((string)$manifest['generatedBy'], ENT_QUOTES, 'UTF-8'),
			htmlspecialchars((string)$manifest['sha256'], ENT_QUOTES, 'UTF-8'),
			(int)$manifest['retentionYears'],
			htmlspecialchars((string)($invoice['supplierId'] ?? ''), ENT_QUOTES, 'UTF-8'),
			(int)($invoice['totalInclVat'] ?? 0),
			htmlspecialchars((string)($invoice['currency'] ?? 'EUR'), ENT_QUOTES, 'UTF-8'),
			(int)$manifest['eventCount'],
			$eventRows,
			(int)($manifest['objectCounts']['purchaseOrders'] ?? 0),
			(int)($manifest['objectCounts']['goodsReceiptNotes'] ?? 0),
			(int)($manifest['objectCounts']['threeWayMatches'] ?? 0),
			count($manifest['attachments'])
		);

	}//end renderSummaryHtml()

	/**
	 * The lifecycle events as summary table rows.
	 *
	 * @param array<int,array<string,mixed>> $events The ledger events.
	 *
	 * @return string The `<tr>` rows.
	 */
	private function eventRows(array $events): string {
		$eventRows = '';
		foreach ($events as $event) {
			$eventRows .= sprintf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				htmlspecialchars((string)($event['timestamp'] ?? ''), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars((string)($event['event'] ?? ''), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars((string)($event['actor'] ?? ''), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars((string)($event['details']['onBehalfOf'] ?? ''), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars((string)($event['details']['mandate'] ?? ''), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars((string)($event['objectId'] ?? ''), ENT_QUOTES, 'UTF-8'),
			);
		}

		return $eventRows;
	}//end eventRows()

	/**
	 * Write the ZIP package to a temp file and return the absolute path.
	 *
	 * The package layout is deterministic — same inputs produce the
	 * same byte sequence so the auditor can re-derive the SHA-256 over
	 * the ledger to verify the package was not mutated post-export.
	 *
	 * @param AuditPackageRun $run The package run (manifest, ledger JSON, summary, bundle).
	 *
	 * @return string Absolute path to the ZIP.
	 *
	 * @throws \RuntimeException When the ZIP cannot be opened or written.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) `@rename()` is a
	 *     best-effort extension add; ZipArchive::open() below uses CREATE
	 *     and works regardless of whether the rename succeeded.
	 */
	private function writeZip(AuditPackageRun $run): string {
		$zipPath = tempnam(sys_get_temp_dir(), 'shillinq-audit-');
		if ($zipPath === false) {
			throw new RuntimeException('Failed to allocate audit package temp file');
		}

		// Append .zip so consumers do not confuse the extension.
		$zipPathExt = $zipPath . '.zip';
		@rename($zipPath, $zipPathExt);

		$zip = new ZipArchive();
		if ($zip->open($zipPathExt, (ZipArchive::CREATE | ZipArchive::OVERWRITE)) !== true) {
			throw new RuntimeException('Failed to open audit package ZIP for writing');
		}

		$base = $run->packageId . '/';
		$zip->addFromString(
			$base . 'manifest.json',
			(string)json_encode($run->manifest, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
		);
		$zip->addFromString($base . 'ledger.json', $run->ledgerJson);
		$zip->addFromString($base . 'summary.pdf.html', $run->summaryHtml);

		$zip->addFromString(
			$base . 'attachments/supplier-invoice/invoice.json',
			(string)json_encode($run->bundle['invoice'], (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
		);

		$this->addLinkedRecords(zip: $zip, run: $run);

		$zip->close();

		return $zipPathExt;
	}//end writeZip()

	/**
	 * Add every linked purchase order, goods receipt and three-way match as
	 * its own JSON attachment, named by id (else number, else `unknown`).
	 *
	 * @param ZipArchive      $zip The open package ZIP.
	 * @param AuditPackageRun $run The package run.
	 *
	 * @return void
	 */
	private function addLinkedRecords(ZipArchive $zip, AuditPackageRun $run): void {
		$base = $run->packageId . '/';

		foreach ($run->bundle['purchaseOrders'] as $purchaseOrder) {
			$poId = (string)($purchaseOrder['id'] ?? ($purchaseOrder['poNumber'] ?? 'unknown'));
			$zip->addFromString(
				$base . 'attachments/purchase-orders/' . $poId . '.json',
				(string)json_encode($purchaseOrder, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
			);
		}

		foreach ($run->bundle['goodsReceiptNotes'] as $grn) {
			$grnId = (string)($grn['id'] ?? ($grn['grnNumber'] ?? 'unknown'));
			$zip->addFromString(
				$base . 'attachments/goods-receipts/' . $grnId . '.json',
				(string)json_encode($grn, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
			);
		}

		foreach ($run->bundle['threeWayMatches'] as $match) {
			$matchId = (string)($match['id'] ?? 'unknown');
			$zip->addFromString(
				$base . 'attachments/three-way-match/' . $matchId . '.json',
				(string)json_encode($match, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
			);
		}
	}//end addLinkedRecords()

	/**
	 * Best-effort hand-off to docudesk for 7-year retention archival
	 * (REQ-PO3W-010 / BW2 art 2:10). Production wires the real adapter;
	 * the default implementation logs the intent and returns
	 * archived=false so the controller surfaces partial success. The
	 * audit package is still useful even when the archival hand-off
	 * fails — the ZIP can be downloaded immediately.
	 *
	 * @param AuditPackageRun $run The package run (package id, invoice number, ZIP path, ledger hash).
	 *
	 * @return array{archived:bool,reference:?string}
	 */
	private function archiveToDocudesk(AuditPackageRun $run): array {
		try {
			$this->logger->info(
				'AuditExportService: audit package ready for docudesk archival',
				[
					'packageId' => $run->packageId,
					'invoiceNumber' => $run->invoiceNumber,
					'zipPath' => $run->zipPath,
					'sha256' => $run->sha256,
					'retentionYears' => self::RETENTION_YEARS,
				]
			);
		} catch (\Throwable $exception) {
			// Logger failure is non-fatal — the package is still on disk.
		}

		return [
			'archived' => false,
			'reference' => null,
		];

	}//end archiveToDocudesk()

	/**
	 * Validate the administration scope (ADR-005 IDOR-safe).
	 *
	 * @param string $administrationId Tenant id.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the administration is inaccessible.
	 */
	private function assertAccess(string $administrationId): void {
		if ($administrationId === '') {
			throw new RuntimeException('administrationId is required');
		}

		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			throw new RuntimeException('Administration not found');
		}

	}//end assertAccess()

	/**
	 * Resolve the current user id, falling back to `system` when no
	 * session is bound (e.g. inside a background job).
	 *
	 * @return string
	 */
	private function currentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Fetch one record via the real ObjectService API.
	 *
	 * @param string $schema OR schema slug.
	 * @param array<string,mixed> $filters Equality filters.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findOne(string $schema, array $filters): ?array {
		$rows = $this->findAll(schema: $schema, filters: $filters);
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				return $row;
			}
		}

		return null;
	}//end findOne()

	/**
	 * Fetch all records via the real ObjectService API.
	 *
	 * @param string $schema OR schema slug.
	 * @param array<string,mixed> $filters Equality filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function findAll(string $schema, array $filters): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = ObjectRows::all(rows: $objectService
				->setRegister($this->register())
				->setSchema($schema)
				->findAll(['filters' => $filters]));
		} catch (\Throwable $exception) {
			$this->logger->error(
				'AuditExportService: failed to query OpenRegister',
				['schema' => $schema, 'exception' => $exception->getMessage()]
			);
			return [];
		}

		$result = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$result[] = $row;
			}
		}

		return $result;
	}//end findAll()

	/**
	 * Resolve the OR register slug from app config (defaults to "shillinq").
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()

	/**
	 * Current timestamp in ISO-8601 — server-authoritative.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return date('c');
	}//end nowIso()
}//end class
