<?php

/**
 * Event listener registrations of the Listener component
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener\Registration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Structural composition root, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener\Registration;

use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Listener\ReportingYearStateListener;
use OCA\Shillinq\Listener\SetupStatusStateListener;
use OCA\Shillinq\Listener\VsoLockedProfitAttributionListener;
use OCA\Shillinq\Listener\WalkthroughStateListener;
use OCA\Shillinq\Listener\AppointmentCreatedListener;
use OCA\Shillinq\Listener\BankfeedSyncedListener;
use OCA\Shillinq\Listener\BookingCreatedTimelinePublishListener;
use OCA\Shillinq\Listener\BookingLifecycleTransitionListener;
use OCA\Shillinq\Listener\CommitmentMaterialisationListener;
use OCA\Shillinq\Listener\ActuarialValuationApprovedListener;
use OCA\Shillinq\Listener\DualGaapPostedListener;
use OCA\Shillinq\Listener\CommitmentTransitionListener;
use OCA\Shillinq\Listener\ContractObligationTaskListener;
use OCA\Shillinq\Listener\SignedContractBillingListener;
use OCA\Shillinq\Listener\DbaInvoiceMonitorListener;
use OCA\Shillinq\Listener\DeepLinkRegistrationListener;
use OCA\Shillinq\Listener\DeliveryDispatchListener;
use OCA\Shillinq\Listener\ExpenseCategoryAccountListener;
use OCA\Shillinq\Listener\ExtractionCompletedListener;
use OCA\Shillinq\Listener\AccountDeductibleShareListener;
use OCA\Shillinq\Listener\FeeScheduleValidationListener;
use OCA\Shillinq\Listener\InvoiceLayoutContrastListener;
use OCA\Shillinq\Listener\InvoiceVatRouteListener;
use OCA\Shillinq\Listener\PaymentBlockLockListener;
use OCA\Shillinq\Listener\FixedAssetDisposalListener;
use OCA\Shillinq\Listener\GLTransactionComplianceCacheListener;
use OCA\Shillinq\Listener\GLTransactionSealListener;
use OCA\Shillinq\Listener\GRIRClearingListener;
use OCA\Shillinq\Listener\InnovatieboxAuditTrailListener;
use OCA\Shillinq\Listener\IntegriqCloudEventListener;
use OCA\Shillinq\Listener\IntercompanyLinkListener;
use OCA\Shillinq\Listener\InvestmentAssetListener;
use OCA\Shillinq\Listener\InvoiceCommitmentListener;
use OCA\Shillinq\Listener\ChartTemplateVersionListener;
use OCA\Shillinq\Listener\InvoiceNumberLockListener;
use OCA\Shillinq\Listener\InventoryItemSkuListener;
use OCA\Shillinq\Listener\InvoiceSourceReferenceListener;
use OCA\Shillinq\Listener\LeaseActivationListener;
use OCA\Shillinq\Listener\WebshopOrderListener;
use OCA\Shillinq\Listener\OfferHelperAgentTemplate;
use OCA\Shillinq\Listener\OrderFulfilmentTransitionListener;
use OCA\Shillinq\Listener\OssPaymentReconciliationListener;
use OCA\Shillinq\Listener\PaymentRequestLeafRegistrationListener;
use OCA\Shillinq\Listener\PeppolDeliveryStatusListener;
use OCA\Shillinq\Listener\SbrFilingStatusListener;
use OCA\Shillinq\Listener\PeppolInboundUblInvoiceListener;
use OCA\Shillinq\Listener\PosStockDecrementListener;
use OCA\Shillinq\Listener\ReconciliationMatchSettlementListener;
use OCA\Shillinq\Listener\ReconciliationMatchToReportListener;
use OCA\Shillinq\Listener\StockMoveTransitionedListener;
use OCA\Shillinq\Listener\SupplierInvoiceWarningListener;
use OCA\Shillinq\Listener\TenderNedAwardDetectedListener;
use OCA\Shillinq\Listener\VatTariffStatutoryLockListener;
use OCA\Shillinq\Support\FleetAppId;
use OCA\Shillinq\PaymentRun\PaymentRunLockRegistration;
use OCA\Shillinq\Guard\SubmissionApprovalListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

/**
 * Event listener registrations of the Listener component.
 *
 * Application::register() and Application::boot() hand the registration
 * context and the event dispatcher to this class, so the Listener component
 * states its own event bindings and AppInfo does not name the listeners. The
 * listeners, their events and their order are unchanged.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 *
 * @spec exclude Structural composition root, no functional requirement.
 */
final class ListenerRegistrar {
	use FilteredObjectListenerTrait;

