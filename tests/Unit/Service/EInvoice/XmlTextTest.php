<?php

/**
 * Unit tests for XmlText.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\XmlText;
use PHPUnit\Framework\TestCase;

/**
 * The shared XML text escapes and formats the way the mappers need.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class XmlTextTest extends TestCase {
	/**
	 * Text and attribute values are escaped; only attributes escape quotes.
	 *
	 * @return void
	 */
	public function testTextAndAttributesAreEscaped(): void {
		$xml = new XmlText();

		self::assertSame('<cbc:Name>A &amp; B &lt;C&gt; "q"</cbc:Name>', $xml->element(name: 'cbc:Name', value: 'A & B <C> "q"'));
		self::assertSame('A &amp; &quot;q&quot; &apos;s&apos;', $xml->attr(value: 'A & "q" \'s\''));
		self::assertSame('a &lt; b', $xml->escape(value: 'a < b'));
	}//end testTextAndAttributesAreEscaped()

	/**
	 * Money has two decimals; a number has at most four, trailing zeros trimmed.
	 *
	 * @return void
	 */
	public function testAmountsAndNumbersAreFormatted(): void {
		$xml = new XmlText();

		self::assertSame('1210.00', $xml->money(amount: 1210.0));
		self::assertSame('-0.50', $xml->money(amount: -0.5));
		self::assertSame('2', $xml->number(value: 2.0));
		self::assertSame('21', $xml->number(value: 0.21 * 100));
		self::assertSame('1.2346', $xml->number(value: 1.23456));
		self::assertSame('0', $xml->number(value: 0.0));
		self::assertSame('0', $xml->number(value: -0.00001));
	}//end testAmountsAndNumbersAreFormatted()
}//end class
