<?php

/**
 * Shillinq ledger-integrity rule predicates (LedgerIntegrityBookRules).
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

use OCA\Shillinq\Standards\Checks\CheckFields;
use OCA\Shillinq\Standards\Checks\GlTransactionLines;

/**
 * Ledger double-entry, immutability and German, French and southern European book rules of LedgerIntegrityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait LedgerIntegrityBookRules {
	/**
	 * built-in ledger-double-entry-balance: same arithmetic, attributed to
	 * the IFRS conceptual-framework double-entry principle. ---
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function glDoubleEntryBalanced(array $o): bool {
		return GlTransactionLines::balanced(transaction: $o);

	}//end glDoubleEntryBalanced()

	/**
	 * Per-transaction trial-balance proxy: each posted entry nets to zero,
	 * so the ledger reconciles to zero at any reporting date.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function glTrialBalanceReconciles(array $o): bool {
		return GlTransactionLines::balanced(transaction: $o);

	}//end glTrialBalanceReconciles()

	/**
	 * is locked against in-place edit; a reversed entry must name the entry
	 * it reverses, evidencing correction-by-offset rather than deletion. ---
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function glNoDeletionOnlyReversal(array $o): bool {
		return self::immutableOrReversal($o);

	}//end glNoDeletionOnlyReversal()

	/**
	 * Period-locking (recommended): a locked period carries the boolean flag.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function glPeriodLocking(array $o): bool {
		return self::isBool($o, 'periodLocked');

	}//end glPeriodLocking()

	/**
	 * Change audit-trail: at least one log entry carrying user + timestamp.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function glChangeAuditTrail(array $o): bool {
		return self::hasAuditTrail($o);

	}//end glChangeAuditTrail()

	/**
	 * Rule de-hgb239-2-timely-orderly holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deHgb2392TimelyOrderly(array $o): bool {
		return self::completeAndDated($o);

	}//end deHgb2392TimelyOrderly()

	/**
	 * Rule de-ao146-1-timely-complete holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deAo1461TimelyComplete(array $o): bool {
		return self::completeAndDated($o);

	}//end deAo1461TimelyComplete()

	/**
	 * Rule de-gobd-vollstaendigkeit holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGobdVollstaendigkeit(array $o): bool {
		return self::completeAndDated($o);

	}//end deGobdVollstaendigkeit()

	/**
	 * Rule de-gobd-zeitgerechte-buchungen holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGobdZeitgerechteBuchungen(array $o): bool {
		return self::present($o, 'postingDate');

	}//end deGobdZeitgerechteBuchungen()

	/**
	 * Rule de-hgb239-3-no-undetectable-change holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deHgb2393NoUndetectableChange(array $o): bool {
		return self::immutableWithTrail($o);

	}//end deHgb2393NoUndetectableChange()

	/**
	 * Rule de-ao146-4-no-unrecorded-change holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deAo1464NoUnrecordedChange(array $o): bool {
		return self::immutableWithTrail($o);

	}//end deAo1464NoUnrecordedChange()

	/**
	 * Rule de-gobd-unveraenderbarkeit holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGobdUnveraenderbarkeit(array $o): bool {
		return self::immutableWithTrail($o);

	}//end deGobdUnveraenderbarkeit()

	/**
	 * Rule de-gobd-belegfunktion holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGobdBelegfunktion(array $o): bool {
		return self::present($o, 'sourceReference');

	}//end deGobdBelegfunktion()

	/**
	 * Rule de-gobd-datenzugriff-z3 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deGobdDatenzugriffZ3(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end deGobdDatenzugriffZ3()

	/**
	 * Rule fr-fec-mandatory-export holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFecMandatoryExport(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end frFecMandatoryExport()

	/**
	 * Rule fr-fec-validated-entries holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFecValidatedEntries(array $o): bool {
		return self::validatedEntry($o);

	}//end frFecValidatedEntries()

	/**
	 * Rule fr-fec-18-fields holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frFec18Fields(array $o): bool {
		return self::fecFieldsPresent($o);

	}//end frFec18Fields()

	/**
	 * Rule fr-pcg-chronological-irreversible holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frPcgChronologicalIrreversible(array $o): bool {
		return (self::present($o, 'postingDate') && CheckFields::isTrue($o, 'irreversible'));

	}//end frPcgChronologicalIrreversible()

	/**
	 * Rule fr-nf525-inalterability holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frNf525Inalterability(array $o): bool {
		return self::immutableOrReversal($o);

	}//end frNf525Inalterability()

	/**
	 * Rule fr-comm-l123-22-no-blank-no-gap holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frCommL12322NoBlankNoGap(array $o): bool {
		return self::noBlankNoGap($o);

	}//end frCommL12322NoBlankNoGap()
}