	/**
	 * Event and listener pairs registered together, in registration order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const INVENTORY_AND_MATCHING = [
		// Inventory-valuation-fifo-avg REQ-INV-003 / REQ-INV-004 / REQ-INV-007
		// — dispatch posted StockMove records into the valuation engine
		// (FIFO or moving-average per the InventoryValuation.valuationMethod)
		// and post a balanced COGS GLTransaction on outbound moves.
		[ObjectTransitionedEvent::class, StockMoveTransitionedListener::class],

		// Inventory-sales-issue-cogs-trigger REQ-001 / REQ-006 — the missing
		// outbound trigger: a confirmed Delivery issues stock (feeding the
		// StockMoveTransitionedListener pipeline above unchanged); a
		// cancelled Delivery reverses any StockMove it issued.
		[ObjectTransitionedEvent::class, DeliveryDispatchListener::class],

		// Bookkeeping-purchase-order-3way slice 05 (REQ-PO3W-004) —
		// openconnector publishes a `PeppolInboundMessage` OR record for
		// every received Peppol message. This listener filters on the
		// documentType=Invoice slice of those events and dispatches the
		// UBL payload into SupplierInvoiceService::ingestUBLInvoice().
		//
		// NOT narrowed (deliberate): the only slug the handler accepts is
		// `PeppolInboundMessage`, owned by openconnector and resolving to no
		// schema here. A declaration that resolves to nothing means the
		// listener never fires — worse than keeping it global.
		[ObjectCreatedEvent::class, PeppolInboundUblInvoiceListener::class],

		// Grir-accrual-wiring (shillinq#412) — member 09's GRIRClearingService
		// (REQ-PO3W-009) fully implements the clearing/settlement GL
		// postings but had zero callers. This listener wires the existing,
		// unmodified GoodsReceiptNote/SvcReceipt accept transitions and the
		// SupplierInvoice matching->matched transition (already fired by
		// ThreeWayMatchingEngine::evaluateMatch()) to
		// GRIRClearingService::postGRIRForGoodsReceiptAccept() /
		// postGRIRForServiceReceiptAccept() / settleGRIRForMatchedInvoice().
		[ObjectTransitionedEvent::class, GRIRClearingListener::class],

		// Banking-manual-match REQ-BMM-003: a confirmed ReconciliationMatch,
		// by a person, a rule or the bank feed, moves the invoices it names to
		// paid through their own declared transitions.
		[ObjectTransitionedEvent::class, ReconciliationMatchSettlementListener::class],

		// Ledger-sealed-entries REQ-LSE-001: a posted GLTransaction is sealed
		// into its administration's chain, under a lock per administration.
		[ObjectTransitionedEvent::class, GLTransactionSealListener::class],

		// Planning-commitment-year-end REQ-PCYE-002/003: an approved supplier
		// invoice lowers the commitment of its order, and the last one closes it.
		[ObjectTransitionedEvent::class, InvoiceCommitmentListener::class],
	];

	/**
	 * Event and listener pairs registered together, in registration order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const LEDGER_AND_INTEGRIQ = [
		// Revive-gl-tax-capabilities (shillinq#417/#446) REQ-GLTAX-001 — the
		// missing fixed-asset disposal trigger. DisposalJournalEmitter fully
		// implements the closing GLTransaction for a retired FixedAsset and
		// had zero callers, so an asset could be retired while its gross
		// value and accumulated depreciation both stayed on the balance
		// sheet. This listener wires the (now executable — see the repaired
		// FixedAsset x-openregister-lifecycle) `active -> retired` transition
		// to FixedAssetDisposalService, which normalises the record, reverses
		// the depreciation ACTUALLY posted (DepreciationSchedule) and
		// persists the balanced journal. Fail-soft.
		[ObjectTransitionedEvent::class, FixedAssetDisposalListener::class],

		// Revive-gl-tax-capabilities (shillinq#418/#446) REQ-GLTAX-002 — the
		// missing intercompany mirror + reconciliation trigger.
		// IntercompanyJournalService (REQ-MA-004) implements buildMirror() /
		// reconcileVariance() / isBalanced() and NONE of them had a caller.
		// This listener wires the `IntercompanyJournalEntry` `concept ->
		// gekoppeld` transition — the one whose own description promises "the
		// mirrored journal entry is created in the destination
		// administration" — to IntercompanyLinkService. Fail-soft.
		[ObjectTransitionedEvent::class, IntercompanyLinkListener::class],

		// Change add-invoice-pdf-export-with-ubl-peppol-support REQ-EINV-005 — consume
		// the `nl.conduction.peppol.delivery.status` CloudEvent integriq's Peppol
		// access point emits and advance ARInvoice.deliveryStatus (REQ-AR-011).
		// integriq dispatches no Nextcloud event by that name: it saves the
		// CloudEvent as an OpenRegister object (register `integriq`, schema
		// `event`), so the listener hears ObjectCreatedEvent and matches the
		// type itself (#1111).
		[ObjectCreatedEvent::class, PeppolDeliveryStatusListener::class],

		// Change tax-digipoort-filing task 3.3: integriq's Digipoort connector
		// reports a filing's delivery and outcome as a
		// `nl.conduction.sbr.filing.status` CloudEvent object, the way its
		// Peppol access point does; the filing and its VAT return follow it.
		[ObjectCreatedEvent::class, SbrFilingStatusListener::class],

		// Change receivables-payment-links design D3 / REQ-RPL-003 (#1681): integriq
		// saves every CloudEvent as an OpenRegister object in register
		// `integriq`, schema `event`, and dispatches no Nextcloud event of its
		// own. So a `nl.conduction.payment.status` outcome reaches shillinq's
		// reconciliation through ObjectCreatedEvent, matched by slug.
		[ObjectCreatedEvent::class, IntegriqCloudEventListener::class],

		// Banking-connected-accounts REQ-BCON-002: integriq's bank feed pull
		// arrives the same way, as an `integriq` / `event` object of type
		// nl.conduction.bankfeed.transactions.synced.
		[ObjectCreatedEvent::class, BankfeedSyncedListener::class],

		[ObjectTransitionedEvent::class, BookingLifecycleTransitionListener::class],

		// Bookkeeping-reconciliation-reports (T4) — REQ-REC-010. T2's
		// bookkeeping-bank-reconciliation engine confirms a
		// ReconciliationMatch by transitioning its status to `confirmed`;
		// the listener stamps the T4-side fields (reconId, matchAlgorithm,
		// matchedAt, glTransactionId/arInvoiceId/apTransactionId, etc.) on
		// the same record so the open BankReconciliation session sees the
		// outcome within 1s. Fail-soft: never blocks the T2 write.
		//
		// This ObjectTransitionedEvent registration stays global; the narrowed
		// create path is subscribed from boot().
		[ObjectTransitionedEvent::class, ReconciliationMatchToReportListener::class],

		// Dba-compliance-marker T31/T32 — optional non-blocking hook into AP/AR
		// factuur creation. The listener runs the VBAR uurtarief-toets
		// (REQ-DBA-016) when an ARInvoice/APInvoice carries a
		// `dbaOpdrachtId` field; it is silently inert otherwise.
		//
		// NOT narrowed (deliberate): the handler carries no schema guard at
		// all — its interest is the PRESENCE of a `dbaOpdrachtId` field,
		// whatever schema carries it. Declaring ARInvoice/APInvoice would
		// narrow behaviour on an assumption the code does not state.
		[ObjectCreatedEvent::class, DbaInvoiceMonitorListener::class],
	];

	/**
	 * Event and listener pairs registered together, in registration order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const TENDERNED = [
		// Bookkeeping-tenderned-integratie Tasks 5.1 / 5.2 / 5.3 — react to
		// the OR object-lifecycle events that materialise the
		// `tenderned.award.detected`, `obligation.activated`, and
		// `milestone.completed` CloudEvents (design D4). Every listener is
		// fail-soft: an exception is logged but never propagated back into
		// the originating OR write path.
		//
		// Task 5.1 — TenderNedAwardDetectedListener auto-promotes an
		// awarded TenderNed dossier into an active Commitment when the
		// winning KvK matches the tenant org (REQ-002 idempotent on
		// bronReferentie + REQ-003 milestone plan generated from the
		// opdrachttype template).
		//
		// The create path is narrowed and therefore subscribed from boot(); the
		// ObjectTransitionedEvent registration below stays global.
		[ObjectTransitionedEvent::class, TenderNedAwardDetectedListener::class],

		// Task 5.2 — CommitmentTransitionListener emits the cross-app
		// `obligation.activated` CloudEvent on auto-promoted (created
		// active) AND manually-enriched (transitioned to active)
		// tenderned-sourced obligations (REQ-007 budget-impact pipeline).
		//
		// The create path is narrowed and therefore subscribed from boot(); the
		// ObjectTransitionedEvent registration below stays global.
		[ObjectTransitionedEvent::class, CommitmentTransitionListener::class],
	];

	/**
	 * Event and listener pairs registered together, in registration order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const TENDERNED_FULFILMENT = [
		// Task 5.3 — OrderFulfilmentTransitionListener emits
		// `milestone.completed` on every completed OrderFulfilment and
		// (for the approved eindoplevering of a tenderned-sourced
		// obligation) triggers the outbound status-sync to TenderNed
		// (REQ-006). The buyer-side gate is enforced both server-side
		// (RBAC + TenderNedProcurementGuard::canAfronden) and inside
		// TenderNedStatusSync as a defence-in-depth tenant KvK check.
		[ObjectTransitionedEvent::class, OrderFulfilmentTransitionListener::class],
	];

	/**
	 * Register the listeners that put initial state on shillinq's own page.
	 *
	 * Walkthrough preferences the shell reads (filinq#2644), the reporting year
	 * that `@config.fiscalYear` filters read (shillinq#4327) and, on an
	 * administrator's page, the setup status the shell would request (opencatalogi#3154).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Structural composition root, no functional requirement.
	 */
	private static function registerPageStateListeners(IRegistrationContext $context): void {
		$listeners = [
			WalkthroughStateListener::class,
			ReportingYearStateListener::class,
			SetupStatusStateListener::class,
		];
		foreach ($listeners as $listener) {
			$context->registerEventListener(event: BeforeTemplateRenderedEvent::class, listener: $listener);
		}
	}//end registerPageStateListeners()

