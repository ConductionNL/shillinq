<?php

/**
 * PortalContributionConstants (extracted constants).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

use OCA\Shillinq\Controller\PortalJourneyPaymentStepController;

/**
 * The manifest, field and label constants of PortalContributionProvider.
 * Uses them through self:: from the host class.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
trait PortalContributionConstants {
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
	 * The scope a client reads under: the pipelinq client organisation its
	 * portal account is linked to (portaliq's clientLink writes the claim
	 * `clientId` in pipelinq's namespace, as stackiq scopes on).
	 *
	 * @var string
	 */
	private const CLIENT_SCOPE_CLAIM = 'pipelinq.clientId';

	/**
	 * The CustomerMaster field each scope claim is matched against: an
	 * employer by the session's KVK number, a client by the pipelinq client
	 * id the customer carries in externalReference.
	 *
	 * @var array<string, string>
	 */
	private const CUSTOMER_JOIN_FIELDS = [
		self::COMPANY_SCOPE_CLAIM => 'kvkNumber',
		self::CLIENT_SCOPE_CLAIM => 'externalReference',
	];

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
		'contractedSeats',
		'contractedStorageBytes',
	];

	/**
	 * The RecurringInvoiceProfile fields a client reads on its contract block:
	 * the customer's fields plus the purchase number, where the data is kept and
	 * the net total of one period (the sum of the lines, without VAT).
	 * Not `lines`: each line also carries the revenue account and cost centre,
	 * internal bookkeeping a client must not see, and the portal projects only
	 * top-level fields.
	 *
	 * @spec openspec/changes/client-subscription-contract-facts/specs/portal-contribution/spec.md
	 *
	 * @var array<int, string>
	 */
	private const CLIENT_SUBSCRIPTION_FIELDS = [
		...self::SUBSCRIPTION_FIELDS,
		'purchaseOrderNumber',
		'dataLocation',
		'perPeriodNetAmount',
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
		'paidAt',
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
	 * A client's own payment term: the CustomerMaster that carries the
	 * account's `pipelinq.clientId` claim in `externalReference`, read by that
	 * field, and only its term and how its invoices reach it (the way and the
	 * address). So the portal shows the client's own term instead of one
	 * number written in the site (a client pays by transfer), and the
	 * 'Factuur' and 'Naar' rows of board conduction/PtInvoices.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_BILLING_COLLECTION = [
		'id' => 'myBilling',
		'register' => 'shillinq',
		'schema' => 'CustomerMaster',
		'scopeField' => 'externalReference',
		'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
		'label' => 'Payment and invoices',
		'listable' => false,
		'fields' => ['paymentTermDays', 'deliveryMethod', 'invoiceEmail', 'address'],
		'detail' => ['fields' => ['paymentTermDays', 'deliveryMethod', 'invoiceEmail', 'address']],
		'fieldConfigs' => [
			'paymentTermDays' => [
				'label' => 'Payment term',
				'template' => '{value} days',
			],
			'deliveryMethod' => [
				'label' => 'Invoice',
				'valueLabels' => self::BILLING_COLLECTION['fieldConfigs']['deliveryMethod']['valueLabels'],
			],
			'invoiceEmail' => ['label' => 'Invoice email'],
			'address' => ['label' => 'Address'],
		],
	];

	/**
	 * A client-portal account's strip cards (prepaid hour pools, poolKind
	 * prepaid, the strippenkaarten integriq syncs from Tempo): a pool whose
	 * clientId is the debtor code (customerId) of the customer whose
	 * externalReference is the account's pipelinq.clientId claim (one-hop
	 * join). Not listable: a row the site reads for its strip-card board.
	 * Hours used are purchasedHours minus openingBalanceHours.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-its-own-strip-cards
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_STRIP_CARDS_COLLECTION = [
		'id' => 'myStripCards',
		'register' => 'shillinq',
		'schema' => 'RetainerPool',
		'scopeField' => 'clientId',
		'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
		'via' => [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'externalReference',
			'targetField' => 'customerId',
			'match' => 'scopeField',
		],
		'filter' => ['poolKind' => ['prepaid']],
		'label' => 'Strip cards',
		'listable' => false,
		'fields' => [
			'poolId',
			'description',
			'purchasedHours',
			'remainingHours',
			'lowBalance',
			'lowBalanceThresholdHours',
			'periodStart',
			'periodEnd',
			'status',
			'bundles',
		],
		'fieldConfigs' => [
			'purchasedHours' => ['label' => 'Hours bought'],
			'remainingHours' => ['label' => 'Hours left'],
			'lowBalance' => ['label' => 'Low balance'],
			'periodEnd' => ['label' => 'Valid until'],
		],
	];

	/**
	 * A client-portal account's support bundles (periodic hour pools, such as
	 * 8 support hours a month whose unused hours lapse): the same scope as the
	 * strip cards, but only pools of kind periodic that count in hours. Not
	 * listable: a row the site's overview reads for "3 van 8 uur gebruikt"
	 * and the day unused hours lapse, the day after periodEnd (board
	 * conduction/PtHomeMkb). rolloverPolicy says whether unused hours lapse.
	 *
	 * @spec openspec/changes/client-support-hours/specs/portal-contribution/spec.md
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_SUPPORT_HOURS_COLLECTION = [
		'id' => 'mySupportHours',
		'register' => 'shillinq',
		'schema' => 'RetainerPool',
		'scopeField' => 'clientId',
		'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
		'via' => [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'externalReference',
			'targetField' => 'customerId',
			'match' => 'scopeField',
		],
		'filter' => ['poolKind' => ['periodic'], 'retainerRateUnit' => ['hour']],
		'label' => 'Support hours',
		'listable' => false,
		'fields' => [
			'poolId',
			'description',
			'includedHours',
			'usedHours',
			'hoursLeft',
			'periodStart',
			'periodEnd',
			'rolloverPolicy',
			'status',
		],
		'fieldConfigs' => [
			'includedHours' => ['label' => 'Hours in the bundle'],
			'usedHours' => ['label' => 'Hours used'],
			'hoursLeft' => ['label' => 'Hours left'],
			'periodEnd' => ['label' => 'Last day'],
		],
	];

	/**
	 * A client-portal account's own subscriptions: a RecurringInvoiceProfile
	 * whose customerMasterId is the customer whose externalReference is the
	 * account's pipelinq.clientId claim (one-hop join). Not listable: rows the
	 * site reads for the limits on its environment page, the storage and the
	 * licences the subscription covers ('van 1 TB', 'van 250', board
	 * conduction/PtEnvironment). Read only, so no cancel action.
	 *
	 * @spec openspec/changes/client-subscription-limits/specs/portal-contribution/spec.md
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_SUBSCRIPTIONS_COLLECTION = [
		'id' => 'subscriptions',
		'register' => 'shillinq',
		'schema' => 'RecurringInvoiceProfile',
		'scopeField' => 'customerMasterId',
		'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
		'via' => [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'externalReference',
			'targetField' => 'id',
			'match' => 'scopeField',
		],
		'label' => 'My subscriptions',
		'listable' => false,
		'fields' => self::CLIENT_SUBSCRIPTION_FIELDS,
	];

	/**
	 * A client-portal account's own sales orders: a SalesOrder whose
	 * customerReference is the customer whose externalReference is the
	 * account's pipelinq.clientId claim (one-hop join), so an order of another
	 * client never shows. Read on the client's order page next to the
	 * `create-order` action.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_ORDERS_COLLECTION = [
		'id' => 'myOrders',
		'register' => 'shillinq',
		'schema' => 'SalesOrder',
		'scopeField' => 'customerReference',
		'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
		'via' => [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => 'externalReference',
			'targetField' => 'id',
			'match' => 'scopeField',
		],
		'label' => 'My orders',
		'listable' => true,
		'fields' => ['orderNumber', 'orderDate', 'status', 'purchaseNumber', 'currency'],
		'fieldConfigs' => [
			'orderNumber' => ['label' => 'Order number'],
			'orderDate' => ['label' => 'Order date'],
			'purchaseNumber' => ['label' => 'Your purchase number'],
			'status' => [
				'valueLabels' => [
					'requested' => 'Requested',
					'confirmed' => 'Confirmed',
					'cancelled' => 'Cancelled',
				],
			],
		],
	];

	/**
	 * The client's order action: portaliq forwards the verified order lines
	 * and the purchase number with the client id as `pipelinq.clientId`;
	 * shillinq prices the lines itself and saves a requested order.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const CLIENT_ORDER_ACTIONS = [
		[
			'id' => 'create-order',
			'label' => 'Place an order',
			'type' => 'endpoint-forward',
			'endpoint' => '/apps/shillinq/api/portal/orders',
			'method' => 'POST',
			'minTrust' => 'low',
			'scopeClaim' => self::CLIENT_SCOPE_CLAIM,
			'fields' => ['lines', 'purchaseNumber', 'term'],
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
				// under its card on the invoices page; `year` lets the portal
				// pack a year's invoice pdfs into one download.
				'documents' => [
					'label' => 'Documents',
					'provider' => 'invoiceDocuments',
					'year' => [
						'dateField' => 'invoiceDate',
						'mimeType' => 'application/pdf',
					],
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
			// accepts (PaymentRecords::PAYABLE_STATES). An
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
	 * The supplier (AP-side) manifest: read-only collections plus the acknowledge action on issued orders; supplierManifest() documents the scoping.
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
				'rowAction' => 'acknowledge-order',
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
		'actions' => [
			// The acknowledge action (portal-supplier-po-acknowledgement): portaliq forwards the
			// proven row id as orderId, only for an issued order that carries no acknowledgement yet.
			[
				'id' => 'acknowledge-order',
				'label' => 'Acknowledge order',
				'type' => 'endpoint-forward',
				'endpoint' => '/apps/shillinq/api/portal/purchase-orders/acknowledge',
				'method' => 'POST',
				'minTrust' => 'low',
				'rowField' => 'orderId',
				'rowWhen' => [
					'field' => 'statusCode',
					'in' => ['sent'],
				],
			],
		],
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
}
