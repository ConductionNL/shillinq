<?php

/**
 * Shillinq PurchaseCostRows
 *
 * Turns the cost lines of a purchase invoice into ledger rows: per line the
 * deductible share with its input VAT and, below 100 percent, the private
 * share, plus the tariff groups and reverse-charge totals the VAT posting
 * needs (REQ-TVRD-004, REQ-VBTW-004).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#requirement-a-cost-line-with-a-deductible-share-posts-in-two-parts-req-tvrd-004
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger;

use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Support\Cents;
use RuntimeException;

/**
 * Cost rows of one purchase invoice.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#requirement-a-cost-line-with-a-deductible-share-posts-in-two-parts-req-tvrd-004
 */
class PurchaseCostRows {

	/**
	 * Constructor.
	 *
	 * @param VatLineStamper          $vat    The tariff, box and VAT split.
	 * @param DeductibleShareSplitter $shares The administration's deductible shares.
	 */
	public function __construct(
		private readonly VatLineStamper $vat,
		private readonly DeductibleShareSplitter $shares,
	) {
	}//end __construct()

	/**
	 * The cost rows of the invoice lines with the VAT groups, reverse-charge totals and private VAT they gave.
	 *
	 * @param array<int|string,mixed> $invoiceLines The purchase invoice lines.
	 * @param string                  $label        The posting label.
	 *
	 * @return array{lines: list<array<string,mixed>>, groups: array<string,array{base: int, vat: float|null}>, reverse: array<string,float>,
	 *     privateVat: int}
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#requirement-a-cost-line-with-a-deductible-share-posts-in-two-parts-req-tvrd-004
	 */
	public function collect(array $invoiceLines, string $label): array {
		$rows = ['lines' => [], 'groups' => [], 'reverse' => [], 'privateVat' => 0];
		foreach ($invoiceLines as $line) {
			if (is_array($line) === false) {
				throw new RuntimeException('A purchase invoice line is not an object.');
			}

			['code' => $code, 'cents' => $cents, 'split' => $split] = $this->costLine(line: $line, label: $label);
			array_push($rows['lines'], ...$split['lines']);
			$rows['privateVat'] += $split['privateVat'];

			$selfAssessed = $this->vat->selfAssessedVatCents(line: $line, baseCents: $cents);
			if ($selfAssessed !== null) {
				$rows['reverse'][$code] = (($rows['reverse'][$code] ?? 0.0) + $selfAssessed);
			}

			if ($this->vat->isReverseCharge(code: $code) === false) {
				$group = ($rows['groups'][$code] ?? ['base' => 0, 'vat' => null]);
				$group['base'] += (int)$split['base'];
				if ($split['vat'] !== null) {
					$group['vat'] = (($group['vat'] ?? 0.0) + (float)$split['vat']);
				}

				$rows['groups'][$code] = $group;
			}
		}//end foreach

		return $rows;
	}//end collect()

	/**
	 * One cost line, split in its deductible share with its input VAT and, below
	 * 100 percent, the private share plus the VAT on it. A reverse-charged line
	 * carries no VAT to split.
	 *
	 * @param array<string,mixed> $line  The purchase invoice line.
	 * @param string              $label The document label.
	 *
	 * @return array{code: string, cents: int, split: array<string,mixed>}
	 */
	private function costLine(array $line, string $label): array {
		$code     = $this->vat->purchaseTariff(line: $line);
		$cents    = 0;
		if (is_numeric($line['amount'] ?? 0) === true) {
			$cents = Cents::fromEuros(amount: ($line['amount'] ?? 0));
		}

		$vatCents = null;
		if ($this->vat->isReverseCharge(code: $code) === false) {
			$vatCents = $this->vat->vatCents(baseCents: $cents, rate: $this->vat->ratePercentage(code: $code));
		}

		$split = $this->shares->split(
			costLine: [
				'accountNumber' => (string)($line['accountNumber'] ?? ''),
				'side' => 'debit',
				'cents' => $cents,
				'description' => (string)($line['description'] ?? $label),
			] + $this->vat->stamp(code: $code, kind: 'base', purchase: true),
			percentage: $this->shares->percentage(line: $line),
			vatCents: $vatCents
		);

		return ['code' => $code, 'cents' => $cents, 'split' => $split];
	}//end costLine()
}//end class
