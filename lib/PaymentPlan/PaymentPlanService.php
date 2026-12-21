<?php

/**
 * Payment Plan Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Agrees, follows and ends payment plans for a customer's overdue invoices
 * (receivables-payment-plans, REQ-RPPL-001 to REQ-RPPL-005):
 *
 * - draft(): the plan and its schedule, adding up to the plan total to the cent;
 * - activate(): the declared `activate` transition (PaymentPlanGuard refuses an
 *   unbalanced schedule), a PAYMENT_PLAN dunning pause per invoice whose
 *   deadline is the last due date plus the grace period, the plan stamped on
 *   each invoice, and the schedule mailed to the customer;
 * - receive(): a payment allocated by PaymentPlanAllocator, the plan completed
 *   when every instalment is paid;
 * - monitor(): instalments falling due and missed, a plan broken on the first
 *   missed instalment, its pauses resumed and the customer told.
 *
 * Only completing, breaking or cancelling a plan resumes its pauses.
 *
 * @category PaymentPlan
 * @package  OCA\Shillinq\PaymentPlan
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentPlan;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Shillinq\Kernel\Contracts\DunningRunServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentPlanServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\Shillinq\Kernel\Exception\PaymentPlanRefusedException;
use OCA\Shillinq\Support\Cents;

/**
 * The payment plan flow.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */
class PaymentPlanService implements PaymentPlanServiceInterface {
	/**
	 * The dunning pause reason a plan writes.
	 *
	 * @var string
	 */
	public const PAUSE_REASON = 'PAYMENT_PLAN';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object surface.
	 * @param RegisterLocationInterface        $registerLocation Where the register lives (slug + OpenRegister availability).
	 * @param PaymentPlanSchedule    $schedule      Draws up the instalments.
	 * @param PaymentPlanAllocator   $allocator     Allocates payments.
	 * @param DunningRunServiceInterface      $dunning       Pauses and resumes dunning.
	 * @param ObjectTransitionRunnerInterface $transitions   Runs the declared transitions.
	 * @param PaymentPlanMailer      $mailer        Mails the customer.
	 * @param ITimeFactory           $time          Today.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $registerLocation,
		private readonly PaymentPlanSchedule $schedule,
		private readonly PaymentPlanAllocator $allocator,
		private readonly DunningRunServiceInterface $dunning,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly PaymentPlanMailer $mailer,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Draw up a plan and its schedule, in draft.
	 *
	 * @param array<string,mixed> $input  administrationId, customerId, invoiceIds, instalmentCount or
	 *                                    instalmentAmount, frequency, firstDueDate, graceDays,
	 *                                    includesCharges, chargesAmount, agreedWith, note.
	 * @param string              $actor  The user agreeing the plan.
	 *
	 * @return array{plan:array<string,mixed>,instalments:array<int,array<string,mixed>>}
	 *
	 * @throws PaymentPlanRefusedException When the invoices or the terms cannot make a plan.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	public function draft(array $input, string $actor): array {
		$administrationId = (string)($input['administrationId'] ?? '');
		$customerId = (string)($input['customerId'] ?? '');
		$invoices = $this->eligibleInvoices(
			administrationId: $administrationId,
			customerId: $customerId,
			invoiceIds: array_values(array_filter(array_map('strval', (array)($input['invoiceIds'] ?? []))))
		);

		$includesCharges = (($input['includesCharges'] ?? false) === true);
		$charges = $this->chargesOf(input: $input, includesCharges: $includesCharges);

		$open = array_sum(array_map(static fn (array $invoice): float => (float)($invoice['amountDue'] ?? 0), $invoices));
		$total = round($open + $charges, 2);
		[$count, $amount] = $this->instalmentTerms(input: $input);

		$frequency = (string)($input['frequency'] ?? 'monthly');
		$firstDueDate = (string)($input['firstDueDate'] ?? '');
		$rows = $this->scheduleRows(input: $input, sizing: ['total' => $total, 'count' => $count, 'amount' => $amount]);

		$customer = $this->customer(customerId: $customerId);
		$planNumber = $this->nextPlanNumber(administrationId: $administrationId);
		$plan = [
			'planNumber' => $planNumber,
			'paymentReference' => $planNumber,
			'customerId' => $customerId,
			'customerName' => $this->customerName(customer: $customer),
			'customerEmail' => (string)($customer['email'] ?? ''),
			'invoiceIds' => array_keys($invoices),
			'invoiceNumbers' => array_values(array_map(static fn (array $invoice): string => (string)($invoice['invoiceNumber'] ?? ''), $invoices)),
			'totalAmount' => $total,
			'chargesAmount' => $charges,
			'includesCharges' => $includesCharges,
			'paidAmount' => 0,
			'arrears' => 0,
			'instalmentCount' => count($rows),
			'instalmentAmount' => $amount,
			'frequency' => $frequency,
			'firstDueDate' => $firstDueDate,
			'nextDueDate' => $rows[0]['dueDate'],
			'nextDueAmount' => $rows[0]['amount'],
			'lastDueDate' => $rows[(count($rows) - 1)]['dueDate'],
			'graceDays' => max(0, (int)($input['graceDays'] ?? 14)),
			'agreedOn' => $this->today(),
			'agreedWith' => (string)($input['agreedWith'] ?? ''),
			'note' => (string)($input['note'] ?? ''),
			'pauseIds' => [],
			'administrationId' => $administrationId,
			'lifecycleState' => 'draft',
		];
		$plan = $this->save(schema: 'PaymentPlan', object: $plan);

		$instalments = $this->saveInstalments(
			rows: $rows,
			owner: ['planId' => (string)$plan['id'], 'planNumber' => $planNumber, 'administrationId' => $administrationId]
		);

		$this->logger->info('PaymentPlanService: plan drawn up', ['planNumber' => $planNumber, 'actor' => $actor]);
		return ['plan' => $plan, 'instalments' => $instalments];

	}//end draft()

