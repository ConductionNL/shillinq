<?php

/**
 * Shillinq MatchPaymentPosting
 *
 * Post the payment of a confirmed invoice match as a booking of type 3 or 4 (ledger-booking-types
 * design D8d, task 8.5c2).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Bank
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

namespace OCA\Shillinq\Service\Bank;

use DomainException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\Booking\BankLineBooking;
use OCA\Shillinq\Service\Ledger\Booking\BankPosting;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\PaymentShares;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * The bank's ledger account against the receivables or payables control account, one counter
 * line per matched invoice, posted through a journal entry and its `postDirect` transition (the
 * route a booking to a ledger takes), so the transaction header, period, currency and idempotency
 * stay in one place.
 *
 * Only an invoice match posts. A match that already names its payment entry posts nothing again.
 * A refusal (an account without a ledger, invoices that do not add up) throws, naming the cause;
 * the caller records it on the match, it never undoes the settlement.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class MatchPaymentPosting {

	/**
	 * Per match type: the invoice schema and the field a share names its invoice under.
	 */
	private const SIDES = [
		'ar-invoice' => ['schema' => 'ARInvoice', 'field' => 'arInvoiceId'],
		'ap-invoice' => ['schema' => 'APTransaction', 'field' => 'apTransactionId'],
	];

	/**
	 * Hold the collaborators.
	 *
	 * @param ObjectServiceInterface $objectService    OpenRegister objects.
	 * @param ObjectTransitionRunner $transitions      Runs the journal entry's `postDirect`.
	 * @param RegisterLocation       $registerLocation The register slug.
	 * @param ManualMatchService     $matches          Reads the line and the bank's ledger account.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunner $transitions,
		private readonly RegisterLocation $registerLocation,
		private readonly ManualMatchService $matches,
	) {
	}//end __construct()

	/**
	 * Post a confirmed invoice match's payment.
	 *
	 * @param array<string,mixed>  $match    The confirmed ReconciliationMatch.
	 * @param array<string,string> $controls The control account per match type (`ar-invoice`, `ap-invoice`).
	 *
	 * @return string|null The journal entry id, or null when the match posts no payment.
	 *
	 * @throws DomainException When the payment cannot be booked, naming why.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function post(array $match, array $controls): ?string {
		$side = (self::SIDES[(string) ($match['targetType'] ?? '')] ?? null);
		if ($side === null || (string) ($match['paymentJournalEntryId'] ?? '') !== '') {
			return null;
		}

		$line     = $this->matches->findLine(lineId: (string) ($match['bankStatementLineId'] ?? ''));
		$shares   = $this->shares(line: $line, match: $match);
		$posting  = new BankPosting(
			line: $line,
			bankAccount: $this->matches->bankLedgerAccount(line: $line),
			controlAccount: (string) $controls[(string) $match['targetType']]
		);
		$rows     = $this->bookingFor(line: $line)->paymentRows(posting: $posting, shares: $shares);

		return $this->postEntry(match: $match, entry: $this->matches->bankJournalEntry(line: $line, lines: $rows));
	}//end post()

	/**
	 * The matched invoices with their open amounts, in the match's order.
	 *
	 * @param string       $schema The invoice schema.
	 * @param list<string> $ids    The invoice ids.
	 *
	 * @return list<array{id: string, amount: float}>
	 *
	 * @throws DomainException When an invoice does not exist.
	 */
	private function invoices(string $schema, array $ids): array {
		$scoped   = $this->scoped(schema: $schema);
		$invoices = [];
		foreach ($ids as $id) {
			$invoice = ObjectIdentifier::findOne(scoped: $scoped, id: (string) $id);
			if ($invoice === null) {
				throw new DomainException(message: sprintf('Invoice %s of the match does not exist.', (string) $id));
			}

			$invoices[] = ['id' => (string) $id, 'amount' => round(self::openAmount(invoice: $invoice, schema: $schema), 2)];
		}

		return $invoices;
	}//end invoices()

	/**
	 * What the payment settles of an invoice: a sales invoice's amount due (else its gross), a purchase invoice's total.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 * @param string              $schema  ARInvoice or APInvoice.
	 *
	 * @return float
	 */
	private static function openAmount(array $invoice, string $schema): float {
		if ($schema === 'ARInvoice') {
			return (float) ($invoice['amountDue'] ?? ($invoice['grossAmount'] ?? 0));
		}

		return (float) ($invoice['totalAmount'] ?? 0);
	}//end openAmount()

	/**
	 * The bank line's amount split over the match's invoices.
	 *
	 * @param array<string,mixed> $line  The bank statement line.
	 * @param array<string,mixed> $match The match, naming its target type and invoices.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function shares(array $line, array $match): array {
		$side     = self::SIDES[(string) $match['targetType']];
		$invoices = $this->invoices(schema: $side['schema'], ids: (array) ($match['targetRefs'] ?? []));

		return (new PaymentShares(field: $side['field']))->overInvoices(lineAmount: (float) ($line['amount'] ?? 0), invoices: $invoices);
	}//end shares()

	/**
	 * The bank line booking over the ledgers of the line's administration.
	 *
	 * @param array<string,mixed> $line The bank statement line.
	 *
	 * @return BankLineBooking
	 */
	private function bookingFor(array $line): BankLineBooking {
		$configuration = new BookingConfiguration(objectService: $this->objectService, register: $this->registerLocation->getRegisterSlug());

		return new BankLineBooking(ledgers: $configuration->ledgers(administrationId: (string) ($line['administrationId'] ?? '')));
	}//end bookingFor()

	/**
	 * Number the payment's journal entry from the match, save it, and post it.
	 *
	 * @param array<string,mixed> $match The match.
	 * @param array<string,mixed> $entry The journal entry payload, without its number.
	 *
	 * @return string The journal entry id.
	 */
	private function postEntry(array $match, array $entry): string {
		$matchKey = (string) ($match['matchId'] ?? ($match['id'] ?? ''));
		$entry    = ['journalNumber' => 'PAY-'.substr(hash('sha256', $matchKey), 0, 12)] + $entry;
		$saved    = ObjectIdentifier::recordWithId(candidate: $this->scoped(schema: 'JournalEntry')->saveObject($entry));
		$entryId  = (string) ($saved['id'] ?? '');
		$this->transitions->run(objectId: $entryId, action: 'postDirect');

		return $entryId;
	}//end postEntry()

	/**
	 * The object service scoped to shillinq's register and one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end class
