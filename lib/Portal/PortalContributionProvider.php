<?php

/**
 * Shillinq Portal Contribution Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shillinq's Wave-1 contribution to the shared Portaliq external portal
 * (hydra ADR-046 + 2026-07-06 amendment, contribution contract v2). Portaliq
 * — the one shared external portal for people WITHOUT Nextcloud accounts —
 * discovers this class by convention FQCN
 * (`OCA\{App}\Portal\PortalContributionProvider`) and duck-types it via
 * method_exists(), never instanceof. Therefore this class is deliberately
 * PLAIN: no portaliq imports, no `implements` clause, no info.xml dependency,
 * no constructor dependencies. Without portaliq installed it is inert and the
 * app behaves exactly as before (amendment A1).
 *
 * Shillinq contributes to TWO audiences: `customer` (invoices, quotes,
 * orders, contracts) and `supplier` (purchase orders, supplier invoices).
 * Every collection is read-only and scoped by a verified UUID domain
 * reference on the row, matched against a shillinq-namespaced claim
 * (claims.shillinq.customerId / claims.shillinq.supplierId /
 * claims.shillinq.customerMasterId) — never a Nextcloud user id (externals
 * have no NC account by premise). The verified scoping map is documented in
 * the change design.md.
 *
 * Wave 2 (customer-invoice-portal-wave2) lifts the Wave-1 customer-side
 * exclusion of ARInvoice and PaymentRequest: debtors can now see and pay their
 * own AR invoices. AR invoices are scoped by ARInvoice.customerId — the
 * CustomerMaster OBJECT UUID (base schema: `format: uuid`, `$ref:
 * CustomerMaster`, `inversedBy: invoices`) — matched against the new
 * claims.shillinq.customerMasterId claim. Because the CustomerMaster object
 * UUID is globally unique (unlike the per-administration customer CODE the
 * Wave-1 design conservatively read from a stale fragment description), this
 * cannot collide across administrations. PaymentRequest carries no customer
 * property, so it is reached through a one-hop reverse `via` join through
 * ARInvoice.customerId (contract v2.2, `match: 'scopeField'`): a payment
 * request is visible only when its ARInvoice belongs to the subject's
 * CustomerMaster. Dunning is surfaced read-only as the ARInvoice.dunning
 * summary group (no separate DunningRun collection — that carries recipient
 * PII). Still excluded: goods receipts, AP/vendor dunning; see design.md.
 *
 * portal-payment-initiation adds the write leg: a `pay` `endpoint-forward`
 * action (contract v2, A6) forwarded server-to-server to
 * `PortalPaymentInitiationController`, referenced as a `rowAction` on the
 * open-invoice rows of `salesInvoices` / `paymentRequests` so portaliq renders
 * a per-row pay-now control. The action itself is pure data (no I/O) — the
 * imperative ownership + PSP work lives entirely in the receiver
 * (`PortalPaymentSessionService`), keeping this provider plain/dependency-free
 * (ADR-046 A1). `confirmationSummary` (written by `PaymentReconciliationService`
 * on settlement) joins the `paymentRequests` field whitelist so the debtor
 * reads a plain-language receipt through the existing read-only collection.
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-contribution/tasks.md#task-1
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-006)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

use OCA\Shillinq\Controller\PortalJourneyPaymentStepController;
use OCP\L10N\IFactory;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Declares what an external portal subject may see in Shillinq's books.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks): per audience, the OpenRegister collections portaliq may read on
 * the subject's behalf, each scoped by a UUID domain-reference property
 * (`scopeField`) matched against a shillinq claim (`scopeClaim`, bare name =
 * own app namespace). All subject identity (subjectRef, audience,
 * organisation, trust) is derived server-side by portaliq's auth edge and
 * MUST never be trusted from the client (ADR-005). Rows also carry
 * administrationId — shillinq-internal multi-administration tenancy — which
 * is NOT a portal boundary and is never used as a scopeField here; portaliq's
 * per-row organisation check only applies when rows carry `organisation`,
 * which shillinq rows do not.
 *
 * No create/endpoint actions ship in Wave 1 (read-only manifest); collections
 * stay at default (low) trust until the eHerkenning broker lands, after which
 * the financial collections move to minTrust `substantial` (Wave 2).
 *
 * portal-payment-initiation adds exactly one `endpoint-forward` action (`pay`)
 * on the `customer` manifest, referenced as a `rowAction` on the open-invoice
 * rows of `salesInvoices` / `paymentRequests` (REQ-SPPI-006). `supplier` /
 * `accountant` manifests keep empty `actions` — the write leg is customer-only.
 *
 * @spec openspec/changes/portal-contribution/tasks.md#task-1
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-006)
 *
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Pre-existing debt (issue
 *     #506): deferred pending a dedicated refactor.
 */
class PortalContributionProvider {
	/**
	 * Constructor. Every dependency is optional, so `new PortalContributionProvider()`
	 * stays plain data (in English) for every caller that only asks for the manifest.
	 *
	 * @param IFactory|null           $l10nFactory For shillinq's translator in the reader's language.
	 * @param ContainerInterface|null $container   Hands out OpenRegister's file service for an invoice's papers.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory=null,
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The papers a customer may open on one of her invoices (the `documents`
	 * provider of salesInvoices): the invoice's released files, such as the
	 * invoice as a pdf and a proof of payment. portaliq calls this only after
	 * it proved the invoice is hers.
	 *
	 * @param string $invoiceId The invoice.
	 *
	 * @return array<int, array<string, mixed>> `{id, title, kind, date, file, mimeType, size}` per paper.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-opens-the-papers-of-her-invoice-on-the-portal
	 */
	public function invoiceDocuments(string $invoiceId): array {
		return (new InvoiceDocuments(container: $this->container))->forInvoice(invoiceId: $invoiceId);
	}//end invoiceDocuments()

	/**
	 * The collections a parent sees: their own school contribution invoices
	 * and the payment requests on them (extracurricular-fee-to-shillinq).
	 *
	 * @var array<int, string>
	 */
	private const PARENT_COLLECTIONS = ['salesInvoices', 'paymentRequests'];

	/**
	 * The customer actions a parent keeps: pay. A contribution always has an
	 * invoice, so pay-request (a request without one) is not theirs.
	 *
	 * @var array<int, string>
	 */
	private const PARENT_ACTIONS = ['pay'];

	/**
	 * The collections an employer sees: the invoices billed to their
	 * organisation (an academy course booked for an employee) and the payment
	 * requests on them.
	 *
	 * @var array<int, string>
	 */
	private const EMPLOYER_COLLECTIONS = ['salesInvoices', 'paymentRequests'];

	/**
	 * The scope an employer reads and pays under: the KVK number of the
	 * company the verified eHerkenning session signs in for (portaliq
	 * `scope-by-the-session-company`, decision 29 Nov 2026).
	 *
	 * @var string
	 */
	private const COMPANY_SCOPE_CLAIM = 'session.kvk';

	/**
	 * Where an employer collection's row names its customer: an invoice in
	 * `customerId`, a raised payment request in `debtor.customerMasterId`.
	 *
	 * @var array<string, string>
	 */
	private const COMPANY_OWNER_FIELDS = [
		'salesInvoices' => 'customerId',
		'paymentRequests' => 'debtor.customerMasterId',
	];

