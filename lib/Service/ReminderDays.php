<?php

/**
 * Reminder days
 *
 * The days before a deadline on which a reminder goes out, as an
 * administrator sets them on the admin page ("14,7,1"). Empty means the
 * default, 7 and 1 days before.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;

/**
 * Parses and normalises a list of reminder days.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
final class ReminderDays {
	/**
	 * The days used when none are set.
	 *
	 * @var array<int,int>
	 */
	public const DEFAULT_DAYS = [7, 1];

	/**
	 * The most days one list may hold.
	 *
	 * @var int
	 */
	private const MAX_DAYS = 10;

	/**
	 * The days a stored value names; the default when it is empty or not a valid list.
	 *
	 * @param string $value The stored value, e.g. "7,1".
	 *
	 * @return array<int,int> The days, largest first.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	public function fromStored(string $value): array {
		try {
			$days = $this->parse(value: $value);
		} catch (InvalidArgumentException) {
			return self::DEFAULT_DAYS;
		}

		if ($days === []) {
			return self::DEFAULT_DAYS;
		}

		return $days;
	}//end fromStored()

	/**
	 * The value as it is stored: the days largest first, comma-separated;
	 * empty stays empty (the default applies).
	 *
	 * @param string $value What the administrator typed, e.g. "1, 7".
	 *
	 * @return string The stored form, e.g. "7,1".
	 *
	 * @throws InvalidArgumentException When a part is not a whole number of days from 1 to 366, or there are too many.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	public function normalise(string $value): string {
		return implode(',', $this->parse(value: $value));
	}//end normalise()

	/**
	 * The distinct days in the value, largest first.
	 *
	 * @param string $value A comma-separated list of days.
	 *
	 * @return array<int,int>
	 *
	 * @throws InvalidArgumentException When a part is not a whole number of days from 1 to 366, or there are too many.
	 */
	private function parse(string $value): array {
		if (trim($value) === '') {
			return [];
		}

		$days = [];
		foreach (explode(',', $value) as $part) {
			$part = trim($part);
			if (preg_match('/^[0-9]{1,3}$/', $part) !== 1 || (int) $part < 1 || (int) $part > 366) {
				throw new InvalidArgumentException('Reminder days are whole numbers of days from 1 to 366, separated by commas.');
			}

			$days[(int) $part] = (int) $part;
		}

		if (count($days) > self::MAX_DAYS) {
			throw new InvalidArgumentException('At most 10 reminder days.');
		}

		rsort($days);
		return $days;
	}//end parse()
}//end class
