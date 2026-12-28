<?php

/**
 * Shillinq SavedObjectId
 *
 * The id of the object a saveObject() call handed back, read in the order the
 * timeline retry queue and its dead-letter controller have always read it:
 * an array's `id`; an object's getUuid(), then its serialised payload (`id`,
 * then `@self.id`), then getId().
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

/**
 * Reads the id of a saved object, as an array or as an entity.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class SavedObjectId {

	/**
	 * The non-empty id of a saveObject() return value, or null.
	 *
	 * @param mixed $result saveObject() return value.
	 *
	 * @return string|null The id, or null when none can be read.
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public static function read(mixed $result): ?string {
		if (is_array($result) === true) {
			return self::nonEmpty(value: (string)($result['id'] ?? ''));
		}

		if (is_object($result) === false) {
			return null;
		}

		return self::accessor(result: $result, getter: 'getUuid')
			?? self::payloadIdOf(result: $result)
			?? self::accessor(result: $result, getter: 'getId');
	}//end read()

	/**
	 * Non-empty value of a declared accessor such as getUuid() or getId().
	 *
	 * @param object $result saveObject() return value.
	 * @param string $getter The accessor name.
	 *
	 * @return string|null
	 */
	private static function accessor(object $result, string $getter): ?string {
		if (method_exists($result, $getter) === false) {
			return null;
		}

		return self::nonEmpty(value: (string)$result->{$getter}());
	}//end accessor()

	/**
	 * Non-empty id from an object's jsonSerialize() payload.
	 *
	 * @param object $result saveObject() return value.
	 *
	 * @return string|null
	 */
	private static function payloadIdOf(object $result): ?string {
		if (method_exists($result, 'jsonSerialize') === false) {
			return null;
		}

		$payload = $result->jsonSerialize();
		if (is_array($payload) === false) {
			return null;
		}

		return self::nonEmpty(value: (string)($payload['id'] ?? ($payload['@self']['id'] ?? '')));
	}//end payloadIdOf()

	/**
	 * The value, or null when it is empty.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nonEmpty()
}//end class