	/**
	 * The parent-only `decline` action, "I will not pay", for a voluntary
	 * contribution (REQ-SCON-013).
	 *
	 * @var array<string, mixed>
	 */
	private const DECLINE_ACTION = [
		'id' => 'decline',
		// The name the Dutch reminder tells the parent to choose
		// (docudesk-templates.json, the voluntary reminder).
		'label' => 'I will not pay',
		'type' => 'endpoint-forward',
		'endpoint' => '/apps/shillinq/api/portal/contributions/decline',
		'method' => 'POST',
		'fields' => ['invoiceId'],
		'minTrust' => 'low',
	];

	/**
	 * The RecurringInvoiceProfile fields a customer reads (sales-cancellation REQ-SCX-003).
	 *
	 * @var array<int, string>
	 */
	private const SUBSCRIPTION_FIELDS = [
		'name',
		'status',
		'frequency',
		'startDate',
		'nextRunDate',
		'currency',
	];

	/**
	 * The ARInvoice fields a customer reads, in the list and on the detail card.
	 *
	 * @var array<int, string>
	 */
	private const SALES_INVOICE_FIELDS = [
		'invoiceNumber',
		'invoiceType',
		'invoiceDate',
		'dueDate',
		'currency',
		'grossAmount',
		'netAmount',
		'vatAmount',
		'invoiceLines',
		'lifecycleState',
		'sourceDocumentUri',
		'ublRef',
		'dunning',
		'paymentAccountId',
		'paymentAccountName',
	];

	/**
	 * The ARInvoice fields on the detail card, as board zuidwaard/PtInvoices
	 * reads them: the projection without the net and VAT amounts, which read
	 * under the lines as their totals, and without the invoice type and the
	 * currency, which read as raw codes ("standard", "EUR").
	 *
	 * @var array<int, string>
	 */
	private const SALES_INVOICE_DETAIL_FIELDS = [
		'invoiceNumber',
		'invoiceDate',
		'dueDate',
		'grossAmount',
		'invoiceLines',
		'lifecycleState',
		'sourceDocumentUri',
		'ublRef',
		'dunning',
	];

	/**
	 * The sums under the customer's invoice list: what she paid and what is
	 * still open, by the invoice's lifecycle state.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const INVOICE_SUMS = [
		[
			'label' => 'Paid so far',
			'field' => 'grossAmount',
			'where' => ['field' => 'lifecycleState', 'values' => ['paid']],
		],
		[
			'label' => 'Still to pay',
			'field' => 'grossAmount',
			'where' => ['field' => 'lifecycleState', 'values' => ['issued', 'overdue', 'disputed']],
		],
	];

	/**
	 * The sentence above the customer's invoice list: what is open, from the
	 * one open invoice or with their count, board zuidwaard/PtInvoices
	 * (portaliq's collection `lead`). Nothing is said with nothing open.
	 *
	 * @var array<string, mixed>
	 */
	private const INVOICE_LEAD = [
		'one' => 'One invoice is open: {grossAmount:currency}, invoice {invoiceNumber}, to pay before {dueDate:date}.',
		'many' => '{count} invoices are open.',
		'where' => ['field' => 'lifecycleState', 'values' => ['issued', 'overdue', 'disputed']],
	];

	/**
	 * The note under an open invoice's card: how to pay it by bank transfer
	 * yourself, from the invoice's own payment account (BT-84 / BT-85), board
	 * zuidwaard/PtInvoices (portaliq's `detailNotes`). portaliq leaves it out
	 * of an invoice without an account.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const INVOICE_TRANSFER_NOTE = [
		[
			'label' => 'Rather transfer it yourself?',
			'textTemplate' => 'Transfer {grossAmount:currency} to {paymentAccountId:iban} in the name of {paymentAccountName}, '
				. 'quoting {invoiceNumber}. A transfer shows as paid in this portal within two working days.',
			'where' => ['field' => 'lifecycleState', 'values' => ['issued', 'overdue']],
		],
	];

	/**
	 * The card under an open invoice's card that pays it: a heading, a line
	 * and one button carrying the amount, on the `pay` row action, board
	 * zuidwaard/PtInvoices 'Betalen' (portaliq's `detailAction`). No bank list:
	 * since iDEAL 2.0 the payer chooses the bank on the iDEAL page itself.
	 * portaliq shows it only where `pay` is offered (its rowWhen).
	 *
	 * @var array<string, string>
	 */
	private const INVOICE_PAY_CARD = [
		'action'         => 'pay',
		'label'          => 'Pay',
		'textTemplate'   => 'safely through iDEAL, you see the payment in this portal straight away',
		'buttonTemplate' => 'Pay {grossAmount:currency} with iDEAL',
	];

	/**
	 * An invoice's lines as a table with its totals on the detail card, board
	 * zuidwaard/PtInvoices (portaliq's `lines` field format); without it the
	 * lines read as one run of their raw parts.
	 *
	 * @var array<string, mixed>
	 */
	private const INVOICE_LINES_CONFIG = [
		// No heading over the table, as on the board.
		'label' => '',
		'format' => 'lines',
		'columns' => [
			['field' => 'itemName', 'label' => 'Description'],
			['field' => 'quantity', 'label' => 'Quantity', 'render' => 'number'],
			['field' => 'netPrice', 'label' => 'Price', 'render' => 'currency'],
			['field' => 'netAmount', 'label' => 'Amount', 'render' => 'currency'],
		],
		'totals' => [
			['field' => 'netAmount', 'label' => 'Subtotal', 'render' => 'currency'],
			['field' => 'vatAmount', 'label' => 'VAT', 'render' => 'currency'],
			['field' => 'grossAmount', 'label' => 'Total', 'render' => 'currency', 'emphasis' => true],
		],
	];

	/**
	 * The lifecycle states of an invoice that was sent to the customer; the
	 * drafts and the invoices waiting for approval stay inside.
	 *
	 * @var array<int, string>
	 */
	private const ISSUED_INVOICE_STATES = ['issued', 'overdue', 'disputed', 'paid', 'written-off', 'cancelled', 'declined'];

	/**
	 * One card with the papers of the paid invoices beside the list: the
	 * proof of payment and the invoice as a pdf (board zuidwaard/PtInvoices).
	 *
	 * @var array<string, mixed>
	 */
	private const PAID_INVOICE_PAPERS = [
		'type' => 'documents',
		'collection' => 'salesInvoices',
		'label' => 'Proofs of payment',
		'eachRecord' => true,
		'together' => true,
		'rowWhen' => ['field' => 'lifecycleState', 'in' => ['paid']],
	];

	/**
	 * An invoice's lifecycle state in the customer's words.
	 *
	 * @var array<string, string>
	 */
	private const INVOICE_STATE_LABELS = [
		'draft' => 'Draft',
		'awaiting-approval' => 'Draft',
		'approved' => 'Draft',
		'issued' => 'Unpaid',
		'overdue' => 'Late',
		'disputed' => 'Being handled',
		'paid' => 'Paid',
		'written-off' => 'Written off',
		'cancelled' => 'No longer due',
		'declined' => 'Turned down',
	];

	/**
	 * An invoice row's sub line on the overview (portaliq's rows `subtitleTemplate`).
	 *
	 * @var string
	 */
	private const INVOICE_ROW_LINE = 'invoice {invoiceNumber} · {invoiceDate} · pay before {dueDate}';

	/**
	 * The sub line of an invoice nobody has to pay any more: no due date.
	 *
	 * @var string
	 */
	private const INVOICE_ROW_LINE_SETTLED = 'invoice {invoiceNumber} · {invoiceDate}';

