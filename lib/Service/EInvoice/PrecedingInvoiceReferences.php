<?php

/**
 * Preceding invoice references (BG-3)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The preceding invoices an ARInvoice names, for example the down-payment
 * invoices a final invoice deducts (sales-down-payments REQ-SDP-006). The UBL
 * and CII mappers both write them, each in its own syntax.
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
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

/**
 * Reads the well-formed preceding invoice references of an ARInvoice.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 */
final class PrecedingInvoiceReferences {
	/**
	 * The references with a number, in their stored order; an entry that is
	 * not a record or has no number is skipped. The issue date is '' when absent.
	 *
	 * @param array<string,mixed> $arInvoice The ARInvoice record.
	 *
	 * @return list<array{number: string, issueDate: string}>
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function forInvoice(array $arInvoice): array {
		$references = [];
		foreach ((array) ($arInvoice['precedingInvoiceReferences'] ?? []) as $reference) {
			if (is_array($reference) === false) {
				continue;
			}

			$number = trim((string) ($reference['reference'] ?? ''));
			if ($number !== '') {
				$references[] = ['number' => $number, 'issueDate' => trim((string) ($reference['issueDate'] ?? ''))];
			}
		}

		return $references;
	}//end forInvoice()
}//end class
