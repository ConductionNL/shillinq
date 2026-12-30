<?php

/**
 * Unit tests for CategoryAmount.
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

use OCA\Shillinq\Service\CategoryAmount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A category with its amount in cents.
 */
#[CoversClass(\OCA\Shillinq\Service\CategoryAmount::class)]
final class CategoryAmountTest extends TestCase {
	/**
	 * The constructor keeps both values.
	 *
	 * @return void
	 */
	public function testItKeepsCategoryAndCents(): void {
		$amount = new CategoryAmount(category: 'hoog', cents: 12345);
		$numeric = new CategoryAmount(category: 3, cents: -5);

		$this->assertSame('hoog', $amount->category);
		$this->assertSame(12345, $amount->cents);
		$this->assertSame(3, $numeric->category);
		$this->assertSame(-5, $numeric->cents);
	}//end testItKeepsCategoryAndCents()
}//end class