	/**
	 * Register the listeners Nextcloud dispatches lazily.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec exclude Structural composition root, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerSearchAndTemplateListeners(context: $context);
		$this->registerPairedAndControlListeners(context: $context);
		$this->registerInvoiceLockListeners(context: $context);
		$this->registerPageAndInvoiceListeners(context: $context);
		$this->registerPaymentAndPipelinqListeners(context: $context);
		$this->registerPosAndCommitmentListeners(context: $context);
		$this->registerContractAndGuardListeners(context: $context);
	}//end register()

	/**
	 * Register the deep link, template and invoice lock listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerSearchAndTemplateListeners(IRegistrationContext $context): void {
		// Register deep link patterns with OpenRegister's unified search provider.
		// Only fires when OpenRegister is installed and dispatches the event.
		// KEPT bespoke: resolves the configured register slug dynamically from
		// app config, which the manifest-driven GenericDeepLinkRegistrationListener
		// does not do (adopt-apphost).
		$context->registerEventListener(
			event: DeepLinkRegistrationEvent::class,
			listener: DeepLinkRegistrationListener::class
		);

		// Spec case-payment-requests REQ-SOPR-003 / REQ-SOPR-004 — contribute the
		// payment-request leaves to OpenRegister's catalogue, so a case app can
		// ask for money on its own object without shillinq knowing the app.
		// Guarded on the event class: shillinq boots without OpenRegister.
		if (class_exists('OCA\\OpenRegister\\Event\\RegisterLeafProvidersEvent') === true) {
			$context->registerEventListener(
				event: \OCA\OpenRegister\Event\RegisterLeafProvidersEvent::class,
				listener: PaymentRequestLeafRegistrationListener::class
			);
		}
	}//end registerSearchAndTemplateListeners()

	/**
	 * Register the paired listeners, the control registrations and the invoice lock listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerPairedAndControlListeners(IRegistrationContext $context): void {
		// Change platform-help-agent, REQ-PHA-002 — offer the "Shillinq helper" agent
		// template when hermiq collects templates from installed apps. Registered
		// by name: the event only exists, and only fires, when hermiq is installed.
		$context->registerEventListener(
			event: OfferHelperAgentTemplate::EVENT,
			listener: OfferHelperAgentTemplate::class
		);

		self::registerPairs(context: $context, pairs: self::INVENTORY_AND_MATCHING);

		self::registerPairs(context: $context, pairs: self::LEDGER_AND_INTEGRIQ);

		self::registerPairs(context: $context, pairs: self::TENDERNED);
		self::registerReportingCalculations(context: $context);
		self::registerPairs(context: $context, pairs: self::TENDERNED_FULFILMENT);

		// REQ-004 bewijsstuk-required completion gate, both halves.
		(new OrderFulfilmentGateRegistration())->register(context: $context);


		(new PurchasingControlsRegistration())->register(context: $context);

	}//end registerPairedAndControlListeners()

	/**
	 * Register the invoice lock listeners and the payment and reporting registrations.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerInvoiceLockListeners(IRegistrationContext $context): void {
		// An assigned AR invoice number cannot be changed (sales-invoice-issue-controls REQ-SIIC-002).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: InvoiceNumberLockListener::class);
		// An invoice's string source reference fills its typed sourceLead / sourceContract (commercial-invoice-facts D3).
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: InvoiceSourceReferenceListener::class);
		}

		(new PaymentControlsRegistration())->register(context: $context);

		(new ReportingRegistration())->register(context: $context);
	}//end registerInvoiceLockListeners()

	/**
	 * Register the page preference and invoice source listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerPageAndInvoiceListeners(IRegistrationContext $context): void {
		self::registerPageStateListeners(context: $context);

		(new FieldRequirementRegistration())->register(context: $context);

		// Pre-save vetoes for records that go straight into OpenRegister:
		// fee schedules, deductible accounts and statutory VAT tariffs.
		self::registerPreSaveVetoes(context: $context);

		// An approved payment run is immutable; approval stamps the digest the export checks.
		(new PaymentRunLockRegistration())->register(context: $context);

		$this->registerExpenseCategoryVeto(context: $context);
	}//end registerPageAndInvoiceListeners()

	/**
	 * Register the expense category account veto on both pre-save events.
	 *
	 * REQ-ECM-001: an expense category is refused on save when its account
	 * is not an expense account of its administration's chart. Categories
	 * are written straight into OpenRegister, so the pre-save veto is the
	 * only place the rule can run.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerExpenseCategoryVeto(IRegistrationContext $context): void {
		foreach (['OCA\\OpenRegister\\Event\\ObjectCreatingEvent', 'OCA\\OpenRegister\\Event\\ObjectUpdatingEvent'] as $preSaveEvent) {
			$context->registerEventListener(
				event: $preSaveEvent,
				listener: ExpenseCategoryAccountListener::class
			);
		}
	}//end registerExpenseCategoryVeto()

	/**
	 * Register the payment block and pipelinq-dispatched listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerPaymentAndPipelinqListeners(IRegistrationContext $context): void {
		// Payment block fields change only through the block endpoint.
		$context->registerEventListener(
			event: 'OCA\\OpenRegister\\Event\\ObjectUpdatingEvent',
			listener: PaymentBlockLockListener::class
		);

		// REQ-SIGN-001/005/006 — the decidesk DECISION and docudesk DOCUMENT
		// signing request+outcome listeners, registered as one unit.
		(new SigningDelegationRegistration())->register(context: $context);

		(new ReportScheduleControlsRegistration())->register(context: $context);

		// Change receipt-extraction-consume (REQ-RXC-001) — consume filinq's
		// cross-app FinancialExtractionCompletedEvent (the canonical
		// extraction.completed wire contract, owned by filinq's
		// financial-document-field-extraction spec) into an uncommitted,
		// confidence-scored SupplierInvoice/Receipt draft
		// (ExtractionCompletedListener + ExtractionPrefillService). Registering
		// by the event FQCN is safe even when the class is not autoloadable —
		// NC only needs the string key; handle() itself is guarded so the
		// listener is inert when filinq is not installed. Fail-soft: never
		// blocks filinq's synchronous dispatch.
		//
		// ⚠️ Registered under EVERY candidate namespace, not one. filinq moved
		// OCA\DocuDesk -> OCA\Filinq in August 2026 and this listener, bound to
		// the old name alone, went dark without an error: dispatch matches on
		// the concrete event class, so a name the producer no longer uses
		// simply never fires. Candidate names that never materialise are inert,
		// which is why registering both is the safe shape and picking one is not.
		foreach (FleetAppId::classCandidates(canonical: 'filinq', relative: 'Event\FinancialExtractionCompletedEvent') as $eventClass) {
			$context->registerEventListener(
				event: $eventClass,
				listener: ExtractionCompletedListener::class
			);
		}

	}//end registerPaymentAndPipelinqListeners()

	/**
	 * Register the pipelinq POS stock listener and the commitment materialisation listener.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerPosAndCommitmentListeners(IRegistrationContext $context): void {
		// Change inventory-pos-decrement (shillinq#504) — consume pipelinq's
		// cross-app OCA\Pipelinq\Event\PosStockMovedEvent (nl.pipelinq.pos.stock.moved),
		// the companion producer event pipelinq emits from its POS-sale settle
		// path. PosStockDecrementListener delegates every stock-tracked line to
		// the EXISTING, UNMODIFIED SalesDispatchStockIssueService::issueForDelivery()
		// -> StockMoveTransitionedListener -> valuation -> CogsPosterService
		// pipeline (the same one DeliveryDispatchListener above already drives
		// for shillinq's own Delivery-triggered sales) — no decrement/COGS logic
		// is reimplemented. Registering by the pipelinq event FQCN is safe even
		// when the class is not autoloadable — NC only needs the string key;
		// handle() itself is class_exists-guarded so the listener is inert when
		// pipelinq is not installed (the event never fires). Fail-soft: never
		// blocks pipelinq's synchronous dispatch.
		$context->registerEventListener(
			event: \OCA\Pipelinq\Event\PosStockMovedEvent::class,
			listener: PosStockDecrementListener::class
		);

		// Change verplichtingen-commitment-accounting Tasks 1/2 (REQ-VPL-010) —
		// CommitmentMaterialisationListener auto-materialises a Commitment
		// when a PurchaseOrder reaches `approved` or a Contract reaches
		// `active`, reusing the existing BudgetBlocker/MandateEnforcer
		// guards. PO path is fail-closed (denial propagates); Contract path
		// is fail-soft (design.md Open Question: no separate signed/executed
		// state exists on the shipped Contract schema, so `active` is
		// treated as the trigger and any denial is only logged).
		//
		// NOT narrowed (deliberate): the handler matches on
		// `str_ends_with($schema, 'contract')`, a suffix wildcard covering six
		// distinct schemas today (contract, employmentcontract, fxcontract,
		// leasecontract, suppliercontract, synchronization_contract) plus any
		// future `*contract` slug — not statically enumerable.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: CommitmentMaterialisationListener::class
		);
	}//end registerPosAndCommitmentListeners()

	/**
	 * Register the contract listeners and the guard-tag and validation registrations.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerContractAndGuardListeners(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectTransitionedEvent::class,
			listener: CommitmentMaterialisationListener::class
		);

		// Shillinq#425 fix — register every lifecycle guard tag this change
		// adds so it actually resolves via OpenRegister's
		// LifecycleGuardRegistry::resolve(), instead of merely existing as
		// an unreachable class. LifecycleGuardRegistry treats the ENTIRE
		// `requires` string (including any `::method` suffix) as a single
		// DI container tag and calls `->check()` on whatever resolves; a
		// tag containing `::` can NEVER autowire (PHP class names cannot
		// contain `::`; confirmed empirically — `new ReflectionClass('Foo::
		// bar')` always throws ReflectionException), so every one of these
		// tags MUST be explicitly registered here, mapped through the
		// shared RegisterRequiresGuardAdapter onto each guard's existing
		// `bool <method>(array $object): bool` precondition method. This
		// mirrors the already-established pattern this file uses for
		// notification resolver tags (see the `RoleFallbackResolver::class.
		// '::financeOfficer'` registrations above) — arbitrary string tags
		// are ordinary Nextcloud container aliases once registered.
		//
		// This is deliberately scoped to the 17 guards + PeriodCloseGuard
		// method shillinq#425 covers. Dozens of pre-existing guards
		// (PeriodCloseGuard's other three
		// methods, KorThresholdGuard, ...) reference
		// tags shaped the same way and are NOT registered — every one of
		// those transitions also hard-fails today. That fleet-wide gap is
		// filed separately as shillinq#433 and intentionally not fixed here.
		// The commitment (REQ-PCYE-001) and import batch guard tags.
		(new GuardTagServices())->register(context: $context);

		(new BbvValidationRegistration())->register(context: $context);
	}//end registerContractAndGuardListeners()

	/**
	 * Register each event and listener pair of a list.
	 *
	 * @param IRegistrationContext                    $context The registration context
	 * @param array<int, array{0: string, 1: string}> $pairs   Event and listener class names
	 *
	 * @return void
	 */
	private static function registerPairs(IRegistrationContext $context, array $pairs): void {
		foreach ($pairs as [$event, $listener]) {
			$context->registerEventListener(
				event: $event,
				listener: $listener
			);
		}
	}//end registerPairs()

