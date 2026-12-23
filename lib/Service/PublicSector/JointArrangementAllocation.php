<?php

/**
 * Joint Arrangement Allocation
 *
 * The allocation run of a joint arrangement (gemeenschappelijke regeling,
 * REQ-GRC-007 and REQ-GRC-008). Propose: the costs posted in the period on
 * the allocation key's cost-cluster accounts, split over the active
 * participants by share, one line per participant, with the rounding
 * remainder on the largest share so the lines add up to the total to the
 * cent. Confirm: lock the lines; a key and period has at most one confirmed
 * run. Invoice: one draft contribution invoice per participant line, naming
 * the run. Amounts are euros, summed in cents.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\PublicSector
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\PublicSector;

use DateTimeImmutable;
use DomainException;
use OCA\Shillinq\Kernel\Contracts\JointArrangementAllocationInterface;
use OCA\Shillinq\Service\LedgerActuals;
use OCA\Shillinq\Support\Cents;

/**
 * Proposes, confirms and invoices a joint arrangement allocation run.
 *
 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
 */
class JointArrangementAllocation implements JointArrangementAllocationInterface {

	/**
	 * The run states that lock a key and period.
	 */
	private const LOCKED_STATES = ['confirmed', 'invoiced'];

	/**
	 * The payment term when the run names none.
	 */
	private const DEFAULT_PAYMENT_TERM_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param PublicSectorRecords $records Keys, participants, GL lines, runs and invoices.
	 */
	public function __construct(
		private readonly PublicSectorRecords $records,
	) {
	}//end __construct()

	/**
	 * Fill a run's lines and total from the posted lines on its key's cost clusters.
	 *
	 * @param array<string,mixed> $run The run, with administrationId, keyId, periodFrom and periodTo.
	 *
	 * @return array<string,mixed> The run with keyName, name, total and lines.
	 *
	 * @throws DomainException When the run is incomplete, its key is unknown, the
	 *                         key and period already have a confirmed run, or
	 *                         there is no active participant with a share.
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
	 */
	public function propose(array $run): array {
		$this->assertComplete(run: $run);
		$key = $this->records->find(schema: 'GRVerdeelsleutel', id: (string)$run['keyId']);
		if ($key === null) {
			throw new DomainException('The allocation key of the run was not found.');
		}

		$this->assertNotLocked(run: $run);

		$participants = $this->participants(administrationId: (string)$run['administrationId']);
		if ($participants === []) {
			throw new DomainException('There is no active participant with a share to split the costs over.');
		}

		$totalCents = $this->clusterCents(run: $run, accounts: self::clusterAccounts(key: $key));

		$keyName = trim((string)($key['keyName'] ?? ''));
		$run['keyName'] = $keyName;
		$run['name'] = trim($keyName . ' ' . $run['periodFrom'] . ' – ' . $run['periodTo']);
		$run['total'] = (float)($totalCents / 100);
		$run['lines'] = self::split(totalCents: $totalCents, participants: $participants);
		return $run;

	}//end propose()

	/**
	 * Lock a proposed run.
	 *
	 * @param array<string,mixed> $run The proposed run.
	 *
	 * @return array<string,mixed> The run, unchanged.
	 *
	 * @throws DomainException When the run has no lines or the key and period
	 *                         already have a confirmed run.
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
	 */
	public function confirm(array $run): array {
		$this->assertComplete(run: $run);
		if (is_array($run['lines'] ?? null) === false || $run['lines'] === []) {
			throw new DomainException('Propose the run before confirming it.');
		}

		$this->assertNotLocked(run: $run);
		return $run;

	}//end confirm()

	/**
	 * Write one draft contribution invoice per participant line of a confirmed run.
	 *
	 * Every participant is checked for a customer before any invoice is written,
	 * and a line that already has an invoice keeps it, so a retried run never
	 * invoices a participant twice.
	 *
	 * @param array<string,mixed> $run The confirmed run.
	 *
	 * @return array<string,mixed> The run with each line's invoiceId.
	 *
	 * @throws DomainException When a participant to invoice has no customer.
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
	 */
	public function invoice(array $run): array {
		$lines     = array_values((array)($run['lines'] ?? []));
		$customers = $this->customersToInvoice(lines: $lines);
		$dates     = $this->invoiceDates(run: $run);
		foreach ($customers as $index => $customerId) {
			$lines[$index]['invoiceId'] = $this->records->create(
				schema: 'ARInvoice',
				object: self::invoicePayload(
					run: $run,
					participant: ['line' => $lines[$index], 'customerId' => $customerId, 'sequence' => ($index + 1)],
					dates: $dates
				)
			);
		}

		$run['lines'] = $lines;
		return $run;
	}//end invoice()

