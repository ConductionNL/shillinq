<?php

/**
 * Test helper: the mock builder of a test case, for fixtures that are not test cases.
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

use Closure;
use PHPUnit\Framework\MockObject\MockBuilder;
use PHPUnit\Framework\TestCase;

/**
 * PHPUnit 13 made getMockBuilder() protected, so a fixture that builds doubles
 * for its test reaches it through the test case's own scope.
 */
final class TestDoubles {

	/**
	 * The mock builder of a test case for a class.
	 *
	 * @param TestCase $test  The test the double belongs to.
	 * @param string   $class The class or interface to double.
	 *
	 * @return MockBuilder
	 */
	public static function builder(TestCase $test, string $class): MockBuilder {
		$make = Closure::bind(
			fn (string $target): MockBuilder => $this->getMockBuilder(className: $target),
			$test,
			TestCase::class
		);
		return $make($class);
	}//end builder()
}//end TestDoubles
