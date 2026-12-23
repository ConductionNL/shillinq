<?php

/**
 * Shillinq VatCodeTable
 *
 * Turns configured VatCode objects into the table BookingJournal reads (REQ-LBT-004, design D5).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * The VAT codes a booking may use, keyed by code, and the codes that cannot book yet.
 *
 * A code whose VAT lands on a ledger can only book once that ledger is linked by identity;
 * until then it is listed as unlinked instead of booking VAT nowhere. A later object with
 * the same code replaces an earlier one, so pass the default codes before an
 * administration's own codes.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class VatCodeTable {

	/**
	 * Build the table from VatCode objects.
	 *
	 * @param array<int,array<string,mixed>> $objects VatCode objects, defaults first.
	 *
	 * @return array{codes:array<string,array<string,mixed>>,unlinked:list<string>} The bookable codes and the unlinked ones.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromObjects(array $objects): array {
		$table = ['codes' => [], 'unlinked' => []];
		foreach ($objects as $object) {
			$table = self::add(table: $table, object: $object);
		}

		return ['codes' => $table['codes'], 'unlinked' => array_keys(array: $table['unlinked'])];
	}//end fromObjects()

	/**
	 * Add one object to the table, replacing an earlier code of the same name.
	 *
	 * @param array<string,mixed> $table  The table so far.
	 * @param array<string,mixed> $object One VatCode object.
	 *
	 * @return array<string,mixed> The table with the object added.
	 */
	private static function add(array $table, array $object): array {
		$code = (string) $object['code'];
		unset($table['codes'][$code], $table['unlinked'][$code]);
		if (($object['active'] ?? true) === false) {
			return $table;
		}

		if (self::isLinked(object: $object) === false) {
			$table['unlinked'][$code] = true;
			return $table;
		}

		$table['codes'][$code] = self::entry(object: $object);
		return $table;
	}//end add()

	/**
	 * Whether every ledger the code's VAT lands on is linked.
	 *
	 * @param array<string,mixed> $object One VatCode object.
	 *
	 * @return bool True when the code can book.
	 */
	private static function isLinked(array $object): bool {
		if (self::booksVat(object: $object) === false) {
			return true;
		}

		if (self::filled(value: ($object['ledgerId'] ?? null)) === false) {
			return false;
		}

		return (($object['reverseCharge'] ?? false) !== true) || self::filled(value: ($object['reverseChargeLedgerId'] ?? null));
	}//end isLinked()

	/**
	 * Whether the code generates a VAT line at all.
	 *
	 * @param array<string,mixed> $object One VatCode object.
	 *
	 * @return bool False for a zero rate and for direction none.
	 */
	private static function booksVat(array $object): bool {
		return (float) ($object['rate'] ?? 0) > 0.0 && ($object['direction'] ?? 'none') !== 'none';
	}//end booksVat()

	/**
	 * Whether a ledger reference is set.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return bool True for a non-empty string.
	 */
	private static function filled(mixed $value): bool {
		return is_string(value: $value) === true && trim(string: $value) !== '';
	}//end filled()

	/**
	 * The entry BookingJournal reads for one code.
	 *
	 * @param array<string,mixed> $object One VatCode object.
	 *
	 * @return array<string,mixed> Rate, direction and ledgers.
	 */
	private static function entry(array $object): array {
		$entry = [
			'code'      => (string) $object['code'],
			'rate'      => (float) ($object['rate'] ?? 0),
			'direction' => (string) ($object['direction'] ?? 'none'),
			'ledgerId'  => ($object['ledgerId'] ?? null),
		];
		if (($object['reverseCharge'] ?? false) === true) {
			$entry['reverseChargeLedgerId'] = (string) $object['reverseChargeLedgerId'];
		}

		return $entry;
	}//end entry()
}//end class
