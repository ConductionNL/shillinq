<?php

/**
 * Shillinq ledger-integrity rule predicates (LedgerIntegrityRetentionRules).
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
 * Ledger retention-period rules (NL, DE, FR, BE, ES, IT, US) of LedgerIntegrityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait LedgerIntegrityRetentionRules {
	/**
	 * Rule de-ustg14b-invoice-8y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deUstg14bInvoice8y(array $o): bool {
		return self::retainsYears($o, 8);

	}//end deUstg14bInvoice8y()

	/**
	 * Rule fr-comm-l123-22-10y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frCommL1232210y(array $o): bool {
		return self::retainsYears($o, 10);

	}//end frCommL1232210y()

	/**
	 * Rule fr-lpf-l102b-6y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function frLpfL102b6y(array $o): bool {
		return self::retainsYears($o, 6);

	}//end frLpfL102b6y()

	/**
	 * Rule be-wvv-3-65-10y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beWvv36510y(array $o): bool {
		return self::retainsYears($o, 10);

	}//end beWvv36510y()

	/**
	 * Rule be-vat-invoice-10y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beVatInvoice10y(array $o): bool {
		return self::retainsYears($o, 10);

	}//end beVatInvoice10y()

	/**
	 * Rule es-ccom-30-6y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esCcom306y(array $o): bool {
		return self::retainsYears($o, 6);

	}//end esCcom306y()

	/**
	 * Rule es-lgt-66-tax-4y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esLgt66Tax4y(array $o): bool {
		return self::retainsYears($o, 4);

	}//end esLgt66Tax4y()

	/**
	 * Rule it-cc-2220-10y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCc222010y(array $o): bool {
		return self::retainsYears($o, 10);

	}//end itCc222010y()

	/**
	 * Rule it-dpr600-tax-records holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itDpr600TaxRecords(array $o): bool {
		return self::retainsYears($o, 10);

	}//end itDpr600TaxRecords()

	/**
	 * Rule us-irs-general-3y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIrsGeneral3y(array $o): bool {
		return self::retainsYears($o, 3);

	}//end usIrsGeneral3y()

	/**
	 * Rule us-irs-substantial-omission-6y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIrsSubstantialOmission6y(array $o): bool {
		return self::retainsYears($o, 6);

	}//end usIrsSubstantialOmission6y()

	/**
	 * Rule us-irs-worthless-security-7y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIrsWorthlessSecurity7y(array $o): bool {
		return self::retainsYears($o, 7);

	}//end usIrsWorthlessSecurity7y()

	/**
	 * Rule us-irs-employment-tax-4y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIrsEmploymentTax4y(array $o): bool {
		return self::retainsYears($o, 4);

	}//end usIrsEmploymentTax4y()

	/**
	 * Rule us-sox-103-auditor-workpapers-7y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usSox103AuditorWorkpapers7y(array $o): bool {
		return self::retainsYears($o, 7);

	}//end usSox103AuditorWorkpapers7y()

	/**
	 * Rule us-sox-802-records-5y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usSox802Records5y(array $o): bool {
		return self::retainsYears($o, 5);

	}//end usSox802Records5y()
}
