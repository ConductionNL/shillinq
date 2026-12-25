<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * VAT identifier shape
 *
 * The one list of EU VAT-identifier country prefixes and the VIES shape check
 * every VAT check reads (VatChecks, the ReadsVatFields providers and
 * TailCheckValues), so the list is kept in one place.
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;

/**
 * Whether a VAT identifier has the VIES shape.
 */
final class VatIdShape {
	/**
	 * ISO 3166-1 alpha-2 country prefixes accepted in an EU VAT identifier, plus the
	 * 'EL' alias Greece uses for VAT (instead of 'GR') and 'XI' (Northern Ireland).
	 *
	 * @var array<int, string>
	 */
	public const PREFIXES = [
		'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE',
		'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'GR', 'XI',
	];

	/**
	 * A VAT identifier is well-formed (VIES shape): an EU country prefix (or 'EL'/'XI')
	 * followed by at least two alphanumeric characters of the national body.
	 *
	 * @param string $vatId The VAT identifier.
	 *
	 * @return bool
	 */
	public static function isWellFormed(string $vatId): bool {
		$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vatId) ?? '');
		if (strlen($clean) < 4 || in_array(substr($clean, 0, 2), self::PREFIXES, true) === false) {
			return false;
		}

		$body = substr($clean, 2);
		return strlen($body) >= 2 && ctype_alnum($body) === true;
	}//end isWellFormed()
}//end class
