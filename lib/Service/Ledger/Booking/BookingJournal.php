<?php

/**
 * Shillinq BookingJournal
 *
 * Turns a booking into balanced journal lines: the lines, the generated VAT lines and the main ledger (REQ-LBT-001 to 003, design D1 to D5).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use InvalidArgumentException;

/**
 * A booking of one of the seven types, as journal lines on ledgers by identity.
 *
 * A booking is `{type, mainLedgerId?, mainCarry?, inExVat: 'in'|'ex', lines:
 * [{ledgerId, amount (cents, negative for a credit note), vatCode?, vatAmount?,
 * side? (memorial), carry?}]}`. A line's `carry` (and the booking's `mainCarry`)
 * are extra fields copied onto its journal line, such as an account number or a
 * sub-ledger reference; a generated VAT line carries the `vatCode` it came from.
 * A VAT code is `{rate, ledgerId, reverseChargeLedgerId?}`: configuration,
 * never code.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Pure value helpers (sides, VAT split) with no state to inject.
 */
final class BookingJournal {

	/**
	 * Hold the VAT code configuration.
	 *
	 * @param array<string,array{rate:float|int,ledgerId:string,reverseChargeLedgerId?:string}> $vatCodes VAT codes by code.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function __construct(
		private readonly array $vatCodes,
	) {
	}//end __construct()

	/**
	 * The journal lines of a booking; an entry that does not balance is refused.
	 *
	 * @param array<string,mixed> $booking The booking.
	 *
	 * @return array<int,array{ledgerId:string,side:string,amount:int}>
	 *
	 * @throws UnbalancedJournalException When the entry does not balance.
	 * @throws InvalidArgumentException   When a line names a VAT code that is not configured.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function lines(array $booking): array {
		$lines = [];
		foreach ($booking['lines'] as $line) {
			array_push($lines, ...$this->expand(line: $line, booking: $booking));
		}

		array_push($lines, ...self::mainLine(booking: $booking, lines: $lines));
		JournalBalance::assertBalanced(lines: $lines);

		return $lines;
	}//end lines()

	/**
	 * A booked line and the VAT lines generated from its VAT code.
	 *
	 * @param array<string,mixed> $line    The booked line.
	 * @param array<string,mixed> $booking The booking.
	 *
	 * @return array<int,array{ledgerId:string,side:string,amount:int}>
	 */
	private function expand(array $line, array $booking): array {
		$placed     = self::placed(line: $line, booking: $booking);
		$code       = $this->codeOf(line: $line, booking: $booking);
		$context    = ['code' => $code, 'in' => (($booking['inExVat'] ?? 'ex') === 'in'), 'stated' => ($line['vatAmount'] ?? null)];
		[$net, $vat] = self::split(placed: $placed, context: $context);
		$netLine    = self::ledgerLine(ledgerId: $line['ledgerId'], placed: ['side' => $placed['side'], 'amount' => $net]);
		$lines      = [self::carried(journalLine: $netLine, carry: ($line['carry'] ?? []))];
		if ($code !== null && $vat > 0) {
			$vatLines = self::vatLines(code: $code, placed: ['side' => $placed['side'], 'amount' => $vat]);
			array_push($lines, ...self::carriedAll(journalLines: $vatLines, carry: ['vatCode' => (string) $line['vatCode']]));
		}

		return $lines;
	}//end expand()

	/**
	 * The line's side and its amount made non-negative; a negative amount flips the side.
	 *
	 * @param array<string,mixed> $line    The booked line.
	 * @param array<string,mixed> $booking The booking.
	 *
	 * @return array{side:string,amount:int}
	 */
	private static function placed(array $line, array $booking): array {
		$side   = (BookingType::from((int) $booking['type'])->lineSide() ?? (string) $line['side']);
		$amount = (int) $line['amount'];
		if ($amount < 0) {
			return ['side' => JournalBalance::opposite(side: $side), 'amount' => -$amount];
		}

		return ['side' => $side, 'amount' => $amount];
	}//end placed()

	/**
	 * The line's VAT code configuration, or null when the line carries no VAT.
	 *
	 * @param array<string,mixed> $line    The booked line.
	 * @param array<string,mixed> $booking The booking.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @throws InvalidArgumentException When the VAT code is not configured.
	 */
	private function codeOf(array $line, array $booking): ?array {
		$code = ($line['vatCode'] ?? null);
		if ($code === null || BookingType::from((int) $booking['type'])->carriesVat() === false) {
			return null;
		}

		if (isset($this->vatCodes[$code]) === false) {
			throw new InvalidArgumentException(message: sprintf('Unknown VAT code "%s".', $code));
		}

		return $this->vatCodes[$code];
	}//end codeOf()

