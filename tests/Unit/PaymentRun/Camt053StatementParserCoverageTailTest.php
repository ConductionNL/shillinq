<?php

/**
 * Coverage-tail tests for the CAMT.053 parser: a namespace strip that the
 * regex engine gives up on yields nothing instead of a half-stripped document.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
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

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\Camt053StatementParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Forces preg_replace() to fail (pcre.backtrack_limit = 1) on each of the two
 * namespace-stripping passes.
 */
#[CoversClass(\OCA\Shillinq\PaymentRun\Camt053StatementParser::class)]
final class Camt053StatementParserCoverageTailTest extends TestCase {

	private const ENTRIES = '<c:Stmt><c:Ntry><c:Amt Ccy="EUR">5.00</c:Amt><c:CdtDbtInd>DBIT</c:CdtDbtInd>'
		. '<c:Sts>BOOK</c:Sts></c:Ntry></c:Stmt>';

	/**
	 * Parse with the PCRE backtrack limit forced to 1.
	 *
	 * @param string $xml The statement.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function parseStarved(string $xml): array {
		$previous = ini_get('pcre.backtrack_limit');
		ini_set('pcre.backtrack_limit', '1');
		try {
			return (new Camt053StatementParser())->parse($xml);
		} finally {
			ini_set('pcre.backtrack_limit', (string)$previous);
		}

	}//end parseStarved()

	/**
	 * The xmlns-strip pass failing yields no entries; the same statement
	 * parses normally under the default limit.
	 *
	 * @return void
	 */
	public function testAFailedNamespaceDeclarationStripYieldsNothing(): void {
		$xml = '<c:Document xmlns:c="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02">' . self::ENTRIES . '</c:Document>';

		self::assertCount(1, (new Camt053StatementParser())->parse($xml));
		self::assertSame([], self::parseStarved($xml));

	}//end testAFailedNamespaceDeclarationStripYieldsNothing()

	/**
	 * The element-prefix strip pass failing yields no entries; the same
	 * statement parses normally under the default limit.
	 *
	 * @return void
	 */
	public function testAFailedElementPrefixStripYieldsNothing(): void {
		$xml = '<c:Document>' . self::ENTRIES . '</c:Document>';

		self::assertSame(
			[['endToEndId' => '', 'amount' => 5.0, 'creditorIban' => '', 'currency' => 'EUR']],
			(new Camt053StatementParser())->parse($xml)
		);
		self::assertSame([], self::parseStarved($xml));

	}//end testAFailedElementPrefixStripYieldsNothing()
}//end class
