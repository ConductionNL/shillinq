<?php

/**
 * XML text for the e-invoice and e-order mappers
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The escaping and number formatting the UBL invoice, CII invoice and Peppol
 * order mappers share, so the three write text, amounts and quantities the
 * same way.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

/**
 * Stateless XML text helpers.
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */
final class XmlText {
	/**
	 * A single text element with its content escaped.
	 *
	 * @param string $name  Qualified element name, such as cbc:ID.
	 * @param string $value Text content.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function element(string $name, string $value): string {
		return '<' . $name . '>' . $this->escape(value: $value) . '</' . $name . '>';
	}//end element()

	/**
	 * A value escaped for an XML attribute (entities and quotes).
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function attr(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}//end attr()

	/**
	 * A value escaped for an XML text node.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function escape(string $value): string {
		return htmlspecialchars($value, ENT_NOQUOTES | ENT_XML1, 'UTF-8');
	}//end escape()

	/**
	 * A money amount with two fraction digits.
	 *
	 * @param float $amount Amount in the document currency.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function money(float $amount): string {
		return number_format($amount, 2, '.', '');
	}//end money()

	/**
	 * A decimal with up to four fraction digits, trailing zeros trimmed; 0 when
	 * nothing is left.
	 *
	 * @param float $value Numeric value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function number(float $value): string {
		$formatted = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
		if ($formatted === '' || $formatted === '-') {
			return '0';
		}

		return $formatted;
	}//end number()
}//end class