	/**
	 * The charges a plan includes, rounded to cents and never negative.
	 *
	 * @param array<string,mixed> $input           The plan input.
	 * @param bool                $includesCharges Whether the plan includes charges.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	private function chargesOf(array $input, bool $includesCharges): float {
		$charges = 0.0;
		if ($includesCharges === true) {
			$charges = round(max(0.0, (float)($input['chargesAmount'] ?? 0)), 2);
		}

		return $charges;
	}//end chargesOf()

	/**
	 * The instalment count, or else the instalment amount, the input asks for.
	 *
	 * @param array<string,mixed> $input The plan input.
	 *
	 * @return array{0:int|null,1:float|null} Count and amount; at most one is set.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	private function instalmentTerms(array $input): array {
		$count = null;
		if ((int)($input['instalmentCount'] ?? 0) > 0) {
			$count = (int)$input['instalmentCount'];
		}

		$amount = null;
		if ($count === null && (float)($input['instalmentAmount'] ?? 0) > 0) {
			$amount = round((float)$input['instalmentAmount'], 2);
		}

		return [$count, $amount];
	}//end instalmentTerms()

	/**
	 * Build the instalment schedule rows for the plan.
	 *
	 * @param array<string,mixed>                                  $input  The plan input (frequency, firstDueDate).
	 * @param array{total:float,count:int|null,amount:float|null} $sizing The plan total ('total') and the instalment
	 *                                                                    count ('count') or amount ('amount') asked for.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws PaymentPlanRefusedException When the terms cannot make a schedule.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	private function scheduleRows(array $input, array $sizing): array {
		$total = (float)$sizing['total'];
		$count = $sizing['count'];
		$amount = $sizing['amount'];
		$frequency = (string)($input['frequency'] ?? 'monthly');
		$firstDueDate = (string)($input['firstDueDate'] ?? '');
		try {
			$rows = $this->schedule->build(
				total: $total,
				terms: ['frequency' => $frequency, 'firstDueDate' => $firstDueDate, 'count' => $count, 'amount' => $amount]
			);
		} catch (InvalidArgumentException $e) {
			throw new PaymentPlanRefusedException(template: $e->getMessage());
		}

		return $rows;
	}//end scheduleRows()

	/**
	 * Save one pending instalment per schedule row.
	 *
	 * @param array<int,array<string,mixed>>                                 $rows  Schedule rows.
	 * @param array{planId:string,planNumber:string,administrationId:string} $owner The saved plan's id ('planId'),
	 *                                                                              its number ('planNumber') and
	 *                                                                              the administration scope.
	 *
	 * @return array<int,array<string,mixed>> The saved instalments.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	private function saveInstalments(array $rows, array $owner): array {
		$instalments = [];
		foreach ($rows as $row) {
			$instalments[] = $this->save(
				schema: 'PaymentPlanInstalment',
				object: $row + [
					'planId' => $owner['planId'],
					'planNumber' => $owner['planNumber'],
					'paidAmount' => 0,
					'allocations' => [],
					'administrationId' => $owner['administrationId'],
					'state' => 'pending',
				]
			);
		}

		return $instalments;
	}//end saveInstalments()

	/**
	 * Agree a drafted plan: pause dunning, stamp the invoices, mail the schedule.
	 *
	 * @param string $planId The plan id.
	 * @param string $actor  The user activating it.
	 *
	 * @return array<string,mixed> The plan as stored.
	 *
	 * @throws PaymentPlanRefusedException When the plan is not a draft or its schedule does not add up.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	public function activate(string $planId, string $actor): array {
		$plan = $this->plan(planId: $planId);
		if ((string)($plan['lifecycleState'] ?? '') !== 'draft') {
			throw new PaymentPlanRefusedException(template: 'Only a draft plan can be activated.');
		}

		try {
			$this->transitions->run(objectId: $planId, action: 'activate');
		} catch (Throwable $e) {
			throw new PaymentPlanRefusedException(template: 'The plan was not activated: %1$s', parameters: [$e->getMessage()]);
		}

		$deadline = (new DateTimeImmutable((string)$plan['lastDueDate']))->modify('+' . (int)$plan['graceDays'] . ' days');
		$details = sprintf('Payment plan %s: dunning paused while the plan is kept.', (string)$plan['planNumber']);
		$pauseIds = [];
		$invoices = $this->allocator->invoicesOldestFirst(plan: $plan);
		foreach (array_keys($invoices) as $invoiceId) {
			$pause = $this->dunning->pause(
				administrationId: (string)$plan['administrationId'],
				invoiceId: $invoiceId,
				dispute: ['reason' => self::PAUSE_REASON, 'details' => $details, 'pausedBy' => $actor, 'hardDeadline' => $deadline]
			);
			$pauseIds[] = (string)($pause['id'] ?? '');
			$this->scoped(schema: 'ARInvoice')->patchObject(new ObjectPatch(objectId: $invoiceId, data: ['paymentPlanId' => $planId]));
		}

		$mail = $this->mailer->confirmation(
			plan: $plan,
			instalments: $this->allocator->instalments(planId: $planId),
			invoices: array_values($invoices),
			iban: $this->administrationIban(administrationId: (string)$plan['administrationId'])
		);
		$patch = ['pauseIds' => array_values(array_filter($pauseIds)), 'confirmationSentAt' => null];
		if ($this->mailer->send(recipient: (string)($plan['customerEmail'] ?? ''), mail: $mail) === true) {
			$patch['confirmationSentAt'] = $this->time->getDateTime()->format(DATE_ATOM);
		}

		$this->scoped(schema: 'PaymentPlan')->patchObject(new ObjectPatch(objectId: $planId, data: $patch));
		return $this->plan(planId: $planId);

	}//end activate()

	/**
	 * Receive a payment on an active plan.
	 *
	 * @param string $planId   The plan id.
	 * @param float  $amount   The amount received.
	 * @param string $paidDate When it arrived, Y-m-d.
	 * @param string $source   `bank`, `payment-link` or `by-hand`.
	 *
	 * @return array<string,mixed> The allocation, with the plan after it.
	 *
	 * @throws PaymentPlanRefusedException When the plan is not active or the amount is not positive.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.2
	 */
	public function receive(string $planId, float $amount, string $paidDate, string $source): array {
		$plan = $this->plan(planId: $planId);
		if ((string)($plan['lifecycleState'] ?? '') !== 'active') {
			throw new PaymentPlanRefusedException(template: 'Payments are only taken on an active plan.');
		}

		if ($amount <= 0) {
			throw new PaymentPlanRefusedException(template: 'Enter an amount above zero.');
		}

		$result = $this->allocator->allocate(plan: $plan, amount: $amount, paidDate: $paidDate, source: $source);
		if ($result['allPaid'] === true) {
			$this->end(plan: $plan, action: 'complete', reason: 'Every instalment is paid.');
		}

		$result['plan'] = $this->refresh(planId: $planId);
		return $result;

	}//end receive()

