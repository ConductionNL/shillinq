<?php

/**
 * Unit tests for AccountBucket.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Generator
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

namespace OCA\Shillinq\Tests\Unit\Reporting\Generator;

use OCA\Shillinq\Reporting\Generator\AccountBucket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A bucket of account lines under a total label.
 */
#[CoversClass(\OCA\Shillinq\Reporting\Generator\AccountBucket::class)]
final class AccountBucketTest extends TestCase {
	/**
	 * The constructor keeps the label and lines.
	 *
	 * @return void
	 */
	public function testItKeepsLabelAndLines(): void {
		$lines = [['label' => 'Kas', 'amount' => 10.5], ['label' => 'Bank', 'amount' => 99.0]];
		$bucket = new AccountBucket(totalLabel: 'Liquide middelen', lines: $lines);

		$this->assertSame('Liquide middelen', $bucket->totalLabel);
		$this->assertSame($lines, $bucket->lines);
	}//end testItKeepsLabelAndLines()
}//end class
