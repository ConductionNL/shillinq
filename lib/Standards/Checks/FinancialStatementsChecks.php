<?php

/**
 * National Financial-Statement Reporting Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contributes executable checks for the `national-reporting` rule domain to the
 * RuleEngine. The predicates map the statutory annual-accounts obligations of the
 * NL (BW 2 Titel 9), DE (HGB), FR (PCG / FEC / greffe) and EU (ESEF iXBRL)
 * frameworks onto a structured FinancialStatement object — statement composition,
 * balance-sheet and profit-and-loss layout, the gross/no-netting principle, size
 * classification against the statutory thresholds, the audit duty, the
 * preparation/filing deadlines and the listed-issuer ESEF tagging obligations.
 *
 * FinancialStatement has no existing rows in the local register, so this provider
 * also implements SeedsObjects and supplies one fully-compliant sample per
 * jurisdiction (NL / DE / FR / EU-listed); the seeder creates them so the audit
 * actually evaluates these checks. Narrative chart-of-accounts class rules
 * (RGS / SKR04 / PCG account classes), the SAF-T master-file group rules and the
 * "verify" judgemental rules are intentionally not registered here — they would
 * require a ledger-export artefact or human judgement shillinq does not model.
 *
 * Each predicate is `fn(array $object, array $context): bool` — true when the rule
 * is satisfied — and is side-effect free and self-contained (it inlines its logic
 * via the private static helpers on this class rather than reaching into
 * RuleEngine). Every ruleId is a real `machineCheckable` id from
 * lib/Standards/rules/national-reporting.json.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.DocCommentAlignment, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

use OCA\Shillinq\Standards\Support\ChecksStatementLayout;

/**
 * Executable national financial-statement reporting checks against FinancialStatement.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): this class enumerates every national
 * reporting rule the catalogue defines; inherent complexity. Variable
 * renames deferred pending a dedicated pass.
 */
class FinancialStatementsChecks implements CheckProvider, SeedsObjects {
	use ChecksStatementLayout;

	/**
	 * The fields every seeded FinancialStatement shares: a small entity that
	 * exceeds at most one of each jurisdiction's small/medium thresholds, so
	 * 'small' is the consistent class and audit is not required.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_STATEMENT_BASE = [
		'statementType' => 'annual',
		'framework' => 'bw',
		'reportingPeriodStart' => '2025-01-01',
		'reportingPeriodEnd' => '2025-12-31',
		'currency' => 'EUR',
		'balanceTotal' => 200000.0,
		'turnover' => 500000.0,
		'employees' => 12.0,
		'sizeClass' => 'small',
		'sizeClassPriorYear' => 'small',
		'balanceSheet' => [
			'fixedAssets' => 120000.0,
			'currentAssets' => 80000.0,
			'equity' => 90000.0,
			'provisions' => 10000.0,
			'liabilities' => 100000.0,
		],
		'profitAndLoss' => [
			'netTurnover' => 500000.0,
			'operatingExpenses' => 430000.0,
			'financialResult' => -5000.0,
			'result' => 65000.0,
		],
		'plPresentationModel' => 'categorical',
		'balanceForm' => 'account',
		'plForm' => 'vertical',
		'priorYearComparatives' => true,
		'itemsNetted' => false,
		'components' => ['balance', 'pnl', 'notes'],
		'audited' => false,
		'preparedDate' => '2026-05-31',
		'adoptionDate' => '2026-06-15',
		'filedDate' => '2026-06-20',
		'xhtmlFormat' => false,
		'iXbrlTagged' => false,
		'detailTaggedPrimary' => false,
		'listedOnRegulatedMarket' => false,
		'fecEntries' => [
			['entryNum' => '1', 'debit' => 1000.0, 'credit' => 1000.0],
			['entryNum' => '2', 'debit' => 250.5, 'credit' => 250.5],
		],
	];

	/**
	 * An EU listed issuer on top of the base: consolidated IFRS, in ESEF scope and
	 * fully tagged.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_EU_LISTED_ISSUER = [
		'jurisdiction' => 'NL',
		'framework' => 'ifrs',
		'language' => 'nl',
		'statementType' => 'consolidated',
		'listedOnRegulatedMarket' => true,
		'xhtmlFormat' => true,
		'iXbrlTagged' => true,
		'detailTaggedPrimary' => true,
	];

	/**
	 * NL size thresholds (BW 2:395a/396/397): [balanceTotal, turnover, employees].
	 *
	 * @var array<string, array<int, float>>
	 */
	private const NL_THRESHOLDS = [
		'micro' => [450000.0, 900000.0, 10.0],
		'small' => [7500000.0, 15000000.0, 50.0],
		'medium' => [25000000.0, 50000000.0, 250.0],
	];

