<?php

/**
 * Minimal unit-test stub of OpenRegister's NamedAggregationRef value object.
 *
 * The real class lives in OpenRegister (lib/Service/Aggregation/NamedAggregationRef.php)
 * and is present at runtime; this stub mirrors its constructor so unit tests can
 * build the reference without the engine on the classpath.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

/**
 * Stub NamedAggregationRef: which named aggregation of which register + schema.
 */
final class NamedAggregationRef {
	/**
	 * Constructor.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $name     The aggregation name.
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $name,
	) {
	}//end __construct()
}//end class
