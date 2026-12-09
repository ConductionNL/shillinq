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

		self::assertSame(expected: "amount: 85\nbooked: true\nnote: \nparty: {\"name\":\"Anna\"}", actual: $text);
		self::assertNull(actual: json_decode($text, true));

	}//end testAnArrayBecomesLines()

	/**
	 * A JSON object string is written as lines too; an XML or CSV snippet is kept.
	 *
	 * @return void
	 */
	public function testAStringIsKeptUnlessItReadsAsJson(): void {
		self::assertSame(expected: 'amount: 5', actual: RawPayloadText::fromSource(raw: ' {"amount":5}'));
		$xml = '<Ntry><Amt Ccy="EUR">85.00</Amt></Ntry>';
		self::assertSame(expected: $xml, actual: RawPayloadText::fromSource(raw: $xml));
		self::assertSame(expected: '{not json', actual: RawPayloadText::fromSource(raw: '{not json'));
		self::assertSame(expected: '', actual: RawPayloadText::fromSource(raw: null));

	}//end testAStringIsKeptUnlessItReadsAsJson()

	/**
	 * Only a payload that is not a string or null needs rewriting.
	 *
	 * @return void
	 */
	public function testNeedsRewrite(): void {
		self::assertTrue(condition: RawPayloadText::needsRewrite(line: ['rawPayload' => ['amount' => 5]]));
		self::assertFalse(condition: RawPayloadText::needsRewrite(line: ['rawPayload' => 'amount: 5']));
		self::assertFalse(condition: RawPayloadText::needsRewrite(line: ['rawPayload' => null]));
		self::assertFalse(condition: RawPayloadText::needsRewrite(line: []));

	}//end testNeedsRewrite()

	/**
	 * A scalar payload is JSON-encoded, and a false field reads as "false".
	 *
	 * @return void
	 */
	public function testAScalarIsEncodedAndFalseIsSpelledOut(): void {
		$this->assertSame('42', RawPayloadText::fromSource(42));
		$this->assertSame('1.5', RawPayloadText::fromSource(1.5));
		$this->assertSame("booked: false\nreversed: true", RawPayloadText::fromSource(['booked' => false, 'reversed' => true]));
	}//end testAScalarIsEncodedAndFalseIsSpelledOut()
}//end class