	/**
	 * The lifecycle states of an invoice that asks for no payment.
	 *
	 * @var array<int, string>
	 */
	private const INVOICE_SETTLED_STATES = ['paid', 'written-off', 'cancelled', 'declined'];

	/**
	 * How much weight each state's pill carries: open asks for her, paid is done.
	 *
	 * @var array<string, string>
	 */
	private const INVOICE_STATE_TONES = [
		'issued' => 'warning',
		'overdue' => 'error',
		'disputed' => 'warning',
		'paid' => 'success',
	];

	/**
	 * The PaymentRequest fields a customer reads on an invoice's payment request, in the list and on the detail card.
	 *
	 * @var array<int, string>
	 */
	private const PAYMENT_REQUEST_FIELDS = [
		'invoiceReference',
		'amount',
		'currency',
		'paymentGateway',
		'state',
		'paymentLink',
		'expiresAt',
		'capturedAt',
		'failureReason',
		'confirmationSummary',
	];

	/**
	 * The PaymentRequest fields a customer reads on a request without an invoice, in the list and on the detail card.
	 *
	 * @var array<int, string>
	 */
	private const REQUEST_PAYMENT_FIELDS = [
		'description',
		'requestType',
		'amount',
		'currency',
		'state',
		'dueAt',
		'legalBasis',
		'paymentLink',
		'capturedAt',
		'failureReason',
		'confirmationSummary',
	];

	/**
	 * The amount column of a payment request list.
	 *
	 * @var array<string, string>
	 */
	private const AMOUNT_COLUMN = [
		'field' => 'amount',
		'label' => 'Amount',
		'render' => 'currency',
	];

	/**
	 * The status column of a payment request list.
	 *
	 * @var array<string, string>
	 */
	private const STATE_COLUMN = [
		'field' => 'state',
		'label' => 'Status',
		'render' => 'badge',
	];

	/**
	 * The customer (AR-side) manifest; customerManifest() documents every collection and the pay action.
	 *
	 * @var array<string, mixed>
	 */
	/**
	 * How Zuidwaard reaches the customer: the name, e-mail address, phone,
	 * how she is best reached, address and language on her own debtor record, read by its id from the
	 * customerMasterId claim (board zuidwaard/PtAccount 'Contact').
	 *
	 * @var array<string, mixed>
	 */
	private const CONTACT_COLLECTION = [
		'id' => 'myContact',
		'register' => 'shillinq',
		'schema' => 'CustomerMaster',
		'scopeField' => 'id',
		'scopeClaim' => 'customerMasterId',
		'label' => 'Contact details',
		'listable' => false,
		'fields' => ['legalName', 'email', 'telephone', 'contactPreference', 'address', 'language'],
		'rowActions' => ['contactEdit'],
		'fieldConfigs' => [
			'legalName' => ['label' => 'Name'],
			'email' => ['label' => 'Email address'],
			'telephone' => ['label' => 'Telephone'],
			'contactPreference' => ['label' => 'Best reached'],
			'address' => [
				'label' => 'Address',
				'format' => 'address',
			],
			'language' => [
				'label' => 'Language',
				'valueLabels' => [
					'nl' => 'Dutch',
					'en' => 'English',
					'de' => 'German',
					'fr' => 'French',
				],
			],
		],
	];

	/**
	 * 'Wijzigen' on Contact (board zuidwaard/PtAccount): the customer changes
	 * her phone number and how she is best reached on her own debtor record.
	 * Name, e-mail address, address and language stay with Zuidwaard: the
	 * e-mail address is where her sign-in link goes, which only staff or a
	 * substantial session may change (portaliq security review H2).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const CONTACT_ACTIONS = [
		[
			'id' => 'contactEdit',
			'type' => 'update',
			'label' => 'Change contact details',
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'id',
			'scopeClaim' => 'customerMasterId',
			'minTrust' => 'low',
			'fields' => ['telephone', 'contactPreference'],
			'fieldConfigs' => [
				'telephone' => ['label' => 'Telephone'],
				'contactPreference' => ['label' => 'Best reached'],
			],
		],
	];

	/**
	 * Since when she is a customer and her customer number: her own debtor
	 * record, read by its id from the customerMasterId claim, and only those
	 * two fields (board zuidwaard/PtAccount, the line under Mijn gegevens).
	 *
	 * @var array<string, mixed>
	 */
	private const CUSTOMER_LINE_COLLECTION = [
		'id' => 'myCustomerLine',
		'register' => 'shillinq',
		'schema' => 'CustomerMaster',
		'scopeField' => 'id',
		'scopeClaim' => 'customerMasterId',
		'label' => 'Customer number',
		'listable' => false,
		'fields' => ['customerSince', 'customerNumber'],
	];

	/**
	 * How the customer pays and gets invoices: her own debtor record, read by
	 * its id from the customerMasterId claim, and only the three fields the
	 * portal shows (board zuidwaard/PtAccount 'Betalen en facturen'). The
	 * refund account reads in groups of four with the name on it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-refund-account-reads-as-the-board/tasks.md#task-1
	 *
	 * @var array<string, mixed>
	 */
	private const BILLING_COLLECTION = [
		'id' => 'myBilling',
		'register' => 'shillinq',
		'schema' => 'CustomerMaster',
		'scopeField' => 'id',
		'scopeClaim' => 'customerMasterId',
		'label' => 'Payment and invoices',
		'listable' => false,
		'fields' => ['deliveryMethod', 'iban', 'ibanHolder', 'paymentTermDays'],
		// The holder only fills the account's line; it is no row of its own.
		'detail' => ['fields' => ['deliveryMethod', 'iban', 'paymentTermDays']],
		'fieldConfigs' => [
			'deliveryMethod' => [
				'label' => 'You receive invoices',
				'valueLabels' => [
					'email' => 'in this portal and by e-mail, as a PDF',
					'peppol' => 'in this portal and through Peppol',
					'post' => 'in this portal and by post',
					'none' => 'in this portal',
				],
			],
			'iban' => [
				'label' => 'Account for refunds',
				'format' => 'iban',
				'template' => '{value} · {ibanHolder}',
			],
			'paymentTermDays' => [
				'label' => 'Payment term',
				'template' => '{value} days · iDEAL or bank transfer',
			],
		],
	];

	/**
	 * What the customer allowed Zuidwaard: her own CustomerConsent objects,
	 * scoped by the customerMasterId claim, as rows with a state pill and the
	 * switch for a consent she turns on and off herself (board
	 * zuidwaard/PtAccount 'Machtigingen en toestemmingen').
	 *
	 * @var array<string, mixed>
	 */
	private const CONSENTS_COLLECTION = [
		'id' => 'myConsents',
		'register' => 'shillinq',
		'schema' => 'CustomerConsent',
		'scopeField' => 'customerId',
		'scopeClaim' => 'customerMasterId',
		'label' => 'Permissions and consents',
		'listable' => false,
		'fields' => ['title', 'description', 'kind', 'state'],
		'rowActions' => ['consentOn', 'consentOff'],
		'fieldConfigs' => [
			'state' => [
				'valueLabels' => [
					'on' => 'On',
					'off' => 'Off',
					'signed' => 'Signed',
					'withdrawn' => 'Withdrawn',
				],
			],
		],
	];

