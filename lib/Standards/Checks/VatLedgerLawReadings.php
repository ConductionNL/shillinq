<?php

/**
 * VAT and ledger-law readings
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The readers behind the triangulation, SME-exemption, pro-rata, adjustment, FEC, NF525 and Portuguese-chain predicates.
 * Moved out of VatBbvLedgerTailChecks so that class keeps the rule registry and the
 * predicates; behaviour is unchanged.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * VAT and ledger-law readings.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class VatLedgerLawReadings {
	/**
	 * EU VAT identifier country prefixes (incl. Greece's 'EL' and 'XI').
	 *
	 * @var array<int, string>
	 */
	private const VAT_PREFIXES = [
		'AT',
		'BE',
		'BG',
		'CY',
		'CZ',
		'DE',
		'DK',
		'EE',
		'EL',
		'ES',
		'FI',
		'FR',
		'GR',
		'HR',
		'HU',
		'IE',
		'IT',
		'LT',
		'LU',
		'LV',
		'MT',
		'NL',
		'PL',
		'PT',
		'RO',
		'SE',
		'SI',
		'SK',
		'XI',
	];

	/**
	 * The art.-141 triangulation conditions are met: the three parties (seller,
	 * intermediary, final customer) are in three DIFFERENT Member States, the goods
	 * are delivered directly to the final customer, and the final customer's VAT id
	 * (the reverse-charge debtor) is well-formed.
	 *
	 * @param array<string, mixed> $o The invoice.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function triangulationConditionsWith(array $o): bool {
		$a = self::country((string)($o['sellerCountryCode'] ?? ''));
		$b = self::country((string)($o['intermediaryCountryCode'] ?? ''));
		$c = self::country((string)($o['finalCustomerCountryCode'] ?? ''));
		if ($a === '' || $b === '' || $c === '') {
			return false;
		}

		if ($a === $b || $a === $c || $b === $c) {
			return false;
		}

		return self::truthy($o, 'directDelivery') === true
			&& self::vatIdShapeOk((string)($o['finalCustomerVatId'] ?? ''));

	}//end triangulationConditionsMet()

	/**
	 * The invoice carries a reverse-charge mention (art. 226(11a) / 197): a
	 * boolean flag, OR free-text that mentions reverse charge / btw verlegd.
	 *
	 * @param array<string, mixed> $o The invoice.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function hasReverseChargeMention(array $o): bool {
		if (self::truthy($o, 'reverseChargeMention') === true) {
			return true;
		}

		$note = strtolower((string)($o['invoiceNote'] ?? ''));
		return strpos($note, 'reverse charge') !== false
			|| strpos($note, 'btw verlegd') !== false
			|| strpos($note, 'verlegd') !== false;

	}//end hasReverseChargeMention()

	/**
	 * The SME exemption is internally consistent: a stated annual turnover below the
	 * stated national threshold, and — where the cross-border Union SME scheme is
	 * used — a stated Union-wide turnover at most EUR 100 000.
	 *
	 * @param array<string, mixed> $o The invoice.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function smeExemptionConsistent(array $o): bool {
		if (self::numericPresent($o, 'annualTurnover') === false
			|| self::numericPresent($o, 'smeThreshold') === false
		) {
			return false;
		}

		if ((float)$o['annualTurnover'] > (float)$o['smeThreshold']) {
			return false;
		}

		if (self::truthy($o, 'crossBorderSme') === true) {
			return self::numericPresent($o, 'unionTurnover') === true
				&& (float)$o['unionTurnover'] <= 100000.0;
		}

		return true;
	}//end smeExemptionConsistent()

	/**
	 * The pro-rata deduction is internally consistent: a deductible proportion in
	 * [0,100] is recorded and the deductible VAT equals the input (tax) amount times
	 * that proportion (to the cent).
	 *
	 * @param array<string, mixed> $o The purchase transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function proRataConsistent(array $o): bool {
		if (self::numericPresent($o, 'proRataPercent') === false
			|| self::numericPresent($o, 'taxAmount') === false
			|| self::numericPresent($o, 'deductibleVatAmount') === false
		) {
			return false;
		}

		$pct = (float)$o['proRataPercent'];
		if ($pct < 0.0 || $pct > 100.0) {
			return false;
		}

		$expected = ((float)$o['taxAmount']) * $pct / 100.0;
		return self::centsEqual($expected, (float)$o['deductibleVatAmount']);
	}//end proRataConsistent()

	/**
	 * The deduction adjustment is internally consistent: an adjustment amount is
	 * recorded as a number, and — for capital goods — a positive whole-year revision
	 * period is recorded (NL: 5y movables, 10y immovable property).
	 *
	 * @param array<string, mixed> $o The purchase transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function adjustmentConsistent(array $o): bool {
		if (self::numericPresent($o, 'adjustmentAmount') === false) {
			return false;
		}

		if (self::truthy($o, 'capitalGood') === true) {
			return self::numericPresent($o, 'adjustmentPeriodYears') === true
				&& (float)$o['adjustmentPeriodYears'] > 0.0;
		}

		return true;
	}//end adjustmentConsistent()

	// ===================== ledger-tail helpers =====================

	/**
	 * A FR FEC export descriptor is attached.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function hasFecExport(array $o): bool {
		return is_array(($o['fecExport'] ?? null)) === true;
	}//end hasFecExport()

	/**
	 * The FEC export descriptor is well-formed: a flat text or XML file type, a tab
	 * or pipe delimiter, a non-empty encoding, and a file name matching
	 * SIREN(9 digits) + 'FEC' + closing date (YYYYMMDD) with the file extension.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function fecExportFormatOk(array $o): bool {
		$fec = ($o['fecExport'] ?? []);
		if (is_array($fec) === false) {
			return false;
		}

		$fileType = strtolower(trim((string)($fec['fileType'] ?? '')));
		$delimiter = strtolower(trim((string)($fec['delimiter'] ?? '')));
		$encoding = trim((string)($fec['encoding'] ?? ''));
		$fileName = trim((string)($fec['fileName'] ?? ''));

		if (in_array($fileType, ['text', 'txt', 'xml'], true) === false) {
			return false;
		}

		if (in_array($delimiter, ['tab', 'pipe'], true) === false) {
			return false;
		}

		if ($encoding === '') {
			return false;
		}

		// SIREN (9 digits) + 'FEC' + YYYYMMDD + extension.
		return preg_match('/^[0-9]{9}FEC[0-9]{8}\.(txt|xml)$/i', $fileName) === 1;
	}//end fecExportFormatOk()

	/**
	 * A NF525 periodic-closing record is attached.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function hasNf525Closing(array $o): bool {
		return is_array(($o['nf525Closing'] ?? null)) === true;
	}//end hasNf525Closing()

	/**
	 * The NF525 closing record is well-formed: a recognised closing period (daily /
	 * monthly / annual), a numeric perpetual running total (grand total perpétuel),
	 * a positive gapless sequence number and a non-empty integrity signature.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function nf525ClosingOk(array $o): bool {
		$rec = ($o['nf525Closing'] ?? []);
		if (is_array($rec) === false) {
			return false;
		}

		$period = strtolower(trim((string)($rec['period'] ?? '')));
		if (in_array($period, ['daily', 'monthly', 'annual'], true) === false) {
			return false;
		}

		if (is_numeric($rec['perpetualTotal'] ?? null) === false) {
			return false;
		}

		$seq = ($rec['sequenceNumber'] ?? null);
		if (is_numeric($seq) === false || (float)$seq <= 0.0) {
			return false;
		}

		return trim((string)($rec['signature'] ?? '')) !== '';
	}//end nf525ClosingOk()

	/**
	 * A PT certified-invoicing chain link is attached.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function hasPtChain(array $o): bool {
		return is_array(($o['ptChain'] ?? null)) === true;
	}//end hasPtChain()

	/**
	 * The PT chain link is well-formed: a non-empty ATCUD, a document hash and the
	 * previous document's hash, so the document forms an unbroken, tamper-evident
	 * chain.
	 *
	 * @param array<string, mixed> $o The GL transaction.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function ptChainOk(array $o): bool {
		$chain = ($o['ptChain'] ?? []);
		if (is_array($chain) === false) {
			return false;
		}

		return trim((string)($chain['atcud'] ?? '')) !== ''
			&& trim((string)($chain['hash'] ?? '')) !== ''
			&& trim((string)($chain['previousHash'] ?? '')) !== '';

	}//end ptChainOk()

	// ===================== BBV helpers =====================

	/**
	 * A truthy boolean flag under $key (true / 'true' / 1 / '1' / 'yes').
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
	 */
	public static function truthy(array $o, string $key): bool {
		return self::truthyValue($o[$key] ?? null);
	}//end truthy()

	/**
	 * A value is truthy (true / 'true' / 1 / '1' / 'yes').
	 *
	 * @param mixed $v The value.
	 *
	 * @return bool
	 */
	private static function truthyValue($v): bool {
		if (is_bool($v) === true) {
			return $v;
		}

		return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
	}//end truthyValue()

	/**
	 * A numeric value is present under $key.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field name.
	 *
	 * @return bool
	 */
	private static function numericPresent(array $o, string $key): bool {
		return array_key_exists($key, $o) === true && is_numeric($o[$key]) === true;
	}//end numericPresent()

	/**
	 * Two monetary values are equal at cent precision (< 0.5 cent apart).
	 *
	 * @param float $a First value.
	 * @param float $b Second value.
	 *
	 * @return bool
	 */
	private static function centsEqual(float $a, float $b): bool {
		return abs(round($a, 2) - round($b, 2)) < 0.005;
	}//end centsEqual()

	/**
	 * Normalise an ISO 3166-1 alpha-2 country code (uppercase, first two letters).
	 *
	 * @param string $value The raw country value.
	 *
	 * @return string
	 */
	private static function country(string $value): string {
		return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $value) ?? '', 0, 2));
	}//end country()

	/**
	 * A VAT identifier is well-formed (VIES shape): an EU country prefix followed by
	 * at least two alphanumeric characters of the national body.
	 *
	 * @param string $vatId The VAT identifier.
	 *
	 * @return bool
	 */
	private static function vatIdShapeOk(string $vatId): bool {
		$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vatId) ?? '');
		if (strlen($clean) < 4) {
			return false;
		}

		if (in_array(substr($clean, 0, 2), self::VAT_PREFIXES, true) === false) {
			return false;
		}

		$body = substr($clean, 2);
		return strlen($body) >= 2 && ctype_alnum($body) === true;
	}//end vatIdShapeOk()
}//end class
