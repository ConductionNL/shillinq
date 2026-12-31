<?php

/**
 * Shillinq VatReturnScan
 *
 * The running state of one VAT return scan: the boxes it fills, the return
 * totals and the subtotal per scanned administration. VATReturnService feeds
 * it the stamped ledger lines of the period and reads the result; kept apart
 * so the return service holds the return's lifecycle and this class the
 * per-line arithmetic.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Vat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Vat;

/**
 * One scan of stamped ledger lines into VAT return boxes.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */
class VatReturnScan {

	/**
	 * The declarations per box, in the order lines first reached them.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $declarationsByKey = [];

	/**
	 * The return totals in cents.
	 *
	 * @var array{collected:int,paid:int,taxable:int}
	 */
	private array $totals = ['collected' => 0, 'paid' => 0, 'taxable' => 0];

	/**
	 * The totals in cents per scanned administration.
	 *
	 * @var array<string,array{collected:int,paid:int,taxable:int}>
	 */
	private array $byAdministration;

	/**
	 * The number of the last line scanned.
	 *
	 * @var integer
	 */
	private int $lineNumber = 0;

	/**
	 * Start an empty scan over the given administrations.
	 *
	 * @param VatLineStamper                      $tariffs           The tariff lookup (rate, reverse charge).
	 * @param VatReturnBox                        $boxes             The box rules.
	 * @param array<int,string>                   $administrationIds The administrations scanned.
	 * @param array<string,array<string,mixed>>   $transactions      The booked transactions of the period, by id.
	 */
	public function __construct(
		private readonly VatLineStamper $tariffs,
		private readonly VatReturnBox $boxes,
		array $administrationIds,
		private readonly array $transactions,
	) {
		$this->byAdministration = array_fill_keys($administrationIds, $this->totals);
	}//end __construct()

	/**
	 * Add one stamped line of a booked transaction to its box, the totals and
	 * its administration's subtotal; a line of an unbooked transaction is skipped.
	 *
	 * @param array<string, mixed> $line The stamped line, tagged with its administrationId.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function addLine(array $line): void {
		$transactionId = (string)($line['transactionId'] ?? '');
		if (isset($this->transactions[$transactionId]) === false) {
			return;
		}

		$facts = $this->lineFacts(line: $line);
		$this->addToDeclaration(facts: $facts);

		$this->lineNumber++;
		$this->addToTotals(facts: $facts);

		$this->declarationsByKey[$facts['box']]['pendingLines'][] = $this->pendingLine(facts: $facts);
	}//end addLine()

	/**
	 * Add one line's rate, VAT, base and count to its box declaration.
	 *
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return void
	 */
	private function addToDeclaration(array $facts): void {
		$box = $facts['box'];

		$this->declarationsByKey[$box] ??= $this->emptyDeclaration(type: $facts['type'], taxRate: $facts['taxRate'], box: $box);
		$this->declarationsByKey[$box]['rates'][number_format($facts['taxRate'], 2, '.', '')] = $facts['taxRate'];
		$this->declarationsByKey[$box]['totalVATAmountCents'] += $facts['vatCt'];
		$this->declarationsByKey[$box]['totalTaxableCents'] += $facts['baseCt'];
		$this->declarationsByKey[$box]['lineCount']++;
	}//end addToDeclaration()

	/**
	 * The finished scan: the boxes in key order with settled rates, the
	 * totals, the subtotal per administration and the line count.
	 *
	 * @return array{declarationsByKey:array<string,array<string,mixed>>,totals:array{collected:int,paid:int,taxable:int},memberSubtotals:list<array<string,float|string>>,lineNumber:int}
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function result(): array {
		$declarationsByKey = $this->declarationsByKey;
		ksort($declarationsByKey);

		return [
			'declarationsByKey' => $this->settleBoxRates(declarationsByKey: $declarationsByKey),
			'totals' => $this->totals,
			'memberSubtotals' => $this->memberSubtotals(),
			'lineNumber' => $this->lineNumber,
		];

	}//end result()

	/**
	 * The subtotal per scanned administration, in scan order (the
	 * representative of a fiscal unity first, REQ-TVRB-003).
	 *
	 * @return list<array{administrationId:string,totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}>
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-5.1
	 */
	private function memberSubtotals(): array {
		$subtotals = [];
		foreach ($this->byAdministration as $administrationId => $cents) {
			$subtotals[] = [
				'administrationId' => (string)$administrationId,
				'totalVATCollected' => $this->fromCents(cents: $cents['collected']),
				'totalVATPaid' => $this->fromCents(cents: $cents['paid']),
				'vatBalance' => $this->fromCents(cents: ($cents['paid'] - $cents['collected'])),
				'totalTaxableAmount' => $this->fromCents(cents: $cents['taxable']),
			];
		}

		return $subtotals;
	}//end memberSubtotals()

