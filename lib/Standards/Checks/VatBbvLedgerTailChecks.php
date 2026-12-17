<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * VAT-tail / NL-BBV / ledger-integrity-tail check provider
 *
 * Contributes the remaining machine-checkable rules of three corpora that the
 * VatChecks / RemainingVatChecks, RuleEngine built-in registry and
 * LedgerIntegrityChecks providers do not yet enforce:
 *
 *  - VAT Directive 2006/112/EC tail (lib/Standards/rules/vat.json): the
 *    triangulation simplification and its reverse-charge leg (arts. 141/197),
 *    the mixed-use pro-rata deduction (art. 173), the deduction adjustment /
 *    capital-goods revision period (art. 184) and the small-enterprise turnover
 *    exemption (art. 282). The OSS/IOSS and margin-scheme tail rules are
 *    intentionally skipped — shillinq models neither a One-Stop-Shop return nor a
 *    margin-scheme ledger, so no meaningful field predicate can be written.
 *
 *  - NL public-sector BBV (lib/Standards/rules/public-sector.json, Besluit
 *    begroting en verantwoording provincies en gemeenten): the budget and
 *    annual-accounts composition (arts. 7/8/24), the mandatory paragraphs
 *    (art. 9), the taakvelden overview, and the asset capitalisation / valuation
 *    rules (arts. 59/62). These map onto a new BbvStatement object that records,
 *    per fiscal year, the structural composition of a municipality's / province's
 *    begroting and jaarstukken. The IPSAS and GASB rules in the same corpus are
 *    intentionally NOT enforced (out of scope: shillinq is an NL-first ledger and
 *    does not model an IPSAS/GASB measurement engine).
 *
 *  - Ledger-integrity tail (lib/Standards/rules/integrity-retention.json): the
 *    FR FEC file-format / naming rule (fr-fec-format), the NF525 secured-archive
 *    grand-total chaining (fr-nf525-secured-archive) and the PT certified-
 *    invoicing chained ATCUD/hash (pt-certified-invoicing-software). These map
 *    onto GLTransaction fields recording the export-file shape, the perpetual
 *    running total and the tamper-evident document-chain hash.
 *
 * BbvStatement has no existing rows in the local register, so this provider also
 * implements SeedsObjects and supplies fully-compliant sample statements; its
 * schema is declared in lib/Settings/register.d/checks-vat-bbv-ledger-tail.json.
 * ARInvoice / APTransaction / GLTransaction already carry rows, so the extra
 * scalar/array fields the VAT-tail and ledger-tail predicates read are added via
 * seedSpec() (backfilled by RuleTestDataSeeder) with defaults that SATISFY the
 * predicates (the trigger flags default off, so the conditional rules pass
 * vacuously on existing data — mirroring RemainingVatChecks).
 *
 * Each predicate is `fn(array $object, array $context): bool` — true when the rule
 * is satisfied — and is side-effect free and self-contained (it inlines its logic
 * via the private static helpers on this class). Every ruleId is a real
 * `machineCheckable` id from its corpus and is not registered by any other
 * provider.
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * Executable VAT-tail, NL-BBV and ledger-integrity-tail checks.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): this class enumerates every VAT-tail/
 * NL-BBV/ledger-integrity-tail rule the catalogue defines; inherent
 * complexity. Variable renames deferred pending a dedicated pass.
 */
