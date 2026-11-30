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
 * Reads findAll()/find() rows as payload arrays.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class ObjectRows {

	/**
	 * One row as its payload: an array as it is, an entity through
	 * jsonSerialize() (which carries `id` and `@self`), anything else null.
	 *
	 * @param mixed $row An array row, an ObjectEntity or anything else.
	 *
	 * @return array<string,mixed>|null The payload, or null when the row is neither.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function one(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		if ($row instanceof JsonSerializable) {
			$payload = $row->jsonSerialize();
			if (is_array($payload) === true) {
				return $payload;
			}
		}

		return null;
	}//end one()

	/**
	 * Every row of a findAll() result as its payload, in order; rows that are
	 * neither an array nor an entity are left out. A result wrapped as
	 * `['results' => [...]]` is unwrapped.
	 *
	 * @param mixed $rows The findAll() result.
	 *
	 * @return array<int,array<string,mixed>> The payloads.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function all(mixed $rows): array {
		if (is_array($rows) === true && isset($rows['results']) === true && is_array($rows['results']) === true) {
			$rows = $rows['results'];
		}

		if (is_iterable($rows) === false) {
			return [];
		}

		$payloads = [];
		foreach ($rows as $row) {
			$payload = self::one(row: $row);
			if ($payload !== null) {
				$payloads[] = $payload;
			}
		}

		return $payloads;
	}//end all()
}//end class