	/**
	 * Cancel a draft or active plan and resume its pauses.
	 *
	 * @param string $planId The plan id.
	 * @param string $reason Why.
	 *
	 * @return array<string,mixed> The plan as stored.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	public function cancel(string $planId, string $reason): array {
		$plan = $this->plan(planId: $planId);
		$this->end(plan: $plan, action: 'cancel', reason: $reason);
		return $this->plan(planId: $planId);

	}//end cancel()

	/**
	 * The daily pass over every active plan (REQ-RPPL-004, REQ-RPPL-005).
	 *
	 * @return array{due:int,missed:int,broken:int,completed:int}
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-3.1
	 */
	public function monitor(): array {
		$counts = ['due' => 0, 'missed' => 0, 'broken' => 0, 'completed' => 0];
		$rows = $this->scoped(schema: 'PaymentPlan')->findAll(['filters' => ['lifecycleState' => 'active'], 'limit' => 10000]);
		foreach ($rows as $row) {
			$plan = ObjectIdentifier::recordWithId(candidate: $row);
			if ($plan === null) {
				continue;
			}

			try {
				$this->monitorPlan(plan: $plan, counts: $counts);
			} catch (Throwable $e) {
				$this->logger->error('PaymentPlanService: monitor failed for a plan', ['planId' => $plan['id'], 'exception' => $e->getMessage()]);
			}
		}

		return $counts;

	}//end monitor()