	/**
	 * DE size thresholds (HGB 267/267a, 2024): [balanceTotal, turnover, employees].
	 *
	 * @var array<string, array<int, float>>
	 */
	private const DE_THRESHOLDS = [
		'micro' => [450000.0, 900000.0, 10.0],
		'small' => [7500000.0, 15000000.0, 50.0],
		'medium' => [25000000.0, 50000000.0, 250.0],
	];

	/**
	 * Per-object-type, per-rule predicates for the `national-reporting` domain.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'FinancialStatement' => [
				...self::dutchStatutoryChecks(),
				...self::germanStatutoryChecks(),
				...self::ledgerAndElectronicFilingChecks(),
			],
		];

	}//end checks()

	/**
	 * The Dutch Civil Code (BW 2 Title 9) predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function dutchStatutoryChecks(): array {
		return [
			// ===== NL — Burgerlijk Wetboek Boek 2, Titel 9. =====
			'bw-art362-6-euro-language' => self::bwArt3626EuroLanguage(...),
			'bw-art363-aggregation' => self::bwArt363Aggregation(...),
			'bw-art364-balance-layout' => self::bwArt364BalanceLayout(...),
			'bw-art377-pnl-layout' => self::bwArt377PnlLayout(...),
			'bw-art395a-micro' => self::bwArt395aMicro(...),
			'bw-art396-small' => self::bwArt396Small(...),
			'bw-art397-medium' => self::bwArt397Medium(...),
			'bw-art398-consistency-regime' => self::bwArt398ConsistencyRegime(...),
			'bw-art394-filing-kvk' => self::bwArt394FilingKvk(...),
			'bw-art210-prepare-deadline' => self::bwArt210PrepareDeadline(...),
			'bw-art393-audit' => self::bwArt393Audit(...),
		];

	}//end dutchStatutoryChecks()

	/**
	 * The German Commercial Code (HGB) predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function germanStatutoryChecks(): array {
		return [
			// ===== DE — Handelsgesetzbuch. =====
			'hgb-242-financial-statements' => self::hgb242FinancialStatements(...),
			'hgb-244-language-currency' => self::hgb244LanguageCurrency(...),
			'hgb-246-completeness-gross' => self::hgb246CompletenessGross(...),
			'hgb-266-balance-structure' => self::hgb266BalanceStructure(...),
			'hgb-275-pnl-vertical' => self::hgb275PnlVertical(...),
			'hgb-267-size-classes' => self::hgb267SizeClasses(...),
			'hgb-267-small-thresholds-2024' => self::hgb267SmallThresholds2024(...),
			'hgb-267-medium-thresholds-2024' => self::hgb267MediumThresholds2024(...),
			'hgb-267a-micro' => self::hgb267aMicro(...),
			'hgb-316-audit-duty' => self::hgb316AuditDuty(...),
			'hgb-325-disclosure-deadline' => self::hgb325DisclosureDeadline(...),
		];

	}//end germanStatutoryChecks()

	/**
	 * The ledger-export and electronic-filing predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function ledgerAndElectronicFilingChecks(): array {
		return [
			// ===== FR — PCG / FEC / greffe. =====
			'fec-balanced-entries' => self::fecBalancedEntries(...),
			'fr-filing-greffe' => self::frFilingGreffe(...),
			'fr-audit-cac-thresholds' => self::frAuditCacThresholds(...),

			// ===== EU — ESEF. =====
			'esef-scope-listed-only' => self::esefScopeListedOnly(...),
			'esef-xhtml-format' => self::esefXhtmlFormat(...),
			'esef-ixbrl-consolidated' => self::esefIxbrlConsolidated(...),
			'esef-detailed-primary' => self::esefDetailedPrimary(...),
		];

	}//end ledgerAndElectronicFilingChecks()

	/**
	 * art. 362(6): the accounts of an NL entity are drawn up in euros and
	 * in Dutch (currency EUR, language Dutch), unless another
	 * currency/language is justified. Applies to NL-jurisdiction
	 * statements only — a foreign entity's accounts are out of its scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt3626EuroLanguage(array $o): bool {
		return FinancialStatementsConditions::jurisdictionNot($o, 'NL')
			|| (StatementFields::equalsField($o, 'currency', 'EUR') && FinancialStatementsConditions::langIs($o, 'nl'));

	}//end bwArt3626EuroLanguage()

	/**
	 * art. 363: items are not netted and each carries a prior-year
	 * comparative (gross presentation + comparatives).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt363Aggregation(array $o): bool {
		return CheckFields::isFalse($o, 'itemsNetted')
			&& CheckFields::isTrue($o, 'priorYearComparatives');

	}//end bwArt363Aggregation()

	/**
	 * art. 364: the balance sheet splits assets into fixed + current and
	 * the credit side into equity, provisions and liabilities.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt364BalanceLayout(array $o): bool {
		return self::balanceLayoutComplete($o);

	}//end bwArt364BalanceLayout()

	/**
	 * art. 377: the P&L is presented in a statutory model (categorical or
	 * functional) showing net turnover, operating expenses, financial
	 * result and the result.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt377PnlLayout(array $o): bool {
		return self::pnlLayoutComplete($o)
			&& FinancialStatementsConditions::inEnum($o, 'plPresentationModel', ['categorical', 'functional']);

	}//end bwArt377PnlLayout()

	/**
	 * art. 395a: a micro classification holds only when at most one of the
	 * three micro thresholds is exceeded.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt395aMicro(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::NL_THRESHOLDS, 'micro');

	}//end bwArt395aMicro()

	/**
	 * art. 396: a small classification holds only when at most one small
	 * threshold is exceeded.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt396Small(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::NL_THRESHOLDS, 'small');

	}//end bwArt396Small()

	/**
	 * art. 397: a medium classification holds only when at most one medium
	 * threshold is exceeded.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt397Medium(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::NL_THRESHOLDS, 'medium');

	}//end bwArt397Medium()

	/**
	 * art. 398: a different size regime may only be applied once the
	 * criteria are met on two consecutive balance dates — so the declared
	 * size class must equal the prior-year size class (stable regime), or
	 * the prior year is unknown.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt398ConsistencyRegime(array $o): bool {
		return FinancialStatementsConditions::regimeStable($o);

	}//end bwArt398ConsistencyRegime()

	/**
	 * art. 394: the accounts are filed with the KvK within 12 months of
	 * year-end (and the filing date is on/after the period end).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt394FilingKvk(array $o): bool {
		return FinancialStatementsConditions::filedWithin($o, 12);

	}//end bwArt394FilingKvk()

	/**
	 * art. 210: management prepares the accounts within (5 + up to 5 =) at
	 * most 10 months of year-end.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt210PrepareDeadline(array $o): bool {
		return FinancialStatementsConditions::preparedWithin($o, 10);

	}//end bwArt210PrepareDeadline()

	/**
	 * art. 393: entities that are not small (medium/large) must be audited
	 * by a registered external auditor.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function bwArt393Audit(array $o): bool {
		return FinancialStatementsConditions::auditDutyWith($o);

	}//end bwArt393Audit()

	/**
	 * §242 + §242(3): the Jahresabschluss comprises a balance sheet and a
	 * profit-and-loss account (both component statements present).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb242FinancialStatements(array $o): bool {
		return self::hasComponent($o, 'balance')
			&& self::hasComponent($o, 'pnl');

	}//end hgb242FinancialStatements()

	/**
	 * §244: a DE merchant's Jahresabschluss is prepared in German and in
	 * euros. Applies to DE-jurisdiction statements only — a foreign
	 * entity's accounts are out of its scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb244LanguageCurrency(array $o): bool {
		return FinancialStatementsConditions::jurisdictionNot($o, 'DE')
			|| (StatementFields::equalsField($o, 'currency', 'EUR') && FinancialStatementsConditions::langIs($o, 'de'));

	}//end hgb244LanguageCurrency()

	/**
	 * §246: completeness + gross principle — items are not offset
	 * (Saldierungsverbot).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb246CompletenessGross(array $o): bool {
		return CheckFields::isFalse($o, 'itemsNetted');

	}//end hgb246CompletenessGross()

	/**
	 * §266: the balance sheet is in account form (Kontoform) with the
	 * prescribed asset / equity-and-liabilities structure.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb266BalanceStructure(array $o): bool {
		return StatementFields::equalsField($o, 'balanceForm', 'account')
			&& self::balanceLayoutComplete($o);

	}//end hgb266BalanceStructure()

	/**
	 * §275: the P&L is presented in vertical/staggered form (Staffelform).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb275PnlVertical(array $o): bool {
		return StatementFields::equalsField($o, 'plForm', 'vertical')
			&& self::pnlLayoutComplete($o);

	}//end hgb275PnlVertical()

	/**
	 * §267: small/medium/large by exceeding at least two of three criteria —
	 * the declared class is internally consistent with the thresholds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb267SizeClasses(array $o): bool {
		return FinancialStatementsConditions::sizeClassDeclared($o)
			&& (FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'micro')
			&& FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'small')
			&& FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'medium'));

	}//end hgb267SizeClasses()

	/**
	 * §267(1) (2024): a small corporation does not exceed two of the small
	 * thresholds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb267SmallThresholds2024(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'small');

	}//end hgb267SmallThresholds2024()

	/**
	 * §267(2) (2024): a medium corporation does not exceed two of the
	 * medium thresholds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb267MediumThresholds2024(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'medium');

	}//end hgb267MediumThresholds2024()

	/**
	 * §267a: a micro corporation does not exceed two of the micro
	 * thresholds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb267aMicro(array $o): bool {
		return FinancialStatementsConditions::sizeClassConsistent($o, self::DE_THRESHOLDS, 'micro');

	}//end hgb267aMicro()

	/**
	 * §316: corporations that are not small must be audited.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb316AuditDuty(array $o): bool {
		return FinancialStatementsConditions::auditDutyWith($o);

	}//end hgb316AuditDuty()

	/**
	 * §325: disclosure within one year (12 months) of the balance-sheet
	 * date.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function hgb325DisclosureDeadline(array $o): bool {
		return FinancialStatementsConditions::filedWithin($o, 12);

	}//end hgb325DisclosureDeadline()

	/**
	 * FEC: every accounting entry is balanced (total debit equals total
	 * credit).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function fecBalancedEntries(array $o): bool {
		return FinancialStatementsConditions::fecBalanced($o);

	}//end fecBalancedEntries()

	/**
	 * greffe: approved accounts are filed within (up to two months
	 * electronically of) approval; enforced as filed on/after adoption and
	 * within two months of it.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFilingGreffe(array $o): bool {
		return FinancialStatementsConditions::filedAfterAdoptionWithin($o, 2);

	}//end frFilingGreffe()

	/**
	 * CAC audit thresholds: a statutory auditor is mandatory when two of
	 * (balance 5M / turnover 10M / 50 employees) are exceeded.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frAuditCacThresholds(array $o): bool {
		return FinancialStatementsConditions::frAuditConsistent($o);

	}//end frAuditCacThresholds()

	/**
	 * ESEF scope: tagging applies only to issuers on an EU regulated
	 * market — a non-listed statement is vacuously in scope-compliant.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefScopeListedOnly(array $o): bool {
		return CheckFields::isBool($o, 'listedOnRegulatedMarket');

	}//end esefScopeListedOnly()

	/**
	 * ESEF XHTML: a listed issuer's report is in XHTML format.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefXhtmlFormat(array $o): bool {
		return StatementFields::notListedOr($o, static fn (array $x): bool => CheckFields::isTrue($x, 'xhtmlFormat'));

	}//end esefXhtmlFormat()

	/**
	 * ESEF iXBRL: a listed issuer's consolidated IFRS statements are
	 * marked up with Inline XBRL.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefIxbrlConsolidated(array $o): bool {
		return StatementFields::notListedOr($o, static fn (array $x): bool => CheckFields::isTrue($x, 'iXbrlTagged'));

	}//end esefIxbrlConsolidated()

	/**
	 * ESEF detailed tagging: a listed issuer tags the primary statements at
	 * individual-value level.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esefDetailedPrimary(array $o): bool {
		return StatementFields::notListedOr($o, static fn (array $x): bool => CheckFields::isTrue($x, 'detailTaggedPrimary'));

	}//end esefDetailedPrimary()

	/**
	 * No field backfill on existing rows — FinancialStatement is a new type seeded
	 * wholesale by seedObjects().
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * One fully-compliant FinancialStatement per jurisdiction (NL / DE / FR / EU-listed),
	 * created only when the type is empty so the audit evaluates these checks. Each
	 * sample satisfies EVERY predicate above (the predicates are jurisdiction-agnostic;
	 * the rule jurisdiction only gates which rules run for a given audit context).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function seedObjects(): array {
		return [
			'FinancialStatement' => [
				[...self::SEED_STATEMENT_BASE, 'jurisdiction' => 'NL', 'language' => 'nl'],
				array_merge(self::SEED_STATEMENT_BASE, ['jurisdiction' => 'DE', 'framework' => 'hgb', 'language' => 'de']),
				array_merge(self::SEED_STATEMENT_BASE, ['jurisdiction' => 'FR', 'framework' => 'pcg', 'language' => 'fr']),
				[...self::SEED_STATEMENT_BASE, ...self::SEED_EU_LISTED_ISSUER],
			],
		];

	}//end seedObjects()

	// ===================== private helpers =====================
}//end class
