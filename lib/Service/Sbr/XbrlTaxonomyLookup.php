<?php

/**
 * Shillinq XBRL taxonomy lookup
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Sbr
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

namespace OCA\Shillinq\Service\Sbr;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\XbrlTaxonomyLookupInterface;
use OCP\IAppConfig;

/**
 * Finds the XBRLTaxonomy record effective for a reporting period that carries an entry point.
 *
 * A record is effective when its `effectiveDate` is on or before the end of
 * the period and its `expiryDate` (none means never) is after the start, it
 * is not archived, and its `entryPoints` list the entry point. Of several,
 * the one that took effect last wins.
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/specs/bookkeeping-sbr-xbrl-reporting/spec.md#requirement-an-instance-is-validated-against-its-entry-point-before-submission-req-tdf-003
 */
class XbrlTaxonomyLookup implements XbrlTaxonomyLookupInterface {

	/**
	 * The taxonomy schema.
	 */
	public const SCHEMA = 'XBRLTaxonomy';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     The register slug.
	 * @param ObjectServiceInterface $objectService Reads the taxonomy records.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The taxonomy effective for a period that carries an entry point, or null.
	 *
	 * @param string $entryPoint The entry point.
	 * @param string $start      The first day of the period (Y-m-d).
	 * @param string $end        The last day of the period (Y-m-d).
	 *
	 * @return array<string, mixed>|null The taxonomy record.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public function effectiveFor(string $entryPoint, string $start, string $end): ?array {
		if ($entryPoint === '' || $start === '' || $end === '') {
			return null;
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
		if ($register === '') {
			$register = 'shillinq';
		}

		$rows = $this->objectService->setRegister($register)->setSchema(self::SCHEMA)->findAll([]);

		return self::pick(rows: (array) $rows, entryPoint: $entryPoint, start: $start, end: $end);
	}//end effectiveFor()

	/**
	 * Of these taxonomy records, the one effective for the period that carries the entry point.
	 *
	 * @param array<mixed> $rows       The records.
	 * @param string       $entryPoint The entry point.
	 * @param string       $start      The first day of the period.
	 * @param string       $end        The last day of the period.
	 *
	 * @return array<string, mixed>|null The record.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public static function pick(array $rows, string $entryPoint, string $start, string $end): ?array {
		$best = null;
		foreach ($rows as $row) {
			$row = self::effectiveRow(row: $row, query: ['entryPoint' => $entryPoint, 'start' => $start, 'end' => $end]);
			if ($row !== null && self::isLater(row: $row, best: $best) === true) {
				$best = $row;
			}
		}

		return $best;
	}//end pick()

	/**
	 * A record as an array when it is effective for the period and carries the entry point, else null.
	 *
	 * @param mixed                 $row   The record as the object service returned it.
	 * @param array<string, string> $query Keys: entryPoint, start, end.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function effectiveRow(mixed $row, array $query): ?array {
		$row = self::rowArray(row: $row);
		if ($row === null || self::isEffective(row: $row, query: $query) === false) {
			return null;
		}

		return $row;
	}//end effectiveRow()

	/**
	 * Whether the record takes effect later than the best one so far (or there is none yet).
	 *
	 * @param array<string, mixed>      $row  The record.
	 * @param array<string, mixed>|null $best The best record so far.
	 *
	 * @return bool
	 */
	private static function isLater(array $row, ?array $best): bool {
		if ($best === null) {
			return true;
		}

		return substr((string) $row['effectiveDate'], 0, 10) > substr((string) $best['effectiveDate'], 0, 10);
	}//end isLater()

	/**
	 * A record as an array; null when it is neither an array nor serialisable.
	 *
	 * @param mixed $row The record as the object service returned it.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function rowArray(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end rowArray()

	/**
	 * Whether one record is effective for the period and carries the entry point.
	 *
	 * @param array<string, mixed>  $row   The record.
	 * @param array<string, string> $query Keys: entryPoint (the entry point), start (the first day of the period), end (the last day).
	 *
	 * @return bool True when it is.
	 */
	private static function isEffective(array $row, array $query): bool {
		$entryPoint = (string)$query['entryPoint'];
		$start      = (string)$query['start'];
		$end        = (string)$query['end'];
		$entryPoints = ($row['entryPoints'] ?? []);
		if (is_array($entryPoints) === false || in_array($entryPoint, $entryPoints, true) === false) {
			return false;
		}

		if (in_array(strtolower((string) ($row['status'] ?? '')), ['archived'], true) === true) {
			return false;
		}

		$effective = substr(trim((string) ($row['effectiveDate'] ?? '')), 0, 10);
		$expiry    = substr(trim((string) ($row['expiryDate'] ?? '')), 0, 10);
		if ($effective === '' || $effective > substr($end, 0, 10)) {
			return false;
		}

		return $expiry === '' || $expiry > substr($start, 0, 10);
	}//end isEffective()
}//end class
