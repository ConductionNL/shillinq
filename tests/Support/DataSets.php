<?php

/**
 * Test helper: the leading columns of a data provider.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Support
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

namespace OCA\Shillinq\Tests\Support;

/**
 * PHPUnit 13 warns when a data set has more values than the test takes, so a test
 * that needs fewer columns than a shared provider offers takes its leading ones.
 */
final class DataSets {

	/**
	 * Each data set cut to its first columns, keeping the set names.
	 *
	 * @param array<int|string, array<int, mixed>> $sets  The provider's data sets.
	 * @param int                                  $count How many leading values each test takes.
	 *
	 * @return array<int|string, array<int, mixed>>
	 */
	public static function leading(array $sets, int $count): array {
		return array_map(static fn (array $set): array => array_slice($set, 0, $count), $sets);
	}//end leading()
}//end DataSets
