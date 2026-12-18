<?php

/**
 * Shillinq ledger-integrity rule predicates (LedgerIntegrityAccessRules).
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

/**
 * Ledger access and export rules and the first retention rules of LedgerIntegrityChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait LedgerIntegrityAccessRules {
	/**
	 * Rule be-wer-no-blank-no-alteration holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function beWerNoBlankNoAlteration(array $o): bool {
		return self::noBlankNoGap($o);

	}//end beWerNoBlankNoAlteration()

	/**
	 * Rule es-ccom-29-no-blank-no-gap holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function esCcom29NoBlankNoGap(array $o): bool {
		return self::noBlankNoGap($o);

	}//end esCcom29NoBlankNoGap()

	/**
	 * Rule it-cc-2219-orderly holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCc2219Orderly(array $o): bool {
		return self::noBlankNoGap($o);

	}//end itCc2219Orderly()

	/**
	 * Rule it-cad-digital-conservazione holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function itCadDigitalConservazione(array $o): bool {
		return (CheckFields::isTrue($o, 'integrityVerified') && self::present($o, 'validationDate'));

	}//end itCadDigitalConservazione()

	/**
	 * Rule eu-vat-2006112-art233-integrity holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euVat2006112Art233Integrity(array $o): bool {
		return CheckFields::isTrue($o, 'integrityVerified');

	}//end euVat2006112Art233Integrity()

	/**
	 * Rule eu-vat-2006112-art244-storage holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euVat2006112Art244Storage(array $o): bool {
		return self::present($o, 'sourceReference');

	}//end euVat2006112Art244Storage()

	/**
	 * Rule eu-vat-2006112-art248a-access holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euVat2006112Art248aAccess(array $o): bool {
		return CheckFields::isTrue($o, 'archiveAvailable');

	}//end euVat2006112Art248aAccess()

	/**
	 * Rule eu-saft-oecd-audit-file holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function euSaftOecdAuditFile(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end euSaftOecdAuditFile()

	/**
	 * Rule pt-saft-pt-mandatory holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function ptSaftPtMandatory(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end ptSaftPtMandatory()

	/**
	 * Rule pl-jpk-vat-mandatory holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function plJpkVatMandatory(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end plJpkVatMandatory()

	/**
	 * Rule ro-d406-saft-mandatory holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function roD406SaftMandatory(array $o): bool {
		return CheckFields::isTrue($o, 'saftExportable');

	}//end roD406SaftMandatory()

	/**
	 * Rule us-irs-electronic-records holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function usIrsElectronicRecords(array $o): bool {
		return CheckFields::isTrue($o, 'archiveAvailable');

	}//end usIrsElectronicRecords()

	/**
	 * NL 7y (AWR §52 / BW 2:10), DE 8y (AO/HGB/UStG), FR 10y + 6y (Code de
	 * commerce / LPF), BE 10y (BTW), ES 6y + 4y (Código de Comercio / LGT),
	 * IT 10y (Codice Civile / DPR 600), EU VAT 244 storage, US 3y/6y/7y/4y.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlAwr52General7y(array $o): bool {
		return self::retainsYears($o, 7);

	}//end nlAwr52General7y()

	/**
	 * Rule nl-awr52-realestate-10y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlAwr52Realestate10y(array $o): bool {
		return self::retainsYears($o, 10);

	}//end nlAwr52Realestate10y()

	/**
	 * Rule nl-bw2-10-retain-7y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function nlBw210Retain7y(array $o): bool {
		return self::retainsYears($o, 7);

	}//end nlBw210Retain7y()

	/**
	 * Rule de-ao147-3-books-8y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deAo1473Books8y(array $o): bool {
		return self::retainsYears($o, 8);

	}//end deAo1473Books8y()

	/**
	 * Rule de-ao147-belege-8y-beg4 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deAo147Belege8yBeg4(array $o): bool {
		return self::retainsYears($o, 8);

	}//end deAo147Belege8yBeg4()

	/**
	 * Rule de-ao147-commercial-letters-6y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deAo147CommercialLetters6y(array $o): bool {
		return self::retainsYears($o, 6);

	}//end deAo147CommercialLetters6y()

	/**
	 * Rule de-hgb257-4-books-8y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deHgb2574Books8y(array $o): bool {
		return self::retainsYears($o, 8);

	}//end deHgb2574Books8y()

	/**
	 * Rule de-hgb257-letters-6y holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function deHgb257Letters6y(array $o): bool {
		return self::retainsYears($o, 6);

	}//end deHgb257Letters6y()
}
