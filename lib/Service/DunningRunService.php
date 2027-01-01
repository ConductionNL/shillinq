<?php

/**
 * Dunning Run Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path PHP orchestrator for the credit-control & dunning
 * ladder capability. Per ADR-022 the underlying ladder lifecycle is owned by
 * OpenRegister's scheduled-workflow primitive; per ADR-024 the ladder, run,
 * pause, and incasso-cost records live in OR registers; per ADR-031 the
 * stage-timing pick-up + KlantLadderOverride resolution + DunningRun
 * materialisation + dispute-pause book-keeping are guarded in PHP whenever
 * the OR scheduled-workflow engine cannot yet express the full chain.
 *
 * Public surface (issue #124, tasks 16 / 17 / 18 / 22 / 23):
 *  - resolveLadderForKlant()        — apply the appropriate KlantLadderOverride
 *                                     on top of the base DunningLadder.
 *  - executeStage()                 — create + immediately execute a DunningRun
 *                                     for a given invoice + stage (kanaal-aware
 *                                     dispatch hooks). Captures evidence hashes
 *                                     and seals the run record (REQ-CCD-002).
 *  - pause()                        — create a DunningPauseDispute and halt
 *                                     downstream stage execution + rente accrual.
 *  - resumePause()                  — close a DunningPauseDispute (operator or
 *                                     hard-deadline expiry) and let the ladder
 *                                     pick up from the stage where it paused.
 *  - writeOff()                     — materialise OninbaarAfschrijving + queue
 *                                     BTW-teruggaaf for the next aangifte.
 *  - detectAdminError()             — REQ-CCD-011 anti-pattern guard.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\DunningRunServiceInterface;
use OCA\Shillinq\Kernel\Model\DunningChannelSendResult;
use OCA\Shillinq\Service\Dunning\DunningLetterComposer;
use OCA\Shillinq\Service\Dunning\DunningRecords;
use OCA\Shillinq\Service\Dunning\DunningStageChoice;
use OCA\Shillinq\Service\Dunning\DunningStageDispatcher;
use OCA\Shillinq\Service\Dunning\DunningStageSelector;
use OCA\Shillinq\Service\Dunning\EvidenceRetentionEnforcer;
use OCA\Shillinq\Service\Dunning\IncassoBureauAdapterInterface;
use OCA\Shillinq\Service\Dunning\PostNLAdapterInterface;
use OCA\Shillinq\Service\Dunning\VoluntaryContributionPolicy;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Support\Cents;

/**
 * Orchestrates DunningRun execution, pause/resume, write-off, and
 * KlantLadderOverride resolution via the real OpenRegister ObjectService API
 * (find / findAll / saveObject / updateObject).
 *
 * Every persistence call uses the canonical OR ObjectService method names
 * (see [[or-objectservice-api]]) — no createFromArray / deleteFromId / etc.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): this service covers the full dunning
 * ladder/pause/channel-dispatch surface; early-return refactor and
 * variable renames deferred pending a dedicated pass.
 */
class DunningRunService implements DunningRunServiceInterface {
	/**
	 * App-config key for the dispute pause hard deadline (days).
	 */
	private const CFG_DISPUTE_PAUSE_DAYS = 'dunning.dispute_pause_hard_deadline_days';

	/**
	 * App-config key for the admin-error lookback window (days).
	 */
	private const CFG_ADMIN_ERROR_LOOKBACK_DAYS = 'dunning.admin_error_lookback_days';

	/**
	 * The `kanaal` enum value for a collection-agency API dispatch.
	 *
	 * Matches `LogIncassoBureauAdapter` and the `channel` enum declared in
	 * `lib/Settings/register.d/bookkeeping-credit-control-dunning.json`, so a
	 * result this service builds itself (a refusal, before any adapter is
	 * reached) carries the same channel as one the adapter builds.
	 */
	private const INCASSO_CHANNEL = 'COLLECTION_AGENCY_API';

	/**
	 * Construct the service with lazy DI of OR's ObjectService.
	 *
	 * @param ContainerInterface $container Lazy DI container.
	 * @param IAppConfig $appConfig App config.
	 * @param LoggerInterface $logger Logger.
	 * @param DunningRecords $records Reads and saves the dunning records in the register.
	 * @param VoluntaryContributionPolicy $voluntary The one-reminder cap on a voluntary contribution.
	 * @param DunningLetterComposer|null $letters The letter and record composition; built over $appConfig when absent.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly DunningRecords $records,
		private readonly VoluntaryContributionPolicy $voluntary = new VoluntaryContributionPolicy(),
		private readonly ?DunningLetterComposer $letters = null,
	) {
	}//end __construct()

	/**
	 * REQ-CCD-005 / task-12: tick the dunning ladder for one `Invoice` record.
	 *
	 * Walks the cross-app AR `Invoice` (from `bookkeeping-quote-order-invoice`)
	 * lifecycle from this side:
	 *
	 *   1. Skip when the invoice is not yet overdue (`today < dueDate`).
	 *   2. Skip when an active `DunningPauseDispute` exists for the invoice
	 *      (REQ-CCD-004 / pause halts ladder ticking).
	 *   3. Skip when the previous stage already fired today (idempotent — the
	 *      `DunningRun` table is the truth of stage progression and we never
	 *      re-execute the same stage twice).
	 *   4. Otherwise emit a `DunningRun` for the applicable stage via
	 *      `executeStage()` and return the materialised run.
	 *
	 * The actual AR-invoice state machine (`issued → overdue → dunning_stage_N`)
	 * is still owned by `bookkeeping-accounts-receivable-core`'s
	 * scheduled-workflow; this method is the shillinq-side observer that the
	 * AR scheduled-workflow calls with each tick (or that an integration test
	 * drives directly). It does not flip the invoice `status` field — that
	 * is the AR core's responsibility; it returns the picked stage so the
	 * caller can mirror the transition upstream.
	 *
	 * The stage is DunningStageSelector's choice (REQ-RAD-002), one at a time.
	 *
	 * @param string $administrationId Administration scope.
	 * @param array<string,mixed> $invoice The `Invoice` record (from `bookkeeping-quote-order-invoice`).
	 * @param string $baseLadderId The base DunningLadder id or slug; empty resolves the
	 *                             customer's `dunningPolicyRef`, else the administration's
	 *                             default ladder (REQ-RAD-004).
	 * @param array<string,mixed> $params Optional dispatch overrides — kanaal,
	 *                                    templateId, ontvangerEmail, ontvangerNaam,
	 *                                    renderedSubject, renderedBody.
	 * @param DateTimeImmutable|null $now Inject "now" for deterministic tests; defaults to wall-clock.
	 *
	 * @return array<string,mixed>|null The materialised `DunningRun`, or null when the tick was a no-op.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-12
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-014)
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.3
	 */
	public function tickInvoice(
		string $administrationId,
		array $invoice,
		string $baseLadderId = '',
		array $params = [],
		?DateTimeImmutable $now = null,
	): ?array {
		$selection = new DunningStageChoice(administrationId: $administrationId, invoice: $invoice);
		$selection->baseLadderId = $baseLadderId;
		$selection->params = $params;
		$selection->now = ($now ?? new DateTimeImmutable());
		$choice = $this->chooseStage(choice: $selection);
		if ($choice === null) {
			return null;
		}

		// Read the invoice again at send time: a payment matched, a write-off or
		// a dispute since it was listed stops the stage (REQ-RAD-005).
		if ($this->settledSinceListed(invoice: $invoice, invoiceId: $choice['invoiceId']) === true) {
			return null;
		}

		$selection->params = $choice;

		return $this->recordStage(run: $selection);
	}//end tickInvoice()