	/**
	 * A plan by id.
	 *
	 * @param string $planId The plan id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws PaymentPlanRefusedException When there is no such plan.
	 *
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	public function plan(string $planId): array {
		$plan = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'PaymentPlan'), id: $planId);
		if ($plan === null) {
			throw new PaymentPlanRefusedException(template: 'This payment plan does not exist.');
		}

		$plan['id'] = $planId;
		return $plan;

	}//end plan()

	/**
	 * One plan's daily pass.
	 *
	 * @param array<string,mixed>                                  $plan   The active plan.
	 * @param array{due:int,missed:int,broken:int,completed:int} $counts Tally, updated.
	 *
	 * @return void
	 */
	private function monitorPlan(array $plan, array &$counts): void {
		$missed = $this->scanInstalments(plan: $plan, counts: $counts);

		if ($missed !== null) {
			$reason = sprintf('Instalment %d, due on %s, was not paid.', (int)$missed['instalmentNumber'], (string)$missed['dueDate']);
			$this->end(plan: $plan, action: 'break', reason: $reason);
			$counts['broken']++;
			$this->refresh(planId: (string)$plan['id']);
			return;
		}

		$this->refresh(planId: (string)$plan['id']);

	}//end monitorPlan()

	/**
	 * Move a plan's instalments past their due dates and find the first missed one.
	 *
	 * @param array<string,mixed>                                  $plan   The active plan.
	 * @param array{due:int,missed:int,broken:int,completed:int} $counts Tally, updated.
	 *
	 * @return array<string,mixed>|null The first missed instalment, or null when none is missed.
	 */
	private function scanInstalments(array $plan, array &$counts): array|null {
		$pass = ['today' => $this->today(), 'grace' => (int)($plan['graceDays'] ?? 14), 'counts' => $counts];
		$missed = null;
		foreach ($this->allocator->instalments(planId: (string)$plan['id']) as $instalment) {
			if ($this->monitorInstalment(instalment: $instalment, pass: $pass) === true) {
				$missed = ($missed ?? $instalment);
			}
		}

		$counts = $pass['counts'];
		return $missed;
	}//end scanInstalments()

	/**
	 * One instalment's daily pass.
	 *
	 * @param array<string,mixed> $instalment The instalment.
	 * @param array<string,mixed> $pass       Today, Y-m-d ('today'), the grace days after the due date ('grace')
	 *                                        and the tally, updated ('counts': due, missed, broken, completed).
	 *
	 * @return bool True when the instalment is missed.
	 */
	private function monitorInstalment(array $instalment, array &$pass): bool {
		$today = (string)$pass['today'];
		$state = (string)($instalment['state'] ?? 'pending');
		$dueDate = (string)($instalment['dueDate'] ?? '');
		if ($state === 'paid' || $dueDate === '' || $dueDate > $today) {
			return false;
		}

		if ($state === 'missed') {
			return true;
		}

		return $this->advanceInstalment(instalment: $instalment, pass: $pass);
	}//end monitorInstalment()

