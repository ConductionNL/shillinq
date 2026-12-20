<?php

/**
 * Minimal unit-test stub of OpenRegister's NamedAggregationOptions value object.
 *
 * The real class lives in OpenRegister (lib/Service/Aggregation/NamedAggregationOptions.php)
 * and is present at runtime; this stub mirrors its constructor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

/**
 * Stub NamedAggregationOptions: RBAC bypass, parent row and narrowing filter.
 */
final class NamedAggregationOptions {
	/**
	 * Constructor.
	 *
	 * @param bool                 $bypassRbac  Whether to skip the caller's RBAC.
	 * @param array<array-key, mixed> $parentRow   The parent row for relative filters.
	 * @param array<array-key, mixed> $extraFilter The narrowing filter.
	 */
	public function __construct(
		public readonly bool $bypassRbac,
		public readonly array $parentRow = [],
		public readonly array $extraFilter = [],
	) {
	}//end __construct()
}//end class