	/**
	 * The box, type, rate and booked cents of one stamped line.
	 *
	 * @param array<string, mixed> $line The stamped line.
	 *
	 * @return array<string, mixed> The line with box, type, code, taxRate, vatCt and baseCt added.
	 */
	private function lineFacts(array $line): array {
		$box = (string)$line['vatReturnBox'];
		$code = (string)($line['vatTariffCode'] ?? '');
		[$vatCt, $baseCt] = $this->splitBookedCents(line: $line, cents: $this->boxes->bookedCents(line: $line, box: $box));

		return [
			'line' => $line,
			'box' => $box,
			'type' => $this->boxes->type(box: $box),
			'code' => $code,
			'taxRate' => ($this->tariffs->ratePercentage(code: $code) ?? 0.0),
			'vatCt' => $vatCt,
			'baseCt' => $baseCt,
		];

	}//end lineFacts()

	/**
	 * Add a line's base and VAT to the return totals and to its administration's subtotal.
	 *
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return void
	 */
	private function addToTotals(array $facts): void {
		$total = $this->boxes->totalOf(box: $facts['box']);
		$source = (string)$facts['line']['administrationId'];

		$this->totals['taxable'] += $facts['baseCt'];
		$this->totals[$total] += $facts['vatCt'];
		$this->byAdministration[$source]['taxable'] += $facts['baseCt'];
		$this->byAdministration[$source][$total] += $facts['vatCt'];

	}//end addToTotals()

	/**
	 * The pending VAT return line for one scanned ledger line.
	 *
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return array<string, mixed> The pending line.
	 */
	private function pendingLine(array $facts): array {
		$line = $facts['line'];

		return $this->lineIdentity(facts: $facts) + [
			'taxableAmount' => $this->fromCents(cents: $facts['baseCt']),
			'taxRate' => $facts['taxRate'],
			'vatAmount' => $this->fromCents(cents: $facts['vatCt']),
			'description' => (string)($line['description'] ?? ($this->transactions[(string)($line['transactionId'] ?? '')]['description'] ?? '')),
			'reverseChargeApplicable' => $this->tariffs->isReverseCharge(code: $facts['code']),
			'sourceAdministrationId' => (string)$line['administrationId'],
		];
	}//end pendingLine()

	/**
	 * The position, box, account and transaction of a pending line.
	 *
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return array<string, mixed> The leading fields of the pending line.
	 */
	private function lineIdentity(array $facts): array {
		$line = $facts['line'];

		return [
			'lineNumber' => $this->lineNumber,
			'returnBox' => $facts['box'],
			'glAccountNumber' => (string)($line['accountNumber'] ?? ''),
			'glTransactionId' => (string)($line['transactionId'] ?? ''),
			'type' => $facts['type'],
		];
	}//end lineIdentity()

	/**
	 * Split a line's booked cents into its VAT part and its base part by the line's amount kind.
	 *
	 * @param array<string,mixed> $line  The stamped GLLine.
	 * @param int                 $cents The line's booked cents on its box.
	 *
	 * @return array{0:int,1:int} [vatCt, baseCt].
	 */
	private function splitBookedCents(array $line, int $cents): array {
		$vatCt = 0;
		$baseCt = $cents;
		if ($line['vatAmountKind'] === 'vat') {
			$vatCt = $cents;
			$baseCt = 0;
		}

		return [$vatCt, $baseCt];
	}//end splitBookedCents()

	/**
	 * A box's declaration before any line is added to it.
	 *
	 * @param string $type    The box's declaration type.
	 * @param float  $taxRate The first line's tariff rate.
	 * @param string $box     The VAT return box.
	 *
	 * @return array<string,mixed> The empty declaration.
	 */
	private function emptyDeclaration(string $type, float $taxRate, string $box): array {
		return [
			'type' => $type,
			'taxRate' => $taxRate,
			'returnBox' => $box,
			'rates' => [],
			'totalVATAmountCents' => 0,
			'totalTaxableCents' => 0,
			'lineCount' => 0,
			'pendingLines' => [],
		];
	}//end emptyDeclaration()

	/**
	 * Set each box's shown rate from the tariffs it collected and drop the collected rates.
	 *
	 * @param array<string,array<string,mixed>> $declarationsByKey The declarations per box.
	 *
	 * @return array<string,array<string,mixed>> The declarations with a final taxRate and no `rates`.
	 */
	private function settleBoxRates(array $declarationsByKey): array {
		foreach ($declarationsByKey as $box => $group) {
			// A box of one tariff shows that tariff's rate; a box that mixes tariffs (5b) shows none.
			$declarationsByKey[$box]['taxRate'] = 0.0;
			if (count($group['rates']) === 1) {
				$declarationsByKey[$box]['taxRate'] = (float)current($group['rates']);
			}

			unset($declarationsByKey[$box]['rates']);
		}

		return $declarationsByKey;
	}//end settleBoxRates()

	/**
	 * Convert integer cents back to a 2-decimal float.
	 *
	 * @param int $cents Whole cents.
	 *
	 * @return float 2-decimal float.
	 */
	private function fromCents(int $cents): float {
		return round(($cents / 100), 2);
	}//end fromCents()
}//end class