	/**
	 * The stage the next tick would send for an invoice, written nowhere
	 * (REQ-RAD-008, the Next run preview): the same choice as tickInvoice().
	 *
	 * @param string                 $administrationId Administration scope.
	 * @param array<string,mixed>    $invoice          The invoice.
	 * @param string                 $baseLadderId     The base ladder; empty resolves it (REQ-RAD-004).
	 * @param DateTimeImmutable|null $now              Now; defaults to wall-clock.
	 *
	 * @return array<string,mixed>|null {dryRun, invoiceId, ladderId, stageNr, channel, templateId}, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 */
	public function previewInvoice(string $administrationId, array $invoice, string $baseLadderId = '', ?DateTimeImmutable $now = null): ?array {
		$selection = new DunningStageChoice(administrationId: $administrationId, invoice: $invoice);
		$selection->baseLadderId = $baseLadderId;
		$selection->now = ($now ?? new DateTimeImmutable());
		$choice = $this->chooseStage(choice: $selection);
		if ($choice === null) {
			return null;
		}

		return [
			'dryRun' => true,
			'invoiceId' => $choice['invoiceId'],
			'ladderId' => $choice['ladderId'],
			'stageNr' => $choice['stageNr'],
			'channel' => $choice['channel'],
			'templateId' => $choice['templateId'],
		];
	}//end previewInvoice()

	/**
	 * Choose the stage the next tick sends, or null when none is due: the
	 * invoice is overdue, not declined or paused, has a ladder, a stage is due
	 * by DunningStageSelector, and that stage has not gone out yet.
	 *
	 * @param DunningStageChoice $choice The invoice, base ladder, dispatch overrides and now.
	 *
	 * @return array<string,mixed>|null The executeStage() params.
	 */
	private function chooseStage(DunningStageChoice $choice): ?array {
		$choice->selector = new DunningStageSelector(logger: $this->logger);
		if ($this->isRemindable(choice: $choice) === false || $this->resolveStage(choice: $choice) === false) {
			return null;
		}

		// A voluntary contribution gets the first stage once, without costs (REQ-SCON-008).
		if ($this->voluntary->isVoluntary(invoice: $choice->invoice) === true
			&& $choice->useOnlyStageOnce(costFreeParams: $this->voluntary->stripCosts(params: $choice->params)) === false
		) {
			return null;
		}

		// Idempotency: never send a stage that already went out for this invoice.
		$stageNr = (int)($choice->stage['nr'] ?? 1);
		if (array_key_exists($stageNr, $choice->selector->sentOn(runs: $choice->runs)) === true) {
			return null;
		}

		return $choice->stageParams(stageNr: $stageNr);
	}//end chooseStage()

	/**
	 * True when the invoice can be reminded: it has an id, is overdue, was
	 * not declined (a contribution the parent declined is never reminded,
	 * REQ-SCON-014) and is not paused.
	 *
	 * @param DunningStageChoice $choice The stage choice.
	 *
	 * @return bool Whether the invoice can be reminded.
	 */
	private function isRemindable(DunningStageChoice $choice): bool {
		if ($choice->isOverdue() === false || $this->voluntary->isDeclined(invoice: $choice->invoice) === true) {
			return false;
		}

		return $this->hasActivePause(administrationId: $choice->administrationId, invoiceId: $choice->invoiceId) === false;
	}//end isRemindable()

	/**
	 * Resolve the customer's ladder, the invoice's prior runs and the stage
	 * the selector finds due; false when there is no ladder or no stage.
	 *
	 * @param DunningStageChoice $choice The stage choice.
	 *
	 * @return bool Whether a stage is due.
	 */
	private function resolveStage(DunningStageChoice $choice): bool {
		$choice->customerId = (string)($choice->invoice['customerReference'] ?? ($choice->invoice['customerId'] ?? ''));
		$baseLadderId = $choice->baseLadderId;
		if ($baseLadderId === '') {
			$baseLadderId = $this->baseLadderFor(administrationId: $choice->administrationId, customerId: $choice->customerId);
		}

		if ($baseLadderId === '') {
			return false;
		}

		$choice->ladder = $this->resolveLadderForKlant(
			administrationId: $choice->administrationId,
			customerId: $choice->customerId,
			baseLadderId: $baseLadderId
		);
		$choice->runs = $this->records->findAll(
			schema: 'DunningRun',
			filters: ['administrationId' => $choice->administrationId, 'invoiceId' => $choice->invoiceId]
		);
		return $choice->chooseDueStage();
	}//end resolveStage()

	/**
	 * The base ladder of a customer: the DunningLadder its `dunningPolicyRef`
	 * names, else the administration's active ladder for customer group
	 * DEFAULT (REQ-RAD-004, design D4).
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $customerId       The customer.
	 *
	 * @return string The ladder id, or '' when there is none.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.2
	 */
	public function baseLadderFor(string $administrationId, string $customerId): string {
		$customer = null;
		if ($customerId !== '') {
			$customer = $this->records->fetchById(schema: 'CustomerMaster', id: $customerId);
		}

		$ref = trim((string)($customer['dunningPolicyRef'] ?? ''));
		if ($ref !== '' && $this->records->fetchById(schema: 'DunningLadder', id: $ref, fallbackProperty: 'slug') !== null) {
			return $ref;
		}

		$default = $this->records->fetchOne(
			schema: 'DunningLadder',
			filters: ['administrationId' => $administrationId, 'customerGroup' => 'DEFAULT', 'lifecycleState' => 'active']
		);
		if ($default === null) {
			return '';
		}

		return (string)($default['id'] ?? ($default['@self']['id'] ?? ''));
	}//end baseLadderFor()

