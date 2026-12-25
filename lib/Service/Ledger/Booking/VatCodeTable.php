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
	 * The answer holds the bookable codes, the unlinked ones, and the tariff and direction of each unlinked one.
	 *
	 * @param array<int,array<string,mixed>> $objects VatCode objects, defaults first.
	 *
	 * @return array{codes:array<string,array<string,mixed>>,unlinked:list<string>,pending:array<string,array{tariffCode:string,direction:string}>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromObjects(array $objects): array {
		$table = ['codes' => [], 'unlinked' => []];
		foreach ($objects as $object) {
			$table = self::add(table: $table, object: $object);
		}

		return ['codes' => $table['codes'], 'unlinked' => array_keys(array: $table['unlinked']), 'pending' => $table['unlinked']];
	}//end fromObjects()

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
		return self::codeIn(table: ['codes' => $codes], use: $use);
	}//end codeFor()

	/**
	 * The one linked VAT code that applies a tariff in a direction, from a whole table, so a refusal names an unlinked code.
	 *
	 * @param array<string,mixed>                       $table The table, as fromObjects answers it (`codes`, and `pending` when known).
	 * @param array{tariffCode:string,direction:string} $use   The tariff and `output` (sales) or `input` (purchases).
	 *
	 * @return string The VAT code.
	 *
	 * @throws InvalidArgumentException When no linked code, or more than one, applies the tariff.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function codeIn(array $table, array $use): string {
		$codes    = (array) ($table['codes'] ?? []);
		$matching = array_keys(array: array_filter(array: $codes, callback: static fn (array $entry): bool => self::applies(entry: $entry, use: $use)));
		if (count($matching) === 1) {
			return (string) $matching[0];
		}

		if ($matching === []) {
			throw new InvalidArgumentException(message: self::noLinkedCode(use: $use, pending: (array) ($table['pending'] ?? [])));
		}

		$listed  = implode(separator: ', ', array: $matching);
		$message = sprintf('Tariff "%s" has more than one %s VAT code (%s): name the code on the line.', $use['tariffCode'], $use['direction'], $listed);
		throw new InvalidArgumentException(message: $message);
	}//end codeIn()

	/**
	 * The refusal for a tariff no linked code applies: it names the code that would apply once linked, when there is one.
	 *
	 * @param array{tariffCode:string,direction:string} $use     The tariff and direction.
	 * @param array<string,array<string,mixed>>          $pending The unlinked codes with their tariff and direction.
	 *
	 * @return string The message.
	 */
	private static function noLinkedCode(array $use, array $pending): string {
		$unlinked = array_keys(array: array_filter(array: $pending, callback: static fn (array $entry): bool => self::applies(entry: $entry, use: $use)));
		if ($unlinked === []) {
			return sprintf('No linked VAT code applies tariff "%s" for %s.', $use['tariffCode'], $use['direction']);
		}

		$listed = implode(separator: ', ', array: $unlinked);
		$format = 'No linked VAT code applies tariff "%s" for %s: VAT code %s is not linked to a VAT ledger yet.';
		return sprintf($format, $use['tariffCode'], $use['direction'], $listed);
	}//end noLinkedCode()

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
			$table['unlinked'][$code] = ['tariffCode' => (string) ($object['tariffCode'] ?? ''), 'direction' => (string) ($object['direction'] ?? 'none')];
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
			$entry['reverseChargeLedgerId'] = (string) $object['reverseChargeLedgerId'];
		}

		return $entry;
	}//end entry()
}//end class
