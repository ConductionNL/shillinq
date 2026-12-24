<?php

/**
 * Shillinq ObjectRows
 *
 * OpenRegister's ObjectService::findAll() hands back ObjectEntity rows, not
 * arrays. Code that indexed those rows as arrays (`$row['amount']`) threw, and
 * code that kept only `is_array()` rows silently dropped every row. This reads
 * either shape as the object's payload.
 *
 * @category Util
 * @package  OCA\Shillinq\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Util;

use JsonSerializable;

/**
 * Reads findAll() rows as payload arrays.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class ObjectRows {

	/**
	 * One findAll() row as its payload: an array as it is, an object through
	 * jsonSerialize() or getObject(). A supported object whose payload is not
	 * an array reads as no fields; anything else is null.
	 *
	 * @param mixed $row One row of a findAll() result.
	 *
	 * @return array<string,mixed>|null The payload, or null for an unsupported row.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function payload(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		foreach (['jsonSerialize', 'getObject'] as $reader) {
			if (is_object($row) === true && method_exists($row, $reader) === true) {
				$out = $row->$reader();
				if (is_array($out) === true) {
					return $out;
				}

				return [];
			}
		}

		return null;
	}//end payload()

	/**
	 * Every row of a findAll() result as its payload, in order: an array as it
	 * is, an entity through jsonSerialize() (which carries `id` and `@self`).
	 * Anything else is left out; a non-iterable result reads as no rows.
	 *
	 * @param mixed $rows The findAll() result.
	 *
	 * @return array<int,array<string,mixed>> The payloads.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function all(mixed $rows): array {
		$payloads = [];
		if (is_iterable($rows) === false) {
			return $payloads;
		}

		foreach ($rows as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$payloads[] = $row;
			}
		}

		return $payloads;
	}//end all()
	/**
	 * One record as a flat array: an array as it is, an object through
	 * jsonSerialize() or getObject() when that yields an array, else its
	 * property cast; anything else reads as no fields.
	 *
	 * @param mixed $object An OpenRegister record (entity, array or serialisable).
	 *
	 * @return array<string,mixed> The flat record.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function flat(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === false) {
			return [];
		}

		foreach (['jsonSerialize', 'getObject'] as $reader) {
			if (method_exists($object, $reader) === true) {
				$out = $object->$reader();
				if (is_array($out) === true) {
					return $out;
				}
			}
		}

		return (array)$object;
	}//end flat()
	/**
	 * One record as an array, or null when it has none: an array as it is, an
	 * object through jsonSerialize() when that yields an array.
	 *
	 * @param mixed $record An OpenRegister record (entity, array or serialisable).
	 *
	 * @return array<string,mixed>|null The record, or null when not serialisable to an array.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function serialised(mixed $record): ?array {
		if (is_object($record) === true && method_exists($record, 'jsonSerialize') === true) {
			$record = $record->jsonSerialize();
		}

		if (is_array($record) === false) {
			return null;
		}

		return $record;
	}//end serialised()
}//end class