final class VatBbvLedgerTailChecks implements CheckProvider, SeedsObjects {
	/**
	 * The fields both seeded BbvStatement samples share.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_BBV_BASE = [
		'administrationId' => 'adm-shillinq-bbv-1',
		'jurisdiction' => 'NL',
		'entityType' => 'municipality',
		'fiscalYear' => 2026,
		'currency' => 'EUR',
		'paragraphs' => BbvDocumentReadings::BBV_PARAGRAPHS,
		'taskFields' => [
			['code' => '0.1', 'name' => 'Bestuur', 'estimatedRevenue' => 120000.00, 'estimatedExpense' => 480000.00],
			['code' => '2.1', 'name' => 'Verkeer en vervoer', 'estimatedRevenue' => 50000.00, 'estimatedExpense' => 900000.00],
			['code' => '5.2', 'name' => 'Sportaccommodaties', 'estimatedRevenue' => 75000.00, 'estimatedExpense' => 260000.00],
		],
		'fixedAssets' => [
			['name' => 'Gemeentehuis', 'kind' => 'tangible', 'capitalised' => true, 'acquisitionCost' => 4200000.00, 'valuationBasis' => 'acquisitionCost'],
			['name' => 'Softwarelicentie GIS', 'kind' => 'intangible', 'capitalised' => true, 'acquisitionCost' => 85000.00, 'valuationBasis' => 'productionCost'],
		],
	];

	/**
	 * The fields of the seeded begroting (budget) sample on top of the shared base.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_BBV_BUDGET = [
		'documentType' => 'begroting',
		'parts' => ['beleidsbegroting', 'financielebegroting'],
		'programmePlan' => [
			'programmes' => [
				['code' => '1', 'name' => 'Bestuur en ondersteuning'],
				['code' => '2', 'name' => 'Verkeer, vervoer en waterstaat'],
			],
			'generalFundingSources' => 38500000.00,
			'overhead' => 6200000.00,
			'vpbCharge' => 0.00,
			'unforeseen' => 150000.00,
		],
	];

	/**
	 * The fields of the seeded jaarstukken (annual report) sample on top of the
	 * shared base.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_BBV_JAARSTUKKEN = [
		'documentType' => 'jaarstukken',
		'parts' => ['jaarverslag', 'annualAccounts'],
		'annualAccounts' => [
			'overviewRevenueExpenses' => true,
			'balance' => true,
			'lawfulnessAccountability' => true,
			'auditorsStatement' => true,
		],
	];

	/**
	 * The data seedSpec() returns; see there.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_SPEC = [
		'ARInvoice' => [
			// Triangulation / SME tail off by default — the existing domestic
			// sales invoices are neither a triangular transaction nor under the
			// small-enterprise exemption, so arts. 141/197/282 pass vacuously.
			'triangulation' => false,
			'smeExemptionApplied' => false,
		],
		'APTransaction' => [
			// Single-use, unadjusted purchases by default, so arts. 173/184 pass
			// vacuously on the existing purchase rows.
			'mixedUse' => false,
			'deductionAdjusted' => false,
		],
		'GLTransaction' => [
			// A compliant FR FEC export descriptor.
			'fecExport' => [
				'fileType' => 'text',
				'delimiter' => 'pipe',
				'encoding' => 'iso-8859-15',
				'fileName' => '123456789FEC20261231.txt',
			],
			// A compliant NF525 perpetual-closing record (gapless, signed).
			'nf525Closing' => [
				'period' => 'daily',
				'perpetualTotal' => 125000.00,
				'sequenceNumber' => 4210,
				'signature' => 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6',
			],
			// A compliant PT certified-invoicing chain link.
			'ptChain' => [
				'atcud' => 'CSDF7T5H-3210',
				'hash' => '0f1e2d3c4b5a69788796a5b4c3d2e1f0',
				'previousHash' => 'ffeeddccbbaa99887766554433221100',
			],
		],
	];



	/**
	 * Per-object-type, per-rule predicates for the VAT / BBV / ledger tail.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'ARInvoice' => self::arInvoiceChecks(),
			'APTransaction' => self::apTransactionChecks(),
			'GLTransaction' => self::glTransactionChecks(),
			'BbvStatement' => self::bbvStatementChecks(),
		];

	}//end checks()

	/**
	 * The ARInvoice predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function arInvoiceChecks(): array {
		return [
			// --- Triangulation simplification (art. 141). ---
			'vatdir-art141-triangulation-simplification' => self::vatdirArt141TriangulationSimplification(...),

			// --- Reverse charge on triangulation (art. 197). ---
			'vatdir-art197-reverse-charge-triangulation' => self::vatdirArt197ReverseChargeTriangulation(...),

			// --- SME turnover exemption (art. 282). ---
			'vatdir-art282-smes-exemption' => self::vatdirArt282SmesExemption(...),
		];

	}//end arInvoiceChecks()

	/**
	 * The APTransaction predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function apTransactionChecks(): array {
		return [
			// --- Pro-rata deduction on mixed use (art. 173). ---
			'vatdir-art173-pro-rata-deduction' => self::vatdirArt173ProRataDeduction(...),

			// --- Adjustment of deductions (art. 184). ---
			'vatdir-art184-adjustment-deductions' => self::vatdirArt184AdjustmentDeductions(...),
		];

	}//end apTransactionChecks()

	/**
	 * The GLTransaction predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function glTransactionChecks(): array {
		return [
			// --- FR FEC file format & naming (fr-fec-format). ---
			'fr-fec-format' => self::frFecFormat(...),

			// --- NF525 secured archive / grand total (fr-nf525-secured-archive). ---
			'fr-nf525-secured-archive' => self::frNf525SecuredArchive(...),

			// --- PT certified chained invoicing (pt-certified-invoicing-software). ---
			'pt-certified-invoicing-software' => self::ptCertifiedInvoicingSoftware(...),
		];

	}//end glTransactionChecks()

	/**
	 * The BbvStatement predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function bbvStatementChecks(): array {
		return [
			// --- Budget structure (art. 7 BBV). ---
			'bbv-art7-begroting-structure' => self::bbvArt7BegrotingStructure(...),

			// --- Programme plan content (art. 8 BBV). ---
			'bbv-art8-programmaplan' => self::bbvArt8Programmaplan(...),

			// --- Mandatory paragraphs (art. 9 BBV). ---
			'bbv-art9-mandatory-paragraphs' => self::bbvArt9MandatoryParagraphs(...),

			// --- Annual accounts composition (art. 24 BBV). ---
			'bbv-art24-jaarstukken' => self::bbvArt24Jaarstukken(...),

			// --- Capitalisation of fixed assets (art. 59 BBV). ---
			'bbv-art59-activeren' => self::bbvArt59Activeren(...),

			// --- Valuation at acquisition/production cost (art. 62 BBV). ---
			'bbv-art62-verkrijgingsprijs' => self::bbvArt62Verkrijgingsprijs(...),

			// --- Taakvelden overview (bbv-taakvelden-overview). ---
			'bbv-taakvelden-overview' => self::bbvTaakveldenOverview(...),
		];

	}//end bbvStatementChecks()

	/**
	 * The intermediary B's intra-Community acquisition is exempt where
	 * the goods move directly to a final customer C in a third Member
	 * State who accounts for the VAT under reverse charge: the three
	 * parties are in three different Member States, the goods are
	 * delivered directly to C, and C's VAT id (the reverse-charge
	 * debtor) is identified. Vacuous when this is not a triangulation.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt141TriangulationSimplification(array $o): bool {
		return (VatLedgerLawReadings::truthy($o, 'triangulation') === false
			|| VatLedgerLawReadings::triangulationConditionsWith($o));

	}//end vatdirArt141TriangulationSimplification()

	/**
	 * VAT is payable by the final customer C where the art.-141
	 * conditions are met AND a compliant invoice is issued — the
	 * invoice carries the reverse-charge mention. Vacuous otherwise.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt197ReverseChargeTriangulation(array $o): bool {
		return (VatLedgerLawReadings::truthy($o, 'triangulation') === false
			|| (VatLedgerLawReadings::triangulationConditionsWith($o) && VatLedgerLawReadings::hasReverseChargeMention($o)));

	}//end vatdirArt197ReverseChargeTriangulation()

	/**
	 * A small enterprise applying the exemption has an annual turnover
	 * below the national threshold (and, where it uses the cross-border
	 * SME scheme, a Union-wide turnover at most EUR 100 000). Vacuous
	 * when the exemption is not applied.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt282SmesExemption(array $o): bool {
		return (VatLedgerLawReadings::truthy($o, 'smeExemptionApplied') === false
			|| VatLedgerLawReadings::smeExemptionConsistent($o));

	}//end vatdirArt282SmesExemption()

	/**
	 * Where a purchase is used for both deductible and non-deductible
	 * transactions, only the pro-rata proportion is deductible: a valid
	 * percentage (0..100) is recorded and the deductible VAT equals the
	 * input VAT times that proportion. Vacuous for single-use purchases.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt173ProRataDeduction(array $o): bool {
		return (VatLedgerLawReadings::truthy($o, 'mixedUse') === false
			|| VatLedgerLawReadings::proRataConsistent($o));

	}//end vatdirArt173ProRataDeduction()

	/**
	 * Where an initial deduction is later adjusted, the adjustment amount
	 * is recorded; for capital goods a multi-year revision period (NL:
	 * 5y movables / 10y immovable) is recorded as a positive number of
	 * years. Vacuous when no adjustment is made.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt184AdjustmentDeductions(array $o): bool {
		return (VatLedgerLawReadings::truthy($o, 'deductionAdjusted') === false
			|| VatLedgerLawReadings::adjustmentConsistent($o));

	}//end vatdirArt184AdjustmentDeductions()

	/**
	 * The Fichier des Écritures Comptables is a flat text or XML file,
	 * tab- or pipe-delimited, named SIREN + 'FEC' + closing date
	 * (YYYYMMDD). Enforced on the recorded export descriptor. Vacuous
	 * until an export descriptor is attached.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFecFormat(array $o): bool {
		return (VatLedgerLawReadings::hasFecExport($o) === false
			|| VatLedgerLawReadings::fecExportFormatOk($o));

	}//end frFecFormat()

	/**
	 * Certified cash software produces periodic closing totals (grand
	 * total perpétuel) secured and archived as an unbroken sequence:
	 * a perpetual running total, a gapless sequence number and an
	 * integrity signature. Vacuous until a closing record is attached.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frNf525SecuredArchive(array $o): bool {
		return (VatLedgerLawReadings::hasNf525Closing($o) === false
			|| VatLedgerLawReadings::nf525ClosingOk($o));

	}//end frNf525SecuredArchive()

	/**
	 * Each document carries a chained ATCUD / hash ensuring an unbroken,
	 * tamper-evident sequence: the ATCUD, the document hash and the
	 * previous document's hash are all present (chain link). Vacuous
	 * until the certified-invoicing chain is attached.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ptCertifiedInvoicingSoftware(array $o): bool {
		return (VatLedgerLawReadings::hasPtChain($o) === false
			|| VatLedgerLawReadings::ptChainOk($o));

	}//end ptCertifiedInvoicingSoftware()

	/**
	 * The begroting consists of a policy budget (beleidsbegroting =
	 * programmaplan + paragraphs) and a financial budget (financiële
	 * begroting = overzicht baten/lasten + financiële positie).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt7BegrotingStructure(array $o): bool {
		return BbvDocumentReadings::isBudgetDoc($o) === false
			|| (BbvDocumentReadings::hasPart($o, 'beleidsbegroting')
			&& BbvDocumentReadings::hasPart($o, 'financielebegroting'));

	}//end bbvArt7BegrotingStructure()

	/**
	 * The programmaplan sets out the programmes, the algemene
	 * dekkingsmiddelen, the overhead, the VPB charge and the amount for
	 * unforeseen expenditure (onvoorzien).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt8Programmaplan(array $o): bool {
		return BbvDocumentReadings::isBudgetDoc($o) === false
			|| BbvDocumentReadings::programmaplanComplete($o);

	}//end bbvArt8Programmaplan()

	/**
	 * Both the begroting and the jaarstukken include the seven mandatory
	 * paragraphs (local levies, weerstandsvermogen, onderhoud
	 * kapitaalgoederen, financiering, bedrijfsvoering, verbonden
	 * partijen, grondbeleid).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt9MandatoryParagraphs(array $o): bool {
		return BbvDocumentReadings::allParagraphsPresent($o);

	}//end bbvArt9MandatoryParagraphs()

	/**
	 * The jaarstukken consist of the jaarverslag (programmaverantwoording
	 * + paragraphs) and the jaarrekening (overzicht baten/lasten, balans,
	 * rechtmatigheidsverantwoording and accountantsverklaring).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt24Jaarstukken(array $o): bool {
		return BbvDocumentReadings::isAccountsDoc($o) === false
			|| BbvDocumentReadings::jaarstukkenComplete($o);

	}//end bbvArt24Jaarstukken()

	/**
	 * Tangible/intangible fixed assets meeting the activation criteria
	 * are capitalised: each declared fixed asset is flagged geactiveerd
	 * (capitalised) on the balance sheet.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt59Activeren(array $o): bool {
		return BbvDocumentReadings::fixedAssetsActivated($o);

	}//end bbvArt59Activeren()

	/**
	 * Assets are valued at verkrijgings- of vervaardigingsprijs: each
	 * declared fixed asset records a non-negative acquisition-or-
	 * production cost and is valued on that basis.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvArt62Verkrijgingsprijs(array $o): bool {
		return BbvDocumentReadings::fixedAssetsValuedAtCost($o);

	}//end bbvArt62Verkrijgingsprijs()

	/**
	 * The begroting and jaarstukken include the mandatory overview of
	 * estimated revenues and expenses per taakveld: a non-empty list of
	 * taakveld lines, each with a code and a numeric estimated revenue
	 * and expense, enabling inter-municipal comparison.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bbvTaakveldenOverview(array $o): bool {
		return BbvDocumentReadings::taskFieldsComplete($o);

	}//end bbvTaakveldenOverview()

	/**
	 * Field defaults backfilled onto the EXISTING ARInvoice / APTransaction /
	 * GLTransaction rows. The VAT-tail trigger flags default off so the conditional
	 * rules are satisfied vacuously on existing data; the ledger-tail descriptors
	 * default to a fully-compliant FEC/NF525/PT-chain record so those rules pass on
	 * the seeded GL transactions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return self::SEED_SPEC;

	}//end seedSpec()

	/**
	 * One fully-compliant BbvStatement per document role (begroting + jaarstukken),
	 * created only when the BbvStatement type is empty so the audit evaluates the
	 * BBV checks. Each sample satisfies every BBV predicate above.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function seedObjects(): array {
		return [
			'BbvStatement' => [
				[...self::SEED_BBV_BASE, ...self::SEED_BBV_BUDGET],
				[...self::SEED_BBV_BASE, ...self::SEED_BBV_JAARSTUKKEN],
			],
		];

	}//end seedObjects()

	// ===================== VAT-tail helpers =====================
}//end class