	/**
	 * Whether the invoice, read again now, is paid, written off or disputed.
	 *
	 * @param array<string,mixed> $invoice   The invoice as it was listed.
	 * @param string              $invoiceId Its id.
	 *
	 * @return bool True when no stage may go out for it.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.3
	 */
	private function settledSinceListed(array $invoice, string $invoiceId): bool {
		$current = ($this->records->fetchById(schema: 'ARInvoice', id: $invoiceId) ?? $invoice);
		return in_array((string)($current['lifecycleState'] ?? ''), ['paid', 'written-off', 'disputed'], true);
	}//end settledSinceListed()

	/**
	 * Apply the appropriate KlantLadderOverride on top of the base DunningLadder.
	 *
	 * REQ-CCD-001: per-klant overrides take precedence over the base ladder. When
	 * a klant is partyType=GOVERNMENT and no explicit override exists, the
	 * OVERHEID ladder is picked by klantGroep as the implicit override.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $customerId Customer FK.
	 * @param string $baseLadderId Base DunningLadder id.
	 *
	 * @return array{ladderId:string,stages:array<int,array<string,mixed>>,source:string,override:?array<string,mixed>}
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-18
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $administrationId is not
	 *     read in this method body — fetchOne()/findAll() resolve by id/slug
	 *     alone without an explicit administration filter here. Flagged
	 *     during issue #506 as worth verifying whether OpenRegister's
	 *     ObjectService already scopes this by tenant by default; not
	 *     changed in this style/quality-only pass.
	 */
	public function resolveLadderForKlant(string $administrationId, string $customerId, string $baseLadderId): array {
		$baseLadder = $this->records->fetchById(
			schema: 'DunningLadder',
			id: $baseLadderId,
			fallbackProperty: 'slug'
		);

		if ($baseLadder === null) {
			throw new RuntimeException(sprintf('DunningLadder %s not found.', $baseLadderId));
		}

		$stages = (array)($baseLadder['stages'] ?? []);

		// Explicit per-klant override.
		$override = $this->records->fetchOne(
			schema: 'KlantLadderOverride',
			filters: [
				'customerId' => $customerId,
				'baseLadderId' => $baseLadderId,
				'lifecycleState' => 'active',
			]
		);

		if ($override !== null && isset($override['overrides']['stages']) === true && is_array($override['overrides']['stages']) === true) {
			return [
				'ladderId' => (string)($baseLadder['id'] ?? ($baseLadder['@self']['id'] ?? $baseLadderId)),
				'stages' => $override['overrides']['stages'],
				'source' => 'override',
				'override' => $override,
			];
		}

		return [
			'ladderId' => (string)($baseLadder['id'] ?? ($baseLadder['@self']['id'] ?? $baseLadderId)),
			'stages' => $stages,
			'source' => 'base',
			'override' => null,
		];

	}//end resolveLadderForKlant()

	/**
	 * Execute one DunningRun for a given invoice + stage.
	 *
	 * Performs three things in one transaction-equivalent block:
	 *   1. Refuse when an active DunningPauseDispute exists for the invoice.
	 *   2. Create the DunningRun record (lifecycleState = draft) with the
	 *      rendered subject/body + PDF hash and evidence captured.
	 *   3. Transition the run to lifecycleState = executed (immutable per
	 *      REQ-CCD-002).
	 *
	 * The stage is sent through the bound channel adapter by DunningStageDispatcher
	 * before the run is saved, and the run records the adapter's outcome. A
	 * caller-supplied `deliveryStatus` is ignored: it is not evidence that
	 * anything left (issue #1687, design D6 of receivables-automatic-dunning).
	 *
	 * @param string $administrationId Administration scope.
	 * @param array<string,mixed> $params The run's params: invoiceId, and the keys
	 *                                    DunningLetterComposer::compose() reads (ladderId,
	 *                                    stageNr, channel, templateId, recipient, rendered
	 *                                    letter, amounts and evidence).
	 *
	 * @return array<string,mixed> The executed DunningRun record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-16
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-012)
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-014)
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-017)
	 */
	public function executeStage(string $administrationId, array $params): array {
		$run = new DunningStageChoice(administrationId: $administrationId, invoice: []);
		$run->params = $params;
		$run->now = new DateTimeImmutable();

		return $this->recordStage(run: $run);
	}//end executeStage()

	/**
	 * Execute one stage and record its run at the run's moment: the wall clock
	 * for the HTTP route, the tick's own moment for a tick (so a replayed or
	 * previewed tick counts the gap to the next stage from that moment).
	 *
	 * @param DunningStageChoice $run The administration, the run's params and the moment it is recorded at.
	 *
	 * @return array<string,mixed> The executed DunningRun record.
	 */
	private function recordStage(DunningStageChoice $run): array {
		$invoiceId = $this->runnableInvoiceId(run: $run);
		$invoice   = ($this->records->fetchById(schema: 'ARInvoice', id: $invoiceId) ?? []);
		$record    = $this->composeRun(run: $run, invoice: $invoice);

		$record = $this->container->get(DunningStageDispatcher::class)->dispatch(record: $record, invoice: $invoice);
		return $this->records->saveObject(schema: 'DunningRun', data: $record);
	}//end recordStage()

	/**
	 * The invoice id of a run that may execute: it names an invoice and the invoice is not paused.
	 *
	 * @param DunningStageChoice $run The run.
	 *
	 * @return string The invoice id.
	 *
	 * @throws RuntimeException When the run names no invoice, or the invoice is paused.
	 */
	private function runnableInvoiceId(DunningStageChoice $run): string {
		$invoiceId = (string)($run->params['invoiceId'] ?? '');
		if ($invoiceId === '') {
			throw new RuntimeException('executeStage requires factuurId.');
		}

		if ($this->hasActivePause(administrationId: $run->administrationId, invoiceId: $invoiceId) === true) {
			throw new RuntimeException(sprintf('Cannot execute DunningRun: invoice %s is paused.', $invoiceId));
		}

		return $invoiceId;
	}//end runnableInvoiceId()