	/**
	 * Register the reporting-ifrs-calculations listeners: approving an
	 * ActuarialValuation posts its IAS 19 entry (REQ-PEN-011), and posting a
	 * divergent GLTransaction derives the other framework's entry and the
	 * bridge line (REQ-DGAAP-011).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-ifrs-calculations/tasks.md#task-1.1
	 */
	private static function registerReportingCalculations(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectTransitionedEvent::class,
			listener: ActuarialValuationApprovedListener::class
		);
		$context->registerEventListener(
			event: ObjectTransitionedEvent::class,
			listener: DualGaapPostedListener::class
		);
	}//end registerReportingCalculations()

	/**
	 * The pre-save vetoes of records that go straight into OpenRegister, so
	 * the veto is the only place their rules can run:
	 *  - REQ-SOPR-006 fee-schedule rules: the overlap, legal-basis and
	 *    default-amount rules (until this listener existed
	 *    FeeScheduleService::assertNoOverlap() had tests and no caller);
	 *  - REQ-TVRD-003: an account below 100 percent deductible names a
	 *    private-share account;
	 *  - REQ-TVRD-001: a person cannot change a statutory VAT tariff;
	 *  - REQ-SID-001: an invoice layout's primary colour reaches 4.5:1
	 *    against white.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerPreSaveVetoes(IRegistrationContext $context): void {
		self::registerPreSave(context: $context, listener: FeeScheduleValidationListener::class);
		self::registerPreSave(context: $context, listener: AccountDeductibleShareListener::class);
		self::registerPreSave(context: $context, listener: VatTariffStatutoryLockListener::class);
		self::registerPreSave(context: $context, listener: InvoiceLayoutContrastListener::class);
		// An approval of a VAT return or BCF claim is stamped by the server, never written by a client.
		self::registerPreSave(context: $context, listener: SubmissionApprovalListener::class);
		// Not a veto: every sales invoice gets its EU VAT route (domestic, ICP or OSS) written in before it is stored.
		self::registerPreSave(context: $context, listener: InvoiceVatRouteListener::class);
		// A new inventory item that names a SKU template and has no SKU gets its SKU generated, on create only (REQ-SKU-002).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: InventoryItemSkuListener::class);

	}//end registerPreSaveVetoes()

	/**
	 * Register a listener on OpenRegister's two pre-save events, create first, then update.
	 *
	 * The events are named by string so this compiles without OpenRegister installed.
	 *
	 * @param IRegistrationContext $context  The registration context.
	 * @param class-string         $listener The listener class.
	 *
	 * @return void
	 */
	private static function registerPreSave(IRegistrationContext $context, string $listener): void {
		foreach (['OCA\\OpenRegister\\Event\\ObjectCreatingEvent', 'OCA\\OpenRegister\\Event\\ObjectUpdatingEvent'] as $preSaveEvent) {
			$context->registerEventListener(
				event: $preSaveEvent,
				listener: $listener
			);
		}
	}//end registerPreSave()

	/**
	 * Subscribe the listeners that only hear objects of some schemas.
	 *
	 * @param IEventDispatcher     $dispatcher The live event dispatcher
	 * @param LoggerInterface|null $logger     Logs a listener that falls back to an unfiltered registration
	 *
	 * @return void
	 *
	 * @spec exclude Structural composition root, no functional requirement.
	 */
	public function subscribe(IEventDispatcher $dispatcher, ?LoggerInterface $logger = null): void {
		$this->fallbackLogger = $logger;

		// Bookings-confirm-flow REQ-BCF-001/010 — issue a ConfirmationToken
		// + dispatch the confirmation email when a new Appointment record is
		// created with status `pending_confirmation` (customer self-service).
		// Admin-created bookings start `confirmed` and the listener ignores
		// them. Idempotent: OR fires the event once per saveObject.
		//
		// Interest declared up front: `isAppointmentSchema()` accepts
		// `appointment` or `…/appointment`, i.e. exactly the `Appointment`
		// schema slug. No register is declared — every register slug in this
		// app comes from deployment configuration.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: AppointmentCreatedListener::class,
			schemas: ['Appointment']
		);

		// Every saved supplier invoice gets its duplicate and IBAN warnings
		// (purchasing-supplier-invoice-intake REQ-PSII-003/004).
		$this->registerFilteredObjectWriteListener(
			dispatcher: $dispatcher,
			listener: SupplierInvoiceWarningListener::class,
			schemas: ['SupplierInvoice']
		);

		// --- gate-57 region: ContractObligation task trigger (REQ-CDC-005).
		// The bridge shipped, its trigger never did — see
		// ContractObligationTaskListener's docblock for the rationale and the
		// re-entry guard its own write-back depends on.
		$this->registerFilteredObjectWriteListener(
			dispatcher: $dispatcher,
			listener: ContractObligationTaskListener::class,
			schemas: ['ContractObligation']
		);
		// --- end gate-57 region ---
		// tax-investment-deduction-claims REQ-IDC-001: an active fixed asset
		// gets its investment deduction eligibility recorded.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: InvestmentAssetListener::class,
			schemas: ['FixedAsset']
		);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: InvestmentAssetListener::class,
			schemas: ['FixedAsset']
		);

		// IFRS-16 lease schedule trigger (revive-lease-capabilities,
		// shillinq#446). When a LeaseContract is created already `active` or is
		// updated across the `draft → active` edge, materialise its
		// amortization schedule. OR has no lifecycle action executor and the
		// lease's list-form transitions block ObjectTransitionedEvent
		// (design D1), so the executing trigger is the create/update event
		// dispatched by MagicMapper on the generic lease CRUD save path.
		//
		// Interest declared up front: the handler's own
		// `isLeaseContractSchema()` accepts `leasecontract` or
		// `…/leasecontract`, i.e. exactly the `LeaseContract` schema slug.
		// ledger-multi-administration REQ-LMA-005: a template saved with a
		// higher version queues the sync of the administrations following it.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: ChartTemplateVersionListener::class,
			schemas: ['AdministrationTemplate']
		);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: LeaseActivationListener::class,
			schemas: ['LeaseContract']
		);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: LeaseActivationListener::class,
			schemas: ['LeaseContract']
		);

		// Revive-gl-tax-capabilities (shillinq#446) REQ-GLTAX-004 — the
		// missing OSS-VAT distribution check.
		// OssPaymentReconciliation::reconcileDistribution() (REQ-OSS-008) is
		// the only control that catches the Belastingdienst distributing a
		// consolidated EU-VAT payment differently from what was declared, and
		// it had zero callers. An OssPayment carries the confirmed
		// per-country distribution, so its creation is the trigger: the
		// listener reconciles it against the linked OssReturn and drives the
		// record to `reconciled` or `discrepancy` (both declared transitions
		// out of `pending`). Fail-soft.
		//
		// Interest declared up front: the handler compares the normalised
		// schema against `osspayment` / `oss-payment`, so both spellings are
		// declared (the hyphenated one is unused here; declaring it is
		// over-inclusive and therefore fail-safe where it is seeded).
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: OssPaymentReconciliationListener::class,
			schemas: ['OssPayment', 'oss-payment']
		);

		// Bookings-pipelinq-customer-bridge slice 07 — publish a
		// `booking.created` event to pipelinq's klantbeeld-360 timeline (the
		// TimelineRetryQueue / PipelinqAdminNotifier bindings this listener
		// uses are registered in register()).
		//
		// Interest declared up front: the handler's own
		// `isAppointmentSchema()` mirrors AppointmentCreatedListener's and
		// accepts `appointment` or `…/appointment`.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: BookingCreatedTimelinePublishListener::class,
			schemas: ['Appointment']
		);

		// Bookkeeping-waterschappen-bbv-variant slice 08 — invalidate the
		// BBV-compliance cache when a GL transaction header or line is
		// created or updated. The slice-02 x-openregister-aggregations
		// block on BBVProgramme materialises totalBudget / ytdSpend /
		// utilization / complianceStatus over those very lines, and
		// ComplianceService caches the per-programme envelope for 1h
		// (REQ-BBVW-006). The listener drops the cache namespace so the
		// next dashboard render repopulates from the engine. Fail-soft:
		// a cache hiccup never blocks a GL write (giant D3).
		//
		// Interest declared up front: the declared slugs are the listener's own
		// WATCHED_SCHEMAS constant verbatim. `GLTransactionLine` resolves to
		// nothing on the reference instance but is declared anyway because the
		// guard names it — over-inclusion is fail-safe.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: GLTransactionComplianceCacheListener::class,
			schemas: ['GLTransaction', 'GLLine', 'GLTransactionLine']
		);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: GLTransactionComplianceCacheListener::class,
			schemas: ['GLTransaction', 'GLLine', 'GLTransactionLine']
		);

		// Bookkeeping-innovatiebox-administratie — record a row on the
		// subject's OpenRegister audit trail per relevant transition on the
		// three innovatiebox subject schemas (NexusCalculation,
		// IBProfitAttribution, CarryForwardLoss). Captures *.created,
		// IBProfitAttribution.finalized (vso_locked: false -> true) and
		// IBProfitAttribution.amendment_attempt_blocked when an update
		// arrives on a VSO-locked year (REQ-IBA-008). Tasks 5.1-5.3.
		// Fail-soft: the listener never bubbles an error into OR's write
		// path; a logging failure becomes a Psr warning.
		//
		// Interest declared up front: the three slugs are the listener's own
		// SCHEMA_NEXUS / SCHEMA_PROFIT / SCHEMA_LOSS constants.
		$this->registerFilteredObjectWriteListener(
			dispatcher: $dispatcher,
			listener: InnovatieboxAuditTrailListener::class,
			schemas: ['NexusCalculation', 'IBProfitAttribution', 'CarryForwardLoss']
		);

		// A change to a profit attribution of a VSO-locked year is refused before it
		// is saved, and the refused attempt goes to the attribution's audit trail
		// (REQ-IBA-008).
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatingEvent::class,
			listener: VsoLockedProfitAttributionListener::class,
			schemas: ['IBProfitAttribution']
		);

		// Bookkeeping-reconciliation-reports (T4) — REQ-REC-010. Interest
		// declared on the create path only: the handler requires
		// `strcasecmp($schema, 'ReconciliationMatch') === 0`. The
		// ObjectTransitionedEvent registration in register() stays global —
		// this change deliberately narrows only the create/update firehose.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: ReconciliationMatchToReportListener::class,
			schemas: ['ReconciliationMatch']
		);

		// Bookkeeping-tenderned-integratie Task 5.1 — interest declared on the
		// create path: `isAanbestedingSchema()` resolves to the
		// `TenderNedProcurement` schema, the same slug the handler writes back
		// with `->setSchema('TenderNedProcurement')`. The
		// ObjectTransitionedEvent registration in register() stays global.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: TenderNedAwardDetectedListener::class,
			schemas: ['TenderNedProcurement']
		);

		// Bookkeeping-tenderned-integratie Task 5.2 — interest declared on the
		// create path: `isCommitmentSchema()` resolves to the `Commitment`
		// schema, the same slug TenderNedAwardDetectedListener writes with
		// `->setSchema(…)`. The ObjectTransitionedEvent registration in
		// register() stays global.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: CommitmentTransitionListener::class,
			schemas: ['Commitment']
		);

		$this->subscribeWebshopOrders(dispatcher: $dispatcher);
		$this->subscribeSignedContracts(dispatcher: $dispatcher);
	}//end subscribe()

	/**
	 * Subscribe the web shop order listener.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher
	 *
	 * @return void
	 *
	 * @spec exclude Structural composition root, no functional requirement.
	 */
	private function subscribeWebshopOrders(IEventDispatcher $dispatcher): void {
		// Sales-webshop-orders REQ-SWO-001: a saved WebshopOrder that waits
		// for its invoice is invoiced, marked duplicate or refused.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: WebshopOrderListener::class,
			schemas: ['WebshopOrder']
		);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: WebshopOrderListener::class,
			schemas: ['WebshopOrder']
		);
	}//end subscribeWebshopOrders()

	/**
	 * Subscribe the listener that bills a signed pipelinq contract.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher
	 *
	 * @return void
	 *
	 * @spec exclude Structural composition root, no functional requirement.
	 */
	private function subscribeSignedContracts(IEventDispatcher $dispatcher): void {
		// Contract flow: a signed quote's pipelinq contract gets its signing
		// invoices. Narrowed on the schema; the listener checks the register.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: SignedContractBillingListener::class,
			schemas: [SignedContractBillingListener::SOURCE_SCHEMA]
		);
	}//end subscribeSignedContracts()
}//end class