	/**
	 * The customer of every line still to be invoiced, by line index.
	 *
	 * @param list<array<string,mixed>> $lines The run's lines.
	 *
	 * @return array<int,string> Customer ids.
	 *
	 * @throws DomainException When a participant to invoice has no customer.
	 */
	private function customersToInvoice(array $lines): array {
		$customers = [];
		foreach ($lines as $index => $line) {
			if ($this->isInvoiceable(line: $line) === true) {
				$customers[$index] = $this->customerOf(line: $line);
			}
		}

		$this->assertLinked(lines: $lines, customers: $customers);
		return $customers;
	}//end customersToInvoice()

	/**
	 * Refuse a run in which a participant to invoice has no customer.
	 *
	 * @param list<array<string,mixed>> $lines     The run's lines.
	 * @param array<int,string>         $customers The customer id of every line to invoice, empty when unlinked.
	 *
	 * @return void
	 *
	 * @throws DomainException When a participant to invoice has no customer.
	 */
	private function assertLinked(array $lines, array $customers): void {
		$missing = [];
		foreach ($customers as $index => $customerId) {
			if ($customerId === '') {
				$missing[] = $this->participantLabel(line: $lines[$index]);
			}
		}

		if ($missing !== []) {
			throw new DomainException('Link a customer to these participants before invoicing: ' . implode(', ', $missing) . '.');
		}
	}//end assertLinked()

	/**
	 * The name of a line's participant, else its id.
	 *
	 * @param array<string,mixed> $line The run line.
	 *
	 * @return string
	 */
	private function participantLabel(array $line): string {
		return (string)($line['participantName'] ?? $line['participantId'] ?? '');
	}//end participantLabel()

	/**
	 * Whether a line has no invoice yet and an amount to invoice.
	 *
	 * @param array<string,mixed> $line The run line.
	 *
	 * @return bool
	 */
	private function isInvoiceable(array $line): bool {
		return (string)($line['invoiceId'] ?? '') === '' && self::cents(amount: ($line['amount'] ?? 0)) !== 0;
	}//end isInvoiceable()

	/**
	 * The customer id linked to a line's participant, or an empty string.
	 *
	 * @param array<string,mixed> $line The run line.
	 *
	 * @return string
	 */
	private function customerOf(array $line): string {
		$participant = $this->records->find(schema: 'GRDeelnemer', id: (string)($line['participantId'] ?? ''));
		return trim((string)($participant['customerId'] ?? ''));
	}//end customerOf()

	/**
	 * The invoice and due dates of a run: its invoice date (today when it has none) plus the payment term.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return array{invoice: string, due: string}
	 */
	private function invoiceDates(array $run): array {
		$invoiceDate = (string)($run['invoiceDate'] ?? '');
		if (self::isDate(day: $invoiceDate) === false) {
			$invoiceDate = (new DateTimeImmutable('today'))->format('Y-m-d');
		}

		$due = (new DateTimeImmutable($invoiceDate))->modify('+' . $this->termDays(run: $run) . ' days')->format('Y-m-d');
		return ['invoice' => $invoiceDate, 'due' => $due];
	}//end invoiceDates()

	/**
	 * The run's payment term in days, the default when it names none.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return int
	 */
	private function termDays(array $run): int {
		if (is_numeric($run['paymentTermDays'] ?? null) === true && (int)$run['paymentTermDays'] >= 0) {
			return (int)$run['paymentTermDays'];
		}

		return self::DEFAULT_PAYMENT_TERM_DAYS;
	}//end termDays()

	/**
	 * Refuse a run without an administration, a key or a valid period.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return void
	 *
	 * @throws DomainException When a field is missing or the period runs backwards.
	 */
	private function assertComplete(array $run): void {
		if ((string)($run['administrationId'] ?? '') === '' || (string)($run['keyId'] ?? '') === '') {
			throw new DomainException('Choose the administration and the allocation key of the run.');
		}

		$from = (string)($run['periodFrom'] ?? '');
		$to = (string)($run['periodTo'] ?? '');
		if (self::isDate(day: $from) === false || self::isDate(day: $to) === false || $from > $to) {
			throw new DomainException('Enter the period of the run as two dates, the first on or before the second.');
		}

	}//end assertComplete()

