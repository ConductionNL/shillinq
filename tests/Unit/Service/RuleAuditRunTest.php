<?php

/**
 * RuleAuditRunTest — a rule audit run starts empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RuleAuditRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\RuleAuditRun.
 */
#[CoversClass(RuleAuditRun::class)]
final class RuleAuditRunTest extends TestCase {

	/**
	 * A new run has empty context, report, per-rule map, type and type stats.
	 *
	 * @return void
	 */
	public function testDefaultsAreEmpty(): void {
		$run = new RuleAuditRun();

		self::assertSame(expected: [], actual: $run->context);
		self::assertSame(expected: [], actual: $run->report);
		self::assertSame(expected: [], actual: $run->byRule);
		self::assertSame(expected: '', actual: $run->type);
		self::assertSame(expected: [], actual: $run->typeStat);
	}//end testDefaultsAreEmpty()
}//end class
