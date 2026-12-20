<?php

/**
 * Shillinq national extra-tail statement rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;


/**
 * The Italian and Spanish statement predicates and the Belgian filing predicates of NationalExtraTailChecks. Uses the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait NationalExtraStatementRules {
	/**
	 * art. 2423 c.c.: the financial statements are expressed in euro and
	 * may be rounded to the euro (currency EUR + roundedToEuro flag set).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt2423EuroRounding(array $o): bool {
		return self::equalsField($o, 'currency', 'EUR')
			&& self::isTrue($o, 'roundedToEuro');

	}//end itCcArt2423EuroRounding()

	/**
	 * art. 2424 c.c.: the balance sheet follows the statutory layout —
	 * assets and the equity/provisions/liabilities side are all present
	 * (the gross account-form layout already modelled).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt2424BalanceSheetSchema(array $o): bool {
		return self::balanceLayoutComplete($o);

	}//end itCcArt2424BalanceSheetSchema()

	/**
	 * art. 2425 c.c.: the income statement follows the by-nature scalar
	 * layout — turnover (A), production costs (B), financial result (C)
	 * and the result are all present.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt2425IncomeStatementSchema(array $o): bool {
		return self::pnlLayoutComplete($o);

	}//end itCcArt2425IncomeStatementSchema()

	/**
	 * OIC 12: the composition/layout of balance sheet, income statement and
	 * notes follow the OIC schemes — all three component statements present.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itOic12StatementStructure(array $o): bool {
		return self::hasComponent($o, 'balance')
			&& self::hasComponent($o, 'pnl')
			&& self::hasComponent($o, 'notes');

	}//end itOic12StatementStructure()

	/**
	 * art. 2426 n.9 c.c. / OIC 13: inventories are measured at the lower of
	 * cost and net realisable value.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt24269InventoriesLowerOf(array $o): bool {
		return self::inventoryLowerOf($o);

	}//end itCcArt24269InventoriesLowerOf()

	/**
	 * Rule it-oic13-inventories holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itOic13Inventories(array $o): bool {
		return self::inventoryLowerOf($o)
			&& self::inventoryCostFormulaOk($o);

	}//end itOic13Inventories()

	/**
	 * art. 2426 n.10 c.c.: the cost of fungible inventories uses
	 * weighted-average / FIFO / LIFO; any difference from current cost is
	 * disclosed in the notes (formula stated + disclosure flag set).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt242610InventoryCostFormula(array $o): bool {
		return self::inventoryCostFormulaOk($o)
			&& self::isTrue($o, 'inventoryCostFormulaDisclosed');

	}//end itCcArt242610InventoryCostFormula()

	/**
	 * art. 2435-bis c.c.: the abbreviated schema may only be used by an
	 * entity within the size thresholds — abbreviated implies micro/small.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCcArt2435bisAbbreviated(array $o): bool {
		return self::abbreviatedAllowed($o);

	}//end itCcArt2435bisAbbreviated()

	/**
	 * OIC 34 (Ricavi): applies to periods beginning on/after 2024-01-01 —
	 * a statement whose period starts on/after that date records that the
	 * standard was applied; an earlier period is out of scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itOic34Effective2024(array $o): bool {
		return self::periodStartsBefore($o, '2024-01-01')
			|| self::isTrue($o, 'oic34Applied');

	}//end itOic34Effective2024()

	/**
	 * norma 10ª: existencias measured at the lower of cost (weighted-average
	 * or FIFO) and net realisable value.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esPgcNorma10Existencias(array $o): bool {
		return self::inventoryLowerOf($o)
			&& self::inventoryCostFormulaOk($o);

	}//end esPgcNorma10Existencias()

	/**
	 * Resolución ICAC 10-feb-2021 (norma 14ª revenue): applies to periods
	 * beginning on/after 2021-01-01 — such a statement records that the
	 * five-step revenue model is applied; an earlier period is out of scope.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esPgcNorma14Icac2021(array $o): bool {
		return self::periodStartsBefore($o, '2021-01-01')
			|| self::isTrue($o, 'icac2021RevenueApplied');

	}//end esPgcNorma14Icac2021()

	/**
	 * PGC parte 3ª (modelo normal): the annual accounts comprise balance,
	 * P&L, statement of changes in equity, cash-flow and notes — for an
	 * entity on the normal model all five components are present.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esPgcCuentasAnualesNormal(array $o): bool {
		return self::isAbbreviatedModel($o)
			|| self::normalModelComplete($o);

	}//end esPgcCuentasAnualesNormal()

	/**
	 * PGC modelo abreviado: undertakings within the thresholds may use the
	 * abbreviated model and are exempt from the cash-flow statement —
	 * abbreviated implies micro/small.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esPgcCuentasAnualesAbreviado(array $o): bool {
		return self::abbreviatedAllowed($o);

	}//end esPgcCuentasAnualesAbreviado()

	/**
	 * PGC de PYMES: the simplified PGC may be applied only by an entity
	 * within the PYMES thresholds — pymes implies micro/small.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esPgcPymes(array $o): bool {
		return self::pymesAllowed($o);

	}//end esPgcPymes()

	/**
	 * BNB/NBB models: annual accounts are drawn up on a standard model
	 * (full/abbreviated/micro) matching the size category — the declared
	 * statement model is consistent with the declared size class.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beCarAnnualAccountsModels(array $o): bool {
		return self::statementModelConsistent($o);

	}//end beCarAnnualAccountsModels()

	/**
	 * NBB filing: accounts are filed within 30 days of approval and at most
	 * seven months after year-end.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beNbbFiling(array $o): bool {
		return self::filedAfterAdoptionWithinDays($o, 30)
			&& self::filedWithinMonths($o, 7);

	}//end beNbbFiling()
}
