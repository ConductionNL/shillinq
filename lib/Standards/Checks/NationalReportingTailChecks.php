<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * National-Reporting Tail Check Provider
 *
 * Contributes the remaining machine-checkable `national-reporting` rules that
 * FinancialStatementsChecks does not yet enforce: the detailed balance-sheet and
 * profit-and-loss composition obligations (NL BW 2:365/365-1/366/367/369 fixed-
 * and current-asset classes, 2:373 equity components, 2:375 debt-maturity split;
 * DE HGB 268 equity detail, 266 small abridged balance, 275 Gesamtkosten-/
 * Umsatzkostenverfahren; FR PCG balance-table and income-statement-list models),
 * the Dutch legal-reserve and intangible-life rules of RJ 210, the RGS/SBR deposit
 * channel, the German and French retention periods (HGB 257, FR PCG), the French
 * abridged/base accounting-system choice and confidentiality option, the FR FEC
 * export capability and field structure, and the EU ESEF notes block-tagging and
 * taxonomy-extension anchoring obligations.
 *
 * Every predicate maps onto fields of the EXISTING FinancialStatement object (which
 * already carries four seeded rows). The new fields those predicates read are
 * backfilled onto the existing rows via seedSpec() with defaults that SATISFY the
 * predicates, and the FinancialStatement schema is extended (with its version
 * bumped) in the lib/Settings/register.d/checks-national-reporting-tail.json
 * fragment so OpenRegister re-imports the added properties. No second
 * FinancialStatement schema is created.
 *
 * Each predicate is `fn(array $object, array $context): bool` — true when the rule
 * is satisfied — and is side-effect free and self-contained (it inlines its logic
 * via the private static helpers on this class rather than reaching into
 * RuleEngine). Every ruleId is a real `machineCheckable` id from
 * lib/Standards/rules/national-reporting.json that is not already enforced by
 * FinancialStatementsChecks. The SAF-T master-file group rules (saft-*) and the
 * SAF-T/FEC XML-schema-validity rules are intentionally not registered: they
 * require a ledger-export artefact shillinq does not model. The PCG class-8
 * off-balance-sheet rule is skipped as narrative/judgemental.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

use OCA\Shillinq\Standards\Support\ChecksStatementLayout;

/**
 * Executable tail national-reporting checks over the FinancialStatement object.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Pre-existing debt
 *     (issue #506): this class enumerates every tail national-reporting
 *     rule the catalogue defines; inherent complexity. Deferred to a
 *     follow-up.
 */
class NationalReportingTailChecks implements CheckProvider {
	use ChecksStatementLayout;