	/**
	 * Mark an open, past-due instalment missed after its grace, or due within it.
	 *
	 * @param array<string,mixed> $instalment The instalment.
	 * @param array<string,mixed> $pass       Today, Y-m-d ('today'), the grace days after the due date ('grace')
	 *                                        and the tally, updated ('counts': due, missed, broken, completed).
	 *
	 * @return bool True when the instalment is now missed.
	 */
	private function advanceInstalment(array $instalment, array &$pass): bool {
		$state = (string)($instalment['state'] ?? 'pending');
		$dueDate = (string)($instalment['dueDate'] ?? '');
		$lastDay = (new DateTimeImmutable($dueDate))->modify('+' . (int)$pass['grace'] . ' days')->format('Y-m-d');
		if ($lastDay < (string)$pass['today']) {
			$this->transitions->run(objectId: (string)$instalment['id'], action: 'miss');
			$pass['counts']['missed']++;
			return true;
		}

		if ($state === 'pending') {
			$this->transitions->run(objectId: (string)$instalment['id'], action: 'fall-due');
			$pass['counts']['due']++;
		}

		return false;
	}//end advanceInstalment()

	/**
	 * End a plan: its transition, its pauses resumed, and for a break the mail.
	 *
	 * @param array<string,mixed> $plan   The plan.
	 * @param string              $action `complete`, `break` or `cancel`.
	 * @param string              $reason Why it ended.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the transition is refused.
	 */
	private function end(array $plan, string $action, string $reason): void {
		$planId = (string)$plan['id'];
		try {
			$this->transitions->run(objectId: $planId, action: $action);
		} catch (Throwable $e) {
			throw new PaymentPlanRefusedException(template: 'The plan could not be ended: %1$s', parameters: [$e->getMessage()]);
		}

		foreach ((array)($plan['pauseIds'] ?? []) as $pauseId) {
			try {
				$this->dunning->resumePause(administrationId: (string)$plan['administrationId'], pauseId: (string)$pauseId);
			} catch (Throwable $e) {
				$this->logger->error('PaymentPlanService: a dunning pause could not be resumed', ['pauseId' => $pauseId, 'exception' => $e->getMessage()]);
			}
		}

		$this->scoped(schema: 'PaymentPlan')->patchObject(
			new ObjectPatch(objectId: $planId, data: ['endedOn' => $this->today(), 'endReason' => $reason])
		);
		if ($action === 'break') {
			$plan = $this->refresh(planId: $planId);
			$this->mailer->send(recipient: (string)($plan['customerEmail'] ?? ''), mail: $this->mailer->ended(plan: $plan, reason: $reason));
		}

	}//end end()

	/**
	 * Recompute the plan's paid, arrears and next instalment from its schedule.
	 *
	 * @param string $planId The plan id.
	 *
	 * @return array<string,mixed> The plan as stored.
	 */
	private function refresh(string $planId): array {
		$today = $this->today();
		$month = substr($today, 0, 7);
		$paid = 0;
		$arrears = 0;
		$next = null;
		$thisMonth = ['instalmentThisMonth' => false, 'thisMonthAmount' => null, 'thisMonthPaid' => false];
		$monthCents = 0;
		$monthOpen = 0;
		foreach ($this->allocator->instalments(planId: $planId) as $instalment) {
			$amount = Cents::of(amount: ($instalment['amount'] ?? 0));
			$paidCents = Cents::of(amount: ($instalment['paidAmount'] ?? 0));
			$paid += $paidCents;
			if (str_starts_with((string)($instalment['dueDate'] ?? ''), $month) === true) {
				$monthCents += $amount;
				$monthOpen += max(0, $amount - $paidCents);
				$thisMonth = ['instalmentThisMonth' => true, 'thisMonthAmount' => ($monthCents / 100.0), 'thisMonthPaid' => ($monthOpen === 0)];
			}

			if ($paidCents >= $amount) {
				continue;
			}

			if ((string)($instalment['dueDate'] ?? '') <= $today) {
				$arrears += ($amount - $paidCents);
			}

			$next = ($next ?? ['nextDueDate' => (string)$instalment['dueDate'], 'nextDueAmount' => (($amount - $paidCents) / 100.0)]);
		}

		$patch = ['paidAmount' => ($paid / 100.0), 'arrears' => ($arrears / 100.0)] + $thisMonth;
		$patch += ($next ?? ['nextDueDate' => null, 'nextDueAmount' => null]);
		$this->scoped(schema: 'PaymentPlan')->patchObject(new ObjectPatch(objectId: $planId, data: $patch));
		return $this->plan(planId: $planId);

	}//end refresh()

