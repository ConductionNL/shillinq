<?php

/**
 * Unit tests for SpendAggregation.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\SpendAggregation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A spend aggregation carries its dimension and schema, with empty defaults for the rest.
 */
#[CoversClass(\OCA\Shillinq\Service\SpendAggregation::class)]
final class SpendAggregationTest extends TestCase {

	/**
	 * The constructor keeps dimension and schema; metric, filter and group start empty.
	 *
	 * @return void
	 */
	public function testConstructorKeepsDimensionAndSchema(): void {
		$aggregation = new SpendAggregation(dimension: 'supplier', schema: 'APTransaction');

		self::assertSame('supplier', $aggregation->dimension);
		self::assertSame('APTransaction', $aggregation->schema);
		self::assertSame('', $aggregation->metricField);
		self::assertSame([], $aggregation->filter);
		self::assertSame('', $aggregation->groupField);

	}//end testConstructorKeepsDimensionAndSchema()
}//end class