	/**
	 * The DunningRun record of a run, not yet dispatched or saved.
	 *
	 * Every route to a run passes here, the HTTP one included, so the
	 * voluntary cap and the template fallback live in the composer
	 * (REQ-SCON-012, REQ-CCD-016, REQ-CCD-017).
	 *
	 * @param DunningStageChoice  $run     The run.
	 * @param array<string,mixed> $invoice The invoice, empty when it is not found.
	 *
	 * @return array<string,mixed> The record.
	 */
	private function composeRun(DunningStageChoice $run, array $invoice): array {
		$letters   = ($this->letters ?? new DunningLetterComposer(appConfig: $this->appConfig, voluntary: $this->voluntary));
		$invoiceId = (string)($run->params['invoiceId'] ?? '');
		$params    = $letters->prepare(
			invoice: $invoice,
			params: $run->params,
			runsSoFar: fn (): int => $this->runCount(administrationId: $run->administrationId, invoiceId: $invoiceId)
		);
		$params    = $letters->address(params: $params, invoice: $invoice, find: $this->records->fetchById(...), findAll: $this->records->findAll(...));

		$now = ($run->now ?? new DateTimeImmutable());

		return $letters->compose(administrationId: $run->administrationId, invoiceId: $invoiceId, params: $params, now: $now);
	}//end composeRun()

	/**
	 * Create a DunningPauseDispute for an invoice (REQ-CCD-004).
	 *
	 * Sets hardDeadlineEindigt = pauzeStart + dunning.dispute_pause_hard_deadline_days
	 * (default 60). The pause is created with lifecycleState=active. Downstream
	 * executeStage() calls refuse to fire while an active pause exists.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $invoiceId Invoice FK.
	 * @param array<string, mixed> $dispute Keys: reason, details?, pausedBy, evidenceRefs?, hardDeadline?.
	 *        reason: one of DISPUTED / PAYMENT_PLAN / OTHER; details: free text; pausedBy: operator id;
	 *        evidenceRefs: optional evidence refs; hardDeadline: optional deadline, a payment plan sets its
	 *        last due date plus grace (receivables-payment-plans design.md D2). Default: start plus the
	 *        configured days.
	 *
	 * @return array<string,mixed> The created pause record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-17
	 * @spec openspec/changes/archive/2026-09-29-receivables-payment-plans/tasks.md#task-2.1
	 */
	public function pause(string $administrationId, string $invoiceId, array $dispute): array {
		$reason = (string)$dispute['reason'];
		$details = (string)($dispute['details'] ?? '');
		$pausedBy = (string)$dispute['pausedBy'];
		$evidenceRefs = ($dispute['evidenceRefs'] ?? null);
		$hardDeadline = ($dispute['hardDeadline'] ?? null);
		$hardDeadlineDays = max(1, (int)$this->appConfig->getValueString(AppIdentity::APP_ID, self::CFG_DISPUTE_PAUSE_DAYS, '60'));
		$pauseStart = new DateTimeImmutable();
		$hardDeadline = ($hardDeadline ?? $pauseStart->modify('+' . $hardDeadlineDays . ' days'));

		$refs = ($evidenceRefs ?? []);
		if ($refs !== []) {
			(new EvidenceRetentionEnforcer())->validateEvidenceRefs(uris: $refs);
		}

		$record = [
			'invoiceId' => $invoiceId,
			'pauseStart' => $pauseStart->format(DATE_ATOM),
			'pauseEnd' => null,
			'reason' => $reason,
			'details' => $details,
			'pausedBy' => $pausedBy,
			'evidenceRefs' => $refs,
			'hardDeadlineEindigt' => $hardDeadline->format(DATE_ATOM),
			'administrationId' => $administrationId,
			'lifecycleState' => 'active',
		];

		return $this->records->saveObject(schema: 'DunningPauseDispute', data: $record);
	}//end pause()

	/**
	 * Resume a paused invoice (REQ-CCD-004).
	 *
	 * Marks the active DunningPauseDispute as resolved (lifecycleState=resolved
	 * when the operator marks it solved, lifecycleState=hardDeadlineExpired
	 * when the hard deadline elapses). The ladder resumes from the stage where
	 * the pause began — no stage 1..N re-execution.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $pauseId Pause record id.
	 * @param string $resolution 'resolve' or 'expire'.
	 * @param float|null $partialSettlement Optional new saldo after partial settlement.
	 *
	 * @return array<string,mixed> The updated pause record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-17
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $administrationId is not
	 *     read in this method body. Flagged during issue #506 as worth
	 *     verifying whether OpenRegister's ObjectService already scopes this
	 *     by tenant by default; not changed in this style/quality-only pass.
	 */
	public function resumePause(
		string $administrationId,
		string $pauseId,
		string $resolution = 'resolve',
		?float $partialSettlement = null,
	): array {
		$pause = $this->records->fetchById(schema: 'DunningPauseDispute', id: $pauseId);
		if ($pause === null) {
			throw new RuntimeException(sprintf('DunningPauseDispute %s not found.', $pauseId));
		}

		// Defence in depth: $administrationId was accepted and then IGNORED.
		//
		// fetchById() resolves by id ALONE, so before this check the parameter
		// appeared exactly once in the whole method — its own declaration. A
		// dead tenant parameter is what enabled the resumePause IDOR in the
		// first place: it reads as scoped at every call site while scoping
		// nothing. The controller layer closes the live hole; this closes it
		// again at the service, so the guarantee does not depend on one caller
		// remembering.
		//
		// The message is deliberately IDENTICAL to the not-found case above:
		// a distinct "wrong administration" error would confirm the object
		// exists, turning the guard into an existence oracle — the same
		// masking rule AdministrationContextService::canAccess() follows when
		// it answers 404 rather than 403.
		//
		// administrationId is `required` on DunningPauseDispute, so a stored
		// row always carries one; an empty argument is treated as "no scope
		// asserted" and left to the caller's own guard rather than silently
		// matching everything.
		$pauseAdministrationId = (string)($pause['administrationId'] ?? '');
		if ($administrationId !== '' && $pauseAdministrationId !== $administrationId) {
			throw new RuntimeException(sprintf('DunningPauseDispute %s not found.', $pauseId));
		}

		$pause['pauseEnd'] = (new DateTimeImmutable())->format(DATE_ATOM);
		if ($resolution === 'expire') {
			$pause['lifecycleState'] = 'hardDeadlineExpired';
		} else {
			$pause['lifecycleState'] = 'resolved';
		}

		if ($partialSettlement !== null) {
			$detail = trim((string)($pause['details'] ?? ''));
			$pause['details'] = $detail . ' | partial settlement saldo ' . number_format($partialSettlement, 2, '.', '');
		}

		return $this->records->saveObject(schema: 'DunningPauseDispute', data: $pause);
	}//end resumePause()