	/**
	 * Net and VAT of a placed amount; reverse charge adds VAT on top of what was charged.
	 *
	 * A line that states its VAT (`vatAmount`, cents) keeps it: the document's VAT wins over per-line rounding (design D8).
	 *
	 * @param array{side:string,amount:int}                                 $placed  The placed amount.
	 * @param array{code:array<string,mixed>|null,in:bool,stated:mixed}     $context The VAT code, whether amounts include VAT,
	 *                                                                               and the VAT the line states, or null.
	 *
	 * @return array{0:int,1:int}
	 */
	private static function split(array $placed, array $context): array {
		$code = $context['code'];
		if ($code === null) {
			return [$placed['amount'], 0];
		}

		if ($context['stated'] !== null) {
			return self::statedSplit(placed: $placed, context: $context);
		}

		if ($context['in'] === true && isset($code['reverseChargeLedgerId']) === false) {
			return VatSplit::including(cents: $placed['amount'], rate: (float) $code['rate']);
		}

		return VatSplit::excluding(cents: $placed['amount'], rate: (float) $code['rate']);
	}//end split()

	/**
	 * Net and VAT of a line that states its VAT: an including amount gives up that VAT, an excluding one keeps its amount.
	 *
	 * @param array{side:string,amount:int}                             $placed  The placed amount.
	 * @param array{code:array<string,mixed>,in:bool,stated:int|string} $context The VAT code, inclusion and the stated VAT.
	 *
	 * @return array{0:int,1:int}
	 */
	private static function statedSplit(array $placed, array $context): array {
		$vat       = abs((int) $context['stated']);
		$including = ($context['in'] === true && isset($context['code']['reverseChargeLedgerId']) === false);
		if ($including === true) {
			return [($placed['amount'] - $vat), $vat];
		}

		return [$placed['amount'], $vat];
	}//end statedSplit()

	/**
	 * The generated VAT line; reverse charge also books the VAT owed on the other side.
	 *
	 * @param array<string,mixed>           $code   The VAT code configuration.
	 * @param array{side:string,amount:int} $placed The VAT amount and its side.
	 *
	 * @return array<int,array{ledgerId:string,side:string,amount:int}>
	 */
	private static function vatLines(array $code, array $placed): array {
		$lines = [self::ledgerLine(ledgerId: (string) $code['ledgerId'], placed: $placed)];
		if (isset($code['reverseChargeLedgerId']) === true) {
			$owed    = ['side' => JournalBalance::opposite(side: $placed['side']), 'amount' => $placed['amount']];
			$lines[] = self::ledgerLine(ledgerId: (string) $code['reverseChargeLedgerId'], placed: $owed);
		}

		return $lines;
	}//end vatLines()

	/**
	 * The main ledger line that settles the other lines; a memorial has none.
	 *
	 * @param array<string,mixed>                                      $booking The booking.
	 * @param array<int,array{ledgerId:string,side:string,amount:int}> $lines   The other lines.
	 *
	 * @return array<int,array{ledgerId:string,side:string,amount:int}>
	 */
	private static function mainLine(array $booking, array $lines): array {
		if (BookingType::from((int) $booking['type'])->mainSide() === null) {
			return [];
		}

		$net  = JournalBalance::net(lines: $lines);
		$side = JournalBalance::DEBIT;
		if ($net > 0) {
			$side = JournalBalance::CREDIT;
		}

		$main = self::ledgerLine(ledgerId: (string) $booking['mainLedgerId'], placed: ['side' => $side, 'amount' => abs($net)]);

		return [self::carried(journalLine: $main, carry: ($booking['mainCarry'] ?? []))];
	}//end mainLine()

	/**
	 * A journal line with extra fields copied on; the ledger, side and amount stay the journal's own.
	 *
	 * @param array{ledgerId:string,side:string,amount:int} $journalLine The journal line.
	 * @param mixed                                         $carry       The extra fields, an array; anything else adds nothing.
	 *
	 * @return array<string,mixed>
	 */
	private static function carried(array $journalLine, mixed $carry): array {
		if (is_array($carry) === false) {
			return $journalLine;
		}

		return array_merge($carry, $journalLine);
	}//end carried()

	/**
	 * Journal lines each with the same extra fields copied on.
	 *
	 * @param array<int,array{ledgerId:string,side:string,amount:int}> $journalLines The journal lines.
	 * @param array<string,mixed>                                      $carry        The extra fields.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function carriedAll(array $journalLines, array $carry): array {
		return array_map(static fn (array $journalLine): array => self::carried(journalLine: $journalLine, carry: $carry), $journalLines);
	}//end carriedAll()

	/**
	 * One journal line on a ledger identified by its identity, not its code.
	 *
	 * @param string                        $ledgerId The ledger's uuid or source reference.
	 * @param array{side:string,amount:int} $placed   The side and amount.
	 *
	 * @return array{ledgerId:string,side:string,amount:int}
	 */
	private static function ledgerLine(string $ledgerId, array $placed): array {
		return ['ledgerId' => $ledgerId, 'side' => $placed['side'], 'amount' => $placed['amount']];
	}//end ledgerLine()
}//end class