	/**
	 * Refuse a run whose key and period already have another confirmed run.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return void
	 *
	 * @throws DomainException Naming the confirmed run.
	 */
	private function assertNotLocked(array $run): void {
		$runId = (string)($run['id'] ?? '');
		$others = $this->records->records(schema: 'GRAllocationRun', filters: ['keyId' => (string)$run['keyId']]);
		foreach ($others as $other) {
			if ($runId !== '' && (string)($other['id'] ?? '') === $runId) {
				continue;
			}

			if ($this->locksRun(other: $other, run: $run) === false) {
				continue;
			}

			throw new DomainException('This key and period already have a confirmed allocation run: ' . $this->runName(run: $other) . '.');
		}//end foreach

	}//end assertNotLocked()

	/**
	 * The run's name, falling back to its id.
	 *
	 * @param array<string,mixed> $run The stored run.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	private function runName(array $run): string {
		$name = trim((string)($run['name'] ?? ''));

		if ($name === '') {
			return (string)($run['id'] ?? '');
		}

		return $name;
	}//end runName()

	/**
	 * Whether a stored allocation run is confirmed for the same key and period as the run.
	 *
	 * @param array<string,mixed> $other The stored run.
	 * @param array<string,mixed> $run   The run being checked.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	private function locksRun(array $other, array $run): bool {
		return (string)($other['keyId'] ?? '') === (string)$run['keyId']
			&& (string)($other['periodFrom'] ?? '') === (string)$run['periodFrom']
			&& (string)($other['periodTo'] ?? '') === (string)$run['periodTo']
			&& in_array((string)($other['state'] ?? ''), self::LOCKED_STATES, true) === true;
	}//end locksRun()

	/**
	 * The administration's active participants with a share, largest share first.
	 *
	 * A participant of another administration is never part of the split, so
	 * a run never invoices a member of another arrangement.
	 *
	 * @param string $administrationId The run's administration.
	 *
	 * @return list<array{id: string, name: string, share: float}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-gr-consolidation/spec.md
	 */
	private function participants(string $administrationId): array {
		$participants = [];
		foreach ($this->records->records(schema: 'GRDeelnemer', filters: ['administrationId' => $administrationId]) as $row) {
			$share = (float)($row['share'] ?? 0);
			if ((string)($row['administrationId'] ?? '') !== $administrationId
				|| ($row['actief'] ?? true) === false
				|| (string)($row['lifecycleState'] ?? 'active') !== 'active'
				|| $share <= 0
			) {
				continue;
			}

			$participants[] = [
				'id'    => (string)($row['id'] ?? ''),
				'name'  => (string)($row['participantName'] ?? ''),
				'share' => $share,
			];
		}

		usort(
			$participants,
			static fn (array $a, array $b): int => [$b['share'], $a['name'], $a['id']] <=> [$a['share'], $b['name'], $b['id']]
		);
		return $participants;

	}//end participants()

	/**
	 * Split the total over the participants by share: each line rounded towards
	 * zero to the cent, the remainder on the largest share.
	 *
	 * @param int                                               $totalCents   The total in cents.
	 * @param list<array{id: string, name: string, share: float}> $participants Largest share first.
	 *
	 * @return list<array{participantId: string, participantName: string, share: float, amount: float}>
	 */
	private static function split(int $totalCents, array $participants): array {
		$shareSum = array_sum(array_column($participants, 'share'));
		$sign = 1;
		if ($totalCents < 0) {
			$sign = -1;
		}

		$absolute = abs($totalCents);

		$parts = [];
		foreach ($participants as $participant) {
			$parts[] = (int)floor(($absolute * $participant['share'] / $shareSum) + 1e-9);
		}

		$parts[0] += ($absolute - array_sum($parts));

		$lines = [];
		foreach ($participants as $index => $participant) {
			$lines[] = [
				'participantId'   => $participant['id'],
				'participantName' => $participant['name'],
				'share'           => round($participant['share'] / $shareSum, 6),
				'amount'          => (float)(($sign * $parts[$index]) / 100),
			];
		}

		return $lines;

	}//end split()

	/**
	 * The signed cents posted in the period on the cluster's accounts, debit
	 * positive; lines flagged as eliminated are left out.
	 *
	 * @param array<string,mixed> $run      The run: its administrationId and periodFrom / periodTo (inclusive days).
	 * @param list<string>        $accounts The cost-cluster account numbers.
	 *
	 * @return int
	 */
	private function clusterCents(array $run, array $accounts): int {
		if ($accounts === []) {
			return 0;
		}

		$ledger     = new LedgerActuals();
		$monthByRef = $ledger->postingMonths(transactions: $this->postedInPeriod(run: $run));
		if ($monthByRef === []) {
			return 0;
		}

		return $this->wantedCents(byAccount: $ledger->centsByAccountMonth(lines: $this->countedLines(), monthByRef: $monthByRef), accounts: $accounts);
	}//end clusterCents()