	/**
	 * Materialise OninbaarAfschrijving (write-off + BTW-teruggaaf prep) per REQ-CCD-010.
	 *
	 * On `posted`, this materialises:
	 *   - a balanced `GLTransaction` (debit bad-debt-recovery, credit AR control)
	 *     per REQ-CCD-010 task-26 cross-app FK contract with
	 *     `bookkeeping-general-ledger`; the `boekingId` FK on the
	 *     OninbaarAfschrijving is populated with the resulting GL transaction id.
	 *   - a stub `VATLine` against the next configured BTW-aangifte period for
	 *     the art. 29 OB teruggaaf, per REQ-CCD-010 task-27 cross-app FK
	 *     contract with `bookkeeping-btw-aangifte`. The `btwAangiftePeriode`
	 *     field is pre-set on the write-off; the VATLine carries the back-link.
	 *
	 * Both GL and VATLine writes are best-effort: a failure logs but does not
	 * roll back the OninbaarAfschrijving record (the lifecycle state stays
	 * `posted` and a follow-up cycle picks up the materialisation). This is
	 * the same fail-soft pattern InvoiceGenerationService uses.
	 *
	 * @param string $administrationId Administration scope.
	 * @param array<string,mixed> $params {factuurId, hoofdsomAfgeschreven, btwBedrag,
	 *                                    art29OBVerklaring, evidenceRef, boekingId,
	 *                                    btwAangiftePeriode}.
	 *
	 * @return array<string,mixed> The created write-off record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-22
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-26
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-27
	 */
	public function writeOff(string $administrationId, array $params): array {
		$invoiceId = (string)($params['invoiceId'] ?? '');
		$principal = (float)($params['principalDepreciated'] ?? 0.0);
		$vatAmount = ($params['vatAmount'] ?? null);
		$period = (string)($params['vatTaxReturnPeriod'] ?? $this->nextVATPeriod());
		$callerBoekId = (string)($params['entryId'] ?? '');
		$writeOff = ['administrationId' => $administrationId, 'invoiceId' => $invoiceId, 'principal' => $principal, 'period' => $period];

		// Materialise the GL posting first so we can carry its id onto the OninbaarAfschrijving record.
		$entryId = $callerBoekId;
		if ($entryId === '' && $principal > 0.0) {
			$vatCast = null;
			if ($vatAmount !== null) {
				$vatCast = (float)$vatAmount;
			}

			$entryId = $this->materialiseWriteOffGl(writeOff: ['vatAmount' => $vatCast] + $writeOff);
		}

		$entryIdValue = null;
		if ($entryId !== '') {
			$entryIdValue = $entryId;
		}

		$record = [
			'invoiceId' => $invoiceId,
			'principalDepreciated' => $principal,
			'vatAmount' => $vatAmount,
			'art29OBDeclaration' => (string)($params['art29OBDeclaration'] ?? ''),
			'evidenceRef' => ($params['evidenceRef'] ?? null),
			'entryId' => $entryIdValue,
			'vatTaxReturnPeriod' => $period,
			'administrationId' => $administrationId,
			'lifecycleState' => 'posted',
		];

		$saved = $this->records->saveObject(schema: 'OninbaarAfschrijving', data: $record);

		// Queue the BTW art. 29 OB correction for the next aangifte.
		if ($vatAmount !== null && (float)$vatAmount > 0.0) {
			$this->queueVatRefund(
				writeOff: ['vatAmount' => (float)$vatAmount] + $writeOff,
				links: ['entryId' => $entryId, 'oninbaarId' => (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''))]
			);
		}

