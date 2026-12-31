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

			$rows = $this->fold(rows: $rows, entry: ['line' => $line] + $this->costLine(line: $line, label: $label));
		}

		return $rows;
	}//end collect()

	/**
	 * Add one split cost line to the running rows.
	 *
	 * @param array<string,mixed> $rows  The rows so far.
	 * @param array<string,mixed> $entry The line (`line`) with its tariff `code`, base `cents` and `split`.
	 *
	 * @return array<string,mixed> The rows with the line added.
	 */
	private function fold(array $rows, array $entry): array {
		$split = $entry['split'];
		array_push($rows['lines'], ...$split['lines']);
		$rows['privateVat'] += $split['privateVat'];
		$rows = $this->addReverse(rows: $rows, entry: $entry);
		if ($this->vat->isReverseCharge(code: $entry['code']) === false) {
			$rows = $this->addGroup(rows: $rows, entry: $entry);
		}

		return $rows;
	}//end fold()

	/**
	 * Add the line's self-assessed VAT to the reverse-charge totals.
	 *
	 * @param array<string,mixed> $rows  The rows so far.
	 * @param array<string,mixed> $entry The line with its tariff code and base cents.
	 *
	 * @return array<string,mixed> The rows.
	 */
	private function addReverse(array $rows, array $entry): array {
		$selfAssessed = $this->vat->selfAssessedVatCents(line: $entry['line'], baseCents: $entry['cents']);
		if ($selfAssessed !== null) {
			$rows['reverse'][$entry['code']] = (($rows['reverse'][$entry['code']] ?? 0.0) + $selfAssessed);
		}

		return $rows;
	}//end addReverse()

	/**
	 * Add the line's base and VAT to its tariff's group.
	 *
	 * @param array<string,mixed> $rows  The rows so far.
	 * @param array<string,mixed> $entry The line with its tariff code and split.
	 *
	 * @return array<string,mixed> The rows.
	 */
	private function addGroup(array $rows, array $entry): array {
		$split = $entry['split'];
		$group = ($rows['groups'][$entry['code']] ?? ['base' => 0, 'vat' => null]);
		$group['base'] += (int)$split['base'];
		if ($split['vat'] !== null) {
			$group['vat'] = (($group['vat'] ?? 0.0) + (float)$split['vat']);
		}

		$rows['groups'][$entry['code']] = $group;
		return $rows;
	}//end addGroup()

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
		$code  = $this->vat->purchaseTariff(line: $line);
		$cents = 0;
		if (is_numeric($line['amount'] ?? 0) === true) {
			$cents = Cents::fromEuros(amount: ($line['amount'] ?? 0));
		}

		$row   = $this->costRow(line: $line, facts: ['code' => $code, 'cents' => $cents, 'label' => $label]);
		$split = $this->shares->split(
			costLine: $row,
			percentage: $this->shares->percentage(line: $line),
			vatCents: $this->inputVatCents(code: $code, cents: $cents)
		);

		return ['code' => $code, 'cents' => $cents, 'split' => $split];
	}//end costLine()

	/**
	 * The debit row of a cost line, stamped with its tariff.
	 *
	 * @param array<string,mixed> $line  The purchase invoice line.
	 * @param array<string,mixed> $facts The line's tariff `code`, base `cents` and document `label`.
	 *
	 * @return array<string,mixed> The row.
	 */
	private function costRow(array $line, array $facts): array {
		return [
			'accountNumber' => (string)($line['accountNumber'] ?? ''),
			'side' => 'debit',
			'cents' => $facts['cents'],
			'description' => (string)($line['description'] ?? $facts['label']),
		] + $this->vat->stamp(code: $facts['code'], kind: 'base', purchase: true);
	}//end costRow()

	/**
	 * The input VAT on a base amount, or null for a reverse-charged tariff.
	 *
	 * @param string $code  The tariff code.
	 * @param int    $cents The base in cents.
	 *
	 * @return float|null The VAT in cents.
	 */
	private function inputVatCents(string $code, int $cents): ?float {
		if ($this->vat->isReverseCharge(code: $code) === true) {
			return null;
		}

		return $this->vat->vatCents(baseCents: $cents, rate: $this->vat->ratePercentage(code: $code));
	}//end inputVatCents()
}//end class