	/**
	 * The data seedSpec() returns; see there.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_SPEC = [
		'FinancialStatement' => [
			// NL BW composition — class breakdowns summing to the seeded totals.
			'fixedAssetClasses' => [
				'intangible' => 20000.0,
				'tangible' => 80000.0,
				'financial' => 20000.0,
			],
			'intangibleAssetClasses' => [
				'development' => 8000.0,
				'concessions' => 6000.0,
				'goodwill' => 4000.0,
				'prepayments' => 2000.0,
			],
			'tangibleAssetClasses' => [
				'landAndBuildings' => 50000.0,
				'plantAndMachinery' => 20000.0,
				'otherOperating' => 7000.0,
				'underConstruction' => 3000.0,
			],
			'financialFixedAssetClasses' => [
				'participations' => 9000.0,
				'groupReceivables' => 6000.0,
				'otherSecurities' => 3000.0,
				'otherReceivables' => 2000.0,
			],
			'currentAssetClasses' => [
				'inventories' => 25000.0,
				'receivables' => 35000.0,
				'securities' => 5000.0,
				'cash' => 15000.0,
			],
			'equityComponents' => [
				'issuedCapital' => 20000.0,
				'sharePremium' => 15000.0,
				'revaluationReserve' => 5000.0,
				'statutoryReserves' => 10000.0,
				'retainedResult' => 40000.0,
			],
			'liabilitiesMaturity' => [
				'shortTerm' => 60000.0,
				'longTerm' => 40000.0,
				'overFiveYears' => 15000.0,
			],
			// RJ 210 — a legal reserve equal to the unamortised development cost.
			'capitalisedDevelopmentCosts' => 8000.0,
			'developmentLegalReserve' => 8000.0,
			'intangibleAmortisationYears' => 10.0,
			// RGS/SBR — a small entity deposits via SBR/XBRL.
			'sbrFiled' => true,
			// DE HGB — abridged balance is permissible for the small entity, plus
			// the equity detail and (categorical) nature breakdown.
			'balanceDetailLevel' => 'abridged',
			'equityComponentsHgb' => [
				'subscribedCapital' => 20000.0,
				'capitalReserve' => 15000.0,
				'revenueReserves' => 15000.0,
				'retainedEarnings' => 10000.0,
				'netIncomeForYear' => 30000.0,
			],
			'pnlNatureBreakdown' => [
				'materialExpense' => 200000.0,
				'personnelExpense' => 180000.0,
				'depreciation' => 50000.0,
				'inventoryChange' => -2000.0,
				'ownWorkCapitalised' => 3000.0,
			],
			'pnlFunctionBreakdown' => [
				'costOfGoodsSold' => 300000.0,
				'distributionCosts' => 80000.0,
				'administrativeExpenses' => 50000.0,
			],
			'retentionYearsAccounts' => 10.0,
			'retentionYearsCorrespondence' => 6.0,
			// FR PCG — table-form balance, list-form income statement, abridged
			// system permissible for the small entity.
			'balancePresentation' => 'table',
			'pnlResultBreakdown' => [
				'operatingResult' => 70000.0,
				'financialResult' => -5000.0,
				'exceptionalResult' => 0.0,
			],
			'pnlPresentation' => 'list',
			'accountingSystem' => 'abrege',
			'confidentialFiling' => false,
			// FR FEC — export available, plus a field-complete FEC view (kept in a
			// distinct field so the seeder backfills it on the existing rows whose
			// balance-only fecEntries lack the structural fields).
			'fecExportAvailable' => true,
			'fecStructuredEntries' => [
				[
					'entryNum' => '1',
					'debit' => 1000.0,
					'credit' => 1000.0,
					'journalCode' => 'VE',
					'ecritureDate' => '2025-01-31',
					'compteNum' => '411000',
					'pieceRef' => 'FA-2025-001',
				],
				[
					'entryNum' => '2',
					'debit' => 250.5,
					'credit' => 250.5,
					'journalCode' => 'AC',
					'ecritureDate' => '2025-02-15',
					'compteNum' => '607000',
					'pieceRef' => 'FF-2025-014',
				],
			],
			// EU ESEF — for the seeded listed issuer; harmless on non-listed rows.
			'notesBlockTagged' => true,
			'taxonomyExtensionsUsed' => false,
			'extensionsAnchored' => true,
		],
	];

	/**
	 * Per-object-type, per-rule predicates for the remaining `national-reporting`
	 * domain rules.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'FinancialStatement' => [
				...self::dutchReportingChecks(),
				...self::germanReportingChecks(),
				...self::frenchAndEsefReportingChecks(),
			],
		];

	}//end checks()

	/**
	 * The Dutch reporting and filing predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function dutchReportingChecks(): array {
		return [
			// ===== NL — Burgerlijk Wetboek Boek 2, Titel 9 (composition). =====
			'bw-art365-fixed-assets-classes' => self::bwArt365FixedAssetsClasses(...),
			'bw-art365-1-intangibles' => self::bwArt3651Intangibles(...),
			'bw-art366-tangible-assets' => self::bwArt366TangibleAssets(...),
			'bw-art367-financial-fixed-assets' => self::bwArt367FinancialFixedAssets(...),
			'bw-art369-current-assets' => self::bwArt369CurrentAssets(...),
			'bw-art373-equity-components' => self::bwArt373EquityComponents(...),
			'bw-art375-debts-maturity' => self::bwArt375DebtsMaturity(...),
			'rj-210-development-legal-reserve' => self::rj210DevelopmentLegalReserve(...),
			'rj-210-intangible-max-life' => self::rj210IntangibleMaxLife(...),
			'rgs-sbr-filing' => self::rgsSbrFiling(...),
		];

	}//end dutchReportingChecks()

	/**
	 * The German abridged-statement and retention predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function germanReportingChecks(): array {
		return [
			// ===== DE — Handelsgesetzbuch (composition / retention). =====
			'hgb-266-small-abridged-balance' => self::hgb266SmallAbridgedBalance(...),
			'hgb-268-equity-detail' => self::hgb268EquityDetail(...),
			'hgb-275-gesamtkostenverfahren' => self::hgb275Gesamtkostenverfahren(...),
			'hgb-275-umsatzkostenverfahren' => self::hgb275Umsatzkostenverfahren(...),
			'hgb-257-retention' => self::hgb257Retention(...),
		];

	}//end germanReportingChecks()

	/**
	 * The French PCG and ESEF reporting predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function frenchAndEsefReportingChecks(): array {
		return [
			// ===== FR — PCG / greffe / FEC (composition / retention). =====
			'pcg-balance-table-form' => self::pcgBalanceTableForm(...),
			'pcg-income-statement-list' => self::pcgIncomeStatementList(...),
			'pcg-systeme-abrege' => self::pcgSystemeAbrege(...),
			'pcg-systeme-base' => self::pcgSystemeBase(...),
			'fr-confidentiality-option' => self::frConfidentialityOption(...),
			'fr-retention-period' => self::frRetentionPeriod(...),
			'fec-mandatory-export' => self::fecMandatoryExport(...),
			'fec-field-structure' => self::fecFieldStructure(...),

			// ===== EU — ESEF (consolidated-IFRS tagging detail). =====
			'esef-block-tagging-notes' => self::esefBlockTaggingNotes(...),
			'esef-taxonomy-extension' => self::esefTaxonomyExtension(...),
		];

	}//end frenchAndEsefReportingChecks()

	/**
	 * art. 365: vaste activa are subdivided into intangible, tangible and
	 * financial fixed assets, and their sum reconciles to the balance-sheet
	 * fixedAssets total.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt365FixedAssetsClasses(array $o): bool {
		return StatementFields::numericKeys($o, 'fixedAssetClasses', ['intangible', 'tangible', 'financial'])
			&& StatementFields::sumReconciles($o, 'fixedAssetClasses', ['intangible', 'tangible', 'financial'], ['balanceSheet', 'fixedAssets']);

	}//end bwArt365FixedAssetsClasses()

	/**
	 * art. 365 lid 1: immateriële vaste activa separately disclose
	 * development costs, concessions/licences/IP, goodwill paid and
	 * prepayments on intangibles.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt3651Intangibles(array $o): bool {
		return StatementFields::numericKeys($o, 'intangibleAssetClasses', ['development', 'concessions', 'goodwill', 'prepayments']);

	}//end bwArt3651Intangibles()

	/**
	 * art. 366: materiële vaste activa are subdivided into land and
	 * buildings, plant and machinery, other operating assets and assets
	 * under construction / prepayments.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt366TangibleAssets(array $o): bool {
		return StatementFields::numericKeys($o, 'tangibleAssetClasses', ['landAndBuildings', 'plantAndMachinery', 'otherOperating', 'underConstruction']);

	}//end bwArt366TangibleAssets()

	/**
	 * art. 367: financiële vaste activa separately disclose participating
	 * interests, group/participation receivables, other securities and
	 * other receivables.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt367FinancialFixedAssets(array $o): bool {
		return StatementFields::numericKeys($o, 'financialFixedAssetClasses', ['participations', 'groupReceivables', 'otherSecurities', 'otherReceivables']);

	}//end bwArt367FinancialFixedAssets()

	/**
	 * art. 369: vlottende activa are subdivided into inventories,
	 * receivables, securities and cash, and their sum reconciles to the
	 * balance-sheet currentAssets total.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt369CurrentAssets(array $o): bool {
		return StatementFields::numericKeys($o, 'currentAssetClasses', ['inventories', 'receivables', 'securities', 'cash'])
			&& StatementFields::sumReconciles($o, 'currentAssetClasses', ['inventories', 'receivables', 'securities', 'cash'], ['balanceSheet', 'currentAssets']);

	}//end bwArt369CurrentAssets()

	/**
	 * art. 373: eigen vermogen is split into issued capital, share premium,
	 * revaluation reserve, other statutory/articles reserves and
	 * retained/undistributed result, reconciling to the equity total.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt373EquityComponents(array $o): bool {
		return StatementFields::numericKeys($o, 'equityComponents', ['issuedCapital', 'sharePremium', 'revaluationReserve', 'statutoryReserves', 'retainedResult'])
			&& StatementFields::sumReconciles($o, 'equityComponents', ['issuedCapital', 'sharePremium', 'revaluationReserve', 'statutoryReserves', 'retainedResult'], ['balanceSheet', 'equity']);

	}//end bwArt373EquityComponents()

	/**
	 * art. 375: schulden disclose separately the portion with a remaining
	 * term over one year and that over five years; the short + long-term
	 * split reconciles to the liabilities total and the >5yr portion is a
	 * subset of the >1yr portion.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt375DebtsMaturity(array $o): bool {
		return NationalReportingConditions::debtsMaturityValid($o);

	}//end bwArt375DebtsMaturity()

	/**
	 * RJ 210: when development costs are capitalised a legal reserve equal
	 * to the unamortised carrying amount is maintained within equity.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function rj210DevelopmentLegalReserve(array $o): bool {
		return NationalReportingConditions::developmentLegalReserveValid($o);

	}//end rj210DevelopmentLegalReserve()

	/**
	 * RJ 210: an intangible fixed asset's amortisation life does not exceed
	 * twenty years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function rj210IntangibleMaxLife(array $o): bool {
		return NationalReportingConditions::intangibleLifeWithin($o, 20);

	}//end rj210IntangibleMaxLife()

	/**
	 * RGS/SBR: a micro or small entity's statutory KvK deposit is performed
	 * via an SBR (XBRL) instance; larger entities are out of scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function rgsSbrFiling(array $o): bool {
		return NationalReportingConditions::sbrFilingValid($o);

	}//end rgsSbrFiling()

	/**
	 * §266: only a small (or micro) corporation may present the abridged
	 * balance sheet limited to lettered/Roman-numeral items.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb266SmallAbridgedBalance(array $o): bool {
		return NationalReportingConditions::abridgedBalanceAllowed($o);

	}//end hgb266SmallAbridgedBalance()

	/**
	 * §268: Eigenkapital is broken down into subscribed capital, capital
	 * reserve, revenue reserves, retained earnings carried forward and net
	 * income/loss for the year.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb268EquityDetail(array $o): bool {
		return StatementFields::numericKeys($o, 'equityComponentsHgb', ['subscribedCapital', 'capitalReserve', 'revenueReserves', 'retainedEarnings', 'netIncomeForYear']);

	}//end hgb268EquityDetail()

	/**
	 * §275: under the total-cost method (Gesamtkostenverfahren) expenses are
	 * classified by nature and the change in inventory and own work
	 * capitalised are shown separately — required when the categorical model
	 * is applied.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb275Gesamtkostenverfahren(array $o): bool {
		return NationalReportingConditions::pnlMethodBreakdownValid($o, 'categorical', 'pnlNatureBreakdown', ['materialExpense', 'personnelExpense', 'depreciation', 'inventoryChange', 'ownWorkCapitalised']);

	}//end hgb275Gesamtkostenverfahren()

	/**
	 * §275: under the cost-of-sales method (Umsatzkostenverfahren) expenses
	 * are classified by function — required when the functional model is
	 * applied.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb275Umsatzkostenverfahren(array $o): bool {
		return NationalReportingConditions::pnlMethodBreakdownValid($o, 'functional', 'pnlFunctionBreakdown', ['costOfGoodsSold', 'distributionCosts', 'administrativeExpenses']);

	}//end hgb275Umsatzkostenverfahren()

	/**
	 * §257: books, inventories, opening balance sheets and annual accounts
	 * are retained for at least 10 years and commercial correspondence for
	 * at least 6 years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb257Retention(array $o): bool {
		return StatementFields::numericAtLeast($o, 'retentionYearsAccounts', 10.0)
			&& StatementFields::numericAtLeast($o, 'retentionYearsCorrespondence', 6.0);

	}//end hgb257Retention()

	/**
	 * PCG base system: the bilan presents fixed + current assets on the
	 * asset side and equity, provisions and liabilities on the credit side,
	 * in table form.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function pcgBalanceTableForm(array $o): bool {
		return self::balanceLayoutComplete($o)
			&& StatementFields::equalsField($o, 'balancePresentation', 'table');

	}//end pcgBalanceTableForm()

	/**
	 * PCG: the compte de résultat distinguishes operating, financial and
	 * exceptional result, presented in list form.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function pcgIncomeStatementList(array $o): bool {
		return StatementFields::numericKeys($o, 'pnlResultBreakdown', ['operatingResult', 'financialResult', 'exceptionalResult'])
			&& StatementFields::equalsField($o, 'pnlPresentation', 'list');

	}//end pcgIncomeStatementList()

	/**
	 * PCG: the abridged system (système abrégé) may only be used by an
	 * entity within the small/micro size limits.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function pcgSystemeAbrege(array $o): bool {
		return NationalReportingConditions::abridgedSystemAllowed($o);

	}//end pcgSystemeAbrege()

	/**
	 * PCG: an entity above the abridged thresholds (medium/large) uses the
	 * base system (système de base).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function pcgSystemeBase(array $o): bool {
		return NationalReportingConditions::baseSystemForLarge($o);

	}//end pcgSystemeBase()

	/**
	 * FR confidentiality option: only a small/micro company may request that
	 * its filed accounts remain confidential.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frConfidentialityOption(array $o): bool {
		return NationalReportingConditions::confidentialityAllowed($o);

	}//end frConfidentialityOption()

	/**
	 * FR retention: accounting documents and supporting vouchers are
	 * retained for at least 10 years.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frRetentionPeriod(array $o): bool {
		return StatementFields::numericAtLeast($o, 'retentionYearsAccounts', 10.0);

	}//end frRetentionPeriod()

	/**
	 * FEC: a computerised-accounts entity can produce the Fichier des
	 * Écritures Comptables on a tax audit — modelled as the export being
	 * available with at least one entry.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function fecMandatoryExport(array $o): bool {
		return CheckFields::isTrue($o, 'fecExportAvailable')
			&& StatementFields::hasEntries($o, 'fecEntries');

	}//end fecMandatoryExport()

	/**
	 * FEC: every exported entry carries the prescribed structural fields
	 * (JournalCode, EcritureNum, EcritureDate, CompteNum, PieceRef, Debit,
	 * Credit). Read from fecStructuredEntries — the field-complete FEC view
	 * distinct from the balance-only fecEntries.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function fecFieldStructure(array $o): bool {
		return NationalReportingConditions::fecFieldStructureValid($o);

	}//end fecFieldStructure()

	/**
	 * ESEF: a listed issuer's IFRS notes are block-tagged at section level;
	 * a non-listed statement is vacuously in scope-compliant.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefBlockTaggingNotes(array $o): bool {
		return StatementFields::notListedOr($o, static fn (array $object): bool => CheckFields::isTrue($object, 'notesBlockTagged'));

	}//end esefBlockTaggingNotes()

	/**
	 * ESEF: where an extension element is used it is anchored to the closest
	 * standard taxonomy element(s); when no extension is used the rule is
	 * vacuously satisfied. Only relevant for listed issuers.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefTaxonomyExtension(array $o): bool {
		return StatementFields::notListedOr($o, static fn (array $object): bool => NationalReportingConditions::taxonomyExtensionValid($object));

	}//end esefTaxonomyExtension()

	/**
	 * Backfill the fields these tail predicates read onto the EXISTING
	 * FinancialStatement rows (the four samples seeded by FinancialStatementsChecks),
	 * with defaults that satisfy every predicate above. The nested asset/equity class
	 * totals reconcile to the existing balanceSheet figures (fixedAssets 120000,
	 * currentAssets 80000, equity 90000, liabilities 100000).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return self::SEED_SPEC;

	}//end seedSpec()

	// ===================== private helpers =====================
}//end class