		return $saved;
	}//end writeOff()

	/**
	 * Materialise the balanced GL posting for a write-off.
	 *
	 * Debit `7220` Bad debt expense (`hoofdsom`), debit `1500` Output VAT to
	 * recover (`btwBedrag`, when present), credit `1300` Accounts Receivable
	 * control (`hoofdsom + btwBedrag`). Account numbers mirror the chart used
	 * by `InvoiceGenerationService` so write-off + invoice posting net to zero
	 * on the AR control account when reconciled.
	 *
	 * @param array<string,mixed> $writeOff Administration scope, invoice FK (carried as sourceReference), principal written off (EUR), output VAT
	 *                                      recoverable per art. 29 OB, and the target VAT period (e.g. `2026-Q2`).
	 *
	 * @return string The created GLTransaction id, or `''` when persistence failed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-22
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-26
	 */
	private function materialiseWriteOffGl(array $writeOff): string {
		['administrationId' => $administrationId, 'invoiceId' => $invoiceId, 'vatAmount' => $vatAmount, 'period' => $period] = $writeOff;
		$principal = $writeOff['principal'];
		$principalCents = Cents::fromEuros(amount: $principal);
		$vatCents = 0;
		if ($vatAmount !== null) {
			$vatCents = Cents::fromEuros(amount: $vatAmount);
		}

		$totalCents = ($principalCents + $vatCents);

		$postings = [
			[
				'accountNumber' => '7220',
				'debitCents' => $principalCents,
				'creditCents' => 0,
				'description' => 'Bad debt expense (art. 6:96 BW write-off)',
			],
		];
		if ($vatCents > 0) {
			$postings[] = [
				'accountNumber' => '1500',
				'debitCents' => $vatCents,
				'creditCents' => 0,
				'description' => 'Output VAT recoverable (art. 29 OB)',
			];
		}

		$postings[] = [
			'accountNumber' => '1300',
			'debitCents' => 0,
			'creditCents' => $totalCents,
			'description' => 'Accounts Receivable control',
		];

		$journal = [
			'administrationId' => $administrationId,
			'description' => sprintf('Write-off invoice %s (oninbaar)', $invoiceId),
			'postingDate' => (new DateTimeImmutable())->format('Y-m-d'),
			'periodId' => $period,
			'currency' => 'EUR',
			'sourceReference' => $invoiceId,
			'state' => 'posted',
			'isBalanced' => true,
			'postings' => $postings,
		];

		try {
			$saved = $this->records->saveObject(schema: 'GLTransaction', data: $journal);
			return (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: write-off GL posting failed (continuing): ' . $e->getMessage()
			);
			return '';
		}

	}//end materialiseWriteOffGl()

	/**
	 * Queue a `VATLine` correction for the eerstvolgende BTW-aangifte per art. 29 OB.
	 *
	 * Per REQ-CCD-010 task-27 the actual return prep is owned by
	 * `bookkeeping-btw-aangifte`'s `VATReturnService`; this method only deposits
	 * a typed correction line keyed to the target period so the return-prep
	 * engine surfaces it on the next cycle.
	 *
	 * @param array<string,mixed> $writeOff Administration scope, invoice FK, VAT amount to refund (EUR) and the target aangifte period.
	 * @param array{entryId: string, oninbaarId: string} $links The linked GLTransaction id (optional) and OninbaarAfschrijving id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-27
	 */
	private function queueVatRefund(array $writeOff, array $links): void {
		['administrationId' => $administrationId, 'invoiceId' => $invoiceId, 'period' => $period] = $writeOff;
		$vatAmount = (float)$writeOff['vatAmount'];
		['entryId' => $entryId, 'oninbaarId' => $oninbaarId] = $links;
		$glTxRef = null;
		if ($entryId !== '') {
			$glTxRef = $entryId;
		}

		$oninbaarRef = null;
		if ($oninbaarId !== '') {
			$oninbaarRef = $oninbaarId;
		}

		$line = [
			'administrationId' => $administrationId,
			'returnId' => $period,
			'glTransactionId' => $glTxRef,
			'type' => 'CORRECTION_ART_29_OB',
			'taxableAmount' => 0.0,
			'taxRate' => 0.0,
			'vatAmount' => (-1.0 * $vatAmount),
			'glAccountNumber' => '1500',
			'glAccountName' => 'Output VAT recoverable (art. 29 OB)',
			'description' => sprintf('Oninbaar art. 29 OB — invoice %s', $invoiceId),
			'sourceOninbaarRef' => $oninbaarRef,
			'sourceInvoiceRef' => $invoiceId,
		];

		try {
			$this->records->saveObject(schema: 'VATLine', data: $line);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: write-off VATLine queue failed (continuing): ' . $e->getMessage()
			);
		}
	}//end queueVatRefund()

	/**
	 * Resolve the next BTW filing period for a write-off `posted` today.
	 *
	 * Returns the current calendar quarter in `YYYY-QN` form unless an
	 * explicit override is provided via app config
	 * (`dunning.write_off_default_btw_periode`).
	 *
	 * @return string The target period, e.g. `2026-Q2`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-27
	 */
	private function nextVATPeriod(): string {
		$override = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'dunning.write_off_default_btw_periode',
			''
		);
		if ($override !== '') {
			return $override;
		}

		$now = new DateTimeImmutable();
		$q = (int)ceil((int)$now->format('n') / 3);
		return sprintf('%s-Q%d', $now->format('Y'), $q);
	}//end nextVATPeriod()

	/**
	 * REQ-CCD-011 anti-pattern detector.
	 *
	 * Returns true when the klant has paid 1+ invoices successfully in the
	 * configurable lookback window (default 90 days) AND a dunning trigger
	 * arises from a likely admin-error (bounced e-mail, IBAN validation
	 * failure, missing payment-reference). In that case the caller is
	 * expected to soft-pause the dunning and reach out to the customer first.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $customerId Customer FK.
	 * @param array<string,mixed> $triggerContext Context — keys: bounce, ibanInvalid,
	 *                                            paymentRefMissing.
	 *
	 * @return bool True when a soft-pause is recommended.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-23
	 */
	public function detectAdminError(string $administrationId, string $customerId, array $triggerContext): bool {
		if ($this->hasAdminErrorSignal(triggerContext: $triggerContext) === false) {
			return false;
		}

		$lookbackDays = max(1, (int)$this->appConfig->getValueString(AppIdentity::APP_ID, self::CFG_ADMIN_ERROR_LOOKBACK_DAYS, '90'));
		$cutoff = (new DateTimeImmutable())->modify('-' . $lookbackDays . ' days');

		// Primary signal: a paid Invoice on the klant within the lookback window
		// is the strongest "good customer" proxy. Falls back to the legacy
		// DunningRun.DELIVERED heuristic only when the AR Invoice schema is
		// absent (pre-bookkeeping-quote-order-invoice deployments).
		if ($this->customerPaidInvoiceWithin(
			customer: ['administrationId' => $administrationId, 'customerReference' => $customerId],
			cutoff: $cutoff
		) === true
		) {
			return true;
		}

		return $this->hasDeliveredRunSince(administrationId: $administrationId, cutoff: $cutoff);
	}//end detectAdminError()

	/**
	 * Whether the trigger context carries one of the likely admin-error
	 * signals: a bounced e-mail, an invalid IBAN or a missing payment reference.
	 *
	 * @param array<string,mixed> $triggerContext Context — keys: bounce, ibanInvalid,
	 *                                            paymentRefMissing.
	 *
	 * @return bool True when at least one signal is set.
	 */
	private function hasAdminErrorSignal(array $triggerContext): bool {
		$signals = [
			(bool)($triggerContext['bounce'] ?? false),
			(bool)($triggerContext['ibanInvalid'] ?? false),
			(bool)($triggerContext['paymentRefMissing'] ?? false),
		];

		return in_array(true, $signals, true);
	}//end hasAdminErrorSignal()

	/**
	 * Legacy "good customer" heuristic: any DELIVERED DunningRun in the
	 * administration executed on or after the cutoff.
	 *
	 * @param string            $administrationId Administration scope.
	 * @param DateTimeImmutable $cutoff           Earliest acceptable execution date.
	 *
	 * @return bool True when such a run exists.
	 */
	private function hasDeliveredRunSince(string $administrationId, DateTimeImmutable $cutoff): bool {
		$paidRuns = $this->records->findAll(
			schema: 'DunningRun',
			filters: [
				'administrationId' => $administrationId,
				'deliveryStatus' => 'DELIVERED',
			]
		);

		foreach ($paidRuns as $run) {
			// Heuristic: any prior DELIVERED run with the same klant whose
			// invoice transitioned to paid counts as "good customer".
			$when = $this->parseOptionalDate(value: (string)($run['executedOn'] ?? ''));
			if ($when !== null && $when >= $cutoff) {
				return true;
			}
		}

		return false;
	}//end hasDeliveredRunSince()

	/**
	 * Parse an ISO-8601 date string, treating empty or unparseable input as absent.
	 *
	 * @param string $value The date string.
	 *
	 * @return DateTimeImmutable|null The parsed date, or null.
	 */
	private function parseOptionalDate(string $value): ?DateTimeImmutable {
		if ($value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (\Throwable $e) {
			return null;
		}
	}//end parseOptionalDate()

	/**
	 * Whether the klant has at least one `Invoice` that reached `paid` status
	 * within the lookback window. Used by `detectAdminError()` as the primary
	 * "good customer" signal (REQ-CCD-011 / task-23).
	 *
	 * @param array{administrationId: string, customerReference: string} $customer Administration scope and customer FK.
	 * @param DateTimeImmutable $cutoff Earliest acceptable paid-on date.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-23
	 */
	private function customerPaidInvoiceWithin(array $customer, DateTimeImmutable $cutoff): bool {
		$candidates = $this->records->findAll(
			schema: 'Invoice',
			filters: [
				'administrationId' => $customer['administrationId'],
				'customerReference' => $customer['customerReference'],
				'status' => 'paid',
			]
		);

		foreach ($candidates as $inv) {
			// Pick whichever ISO-8601 date the invoice carries: a paidOn /
			// paymentDate field if set, otherwise the invoiceDate.
			$when = (string)($inv['paidOn'] ?? ($inv['paymentDate'] ?? ($inv['invoiceDate'] ?? '')));
			if ($when === '') {
				continue;
			}

			try {
				$whenDt = new DateTimeImmutable($when);
			} catch (\Throwable $e) {
				continue;
			}

			if ($whenDt >= $cutoff) {
				return true;
			}
		}

		return false;
	}//end klantPaidInvoiceWithin()

	/**
	 * REQ-CCD-008 / task-20: dispatch the stage-5 dossier to the configured
	 * incasso bureau via the bound `IncassoBureauAdapterInterface`.
	 *
	 * The dossier MUST already be composed (by `IncassoDossierComposer`). The
	 * linked `DunningRun` is sealed to `lifecycleState=locked` (REQ-CCD-002
	 * immutability + IncassoDossierComposer REQ-CCD-008 lock) and the
	 * provider's `dossierId` is stamped on the run's `postageStatus` field for
	 * evidence-trail. On any outcome other than DELIVERED the seal is released
	 * and the run returns to `executed`, so the caller can queue a retry /
	 * surface the error to the operator.
	 *
	 * ## Ordering — the seal is CLAIMED BEFORE the dossier leaves
	 *
	 * 🔴 This method used to call the adapter FIRST and only then look the run
	 * up, with `filters: ['id' => …]` — a shape real OpenRegister answers with
	 * zero rows (see `fetchById()`). The dossier was therefore handed to the
	 * collection agency while the run was NEVER sealed, the `dossierId` was
	 * never stamped, and nothing stopped the same stage-5 dossier being
	 * dispatched to the agency again. Two green unit tests could not see it
	 * because their double matched `id` as a plain array key.
	 *
	 * A dispatch to a debt-collection agency is not revocable, so the write
	 * that records it must not be able to fail after it. The order is:
	 *
	 *  1. resolve the run BY IDENTITY — absent means FAIL CLOSED, no dispatch;
	 *  2. refuse a run already sealed `locked` — that dossier is already with
	 *     the agency, and re-dispatching it is the harm this seal prevents;
	 *  3. resolve the adapter, which throws when unbound — before the seal, so
	 *     a configuration error cannot lock a run it never dispatched;
	 *  4. WRITE the seal (`locked`, delivery PENDING) — if that write fails,
	 *     nothing is dispatched;
	 *  5. dispatch;
	 *  6. stamp the provider's `dossierId` on the sealed run.
	 *
	 * On a non-DELIVERED outcome the seal is released back to `executed`. If
	 * THAT write fails the run stays `locked`, i.e. it fails closed: a
	 * blocked retry is recoverable by an operator, a duplicate dossier at a
	 * collection agency is not.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $invoiceId Invoice FK.
	 * @param array<string,mixed> $dossier Composed dossier bundle.
	 * @param string $dunningRunId The DunningRun id to seal on success.
	 *
	 * @return DunningChannelSendResult The dispatch outcome.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-20
	 */
	public function transferToIncasso(
		string $administrationId,
		string $invoiceId,
		array $dossier,
		string $dunningRunId,
	): DunningChannelSendResult {
		// 0. A voluntary contribution is never handed to a collection agency (REQ-SCON-008).
		if ($this->voluntary->isVoluntary(invoice: $this->records->fetchById(schema: 'ARInvoice', id: $invoiceId)) === true) {
			return new DunningChannelSendResult(channel: self::INCASSO_CHANNEL, deliveryStatus: 'FAILED', errorMessage: VoluntaryContributionPolicy::REFUSAL);
		}

		// 1. Resolve the run BEFORE anything leaves the building, and 2. refuse
		// a run that is absent or already sealed.
		$run = $this->resolveDispatchableRun(dunningRunId: $dunningRunId);
		if ($run instanceof DunningChannelSendResult) {
			return $run;
		}

		// 3. Resolve the adapter BEFORE the seal is written. It is a pure
		// container lookup with no side effect, and it throws when the binding
		// is missing — after the seal that would leave the run permanently
		// `locked` over a configuration error, with nothing dispatched.
		$adapter = $this->container->get(IncassoBureauAdapterInterface::class);

		// 4. Claim the seal. A failure here costs a retry; a failure after the
		// dispatch would cost a duplicate dossier.
		$sealed = $run;
		$sealed['lifecycleState'] = 'locked';
		$sealed['deliveryStatus'] = 'PENDING';
		$sealFailure = $this->claimIncassoSeal(sealed: $sealed, dunningRunId: $dunningRunId);
		if ($sealFailure !== null) {
			return $sealFailure;
		}

		// 5. Dispatch.
		$result = $adapter->transfer(
			administrationId: $administrationId,
			invoiceId: $invoiceId,
			dossier: $dossier
		);

		if ($result->deliveryStatus !== 'DELIVERED') {
			$this->logger->warning(
				sprintf(
					'Shillinq: incasso transfer for invoice %s ended in %s — caller must retry / notify',
					$invoiceId,
					$result->deliveryStatus
				)
			);
			$this->releaseIncassoSeal(run: $run, dunningRunId: $dunningRunId, outcome: $result->deliveryStatus);
			return $result;
		}

		// 6. Stamp the provider's evidence on the already-sealed run.
		$this->stampIncassoEvidence(sealed: $sealed, result: $result, dunningRunId: $dunningRunId);

		return $result;
	}//end transferToIncasso()

	/**
	 * Resolve the run to dispatch BY IDENTITY, refusing one that cannot be
	 * sealed: an absent run (no evidence trail, no re-dispatch guard) fails
	 * closed, and a run already sealed `locked` reports the dossier that is
	 * already with the agency instead of sending a second one.
	 *
	 * @param string $dunningRunId The run's identifier.
	 *
	 * @return array<string,mixed>|DunningChannelSendResult The run, or the refusal.
	 */
	private function resolveDispatchableRun(string $dunningRunId): array|DunningChannelSendResult {
		$run = $this->records->fetchById(schema: 'DunningRun', id: $dunningRunId);
		if ($run === null) {
			$this->logger->error(
				'Shillinq: transferToIncasso could not find DunningRun ' . $dunningRunId
				. ' — dossier NOT dispatched'
			);
			return new DunningChannelSendResult(
				channel: self::INCASSO_CHANNEL,
				deliveryStatus: 'FAILED',
				errorMessage: sprintf('DunningRun %s not found — dossier not dispatched.', $dunningRunId)
			);
		}

		if ((string)($run['lifecycleState'] ?? '') === 'locked') {
			$this->logger->warning(
				'Shillinq: DunningRun ' . $dunningRunId . ' is already sealed — refusing to re-dispatch'
			);
			return new DunningChannelSendResult(
				channel: self::INCASSO_CHANNEL,
				deliveryStatus: 'DELIVERED',
				extras: [
					'dossierId' => (string)(((array)($run['postageStatus'] ?? []))['dossierId'] ?? ''),
					'alreadyTransferred' => true,
				]
			);
		}

		return $run;
	}//end resolveDispatchableRun()

	/**
	 * Persist the pre-dispatch seal on the run.
	 *
	 * @param array<string,mixed> $sealed       The run with the seal applied.
	 * @param string              $dunningRunId The run's identifier, for logging.
	 *
	 * @return DunningChannelSendResult|null A FAILED result when the seal could not be written, otherwise null.
	 */
	private function claimIncassoSeal(array $sealed, string $dunningRunId): ?DunningChannelSendResult {
		try {
			$this->records->saveObject(schema: 'DunningRun', data: $sealed);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: failed to seal DunningRun ' . $dunningRunId
				. ' — dossier NOT dispatched: ' . $e->getMessage()
			);
			return new DunningChannelSendResult(
				channel: self::INCASSO_CHANNEL,
				deliveryStatus: 'FAILED',
				errorMessage: sprintf('Could not seal DunningRun %s — dossier not dispatched.', $dunningRunId)
			);
		}

		return null;
	}//end claimIncassoSeal()

	/**
	 * Stamp the provider's evidence (delivery status and dossierId) on the
	 * already-sealed run. A failed write is logged loudly: the seal itself is
	 * persisted, so the run cannot be re-dispatched, but the evidence trail
	 * now needs manual repair.
	 *
	 * @param array<string,mixed>      $sealed       The sealed run.
	 * @param DunningChannelSendResult $result       The DELIVERED dispatch outcome.
	 * @param string                   $dunningRunId The run's identifier, for logging.
	 *
	 * @return void
	 */
	private function stampIncassoEvidence(array $sealed, DunningChannelSendResult $result, string $dunningRunId): void {
		$sealed['deliveryStatus'] = 'DELIVERED';
		$existing = (array)($sealed['postageStatus'] ?? []);
		$dossierId = (string)($result->extras['dossierId'] ?? '');
		if ($dossierId !== '') {
			$existing['dossierId'] = $dossierId;
		}

		if ($existing !== []) {
			$sealed['postageStatus'] = $existing;
		}

		try {
			$this->records->saveObject(schema: 'DunningRun', data: $sealed);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: DunningRun ' . $dunningRunId . ' was dispatched and sealed but its dossierId '
				. 'could not be stamped: ' . $e->getMessage()
			);
		}
	}//end stampIncassoEvidence()

	/**
	 * Release the pre-dispatch seal after a non-DELIVERED outcome.
	 *
	 * The run goes back to `executed` so the operator can retry, and its
	 * `deliveryStatus` records the provider's verdict — a run whose transfer
	 * BOUNCED or FAILED must not be left reading `DELIVERED` from an earlier
	 * channel attempt. When the release itself fails the run STAYS `locked` —
	 * deliberately: a blocked retry is recoverable, a duplicate dossier at a
	 * collection agency is not.
	 *
	 * @param array<string,mixed> $run          The run as it was before sealing.
	 * @param string              $dunningRunId The run's identifier, for logging.
	 * @param string              $outcome      The adapter's delivery status.
	 *
	 * @return void
	 */
	private function releaseIncassoSeal(array $run, string $dunningRunId, string $outcome): void {
		$run['deliveryStatus'] = $outcome;
		try {
			$this->records->saveObject(schema: 'DunningRun', data: $run);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: DunningRun ' . $dunningRunId . ' stays sealed after a ' . $outcome
				. ' transfer — the seal could not be released: ' . $e->getMessage()
			);
		}
	}//end releaseIncassoSeal()

	/**
	 * REQ-CCD-009 / task-21: dispatch a stage-4 ingebrekestelling registered
	 * letter via the bound `PostNLAdapterInterface`.
	 *
	 * Captures the resulting Track & Trace barcode + URL on the linked
	 * `DunningRun.postageStatus` field for evidence-trail.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $dunningRunId The DunningRun id to update on success.
	 * @param array<string,mixed> $payload Letter payload — recipientAdres +
	 *                                     letterPdfRef.
	 *
	 * @return DunningChannelSendResult The dispatch outcome.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-21
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $administrationId is not
	 *     read in this method body. Flagged during issue #506 as worth
	 *     verifying whether OpenRegister's ObjectService already scopes this
	 *     by tenant by default; not changed in this style/quality-only pass.
	 */
	public function sendRegisteredLetter(
		string $administrationId,
		string $dunningRunId,
		array $payload,
	): DunningChannelSendResult {
		$adapter = $this->container->get(PostNLAdapterInterface::class);
		$result = $adapter->sendRegisteredLetter(payload: $payload);

		$run = $this->records->fetchById(schema: 'DunningRun', id: $dunningRunId);
		if ($run !== null) {
			$postage = ((array)($run['postageStatus'] ?? []));
			$extras = $result->postageStatus();
			if ($extras !== null) {
				$postage = array_merge($postage, $extras);
			}

			if ($postage !== []) {
				$run['postageStatus'] = $postage;
			}

			$run['deliveryStatus'] = $result->deliveryStatus;
			try {
				$this->records->saveObject(schema: 'DunningRun', data: $run);
			} catch (\Throwable $e) {
				$this->logger->warning('Shillinq: failed to update DunningRun ' . $dunningRunId . ' with PostNL evidence: ' . $e->getMessage());
			}
		}

		return $result;
	}//end sendRegisteredLetter()

	/**
	 * How many dunning runs an invoice already had (REQ-SCON-008).
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $invoiceId Invoice FK.
	 *
	 * @return int The number of runs.
	 */
	private function runCount(string $administrationId, string $invoiceId): int {
		return count($this->records->findAll(schema: 'DunningRun', filters: ['administrationId' => $administrationId, 'invoiceId' => $invoiceId]));
	}//end runCount()

	/**
	 * Whether the invoice has an active DunningPauseDispute.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $invoiceId Invoice FK.
	 *
	 * @return bool True when at least one active pause exists.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-17
	 */
	public function hasActivePause(string $administrationId, string $invoiceId): bool {
		$pauses = $this->records->findAll(
			schema: 'DunningPauseDispute',
			filters: [
				'administrationId' => $administrationId,
				'invoiceId' => $invoiceId,
				'lifecycleState' => 'active',
			]
		);
		return $pauses !== [];
	}//end hasActivePause()
}//end class