	/**
	 * The selected invoices, checked: one customer, overdue, open, in no other plan.
	 *
	 * @param string            $administrationId The administration.
	 * @param string            $customerId       The customer.
	 * @param array<int,string> $invoiceIds       The selected invoice ids.
	 *
	 * @return array<string,array<string,mixed>> Keyed by id, oldest first.
	 *
	 * @throws PaymentPlanRefusedException When the selection cannot go on a plan.
	 */
	private function eligibleInvoices(string $administrationId, string $customerId, array $invoiceIds): array {
		if ($administrationId === '' || $customerId === '' || $invoiceIds === []) {
			throw new PaymentPlanRefusedException(template: 'Choose the customer and at least one overdue invoice.');
		}

		$invoices = $this->allocator->invoicesOldestFirst(plan: ['invoiceIds' => $invoiceIds]);
		$context  = ['invoices' => $invoices, 'administrationId' => $administrationId, 'customerId' => $customerId, 'today' => $this->today()];
		foreach ($invoiceIds as $invoiceId) {
			$this->assertEligible(invoiceId: $invoiceId, context: $context);
		}

		return $invoices;
	}//end eligibleInvoices()

	/**
	 * Refuse one selected invoice that cannot go on the plan.
	 *
	 * @param string              $invoiceId The invoice id.
	 * @param array<string,mixed> $context   The `invoices` by id, the `administrationId`, the `customerId` and `today`.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the invoice is unknown, another customer's, not overdue or in another plan.
	 */
	private function assertEligible(string $invoiceId, array $context): void {
		$invoice = $this->ownedInvoice(invoiceId: $invoiceId, context: $context);
		$scope   = [
			'number'     => (string)($invoice['invoiceNumber'] ?? $invoiceId),
			'customerId' => $context['customerId'],
			'today'      => $context['today'],
		];
		$this->assertCustomer(invoice: $invoice, scope: $scope);
		$this->assertDue(invoice: $invoice, scope: $scope);
		$this->assertNotInOpenPlan(invoice: $invoice, number: $scope['number']);
	}//end assertEligible()

	/**
	 * The selected invoice, refused when it is unknown or another administration's.
	 *
	 * @param string              $invoiceId The invoice id.
	 * @param array<string,mixed> $context   The `invoices` by id and the `administrationId`.
	 *
	 * @return array<string,mixed> The invoice.
	 *
	 * @throws PaymentPlanRefusedException When the invoice cannot be found.
	 */
	private function ownedInvoice(string $invoiceId, array $context): array {
		$invoice = ($context['invoices'][$invoiceId] ?? null);
		if ($invoice === null || (string)($invoice['administrationId'] ?? '') !== $context['administrationId']) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s could not be found.', parameters: [$invoiceId]);
		}