	/**
	 * The administration's posted transactions inside the run's period, both days inclusive.
	 *
	 * @param array<string,mixed> $run The run: its administrationId and periodFrom / periodTo.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function postedInPeriod(array $run): array {
		$administrationId = (string)$run['administrationId'];
		$transactions     = $this->records->records(schema: 'GLTransaction', filters: ['administrationId' => $administrationId, 'state' => 'posted']);
		$scope            = ['administrationId' => $administrationId, 'from' => (string)$run['periodFrom']];
		$scope           += ['to' => (string)$run['periodTo'], 'inclusive' => true];
		return (new LedgerActuals())->postedBetween(transactions: $transactions, scope: $scope);
	}//end postedInPeriod()

	/**
	 * The ledger lines that are not flagged as eliminated.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function countedLines(): array {
		return array_values(
			array_filter(
				$this->records->records(schema: 'GLLine', filters: []),
				static fn (array $line): bool => ($line['eliminationFlag'] ?? false) !== true
			)
		);
	}//end countedLines()

	/**
	 * The cents of the wanted accounts, over all months.
	 *
	 * @param array<string,array<string,int>> $byAccount The cents by account number and month.
	 * @param list<string>                    $accounts   The wanted account numbers.
	 *
	 * @return int
	 */
	private function wantedCents(array $byAccount, array $accounts): int {
		$wanted = array_flip($accounts);
		$cents  = 0;
		foreach ($byAccount as $accountNumber => $months) {
			if (isset($wanted[(string)$accountNumber]) === true) {
				$cents += array_sum($months);
			}
		}

		return $cents;
	}//end wantedCents()

	/**
	 * The key's cost-cluster account numbers, trimmed and without blanks.
	 *
	 * @param array<string,mixed> $key The allocation key.
	 *
	 * @return list<string>
	 */
	private static function clusterAccounts(array $key): array {
		$accounts = [];
		foreach ((array)($key['costClusterAccountNumbers'] ?? []) as $account) {
			$account = trim((string)$account);
			if ($account !== '') {
				$accounts[] = $account;
			}
		}

		return array_values(array_unique($accounts));

	}//end clusterAccounts()

	/**
	 * The draft contribution invoice of one participant line.
	 *
	 * @param array<string,mixed>                                  $run         The run.
	 * @param array{line: array, customerId: string, sequence: int} $participant The participant line, its customer and number in the run.
	 * @param array{invoice: string, due: string}       $dates       The invoice and due dates.
	 *
	 * @return array<string,mixed> The ARInvoice payload.
	 */
	private static function invoicePayload(array $run, array $participant, array $dates): array {
		$line       = $participant['line'];
		$customerId = $participant['customerId'];
		$sequence   = $participant['sequence'];
		$amount = (float)(self::cents(amount: $line['amount'] ?? 0) / 100);
		$runId = (string)($run['id'] ?? '');
		$description = trim('Bijdrage ' . (string)($run['keyName'] ?? '') . ' ' . $run['periodFrom'] . ' t/m ' . $run['periodTo']);

		return [
			'invoiceNumber'    => sprintf(
				'GR-%s-%s-%02d',
				str_replace('-', '', substr((string)$run['periodFrom'], 0, 7)),
				strtoupper(substr(str_replace('-', '', $runId), 0, 8)),
				$sequence
			),
			'customerId'       => $customerId,
			'administrationId' => (string)$run['administrationId'],
			'invoiceDate'      => $dates['invoice'],
			'dueDate'          => $dates['due'],
			'periodId'         => substr($dates['invoice'], 0, 7),
			'currency'         => 'EUR',
			'netAmount'        => $amount,
			'vatAmount'        => 0.0,
			'grossAmount'      => $amount,
			'lifecycleState'   => 'draft',
			'allocationRunId'  => $runId,
			'invoiceLines'     => [
				[
					'lineId'      => '1',
					'quantity'    => 1,
					'unitCode'    => 'C62',
					'itemName'    => $description,
					'netPrice'    => $amount,
					'netAmount'   => $amount,
					'vatCategory' => 'O',
				],
			],
		];

	}//end invoicePayload()

	/**
	 * A euro amount in cents.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	private static function cents(mixed $amount): int {
		return Cents::fromEuros(amount: $amount);

	}//end cents()

	/**
	 * Whether a value is a `Y-m-d` date.
	 *
	 * @param string $day The value.
	 *
	 * @return bool
	 */
	private static function isDate(string $day): bool {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
		return $parsed !== false && $parsed->format('Y-m-d') === $day;

	}//end isDate()
}//end class
