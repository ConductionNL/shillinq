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

use InvalidArgumentException;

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
	 * @return array<string,mixed> `codes`: the bookable codes by code; `unlinked`: the unlinked codes;
	 *                             `awaitingLink`: those as entries by code.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromObjects(array $objects): array {
		$table = ['codes' => [], 'unlinked' => []];
		foreach ($objects as $object) {
			$table = self::add(table: $table, object: $object);
		}

		return ['codes' => $table['codes'], 'unlinked' => array_keys(array: $table['unlinked']), 'awaitingLink' => $table['unlinked']];
	}//end fromObjects()

	/**
	 * Refuse a tariff that only an unlinked code applies, naming that code (task 8.3c3d2).
	 *
	 * Without this the refusal would say no code applies the tariff, while the
	 * code exists and only waits for its VAT ledger.
	 *
	 * @param array{codes:array<string,array<string,mixed>>,awaitingLink?:array<string,array<string,mixed>>} $table The table, as fromObjects answers it.
	 * @param array{tariffCode:string,direction:string}                                                   $use   The tariff and direction.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When no linked code applies the tariff and an unlinked one does.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function refuseUnlinked(array $table, array $use): void {
		$applies = static fn (array $entry): bool => self::applies(entry: $entry, use: $use);
		$waiting = array_keys(array: array_filter(array: (array) ($table['awaitingLink'] ?? []), callback: $applies));
		if ($waiting === [] || array_filter(array: $table['codes'], callback: $applies) !== []) {
			return;
		}

		$message = 'VAT code %s applies tariff "%s" for %s but is not linked to a VAT ledger yet: link it before booking.';
		throw new InvalidArgumentException(message: sprintf($message, implode(separator: ', ', array: $waiting), $use['tariffCode'], $use['direction']));
	}//end refuseUnlinked()

	/**
	 * The one linked VAT code that applies a tariff in a direction: how a native line, which names a tariff, finds its code.
	 *
	 * A code with direction `none` books no VAT and applies in either direction.
	 *
	 * @param array<string,array<string,mixed>>          $codes The linked codes, as fromObjects answers them under `codes`.
	 * @param array{tariffCode:string,direction:string} $use   The tariff and `output` (sales) or `input` (purchases).
	 *
	 * @return string The VAT code.
	 *
	 * @throws InvalidArgumentException When no linked code, or more than one, applies the tariff.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function codeFor(array $codes, array $use): string {
		$matching = array_keys(array: array_filter(array: $codes, callback: static fn (array $entry): bool => self::applies(entry: $entry, use: $use)));
		if (count($matching) === 1) {
			return (string) $matching[0];
		}

		if ($matching === []) {
			throw new InvalidArgumentException(message: sprintf('No linked VAT code applies tariff "%s" for %s.', $use['tariffCode'], $use['direction']));
		}

		$listed  = implode(separator: ', ', array: $matching);
		$message = sprintf('Tariff "%s" has more than one %s VAT code (%s): name the code on the line.', $use['tariffCode'], $use['direction'], $listed);
		throw new InvalidArgumentException(message: $message);
	}//end codeFor()

	/**
	 * Whether a code applies a tariff in a direction.
	 *
	 * @param array<string,mixed>                       $entry The code.
	 * @param array{tariffCode:string,direction:string} $use   The tariff and direction.
	 *
	 * @return bool
	 */
	private static function applies(array $entry, array $use): bool {
		$direction = (string) ($entry['direction'] ?? 'none');
		return ($entry['tariffCode'] ?? '') === $use['tariffCode'] && ($direction === $use['direction'] || $direction === 'none');
	}//end applies()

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
			$table['unlinked'][$code] = self::entry(object: $object);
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
			'direction'  => (string) ($object['direction'] ?? 'none'),
			'ledgerId'   => ($object['ledgerId'] ?? null),
			'tariffCode' => (string) ($object['tariffCode'] ?? ''),
		];
		if (($object['reverseCharge'] ?? false) === true) {
			$entry['reverseChargeLedgerId'] = (string) ($object['reverseChargeLedgerId'] ?? '');
		}

		return $entry;
	}//end entry()
}//end class