		return $invoice;
	}//end ownedInvoice()

	/**
	 * Refuse an invoice of another customer.
	 *
	 * @param array<string,mixed>  $invoice The invoice.
	 * @param array<string,string> $scope   The invoice `number` and the `customerId`.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the invoice belongs to another customer.
	 */
	private function assertCustomer(array $invoice, array $scope): void {
		if ((string)($invoice['customerId'] ?? '') !== $scope['customerId']) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s belongs to another customer.', parameters: [$scope['number']]);
		}
	}//end assertCustomer()

	/**
	 * Refuse an invoice that is not overdue or has nothing due.
	 *
	 * @param array<string,mixed>  $invoice The invoice.
	 * @param array<string,string> $scope   The invoice `number` and `today`.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the invoice is not overdue with an amount due.
	 */
	private function assertDue(array $invoice, array $scope): void {
		if ($this->isOverdue(invoice: $invoice, today: $scope['today']) === false || (float)($invoice['amountDue'] ?? 0) <= 0) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s is not overdue with an amount due.', parameters: [$scope['number']]);
		}
	}//end assertDue()

	/**
	 * Whether an invoice is overdue, or issued with a due date before today.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 * @param string              $today   Today as a date.
	 *
	 * @return bool
	 */
	private function isOverdue(array $invoice, string $today): bool {
		$state = (string)($invoice['lifecycleState'] ?? '');
		return $state === 'overdue' || ($state === 'issued' && (string)($invoice['dueDate'] ?? '') < $today);
	}//end isOverdue()

	/**
	 * Refuse an invoice another draft or active plan already covers.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 * @param string              $number  Its number, for the message.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When it is covered.
	 */
	private function assertNotInOpenPlan(array $invoice, string $number): void {
		$planId = (string)($invoice['paymentPlanId'] ?? '');
		if ($planId === '') {
			return;
		}

		try {
			$plan = ObjectIdentifier::findOneStrict(scoped: $this->scoped(schema: 'PaymentPlan'), id: $planId);
		} catch (Throwable $e) {
			throw new PaymentPlanRefusedException(
				template: 'Invoice %1$s could not be checked against its payment plan. Try again.',
				parameters: [$number]
			);
		}

		if ($plan !== null && in_array((string)($plan['lifecycleState'] ?? ''), ['draft', 'active'], true) === true) {
			throw new PaymentPlanRefusedException(
				template: 'Invoice %1$s is already on payment plan %2$s.',
				parameters: [$number, (string)($plan['planNumber'] ?? $planId)]
			);
		}

	}//end assertNotInOpenPlan()

	/**
	 * The next plan number of the administration this year: RGL-2026-0007.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return string
	 */
	private function nextPlanNumber(string $administrationId): string {
		$prefix = 'RGL-' . $this->time->getDateTime()->format('Y') . '-';
		$highest = 0;
		$rows = $this->scoped(schema: 'PaymentPlan')->findAll(['filters' => ['administrationId' => $administrationId], 'limit' => 10000]);
		foreach ($rows as $row) {
			$plan = ObjectIdentifier::recordWithId(candidate: $row);
			$number = (string)($plan['planNumber'] ?? '');
			if (str_starts_with($number, $prefix) === true) {
				$highest = max($highest, (int)substr($number, strlen($prefix)));
			}
		}

		return $prefix . str_pad((string)($highest + 1), 4, '0', STR_PAD_LEFT);

	}//end nextPlanNumber()

	/**
	 * The customer record, or an empty array.
	 *
	 * @param string $customerId The customer id.
	 *
	 * @return array<string,mixed>
	 */
	private function customer(string $customerId): array {
		return (ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'CustomerMaster'), id: $customerId) ?? []);

	}//end customer()

	/**
	 * The customer's name.
	 *
	 * @param array<string,mixed> $customer The customer record.
	 *
	 * @return string
	 */
	private function customerName(array $customer): string {
		$name = trim((string)($customer['tradeName'] ?? ''));
		if ($name === '') {
			$name = trim((string)($customer['legalName'] ?? ''));
		}

		return $name;

	}//end customerName()

	/**
	 * The administration's account to pay into.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return string
	 */
	private function administrationIban(string $administrationId): string {
		$administration = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'Administration'), id: $administrationId);
		return (string)($administration['primaryIban'] ?? '');

	}//end administrationIban()

	/**
	 * Save an object and answer it with its id.
	 *
	 * @param string              $schema The schema.
	 * @param array<string,mixed> $object The object.
	 *
	 * @return array<string,mixed>
	 */
	private function save(string $schema, array $object): array {
		$saved = ObjectIdentifier::recordWithId(candidate: $this->scoped(schema: $schema)->saveObject($object));
		if ($saved === null) {
			throw new PaymentPlanRefusedException(template: 'The payment plan could not be saved.');
		}

		return $saved;

	}//end save()

	/**
	 * Today, Y-m-d.
	 *
	 * @return string
	 */
	private function today(): string {
		return $this->time->getDateTime()->format('Y-m-d');

	}//end today()

	/**
	 * The object service scoped to a schema of this app's register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema($schema);

	}//end scoped()
}//end class
