<?php

/**
 * CcmLeafCallTest — the operator, operands and context fields of a leaf node.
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

use OCA\Shillinq\Service\CcmLeafCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CcmLeafCall.
 */
#[CoversClass(CcmLeafCall::class)]
final class CcmLeafCallTest extends TestCase {

	/**
	 * The first key is the operator and its value the operand and argument list.
	 *
	 * @return void
	 */
	public function testSplitsTheNode(): void {
		$call = new CcmLeafCall(node: ['gt' => ['amount', 100]], context: ['fields' => ['amount' => 250], 'today' => '2026-12-22']);

		self::assertSame(expected: 'gt', actual: $call->operator);
		self::assertSame(expected: ['amount', 100], actual: $call->operand);
		self::assertSame(expected: ['amount', 100], actual: $call->args);
		self::assertSame(expected: ['amount' => 250], actual: $call->fields);
		self::assertSame(expected: ['fields' => ['amount' => 250], 'today' => '2026-12-22'], actual: $call->context);
	}//end testSplitsTheNode()

	/**
	 * A scalar operand becomes a one-element argument list, and missing fields are empty.
	 *
	 * @return void
	 */
	public function testScalarOperandAndNoFields(): void {
		$call = new CcmLeafCall(node: ['var' => 'status'], context: []);

		self::assertSame(expected: 'status', actual: $call->operand);
		self::assertSame(expected: ['status'], actual: $call->args);
		self::assertSame(expected: [], actual: $call->fields);
	}//end testScalarOperandAndNoFields()

	/**
	 * Arguments fall back to the default, and fields are looked up by string key.
	 *
	 * @return void
	 */
	public function testArgAndFieldLookups(): void {
		$call = new CcmLeafCall(node: ['eq' => ['status', 'open', null]], context: ['fields' => ['status' => 'open', '7' => 'seven']]);

		self::assertSame(expected: 'open', actual: $call->arg(index: 1, default: 'x'));
		self::assertSame(expected: 'x', actual: $call->arg(index: 2, default: 'x'));
		self::assertSame(expected: 'x', actual: $call->arg(index: 5, default: 'x'));
		self::assertSame(expected: 'seven', actual: $call->field(key: 7));
		self::assertNull(actual: $call->field(key: 'missing'));
		self::assertSame(expected: 'open', actual: $call->argField(index: 0));
		self::assertNull(actual: $call->argField(index: 9));
	}//end testArgAndFieldLookups()
}//end class
