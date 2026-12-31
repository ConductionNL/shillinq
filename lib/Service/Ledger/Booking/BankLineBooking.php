<?php

/**
 * Shillinq BankLineBooking
 *
 * A bank line as a booking of type 3 or 4 (an open item paid) or 5 or 6 (money received or spent
 * without one), with the bank's ledger as the main ledger (task 8.5).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use DomainException;

/**
 * A bank line on its bank ledger, the counter line on the account it settles or is booked to.
 *
 * Money in is type 3 (an open receivable paid) or 5 (money received); money out is type 4 (an open
 * payable paid) or 6 (money spent). A bank amount includes VAT, so a type 5 or 6 line is booked
 * including VAT and the journal generates the VAT line from its VAT code; the bookkeeper never
 * books it by hand. A payment of an open item carries no VAT. The rows have the shape of a journal
 * entry's lines: account number, side, amount in euros, description, and the ledger identity, plus
 * the fields a share carries (the invoice it settles).
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class BankLineBooking {

	/**
	 * The VAT code a choice of rate and VAT account defines, when the choice names no code.
	 */
	private const CHOSEN_CODE = 'chosen';

	/**
	 * Hold the administration's ledgers and VAT codes.
	 *
	 * @param AccountLedgers                     $ledgers  The administration's ledgers by account number.
	 * @param array<string,array<string,mixed>> $vatCodes The VAT codes BookingJournal reads (VatCodeTable).
	 */
	public function __construct(
		private readonly AccountLedgers $ledgers,
		private readonly array $vatCodes = [],
	) {
	}//end __construct()

	/**
	 * The rows of a line booked to an account: type 5 for money in, 6 for money out.
	 *
	 * The choice names a `vatCode`, or a `vatRate` with the `vatAccountNumber` it posts to, which
	 * then defines the code for this booking. A rate without a VAT account is refused.
	 *
	 * @param BankPosting         $posting The bank line and the bank's ledger account.
	 * @param array<string,mixed> $choice  The account (`accountNumber`), VAT and `description`.
	 *
	 * @return list<array<string,mixed>> The balanced rows, the bank row last.
	 *
	 * @throws DomainException When a rate comes without a VAT account, or an account has no ledger.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function ledgerRows(BankPosting $posting, array $choice): array {
		[$code, $vatCodes] = $this->vatCodeOf(choice: $choice);
		$type = BookingType::MoneySpent;
		if ($posting->isMoneyIn() === true) {
			$type = BookingType::MoneyReceived;
		}

		$counter = [
			'type'          => $type,
			'accountNumber' => (string) $choice['accountNumber'],
			'vatCode'       => $code,
			'description'   => self::description(line: $posting->line, choice: $choice),
		];

		return $this->rows(booking: $this->booking(posting: $posting, counter: $counter), vatCodes: $vatCodes);
	}//end ledgerRows()

	/**
	 * The rows of a line that pays open items: type 3 for receivables, 4 for payables.
	 *
	 * The counter account is the posting's control account. Without shares the line amount is one
	 * counter row. With shares (one per invoice, design D8d) each share is a counter row of its own
	 * carrying its fields (the invoice it settles); the shares must add up to the line amount to the
	 * cent, else the booking is refused.
	 *
	 * @param BankPosting               $posting The bank line, the bank's ledger account and the control account it settles.
	 * @param list<array<string,mixed>> $shares  Per invoice: `amount` in euros (positive) and its `carry`.
	 *
	 * @return list<array<string,mixed>> The balanced rows, the bank row last.
	 *
	 * @throws DomainException When an account has no ledger, or the shares do not add up to the line.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function paymentRows(BankPosting $posting, array $shares = []): array {
		$counter = [
			'type'          => self::paymentType(posting: $posting),
			'accountNumber' => $posting->controlAccount,
			'vatCode'       => null,
			'description'   => self::description(line: $posting->line, choice: []),
		];
		$booking = $this->booking(posting: $posting, counter: $counter);
		if ($shares !== []) {
			$booking['lines'] = $this->shareLines(line: $booking['lines'][0], shares: $shares);
		}

		return $this->rows(booking: $booking, vatCodes: []);
	}//end paymentRows()

	/**
	 * The type of a payment of open items: 3 when money comes in, 4 when it goes out.
	 *
	 * @param BankPosting $posting The bank line.
	 *
	 * @return BookingType
	 */
	private static function paymentType(BankPosting $posting): BookingType {
		if ($posting->isMoneyIn() === true) {
			return BookingType::PaymentReceived;
		}

		return BookingType::PaymentSent;
	}//end paymentType()

	/**
	 * One counter line per share, each with its own carried fields, adding up to the line.
	 *
	 * @param array<string,mixed>       $line   The single counter line for the whole amount.
	 * @param list<array<string,mixed>> $shares The shares.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws DomainException When the shares do not add up to the line amount.
	 */
	private function shareLines(array $line, array $shares): array {
		$lines = [];
		foreach ($shares as $share) {
			$carry   = array_merge($line['carry'], (array) ($share['carry'] ?? []));
			$lines[] = ['ledgerId' => $line['ledgerId'], 'amount' => abs(self::cents(amount: $share['amount'] ?? 0)), 'carry' => $carry];
		}

		$total = array_sum(array_column($lines, 'amount'));
		if ($total !== $line['amount']) {
			throw new DomainException(message: sprintf('The invoice shares add up to %d cents, the bank line is %d cents.', $total, $line['amount']));
		}

		return $lines;
	}//end shareLines()

	/**
	 * The booking: the line's absolute amount on the counter account, the bank as main ledger.
	 *
	 * @param BankPosting                                                                         $posting The line and bank account.
	 * @param array{type: BookingType, accountNumber: string, vatCode: ?string, description: string} $counter The counter line's fields.
	 *
	 * @return array<string,mixed> The booking BookingJournal reads.
	 */
	private function booking(BankPosting $posting, array $counter): array {
		$description = (string) $counter['description'];
		$counterLine = $this->counterLine(posting: $posting, counter: $counter);

		return [
			'type'         => $counter['type']->value,
			'inExVat'      => 'in',
			'mainLedgerId' => $this->ledgers->ledgerIdOf(accountNumber: $posting->bankAccount),
			'mainCarry'    => ['accountNumber' => $posting->bankAccount, 'description' => $description],
			'lines'        => [$counterLine],
		];
	}//end booking()

	/**
	 * The counter line: the line's absolute amount on the counter account, with its VAT code if any.
	 *
	 * @param BankPosting                                                                         $posting The bank line.
	 * @param array{type: BookingType, accountNumber: string, vatCode: ?string, description: string} $counter The counter line's fields.
	 *
	 * @return array<string,mixed>
	 */
	private function counterLine(BankPosting $posting, array $counter): array {
		$line = [
			'ledgerId' => $this->ledgers->ledgerIdOf(accountNumber: (string) $counter['accountNumber']),
			'amount'   => $posting->cents(),
			'carry'    => ['accountNumber' => $counter['accountNumber'], 'description' => (string) $counter['description']],
		];
		if ($counter['vatCode'] !== null) {
			$line['vatCode'] = $counter['vatCode'];
		}

		return $line;
	}//end counterLine()

	/**
	 * The journal's lines as journal entry rows, a generated VAT line on its ledger's account.
	 *
	 * @param array<string,mixed>                $booking  The booking.
	 * @param array<string,array<string,mixed>> $vatCodes The VAT codes for this booking.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function rows(array $booking, array $vatCodes): array {
		$description = (string) $booking['mainCarry']['description'];
		$rows        = [];
		foreach ((new BookingJournal(vatCodes: $vatCodes))->lines(booking: $booking) as $line) {
			$rows[] = $this->row(line: $line, description: $description);
		}

		return $rows;
	}//end rows()

	/**
	 * One journal line as a posting row: its carried fields plus account, side, amount in euros, description and ledger.
	 *
	 * @param array<string,mixed> $line        The balanced journal line.
	 * @param string              $description The booking's description.
	 *
	 * @return array<string,mixed>
	 */
	private function row(array $line, string $description): array {
		$ledgerId = (string) $line['ledgerId'];

		return array_merge(
			array_diff_key($line, ['vatCode' => true]),
			[
				'accountNumber' => (string) ($line['accountNumber'] ?? $this->ledgers->accountNumberOf(ledgerId: $ledgerId)),
				'side'          => (string) $line['side'],
				'amount'        => round(((int) $line['amount']) / 100, 2),
				'description'   => $description,
				'ledgerId'      => $ledgerId,
			]
		);
	}//end row()

	/**
	 * The VAT code of a choice and the codes the journal reads for it.
	 *
	 * @param array<string,mixed> $choice The account and VAT choice.
	 *
	 * @return array{0: ?string, 1: array<string,array<string,mixed>>}
	 *
	 * @throws DomainException When a rate comes without a VAT account.
	 */
	private function vatCodeOf(array $choice): array {
		$named = trim((string) ($choice['vatCode'] ?? ''));
		if ($named !== '') {
			return [$named, $this->vatCodes];
		}

		$rate = (float) ($choice['vatRate'] ?? 0);
		if ($rate <= 0) {
			return [null, $this->vatCodes];
		}

		$chosen = ['rate' => $rate, 'ledgerId' => $this->ledgers->ledgerIdOf(accountNumber: self::vatAccountOf(choice: $choice))];

		return [self::CHOSEN_CODE, ([self::CHOSEN_CODE => $chosen] + $this->vatCodes)];
	}//end vatCodeOf()

	/**
	 * The VAT account the user chose for a VAT amount without a named code.
	 *
	 * @param array<string,mixed> $choice The user's choice.
	 *
	 * @return string
	 *
	 * @throws DomainException When no VAT account was chosen.
	 */
	private static function vatAccountOf(array $choice): string {
		$vatAccount = trim((string) ($choice['vatAccountNumber'] ?? ''));
		if ($vatAccount === '') {
			throw new DomainException(message: 'Choose the VAT account for the VAT amount.');
		}

		return $vatAccount;
	}//end vatAccountOf()

	/**
	 * The chosen description, else the line's remittance information.
	 *
	 * @param array<string,mixed> $line   The bank line.
	 * @param array<string,mixed> $choice The choice.
	 *
	 * @return string
	 */
	private static function description(array $line, array $choice): string {
		$description = trim((string) ($choice['description'] ?? ''));
		if ($description === '') {
			$description = trim((string) ($line['remittanceInfo'] ?? ($line['reference'] ?? ($line['narrative'] ?? 'Bank line'))));
		}

		return $description;
	}//end description()

	/**
	 * A euro amount in cents, half away from zero.
	 *
	 * @param mixed $amount The amount in euros.
	 *
	 * @return integer
	 */
	private static function cents(mixed $amount): int {
		return (int) round(((float) $amount) * 100);
	}//end cents()
}//end class
