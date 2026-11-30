<?php

/**
 * A bank line's source as the text BankStatementLine.rawPayload declares.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Util;

use OCA\Shillinq\Util\RawPayloadText;
use PHPUnit\Framework\TestCase;

/**
 * RawPayloadText tests.
 */
class RawPayloadTextTest extends TestCase {
	/**
	 * An array becomes key: value lines, nested values compact JSON, and the
	 * text no longer reads as JSON (OpenRegister would decode it).
	 *
	 * @return void
	 */
	public function testAnArrayBecomesLines(): void {
		$text = RawPayloadText::fromSource(raw: ['amount' => 85, 'booked' => true, 'note' => null, 'party' => ['name' => 'Anna']]);

		self::assertSame("amount: 85\nbooked: true\nnote: \nparty: {\"name\":\"Anna\"}", $text);
		self::assertNull(json_decode($text, true));

	}//end testAnArrayBecomesLines()

	/**
	 * A JSON object string is written as lines too; an XML or CSV snippet is kept.
	 *
	 * @return void
	 */
	public function testAStringIsKeptUnlessItReadsAsJson(): void {
		self::assertSame('amount: 5', RawPayloadText::fromSource(raw: ' {"amount":5}'));
		self::assertSame('<Ntry><Amt Ccy="EUR">85.00</Amt></Ntry>', RawPayloadText::fromSource(raw: '<Ntry><Amt Ccy="EUR">85.00</Amt></Ntry>'));
		self::assertSame('{not json', RawPayloadText::fromSource(raw: '{not json'));
		self::assertSame('', RawPayloadText::fromSource(raw: null));

	}//end testAStringIsKeptUnlessItReadsAsJson()

	/**
	 * Only a payload that is not a string or null needs rewriting.
	 *
	 * @return void
	 */
	public function testNeedsRewrite(): void {
		self::assertTrue(RawPayloadText::needsRewrite(line: ['rawPayload' => ['amount' => 5]]));
		self::assertFalse(RawPayloadText::needsRewrite(line: ['rawPayload' => 'amount: 5']));
		self::assertFalse(RawPayloadText::needsRewrite(line: ['rawPayload' => null]));
		self::assertFalse(RawPayloadText::needsRewrite(line: []));

	}//end testNeedsRewrite()
}//end class
