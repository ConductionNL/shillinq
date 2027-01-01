<?php

/**
 * Unit tests for CcmRuleEngineResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\CcmRuleEngine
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

namespace OCA\Shillinq\Tests\Unit\Service\External\CcmRuleEngine;

use OCA\Shillinq\Service\External\CcmRuleEngine\CcmRuleEngineResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rule-engine result carries what the adapter built it with.
 */
#[CoversClass(CcmRuleEngineResult::class)]
final class CcmRuleEngineResultTest extends TestCase {

	/**
	 * Every field of a fired evaluation reads back as given.
	 *
	 * @return void
	 */
	public function testCarriesItsFields(): void {
		$result = new CcmRuleEngineResult(
			status: 'RULE_FIRED',
			evaluationId: 'eval-7',
			fired: true,
			diagnostics: ['path' => 'amount > 1000', 'captured' => ['amount' => 1500]],
			dormant: false,
			extras: ['engineVersion' => '2.1']
		);

		self::assertSame(expected: 'RULE_FIRED', actual: $result->status);
		self::assertSame(expected: 'eval-7', actual: $result->evaluationId);
		self::assertTrue(condition: $result->fired);
		self::assertSame(expected: ['path' => 'amount > 1000', 'captured' => ['amount' => 1500]], actual: $result->diagnostics);
		self::assertFalse(condition: $result->dormant);
		self::assertSame(expected: ['engineVersion' => '2.1'], actual: $result->extras);
	}//end testCarriesItsFields()

	/**
	 * A dormant deferred result built without extras has an empty extras list.
	 *
	 * @return void
	 */
	public function testExtrasDefaultToEmpty(): void {
		$result = new CcmRuleEngineResult(status: 'DEFERRED', evaluationId: 'dormant-1', fired: false, diagnostics: [], dormant: true);

		self::assertSame(expected: 'DEFERRED', actual: $result->status);
		self::assertFalse(condition: $result->fired);
		self::assertTrue(condition: $result->dormant);
		self::assertSame(expected: [], actual: $result->diagnostics);
		self::assertSame(expected: [], actual: $result->extras);
	}//end testExtrasDefaultToEmpty()
}//end class