	/**
	 * The two switches of a consent: each writes only `state`, to the value
	 * the server sets, and only on a switchable consent in the other state.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const CONSENT_ACTIONS = [
		[
			'id' => 'consentOn',
			'type' => 'update',
			'label' => 'Turn on',
			'register' => 'shillinq',
			'schema' => 'CustomerConsent',
			'scopeField' => 'customerId',
			'scopeClaim' => 'customerMasterId',
			'minTrust' => 'low',
			'fields' => ['state'],
			'set' => ['state' => 'on'],
			'rowWhen' => [
				'field' => 'state',
				'in' => ['off'],
			],
		],
		[
			'id' => 'consentOff',
			'type' => 'update',
			'label' => 'Turn off',
			'register' => 'shillinq',
			'schema' => 'CustomerConsent',
			'scopeField' => 'customerId',
			'scopeClaim' => 'customerMasterId',
			'minTrust' => 'low',
			'fields' => ['state'],
			'set' => ['state' => 'off'],
			'rowWhen' => [
				'field' => 'state',
				'in' => ['on'],
			],
		],
	];

	private const CUSTOMER_MANIFEST = [
		'label' => 'Orders and invoices',
		'collections' => [
			[
				'id' => 'invoices',
				'register' => 'shillinq',
				'schema' => 'Invoice',
				'scopeField' => 'customerReference',
				'scopeClaim' => 'customerId',
				'label' => 'My invoices',
				'listable' => true,
			],
			[
				'id' => 'projectInvoices',
				'register' => 'shillinq',
				'schema' => 'BillableInvoice',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerId',
				'label' => 'My project invoices',
				'listable' => true,
			],
			[
				'id' => 'quotes',
				'register' => 'shillinq',
				'schema' => 'Quote',
				'scopeField' => 'customerReference',
				'scopeClaim' => 'customerId',
				'label' => 'My quotes',
				'listable' => true,
			],
			[
				'id' => 'salesOrders',
				'register' => 'shillinq',
				'schema' => 'SalesOrder',
				'scopeField' => 'customerReference',
				'scopeClaim' => 'customerId',
				'label' => 'My orders',
				'listable' => true,
			],
			[
				'id' => 'contracts',
				'register' => 'shillinq',
				'schema' => 'RevenueContract',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerId',
				'label' => 'My contracts',
				'listable' => true,
			],
			[
				'id' => 'salesInvoices',
				'register' => 'shillinq',
				'schema' => 'ARInvoice',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerMasterId',
				// Only an invoice that was sent: never a draft or one waiting for
				// approval (portaliq reads a list filter as one of its values).
				'filter' => ['lifecycleState' => self::ISSUED_INVOICE_STATES],
				'label' => 'My bills',
				'listable' => true,
				'rowAction' => 'pay',
				// ARInvoice's declared names: the amounts, lines, status and UBL
				// reference were listed as totalAmount, taxAmount, lines, state and
				// ublXml, which carry nothing (REQ-SPPI-007).
				'fields' => self::SALES_INVOICE_FIELDS,
				'columns' => [
					[
						'field' => 'invoiceNumber',
						'label' => 'Invoice',
						'render' => 'text',
					],
					[
						'field' => 'invoiceDate',
						'label' => 'Date',
						'render' => 'date',
					],
					[
						'field' => 'dueDate',
						'label' => 'Due date',
						'render' => 'date',
					],
					[
						'field' => 'grossAmount',
						'label' => 'Amount',
						'render' => 'currency',
					],
					[
						'field' => 'lifecycleState',
						'label' => 'Status',
						'render' => 'badge',
					],
				],
				// The amounts under the lines read as the lines table's totals.
				'detail' => [
					'layout' => 'card',
					'fields' => self::SALES_INVOICE_DETAIL_FIELDS,
				],
				'fieldConfigs' => [
					'lifecycleState' => ['valueLabels' => self::INVOICE_STATE_LABELS],
					'invoiceLines' => self::INVOICE_LINES_CONFIG,
				],
				// What is paid and what is still to pay, under the list (board
				// zuidwaard/PtInvoices; portaliq's collection `sums`).
				'sums' => self::INVOICE_SUMS,
				// What is open, above the list.
				'lead' => self::INVOICE_LEAD,
				// How to transfer an open invoice yourself, under its card.
				'detailNotes' => self::INVOICE_TRANSFER_NOTE,
				// Pay it through iDEAL, as a card of its own under its card.
				'detailAction' => self::INVOICE_PAY_CARD,
				// The invoice's released papers (the pdf, a proof of payment),
				// under its card on the invoices page.
				'documents' => [
					'label' => 'Documents',
					'provider' => 'invoiceDocuments',
				],
				'defaultSort' => [
					'field' => 'invoiceDate',
					'direction' => 'desc',
				],
			],
			[
				'id' => 'paymentRequests',
				'register' => 'shillinq',
				'schema' => 'PaymentRequest',
				'scopeField' => 'invoiceReference',
				'scopeClaim' => 'customerMasterId',
				'via' => [
					'register' => 'shillinq',
					'schema' => 'ARInvoice',
					'scopeField' => 'customerId',
					'targetField' => 'id',
					'match' => 'scopeField',
				],
				'label' => 'Pay my invoices',
				'listable' => true,
				// No row action: pay forwards the row id as invoiceId, and a
				// row here is a payment request. Its invoice is paid from
				// salesInvoices (REQ-SPPI-009).
				'fields' => self::PAYMENT_REQUEST_FIELDS,
				'columns' => [
					[
						'field' => 'invoiceReference',
						'label' => 'Invoice',
						'render' => 'text',
					],
					self::AMOUNT_COLUMN,
					self::STATE_COLUMN,
					[
						'field' => 'paymentLink',
						'label' => 'Pay now',
						'render' => 'link',
					],
				],
				'detail' => [
					'layout' => 'card',
					'fields' => self::PAYMENT_REQUEST_FIELDS,
				],
				'defaultSort' => [
					'field' => 'expiresAt',
					'direction' => 'desc',
				],
			],
			// A payment request that stands without an invoice (leges on a
			// case, a dwangsom, a deposit) is scoped by its own customerId,
			// stamped from its debtor, because the invoice join above cannot
			// reach it (REQ-SOPR-005, REQ-SPPI-008). Paid from its row with
			// pay-request, which charges the request's own amount.
			[
				'id' => 'requestPayments',
				'register' => 'shillinq',
				'schema' => 'PaymentRequest',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerMasterId',
				'label' => 'My payment requests',
				'listable' => true,
				'rowAction' => 'pay-request',
				'fields' => self::REQUEST_PAYMENT_FIELDS,
				'columns' => [
					[
						'field' => 'description',
						'label' => 'What for',
						'render' => 'text',
					],
					self::AMOUNT_COLUMN,
					[
						'field' => 'dueAt',
						'label' => 'Due date',
						'render' => 'date',
					],
					self::STATE_COLUMN,
				],
				'detail' => [
					'layout' => 'card',
					'fields' => self::REQUEST_PAYMENT_FIELDS,
				],
				'defaultSort' => [
					'field' => 'dueAt',
					'direction' => 'desc',
				],
			],
			// The customer's own subscriptions (sales-cancellation REQ-SCX-003),
			// scoped on the CustomerMaster the profile bills. An active or
			// paused one can be ended from its row with cancel-subscription.
			[
				'id' => 'subscriptions',
				'register' => 'shillinq',
				'schema' => 'RecurringInvoiceProfile',
				'scopeField' => 'customerMasterId',
				'scopeClaim' => 'customerMasterId',
				'label' => 'My subscriptions',
				'listable' => true,
				'rowAction' => 'cancel-subscription',
				'fields' => self::SUBSCRIPTION_FIELDS,
				'columns' => [
					[
						'field' => 'name',
						'label' => 'Subscription',
						'render' => 'text',
					],
					[
						'field' => 'nextRunDate',
						'label' => 'Next invoice',
						'render' => 'date',
					],
					[
						'field' => 'status',
						'label' => 'Status',
						'render' => 'badge',
					],
				],
				'detail' => [
					'layout' => 'card',
					'fields' => self::SUBSCRIPTION_FIELDS,
				],
			],
		],
		// Portal-payment-initiation REQ-SPPI-006: exactly one endpoint-forward
		// action, forwarded server-to-server by portaliq to
		// PortalPaymentInitiationController (route declared in
		// appinfo/routes.php). minTrust tracks the AR surface — salesInvoices /
		// paymentRequests above declare no explicit minTrust (default 'low'), so
		// the action does not gate any tighter than the data it acts on; bump
		// both together if/when the AR surface moves to 'substantial' (Wave 2
		// note above).
		'actions' => [
			// The rowField and rowWhen keys make pay a per-row action in
			// portaliq (#805): the portal forwards the proven row id as invoiceId,
			// only for a row whose lifecycleState is one the receiver
			// accepts (PortalPaymentSessionService::PAYABLE_STATES). An
			// ARInvoice row has no `state` (REQ-SPPI-009).
			[
				'id' => 'pay',
				'label' => 'Pay now',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/payments/initiate',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'invoiceId',
				'rowWhen' => [
					'field' => 'lifecycleState',
					'in' => ['issued', 'partially-paid', 'overdue'],
				],
			],
			// The row action of requestPayments: portaliq forwards the
			// proven row id under rowField, only while the request is
			// pending (REQ-SPPI-008).
			[
				'id' => 'pay-request',
				'label' => 'Pay now',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/payments/initiate',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'paymentRequestId',
				'rowWhen' => [
					'field' => 'state',
					'in' => ['pending'],
				],
			],
			// The row action of subscriptions (sales-cancellation REQ-SCX-003):
			// portaliq forwards the proven row id as profileId, only while the
			// profile runs, with the reason the customer may give.
			[
				'id' => 'cancel-subscription',
				'label' => 'Cancel subscription',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/subscriptions/cancel',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'profileId',
				'rowWhen' => [
					'field' => 'status',
					'in' => ['active', 'paused'],
				],
				'fields' => ['reasonCode', 'reasonText'],
			],
			// The withdraw action (sales-cancellation REQ-SCX-004): portaliq
			// forwards the appointment id with a signed-in customer's
			// assertion, or, from its guest page, the token of the signed link
			// in the confirmation mail. Shillinq decides whether the booking is
			// still withdrawable and answers the reason when it is not.
			[
				'id' => 'withdraw',
				'label' => 'Withdraw from the contract here',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/withdrawals',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'appointmentId',
				'fields' => ['token'],
			],
		],
		'notifications' => [],
	];

	/**
	 * The resident's and the business's manifest: the leges payment step of a
	 * portal journey and the page where that leges is paid (leges-at-intake 2.2).
	 *
	 * `journeyPaymentStep` is an endpoint row action attached to the case
	 * collection of dossiq (portaliq REQ-WJE-004): portaliq's site asks it for
	 * the case a journey just wrote, proves the row under the resident's own
	 * case scope, and forwards the row id as `objectId` with the signed
	 * assertion. The endpoint names the subject's register and schema in its
	 * path; PortalJourneyPaymentStepController::SUBJECTS lists the same pair.
	 *
	 * @var array<string, mixed>
	 */
	private const APPLICANT_MANIFEST = [
		'label' => 'Fees',
		// The leges the resident's or business's own applications raised,
		// scoped by the request's portalSubject against the subject itself
		// (no scopeClaim: the scope value is the subjectRef, as on the case).
		// A required fee blocks the journey until it is paid here, from the
		// row with pay-request.
		'collections' => [
			[
				'id' => 'feePayments',
				'register' => 'shillinq',
				'schema' => 'PaymentRequest',
				'scopeField' => 'portalSubject',
				'label' => 'Payments',
				'listable' => true,
				'rowAction' => 'pay-request',
				'fields' => self::REQUEST_PAYMENT_FIELDS,
				'columns' => [
					[
						'field' => 'description',
						'label' => 'What for',
						'render' => 'text',
					],
					self::AMOUNT_COLUMN,
					self::STATE_COLUMN,
				],
				'detail' => [
					'layout' => 'card',
					'fields' => self::REQUEST_PAYMENT_FIELDS,
				],
			],
		],
		'actions' => [
			[
				'id' => 'journeyPaymentStep',
				'label' => 'Fees for this application',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/journey/payment-step/dossiq/case',
				'method' => 'POST',
				'minTrust' => 'low',
				// No fields: the step's open leges request is found by its
				// subject, so the resident is never asked anything.
				'rowField' => PortalJourneyPaymentStepController::ROW_FIELD,
				'attachTo' => [
					'app' => 'dossiq',
					'schema' => 'case',
				],
			],
			// The row action of feePayments: portaliq forwards the proven row
			// id, only while the request is pending; shillinq pays it only
			// when its portalSubject is the asserted subject.
			[
				'id' => 'pay-request',
				'label' => 'Pay now',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/payments/initiate',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'paymentRequestId',
				'rowWhen' => [
					'field' => 'state',
					'in' => ['pending'],
				],
			],
		],
		'notifications' => [],
	];

