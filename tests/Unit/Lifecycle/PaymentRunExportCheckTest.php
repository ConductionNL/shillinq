<?php

/**
 * Unit tests for PaymentRunExportCheck.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payment-control-guards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\PaymentRunExportCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests that withRefs keeps the scope and swaps only the ref set.
 */
#[CoversClass(PaymentRunExportCheck::class)]
class PaymentRunExportCheckTest extends TestCase {

	/**
	 * The new check carries the same run, action and scope, and the given refs.
	 *
	 * @return void
	 */
	public function testWithRefsKeepsTheScopeAndReplacesTheRefs(): void {
		$original = new PaymentRunExportCheck(objectId: 'run-1', action: 'export', administrationId: 'adm-1');
		$changed  = $original->withRefs(refs: ['ap-1' => true, 'ap-2' => true]);

		self::assertNotSame(expected: $original, actual: $changed);
		self::assertSame(expected: 'run-1', actual: $changed->objectId);
		self::assertSame(expected: 'export', actual: $changed->action);
		self::assertSame(expected: 'adm-1', actual: $changed->administrationId);
		self::assertSame(expected: ['ap-1' => true, 'ap-2' => true], actual: $changed->refs);
	}//end testWithRefsKeepsTheScopeAndReplacesTheRefs()

	/**
	 * The original check is left as it was, and a later call replaces the earlier refs.
	 *
	 * @return void
	 */
	public function testWithRefsLeavesTheOriginalUntouched(): void {
		$original = new PaymentRunExportCheck(objectId: 'run-1', action: 'export', administrationId: '', refs: ['ap-0' => true]);
		$first    = $original->withRefs(refs: ['ap-1' => true]);
		$second   = $first->withRefs(refs: []);

		self::assertSame(expected: ['ap-0' => true], actual: $original->refs);
		self::assertSame(expected: ['ap-1' => true], actual: $first->refs);
		self::assertSame(expected: [], actual: $second->refs);
		self::assertSame(expected: '', actual: $second->administrationId);
	}//end testWithRefsLeavesTheOriginalUntouched()
}//end class
