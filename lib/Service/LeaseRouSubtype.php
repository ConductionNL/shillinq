<?php

/**
 * Lease Right-of-use Subtype
 *
 * The one mapping from a lease's asset class to its right-of-use account
 * subtype, read by recognition and by reassessment so a remeasurement posts
 * to the same account as the lease's asset.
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
 * @spec openspec/specs/bookkeeping-lease-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Names the right-of-use account subtype of a lease.
 *
 * @spec openspec/specs/bookkeeping-lease-accounting/spec.md
 */
final class LeaseRouSubtype {

	/**
	 * Map an asset class onto its RoU GL account subtype (REQ-LA-001).
	 *
	 * @var array<string,string>
	 */
	public const BY_ASSET_CLASS = [
		'vehicle' => 'rou-vehicles',
		'real-estate' => 'rou-real-estate',
		'IT-hardware' => 'rou-IT',
		'machinery' => 'rou-other',
		'other' => 'rou-other',
	];

	/**
	 * The subtype of an asset class; an unknown class falls back to rou-other.
	 *
	 * @param string $assetClass The lease's asset class.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-accounting/spec.md
	 */
	public static function forAssetClass(string $assetClass): string {
		return (self::BY_ASSET_CLASS[$assetClass] ?? 'rou-other');

	}//end forAssetClass()
}//end class
