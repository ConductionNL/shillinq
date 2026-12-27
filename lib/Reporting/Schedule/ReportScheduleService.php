<?php

/**
 * Report Schedule Service
 *
 * Creates and changes report schedules on behalf of their owner. The server
 * sets the owner, the status of a new schedule and the next run; only the
 * owner changes a schedule, and its recipients are limited to what the owner
 * may share (ReportRecipientPolicy).
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting\Schedule
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-data-delivery/specs/report-delivery/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting\Schedule;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Contracts\ReportScheduleServiceInterface;
use OCA\Shillinq\Kernel\Exception\ReportScheduleRefusedException;
use OCA\Shillinq\Reporting\ReportCatalogue;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IL10N;
use OutOfBoundsException;
use Throwable;

/**
 * The write path of ReportSchedule.
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-data-delivery/specs/report-delivery/spec.md
 */
class ReportScheduleService implements ReportScheduleServiceInterface {

	/**
	 * The schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ReportSchedule';

	/**
	 * The fields an owner may change on an existing schedule.
	 *
	 * @var list<string>
	 */
	private const CHANGEABLE = ['name', 'format', 'frequency', 'runDay', 'periodRule', 'recipients', 'folderPath', 'status'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface       $objectService   OpenRegister object service.
	 * @param RegisterLocationInterface    $settings        Resolves the register slug.
	 * @param AdministrationContextService $administrations Answers administration access.
	 * @param ReportRecipientPolicy        $recipients      Limits the recipients.
	 * @param ReportScheduleCalendar       $calendar        Computes the next run.
	 * @param IL10N                        $l10n            Translates refusals.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $settings,
		private readonly AdministrationContextService $administrations,
		private readonly ReportRecipientPolicy $recipients,
		private readonly ReportScheduleCalendar $calendar,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Create a schedule owned by the caller.
	 *
	 * @param string               $ownerId The caller.
	 * @param array<string, mixed> $input   administrationId, reportType, format, frequency, runDay, periodRule, recipients, folderPath, name.
	 * @param DateTimeImmutable    $now     The moment of saving.
	 *
	 * @return array<string, mixed> The saved schedule.
	 *
	 * @throws OutOfBoundsException     When the caller has no access to the administration.
	 * @throws ReportScheduleRefusedException When a field is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-data-delivery/specs/report-delivery/spec.md
	 */
	public function create(string $ownerId, array $input, DateTimeImmutable $now): array {
		$administrationId = trim((string)($input['administrationId'] ?? ''));
		if ($administrationId === '' || $this->administrations->canUserAccess(userId: $ownerId, administrationId: $administrationId) === false) {
			throw new OutOfBoundsException('Administration not found');
		}

		$reportType = (string)($input['reportType'] ?? '');
		$report     = ReportCatalogue::byId($reportType);
		if ($report === null) {
			throw new ReportScheduleRefusedException(slug: 'report-schedule-unknown-type', message: $this->l10n->t('Unknown report type'));
		}

		$schedule = $this->validated(
			ownerId: $ownerId,
			administrationId: $administrationId,
			report: $report,
			fields: [
				'name'       => (string)($input['name'] ?? $report['label']),
				'format'     => (string)($input['format'] ?? ''),
				'frequency'  => (string)($input['frequency'] ?? ''),
				'runDay'     => ($input['runDay'] ?? 1),
				'periodRule' => (string)($input['periodRule'] ?? 'previous-period'),
				'recipients' => ($input['recipients'] ?? []),
				'folderPath' => (string)($input['folderPath'] ?? '/Shillinq/Reports'),
				'status'     => 'active',
			]
		);
		$schedule['administrationId'] = $administrationId;
		$schedule['reportType']       = $reportType;
		$schedule['nextRunAt']        = $this->nextRun(schedule: $schedule, now: $now);

		$saved = $this->objectService->saveObject(
			object: $schedule,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: self::SCHEMA)
			)
		);