	/**
	 * The read-only supplier (AP-side) manifest; supplierManifest() documents the scoping.
	 *
	 * @var array<string, mixed>
	 */
	private const SUPPLIER_MANIFEST = [
		'label' => 'Assignments and invoices',
		'collections' => [
			[
				'id' => 'purchaseOrders',
				'register' => 'shillinq',
				'schema' => 'PurchaseOrder',
				'scopeField' => 'supplierId',
				'scopeClaim' => 'supplierId',
				'label' => 'Purchase orders',
				'listable' => true,
			],
			[
				'id' => 'supplierInvoices',
				'register' => 'shillinq',
				'schema' => 'SupplierInvoice',
				'scopeField' => 'supplierId',
				'scopeClaim' => 'supplierId',
				'label' => 'My invoices',
				'listable' => true,
			],
		],
		'actions' => [],
		'notifications' => [],
	];

	/**
	 * The read-only accountant manifest; accountantManifest() documents the scoping.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNTANT_MANIFEST = [
		'label' => 'Administration',
		'collections' => [
			[
				'id' => 'salesInvoices',
				'register' => 'shillinq',
				'schema' => 'ARInvoice',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'Sales invoices',
				'listable' => true,
			],
			[
				'id' => 'purchaseInvoices',
				'register' => 'shillinq',
				'schema' => 'SupplierInvoice',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'Purchase invoices',
				'listable' => true,
			],
			[
				'id' => 'journalEntries',
				'register' => 'shillinq',
				'schema' => 'JournalEntry',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'Journal entries',
				'listable' => true,
			],
			[
				'id' => 'generalLedger',
				'register' => 'shillinq',
				'schema' => 'GLTransaction',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'General ledger',
				'listable' => true,
			],
			[
				'id' => 'trialBalance',
				'register' => 'shillinq',
				'schema' => 'TrialBalance',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'Trial balance',
				'listable' => true,
			],
			[
				'id' => 'vatReturns',
				'register' => 'shillinq',
				'schema' => 'VatReturn',
				'scopeField' => 'administrationId',
				'scopeClaim' => 'accountantAdministrationId',
				'label' => 'VAT returns',
				'listable' => true,
			],
		],
		'actions' => [],
		'notifications' => [],
	];

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first; the audience vocabulary is
	 * an open string set. Shillinq serves the parties on both sides of its
	 * ledgers: customers (AR side) and suppliers (AP side).
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function getAudiences(): array {
		return [
			'customer',
			'supplier',
			'accountant',
			'parent',
			'employer',
			'citizen',
			'business',
		];

	}//end getAudiences()

	/**
	 * The single audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support. A v1 registry serves a
	 * single audience, so the primary (customer) surface is declared; the
	 * supplier surface then only exists on contract-v2 registries.
	 *
	 * @return string The audience identifier.
	 *
	 * @spec openspec/changes/portal-contribution/tasks.md#task-2
	 */
	public function getAudience(): string {
		return 'customer';
	}//end getAudience()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * The subject array is server-derived by portaliq (subjectRef UUID,
	 * audience, organisation, trust level low|substantial|high). Branches on
	 * `$subject['audience']` and returns null for any audience this app does
	 * not serve — fail-closed; the registry already filters by audience, but
	 * a provider must not rely on that. The customer manifest never contains
	 * supplier collections and vice versa (other parties' data stays out).
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return array<string, mixed>|null The manifest, or null when not contributing.
	 *
	 * @spec openspec/changes/portal-contribution/tasks.md#task-2
	 */
	public function getContribution(array $subject): ?array {
		$audience = $subject['audience'] ?? '';

		$manifest = match ($audience) {
			'customer' => $this->customerManifest(),
			'supplier' => $this->supplierManifest(),
			'accountant' => $this->accountantManifest(),
			'parent' => $this->parentManifest(),
			'employer' => $this->employerManifest(),
			'citizen', 'business' => self::APPLICANT_MANIFEST,
			default => null,
		};
		if ($manifest === null) {
			return null;
		}

		$manifest['pages'] = $this->pagesFor(collections: $manifest['collections'], group: (string)$manifest['label']);
		if ($audience === 'customer') {
			$manifest['pages'][] = $this->invoicesOnOverview(group: (string)$manifest['label']);
			$manifest['collections'][] = self::CUSTOMER_LINE_COLLECTION;
			$manifest['pages'][] = $this->customerLineOnDetails(group: (string)$manifest['label']);
			$manifest['collections'][] = self::CONTACT_COLLECTION;
			$manifest['actions'] = array_merge($manifest['actions'], self::CONTACT_ACTIONS);
			$manifest['pages'][] = $this->contactOnDetails(group: (string)$manifest['label']);
			$manifest['collections'][] = self::BILLING_COLLECTION;
			$manifest['pages'][] = $this->billingOnDetails(group: (string)$manifest['label']);
			$manifest['collections'][] = self::CONSENTS_COLLECTION;
			$manifest['actions'] = array_merge($manifest['actions'], self::CONSENT_ACTIONS);
			$manifest['pages'][] = $this->consentsOnDetails(group: (string)$manifest['label']);
		}

		return $this->inReadersLanguage(manifest: $manifest);
	}//end getContribution()

	/**
	 * The manifest with its words in the reader's language.
	 *
	 * The words are written in English, the catalogue's source language.
	 * portaliq forces the portal's language for the provider call, so the
	 * translator is resolved here, per call, and never in the constructor.
	 * Without a factory, or when it fails, the manifest stays in English.
	 *
	 * @param array<string, mixed> $manifest The manifest, words in English.
	 *
	 * @return array<string, mixed> The manifest in the reader's language.
	 *
	 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
	 */
	private function inReadersLanguage(array $manifest): array {
		if ($this->l10nFactory === null) {
			return $manifest;
		}

		try {
			$l10n = $this->l10nFactory->get('shillinq');
		} catch (Throwable) {
			return $manifest;
		}

		return (new PortalManifestWords(l10n: $l10n))->translate(manifest: $manifest);
	}//end inReadersLanguage()

	/**
	 * The customer's latest invoices as a card on the portal's overview.
	 *
	 * A `homeSection` page (portaliq's contract): its blocks follow the home
	 * page another app opens /mijn with, so a customer reads her invoices
	 * under her project without a second overview. Out of the menu; the full
	 * list stays on the salesInvoices page the card links to.
	 *
	 * @param string $group The menu heading of the customer's pages.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-reads-her-latest-invoices-on-the-portals-overview-req-spc-024
	 */
	private function invoicesOnOverview(string $group): array {
		return [
			'id' => 'invoicesOnOverview',
			'label' => 'Invoices on the overview',
			'group' => $group,
			'homeSection' => true,
			'menu' => false,
			'blocks' => [
				[
					'type' => 'collection',
					'collection' => 'salesInvoices',
					'label' => 'Invoices',
					'limit' => 3,
					'sort' => [
						'field' => 'invoiceDate',
						'direction' => 'desc',
					],
					'display' => 'rows',
					'titleFields' => ['invoiceNumber'],
					// Titled by what it is for, as the board draws it; an invoice
					// without lines keeps its number.
					'titleTemplate' => '{invoiceLines.0.itemName}',
					'amountField' => 'grossAmount',
					'statusField' => 'lifecycleState',
					'statusTones' => self::INVOICE_STATE_TONES,
					// The sub line as board zuidwaard/PtOverview draws it: an open
					// invoice says when to pay, a settled one only its date.
					'subtitleTemplate' => self::INVOICE_ROW_LINE,
					'subtitleTemplates' => array_fill_keys(self::INVOICE_SETTLED_STATES, self::INVOICE_ROW_LINE_SETTLED),
					'hideWhenEmpty' => true,
				],
				[
					'type' => 'cta',
					'page' => 'salesInvoices',
					'label' => 'All invoices',
				],
			],
		];
	}//end invoicesOnOverview()

	/**
	 * The line that opens the portal's details page: since when she is a
	 * customer and her customer number. A `detailsSection` page that leads
	 * (`detailsLead`), the record page of `myCustomerLine`; a sentence whose
	 * field is empty is left out by portaliq, so a debtor without either
	 * reads no line.
	 *
	 * @param string $group The menu heading of the customer's pages.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-reads-since-when-she-is-a-customer-and-her-customer-number
	 */
	private function customerLineOnDetails(string $group): array {
		return [
			'id' => 'customerLineOnDetails',
			'label' => 'Customer number',
			'group' => $group,
			'detailsSection' => true,
			'detailsLead' => true,
			'menu' => false,
			'record' => ['collection' => 'myCustomerLine'],
			'blocks' => [
				[
					'type' => 'richText',
					'template' => 'Customer since {customerSince} · customer number {customerNumber}',
					'months' => ['customerSince'],
				],
			],
		];
	}//end customerLineOnDetails()

	/**
	 * How Zuidwaard reaches the customer, on the portal's details page: a
	 * `detailsSection` page, the record page of `myContact`.
	 *
	 * @param string $group The menu heading of the customer's pages.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-reads-how-she-is-reached-on-her-details-page
	 */
	private function contactOnDetails(string $group): array {
		return [
			'id' => 'contactOnDetails',
			'label' => 'Contact details',
			'group' => $group,
			'detailsSection' => true,
			'menu' => false,
			'record' => ['collection' => 'myContact'],
			'blocks' => [
				[
					'type' => 'detail',
					'collection' => 'myContact',
					'label' => 'Contact details',
				],
			],
		];
	}//end contactOnDetails()

	/**
	 * How the customer pays and gets invoices, on the portal's details page.
	 *
	 * A `detailsSection` page (portaliq's contract): out of the menu, its block
	 * joins Mijn gegevens. The page is the record page of `myBilling`, so its
	 * one row opens in the detail card without a list above it.
	 *
	 * @param string $group The menu heading of the customer's pages.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-reads-how-she-pays-and-gets-invoices-on-her-details-page
	 */
	private function billingOnDetails(string $group): array {
		return [
			'id' => 'billingOnDetails',
			'label' => 'Payment and invoices',
			'group' => $group,
			'detailsSection' => true,
			'menu' => false,
			'record' => ['collection' => 'myBilling'],
			'blocks' => [
				[
					'type' => 'detail',
					'collection' => 'myBilling',
					'label' => 'Payment and invoices',
				],
			],
		];
	}//end billingOnDetails()

	/**
	 * What the customer allowed, on the portal's details page.
	 *
	 * A `detailsSection` page: her consents as rows, each with its state and,
	 * for one she switches herself, the switch to the other state.
	 *
	 * @param string $group The menu heading of the customer's pages.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-switches-her-consents-on-her-details-page
	 */
	private function consentsOnDetails(string $group): array {
		return [
			'id' => 'consentsOnDetails',
			'label' => 'Permissions and consents',
			'group' => $group,
			'detailsSection' => true,
			'menu' => false,
			'blocks' => [
				[
					'type' => 'collection',
					'collection' => 'myConsents',
					'label' => 'Permissions and consents',
					'display' => 'rows',
					'titleFields' => ['title'],
					'subtitleField' => 'description',
					'statusField' => 'state',
					// A consent she switches herself reads as a switch; the
					// signed mandate keeps its pill (portaliq rows-switch).
					'switchValues' => [
						'on' => 'on',
						'off' => 'off',
					],
					'statusTones' => [
						'on' => 'success',
						'signed' => 'success',
						'off' => 'neutral',
						'withdrawn' => 'neutral',
					],
					'hideWhenEmpty' => true,
				],
			],
		];
	}//end consentsOnDetails()

	/**
	 * One page per collection, under the audience's menu group.
	 *
	 * The pages portaliq would make when an app declares none (the list and
	 * the selected row; shillinq declares no create action), so the screens
	 * stay as they were. They are declared because only a declared page
	 * carries a `group`, the heading the site's menu shows above it instead of
	 * the app's name.
	 *
	 * @param array<int, array<string, mixed>> $collections The audience's collections.
	 * @param string                           $group       The menu heading.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 *
	 * @spec openspec/changes/portal-pages-in-dutch-groups/specs/portal-contribution/spec.md#requirement-every-portal-page-names-its-menu-group-in-dutch
	 */
	private function pagesFor(array $collections, string $group): array {
		$pages = [];
		// Every shillinq collection is listable, so every one gets a page.
		foreach ($collections as $collection) {
			$id     = (string)$collection['id'];
			$blocks = [
				['type' => 'collection', 'collection' => $id],
				['type' => 'detail', 'collection' => $id],
			];
			// A collection with papers lists those of the row its detail
			// shows, under the detail (portaliq documents-follow-the-detail-row).
			if (isset($collection['documents']) === true) {
				$blocks[] = [
					'type' => 'documents',
					'collection' => $id,
					'label' => (string)($collection['documents']['label'] ?? ''),
				];
			}

			// The papers of every paid invoice in one card, whichever invoice the
			// detail shows (board zuidwaard/PtInvoices 'Betaalbewijzen'; portaliq
			// documents-of-some-records-in-one-card).
			if ($id === 'salesInvoices' && isset($collection['documents']) === true) {
				$blocks[] = self::PAID_INVOICE_PAPERS;
			}

			$pages[] = [
				'id' => $id,
				'label' => (string)($collection['label'] ?? $id),
				'group' => $group,
				'blocks' => $blocks,
			];
		}

		return $pages;
	}//end pagesFor()

	/**
	 * The read-only customer (AR-side) manifest.
	 *
	 * The first five collections (Q2C: Invoice / BillableInvoice / Quote /
	 * SalesOrder / Contract) are scoped by a verified UUID domain reference to
	 * the customer record (Nextcloud contact / AR customer master) matched
	 * against claims.shillinq.customerId — unchanged from Wave 1.
	 *
	 * Wave 2 adds the AR sub-ledger surface the Wave-1 slice deferred:
	 *
	 * - `salesInvoices` (schema ARInvoice) — scoped by `customerId`, the
	 *   CustomerMaster OBJECT UUID (base schema declares it `format: uuid`,
	 *   `$ref: CustomerMaster`, `inversedBy: invoices`), matched against the
	 *   new bare-name claim `customerMasterId`. The CustomerMaster object UUID
	 *   is globally unique, so — unlike the per-administration customer CODE —
	 *   it cannot leak across administrations. A `fields` whitelist projects
	 *   the row to the customer-safe subset (invoice header, lines, artefact
	 *   URIs, the dunning summary group) and deliberately drops internal
	 *   accounting fields (glTransactionId, matchedBankLineId, the writeOff
	 *   bad-debt group, administrationId) so a debtor never sees them.
	 * - `paymentRequests` (schema PaymentRequest) — carries no customer
	 *   property, so it is reached through a one-hop reverse `via` join
	 *   through ARInvoice.customerId (contract v2.2, `match: 'scopeField'`):
	 *   the join collects the subject's own ARInvoice ids, then keeps only
	 *   PaymentRequests whose `invoiceReference` is in that set. `confirmationSummary`
	 *   (portal-payment-initiation, REQ-SPPI-005) joins the whitelist so a
	 *   settled request shows the debtor a plain-language receipt. The computed
	 *   `paymentLink` (OpenConnector hosted payment UI, short-lived signed
	 *   token; null unless state=pending) is the pay-now surface — clicking it
	 *   settles the invoice through the existing capture → matchPaid flow.
	 *
	 * Dunning is surfaced read-only via the ARInvoice.dunning summary group
	 * (currentStage / nextDunningDate / incassokosten / rente); the DunningRun
	 * schema itself stays excluded (recipient PII + rendered letters).
	 *
	 * portal-payment-initiation (REQ-SPPI-006) adds the write leg: a single
	 * `pay` `endpoint-forward` action, referenced as a `rowAction` on
	 * `salesInvoices` and `paymentRequests` so portaliq renders a per-row
	 * pay-now control. The action is pure declarative data (no I/O, no state)
	 * exactly like every other key on this manifest; the imperative ownership
	 * + PSP work is the receiver's job (`PortalPaymentInitiationController` /
	 * `PortalPaymentSessionService`).
	 *
	 * @return array<string, mixed> The customer manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function customerManifest(): array {
		return self::CUSTOMER_MANIFEST;
	}//end customerManifest()

	/**
	 * The parent manifest: a guardian's own school contribution invoices and
	 * their payment requests, with the `pay` action (REQ-SCON-010).
	 *
	 * Guardians sign in to the portal with audience `parent`, and until this
	 * manifest existed they saw no shillinq invoice at all. It reuses the
	 * customer's AR collections and scoping (the `customerMasterId` claim, which
	 * the contribution raise links) and adds the voluntary notice and the
	 * request's description.
	 * It also carries the `decline` action, "I will not pay", for a voluntary
	 * contribution.
	 *
	 * @return array<string, mixed> The parent manifest.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-010)
	 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-013)
	 * @spec openspec/changes/portal-pay-row-action-keys/specs/portal-payment-initiation/spec.md (REQ-SPPI-009)
	 */
	private function parentManifest(): array {
		$manifest = self::CUSTOMER_MANIFEST;

		$manifest['label'] = 'School contributions';
		$manifest['collections'] = $this->parentCollections(collections: $manifest['collections']);
		$manifest['actions'] = $this->parentActions(actions: $manifest['actions']);

		return $manifest;
	}//end parentManifest()

	/**
	 * The employer manifest: the invoices billed to the employer's
	 * organisation and the payment requests on them, with the `pay` action
	 * (REQ-SPC-023).
	 *
	 * An employer signs in with audience `employer` (learniq's academy
	 * bookings, billed through the contribution raise with the employer as the
	 * debtor). It reuses the customer's AR collections and their scoping on
	 * the `customerMasterId` claim the raise links, without the customer's
	 * quotes, orders and contracts and without the parent's voluntary notice.
	 *
	 * @return array<string, mixed> The employer manifest.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md (REQ-SPC-023)
	 */
	private function employerManifest(): array {
		$manifest = self::CUSTOMER_MANIFEST;

		$manifest['label'] = 'Invoices';
		$manifest['collections'] = array_map(
			[$this, 'companyScoped'],
			array_values(
				array_filter(
					$manifest['collections'],
					static fn (array $collection): bool => in_array($collection['id'], self::EMPLOYER_COLLECTIONS, true)
				)
			)
		);
		$manifest['actions'] = array_map(
			static fn (array $action): array => (['scopeClaim' => self::COMPANY_SCOPE_CLAIM] + $action),
			array_values(
				array_filter(
					$manifest['actions'],
					static fn (array $action): bool => in_array($action['id'], self::PARENT_ACTIONS, true)
				)
			)
		);

		return $manifest;
	}//end employerManifest()

	/**
	 * An employer collection scoped by the session's company: its rows'
	 * owner (COMPANY_OWNER_FIELDS) must be a customer whose `kvkNumber` is the KVK number of
	 * the eHerkenning session (portaliq `session.kvk`, one-hop join on
	 * CustomerMaster). A session without a company reads nothing.
	 *
	 * @param array<string, mixed> $collection The customer's collection.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/tasks.md#task-3-the-employers-invoices-follow-the-session-company
	 */
	private function companyScoped(array $collection): array {
		$collection['scopeField'] = self::COMPANY_OWNER_FIELDS[$collection['id']];
		$collection['scopeClaim'] = self::COMPANY_SCOPE_CLAIM;
		$collection['via'] = [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'kvkNumber',
			'targetField' => 'id',
			'match' => 'scopeField',
		];

		return $collection;
	}//end companyScoped()

	/**
	 * The customer collections a parent sees, reworded and re-fielded.
	 *
	 * @param array<int, array<string, mixed>> $collections The customer collections.
	 *
	 * @return array<int, array<string, mixed>> The parent collections.
	 */
	private function parentCollections(array $collections): array {
		$parent = [];
		foreach ($collections as $collection) {
			if (in_array($collection['id'], self::PARENT_COLLECTIONS, true) === true) {
				$parent[] = $this->forParents(collection: $collection);
			}
		}

		return $parent;
	}//end parentCollections()

	/**
	 * The customer actions a parent may use, plus "I will not pay".
	 *
	 * "I will not pay" answers the one reminder of a voluntary contribution
	 * and closes it without dunning (REQ-SCON-013). Parents only: the
	 * receiver refuses anything but the guardian's own open voluntary
	 * contribution, and a business customer has none.
	 *
	 * @param array<int, array<string, mixed>> $actions The customer actions.
	 *
	 * @return array<int, array<string, mixed>> The parent actions.
	 */
	private function parentActions(array $actions): array {
		$parent = array_values(
			array_filter(
				$actions,
				static fn (array $action): bool => in_array($action['id'], self::PARENT_ACTIONS, true)
			)
		);
		$parent[] = self::DECLINE_ACTION;

		return $parent;
	}//end parentActions()

	/**
	 * One customer AR collection, reworded and re-fielded for a parent.
	 *
	 * @param array<string, mixed> $collection The customer collection.
	 *
	 * @return array<string, mixed> The parent collection.
	 */
	private function forParents(array $collection): array {
		$extra = 'description';
		$collection['label'] = 'Pay my contributions';
		if ($collection['id'] === 'salesInvoices') {
			$extra = 'invoiceNote';
			$collection['label'] = 'My contributions';
			// Portaliq shows this field as a notice on the card and in the
			// confirm step: the voluntary sentence (portaliq #805, REQ-SPPI-009).
			$collection['noticeField'] = 'invoiceNote';
		}

		// The customer collections name ARInvoice's declared fields, so a
		// parent sees the same fields plus one (REQ-SPPI-007).
		$collection['fields'][] = $extra;
		$collection['detail']['fields'][] = $extra;

		return $collection;
	}//end forParents()

	/**
	 * The read-only supplier (AP-side) manifest.
	 *
	 * Both scopeFields are verified UUID references to the Payee (vendor)
	 * record, matched against claims.shillinq.supplierId. GoodsReceipt is
	 * deliberately absent (it carries no supplier reference at all) and
	 * GoodsReceiptNote is deferred (its only supplier linkage is the poIds
	 * ARRAY of PurchaseOrder FKs — beyond the one-hop scalar via join);
	 * suppliers see match outcomes via SupplierInvoice.statusCode instead.
	 *
	 * @return array<string, mixed> The supplier manifest.
	 *
	 * @spec openspec/changes/portal-contribution/tasks.md#task-2
	 */
	private function supplierManifest(): array {
		return self::SUPPLIER_MANIFEST;
	}//end supplierManifest()

	/**
	 * The read-only accountant (external bookkeeper) review manifest.
	 *
	 * Unlike the customer/supplier surfaces — scoped by a party UUID on the
	 * row — an external accountant is authorised over a whole administration,
	 * so every collection scopes by the row's `administrationId` tenancy key
	 * matched against claims.shillinq.accountantAdministrationId (a multi-value
	 * claim: an accountant authorised for two client administrations carries
	 * both UUIDs, and portaliq's claim matching returns only those rows).
	 *
	 * The collections are the financial-review surfaces an external boekhouder
	 * opens to review and file the books: sales invoices (AR), purchase
	 * invoices (AP), the journal, the general ledger, the trial balance and
	 * the VAT returns. Every schema below was verified to declare an
	 * `administrationId` property so the scope resolves to a real field.
	 *
	 * DEVIATION (task 2.3 / REQ-SPC-011 no-dead-scope rule): the spec lists
	 * `financialStatements` (schema FinancialStatement) as a candidate
	 * collection, but no FinancialStatement definition in lib/Settings declares
	 * an `administrationId` property (its three fragments —
	 * checks-national-reporting{,-tail}.json, checks-ifrsusgaap.json — carry
	 * only reporting fields). Emitting it would be a dead/fail-open scope and a
	 * cross-administration-leakage risk, which REQ-SPC-011 forbids, so it is
	 * intentionally omitted until FinancialStatement carries administrationId.
	 * Adding it back is then pure manifest data (no contract change).
	 *
	 * Read-only this ADR-046 Wave: actions and notifications are empty. Write
	 * accountant collaboration (posting adjustments, correction requests) is a
	 * deliberately deferred later wave.
	 *
	 * @return array<string, mixed> The accountant manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function accountantManifest(): array {
		return self::ACCOUNTANT_MANIFEST;
	}//end accountantManifest()
}//end class
