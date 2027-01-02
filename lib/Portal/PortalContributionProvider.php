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
 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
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
 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-006)
 *
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Pre-existing debt (issue
 *     #506): deferred pending a dedicated refactor.
 */
class PortalContributionProvider {
	use PortalContributionConstants;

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
	 * The public index items shillinq offers every portal: its catalogue
	 * products that are public and valid today, as items of type `plans`.
	 * portaliq probes for this method by name.
	 *
	 * @param string $portal The portal asking; every portal reads the same catalogue.
	 *
	 * @return array<int, array<string, mixed>> The `plans` items, empty when the catalogue cannot be read.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The portal is part of portaliq's call.
	 *
	 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-a-public-catalogue-product-is-served-to-the-portal-as-a-plan-or-an-option-req-pcp-001
	 */
	public function getPublicIndex(string $portal=''): array {
		$rows = (new CatalogueProducts(container: $this->container))->publicRows();

		return (new PublicPlans())->items(rows: $rows, today: gmdate('Y-m-d'));
	}//end getPublicIndex()

	/**
	 * The public index kinds shillinq declares: `plans`.
	 *
	 * @param string $portal The portal asking.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The portal is part of portaliq's call.
	 *
	 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-the-plans-kind-is-declared-req-pcp-002
	 */
	public function getPublicIndexKinds(string $portal=''): array {
		return [(new PublicPlans())->kind()];
	}//end getPublicIndexKinds()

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
			'client',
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
	 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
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
	 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
	 */
	public function getContribution(array $subject): ?array {
		$audience = $subject['audience'] ?? '';

		$manifest = $this->manifestFor(audience: $audience);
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

		$manifest['collections'] = array_merge($manifest['collections'], self::siteRows(audience: $audience));

		return $this->inReadersLanguage(manifest: $manifest);
	}//end getContribution()

	/**
	 * The rows a site reads for an audience, not pages of their own: a
	 * client's payment term, strip cards and subscription limits.
	 *
	 * @param string $audience The subject's audience.
	 *
	 * @return list<array<string, mixed>> The collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-its-own-strip-cards
	 * @spec openspec/changes/client-subscription-limits/specs/portal-contribution/spec.md
	 * @spec openspec/changes/client-support-hours/specs/portal-contribution/spec.md
	 */
	private static function siteRows(string $audience): array {
		if ($audience !== 'client') {
			return [];
		}

		return [
			self::CLIENT_BILLING_COLLECTION,
			self::CLIENT_STRIP_CARDS_COLLECTION,
			self::CLIENT_SUPPORT_HOURS_COLLECTION,
			self::CLIENT_SUBSCRIPTIONS_COLLECTION,
		];
	}//end siteRows()

	/**
	 * The bare manifest of one audience, or null for an audience shillinq
	 * does not serve (fail-closed).
	 *
	 * @param string $audience The subject's audience.
	 *
	 * @return array<string, mixed>|null The manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 */
	private function manifestFor(string $audience): ?array {
		return match ($audience) {
			'customer' => $this->customerManifest(),
			'supplier' => $this->supplierManifest(),
			'accountant' => $this->accountantManifest(),
			'parent' => $this->parentManifest(),
			'employer' => $this->employerManifest(),
			'client' => $this->clientManifest(),
			'citizen', 'business' => self::APPLICANT_MANIFEST,
			default => null,
		};
	}//end manifestFor()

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
	 * @spec openspec/specs/portal-contribution/spec.md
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
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-portal-page-names-its-menu-group-in-dutch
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
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-010)
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-013)
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-009)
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
		$manifest['collections'] = $this->invoiceCollections(collections: $manifest['collections'], scoped: [$this, 'companyScoped']);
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
	 * The client manifest: the invoices billed to the client organisation a
	 * client-portal account is linked to (portaliq's clientLink, claim
	 * `pipelinq.clientId`) and the payment requests on them, read only.
	 *
	 * A client of a services company (Mijn Conduction) follows what it owes
	 * on the portal's overview and its invoices page; it pays by bank
	 * transfer, so no action is offered. Its rows are found through the
	 * customer that carries the client's pipelinq id in `externalReference`
	 * (one-hop join on CustomerMaster), so an account without a linked
	 * client, or a client without such a customer, reads nothing. Its own
	 * payment term (`myBilling`) is added in getContribution(), after the
	 * pages, so it gets no page of its own.
	 *
	 * @return array<string, mixed> The client manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function clientManifest(): array {
		$manifest = self::CUSTOMER_MANIFEST;

		$manifest['label'] = 'Invoices';
		$manifest['collections'] = array_map(
			[$this, 'withDescription'],
			$this->invoiceCollections(collections: $manifest['collections'], scoped: [$this, 'clientScoped'])
		);
		$manifest['collections'][] = self::CLIENT_ORDERS_COLLECTION;
		$manifest['actions'] = self::CLIENT_ORDER_ACTIONS;

		return $manifest;
	}//end clientManifest()

	/**
	 * A client's invoice list says what each invoice is for: `invoiceNote`
	 * as the Description column after the due date (board conduction/PtInvoices).
	 *
	 * @param array<string, mixed> $collection A client collection.
	 *
	 * @return array<string, mixed> The collection, with the description for sales invoices.
	 *
	 * @spec openspec/changes/client-invoice-description/specs/portal-contribution/spec.md
	 */
	private function withDescription(array $collection): array {
		if ($collection['id'] !== 'salesInvoices') {
			return $collection;
		}

		$collection['fields'][] = 'invoiceNote';
		$columns = [];
		foreach ($collection['columns'] as $column) {
			$columns[] = $column;
			if ($column['field'] === 'dueDate') {
				$columns[] = ['field' => 'invoiceNote', 'label' => 'Description', 'render' => 'text'];
			}
		}

		$collection['columns'] = $columns;

		return $collection;
	}//end withDescription()

	/**
	 * A client collection scoped by the linked client organisation: its rows'
	 * owner (COMPANY_OWNER_FIELDS) must be a customer whose
	 * `externalReference` is the account's `pipelinq.clientId` claim.
	 *
	 * @param array<string, mixed> $collection The customer's collection.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 */
	private function clientScoped(array $collection): array {
		return $this->customerJoined(collection: $collection, claim: self::CLIENT_SCOPE_CLAIM);
	}//end clientScoped()

	/**
	 * The invoice collections of the customer manifest (EMPLOYER_COLLECTIONS),
	 * each scoped by the given scoping.
	 *
	 * @param array<int, array<string, mixed>> $collections The customer's collections.
	 * @param callable                         $scoped      Scopes one collection.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 */
	private function invoiceCollections(array $collections, callable $scoped): array {
		$invoices = array_filter(
			$collections,
			static fn (array $collection): bool => in_array($collection['id'], self::EMPLOYER_COLLECTIONS, true)
		);

		return array_map($scoped, array_values($invoices));
	}//end invoiceCollections()

	/**
	 * A collection scoped through its owning customer: the row's owner
	 * (COMPANY_OWNER_FIELDS) must be a CustomerMaster whose field for that
	 * claim (CUSTOMER_JOIN_FIELDS) equals the claim (one-hop join).
	 *
	 * @param array<string, mixed> $collection The customer's collection.
	 * @param string               $claim      The scope claim, a key of CUSTOMER_JOIN_FIELDS.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-invoices-billed-to-its-organisation
	 */
	private function customerJoined(array $collection, string $claim): array {
		$collection['scopeField'] = self::COMPANY_OWNER_FIELDS[$collection['id']];
		$collection['scopeClaim'] = $claim;
		$collection['via'] = [
			'register' => 'shillinq',
			'schema' => 'CustomerMaster',
			'scopeField' => self::CUSTOMER_JOIN_FIELDS[$claim],
			'targetField' => 'id',
			'match' => 'scopeField',
		];

		return $collection;
	}//end customerJoined()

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
		return $this->customerJoined(collection: $collection, claim: self::COMPANY_SCOPE_CLAIM);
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
	 * @spec openspec/changes/archive/2026-07-22-portal-contribution/tasks.md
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