		return $saved->getObject();

	}//end create()

	/**
	 * Change a schedule the caller owns.
	 *
	 * @param string               $ownerId    The caller.
	 * @param string               $scheduleId The schedule.
	 * @param array<string, mixed> $input      Any of CHANGEABLE.
	 * @param DateTimeImmutable    $now        The moment of saving.
	 *
	 * @return array<string, mixed> The saved schedule.
	 *
	 * @throws OutOfBoundsException     When the schedule does not exist or the caller does not own it.
	 * @throws ReportScheduleRefusedException When a field is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-data-delivery/specs/report-delivery/spec.md
	 */
	public function update(string $ownerId, string $scheduleId, array $input, DateTimeImmutable $now): array {
		$current = $this->ownedSchedule(ownerId: $ownerId, scheduleId: $scheduleId);
		$administrationId = (string)($current['administrationId'] ?? '');
		$report = ReportCatalogue::byId((string)($current['reportType'] ?? ''));
		if ($report === null) {
			throw new ReportScheduleRefusedException(slug: 'report-schedule-unknown-type', message: $this->l10n->t('Unknown report type'));
		}

		$fields = self::mergedFields(current: $current, input: $input);
		$patch = $this->validated(ownerId: $ownerId, administrationId: $administrationId, report: $report, fields: $fields);
		if ($patch['frequency'] !== ($current['frequency'] ?? null) || $patch['runDay'] !== (int)($current['runDay'] ?? 0)) {
			$patch['nextRunAt'] = $this->nextRun(schedule: $patch, now: $now);
		}

		$saved = $this->objectService->patchObject(
			patch: new ObjectPatch(
				objectId: $scheduleId,
				data: $patch,
				target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: self::SCHEMA)
			),
			_rbac: false,
			_multitenancy: false
		);

		return $saved->getObject();

	}//end update()

	/**
	 * The stored schedule of an owner, refused as not found when it is missing, not theirs, or in an administration they cannot reach.
	 *
	 * @param string $ownerId    The owner.
	 * @param string $scheduleId The schedule id.
	 *
	 * @return array<string, mixed> The stored schedule data.
	 *
	 * @throws OutOfBoundsException When the schedule does not exist or the caller does not own it.
	 */
	private function ownedSchedule(string $ownerId, string $scheduleId): array {
		$found = $this->storedSchedule(scheduleId: $scheduleId);
		if ($found === null || (string)($found->getOwner() ?? '') !== $ownerId) {
			throw new OutOfBoundsException('Schedule not found');
		}

		$current = $found->getObject();
		if ($this->administrations->canUserAccess(userId: $ownerId, administrationId: (string)($current['administrationId'] ?? '')) === false) {
			throw new OutOfBoundsException('Schedule not found');
		}

		return $current;
	}//end ownedSchedule()

	/**
	 * The stored schedule object, or null when it cannot be read.
	 *
	 * @param string $scheduleId The schedule id.
	 *
	 * @return object|null
	 */
	private function storedSchedule(string $scheduleId): ?object {
		try {
			return ObjectIdentifier::findScoped(
				scoped: $this->objectService->setRegister($this->settings->getRegisterSlug())->setSchema(self::SCHEMA),
				id: $scheduleId,
				named: ['_rbac' => false, '_multitenancy' => false]
			);
		} catch (Throwable) {
			return null;
		}
	}//end storedSchedule()

	/**
	 * The CHANGEABLE fields: the input where given, else the stored value.
	 *
	 * @param array<string, mixed> $current The stored schedule.
	 * @param array<string, mixed> $input   The changes.
	 *
	 * @return array<string, mixed>
	 */
	private static function mergedFields(array $current, array $input): array {
		$fields = [];
		foreach (self::CHANGEABLE as $field) {
			$fields[$field] = ($current[$field] ?? null);
			if (array_key_exists($field, $input) === true) {
				$fields[$field] = $input[$field];
			}
		}

		return $fields;
	}//end mergedFields()

	/**
	 * Check and normalise the changeable fields.
	 *
	 * @param string               $ownerId          The owner.
	 * @param string               $administrationId The administration.
	 * @param array<string, mixed> $report           The catalogue entry.
	 * @param array<string, mixed> $fields           The CHANGEABLE fields.
	 *
	 * @return array<string, mixed> The normalised fields.
	 *
	 * @throws ReportScheduleRefusedException When a field is refused.
	 */
	private function validated(string $ownerId, string $administrationId, array $report, array $fields): array {
		$format = $this->choice(
			value: (string)$fields['format'],
			allowed: (array)$report['formats'],
			refusal: $this->l10n->t('This report is not available in that format')
		);
		$frequency = $this->choice(
			value: (string)$fields['frequency'],
			allowed: ['weekly', 'monthly', 'quarterly'],
			refusal: $this->l10n->t('Choose weekly, monthly or quarterly')
		);
		$runDay = $this->runDay(frequency: $frequency, runDay: (int)$fields['runDay']);
		$periodRule = $this->choice(
			value: (string)$fields['periodRule'],
			allowed: ['previous-period', 'year-to-date'],
			refusal: $this->l10n->t('Choose the previous period or the year to date')
		);
		$status = $this->choice(
			value: (string)$fields['status'],
			allowed: ['active', 'paused'],
			refusal: $this->l10n->t('Choose active or paused')
		);

		$recipients = array_values(array_unique(array_map('strval', (array)$fields['recipients'])));
		$refused    = $this->recipients->refused(ownerId: $ownerId, administrationId: $administrationId, recipients: $recipients);
		if ($refused !== []) {
			$message = $this->l10n->t('These recipients cannot receive this report: %s', [implode(', ', $refused)]);
			self::deny('report-schedule-recipients-refused', $message);
		}

		$folderPath = trim((string)$fields['folderPath']);
		if ($folderPath === '' || str_contains($folderPath, '..') === true) {
			throw new ReportScheduleRefusedException(slug: 'report-schedule-folder-missing', message: $this->l10n->t('Choose a folder'));
		}

		return [
			'name'       => trim((string)$fields['name']),
			'format'     => $format,
			'frequency'  => $frequency,
			'runDay'     => $runDay,
			'periodRule' => $periodRule,
			'recipients' => $recipients,
			'folderPath' => $folderPath,
			'status'     => $status,
		];

	}//end validated()


	/**
	 * The value when it is one of the allowed ones.
	 *
	 * @param string            $value   The value given.
	 * @param array<int, mixed> $allowed The allowed values.
	 * @param string            $refusal The translated refusal.
	 *
	 * @return string The value.
	 *
	 * @throws ReportScheduleRefusedException When the value is not allowed.
	 */
	private function choice(string $value, array $allowed, string $refusal): string {
		if (in_array($value, $allowed, true) === false) {
			throw new ReportScheduleRefusedException(slug: 'report-schedule-invalid-choice', message: $refusal);
		}

		return $value;
	}//end choice()

	/**
	 * The run day when it falls in the frequency's range: 1-7 weekly, else 1-28.
	 *
	 * @param string $frequency The checked frequency.
	 * @param int    $runDay    The run day given.
	 *
	 * @return int The run day.
	 *
	 * @throws ReportScheduleRefusedException When the run day is out of range.
	 */
	private function runDay(string $frequency, int $runDay): int {
		$lastDay = 28;
		if ($frequency === 'weekly') {
			$lastDay = 7;
		}

		if ($runDay < 1 || $runDay > $lastDay) {
			throw new ReportScheduleRefusedException(slug: 'report-schedule-run-day-out-of-range', message: $this->l10n->t('The run day is out of range'));
		}

		return $runDay;
	}//end runDay()

	/**
	 * The first run of a schedule after a moment.
	 *
	 * @param array<string, mixed> $schedule The schedule with frequency and runDay.
	 * @param DateTimeImmutable    $now      The moment.
	 *
	 * @return string The run as an ISO 8601 date-time.
	 */
	private function nextRun(array $schedule, DateTimeImmutable $now): string {
		return $this->calendar->nextRunAfter(
			frequency: (string)$schedule['frequency'],
			runDay: (int)$schedule['runDay'],
			after: $now
		)->format(DATE_ATOM);

	}//end nextRun()

	/**
	 * Refuse with a fixed slug and a sentence written for the caller.
	 *
	 * @param string $slug    The refusal's fixed slug.
	 * @param string $message The sentence for the caller.
	 *
	 * @return never
	 *
	 * @throws ReportScheduleRefusedException Always.
	 */
	private static function deny(string $slug, string $message): never {
		throw new ReportScheduleRefusedException(slug: $slug, message: $message);
	}//end deny()

}//end class
