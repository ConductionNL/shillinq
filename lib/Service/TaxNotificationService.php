<?php

/**
 * Tax Notification Service
 *
 * Tier-2 Vpb deadline-reminder dispatch (REQ-VPB-013). Scans pending TaxDeadline
 * records and dispatches a Nextcloud notification when a deadline falls inside a
 * reminder window (7 days or 1 day before the deadline date). Deadlines are read
 * via the real OpenRegister ObjectService API (findAll); notifications are
 * emitted through OCP\Notification\IManager so they respect the user's
 * notification preferences and surface in the Nextcloud notification UI (design
 * D5). The same deadline is not re-notified for the same window because the
 * window is an exact day-count match (7 or 1), so a daily run fires each window
 * once.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-vpb-corporate-tax/tasks.md#task-37
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\TaxNotificationServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Dispatches Vpb deadline reminders (REQ-VPB-013).
 *
 * The reminder windows are fixed at 7 and 1 calendar days before a deadline's
 * deadlineDate. Only deadlines whose status is 'pending' or 'submitted' (i.e.
 * not yet filed/archived) are eligible. The notification object id is the
 * deadline slug/id so the client can deep-link to the deadline detail page.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-vpb-corporate-tax/tasks.md#task-37
 */
class TaxNotificationService implements TaxNotificationServiceInterface {
	/**
	 * Construct the service.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param IManager $notificationMgr Nextcloud notification manager.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IManager $notificationMgr,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Dispatch reminders for all deadlines falling inside a reminder window.
	 *
	 * @param DateTimeInterface|null $now Reference "today" (defaults to now); injectable for tests.
	 *
	 * @return int The number of reminders actually sent (unaddressable or failed ones are not counted).
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-vpb-corporate-tax/tasks.md#task-37
	 */
	public function dispatchDueReminders(?DateTimeInterface $now = null): int {
		$today = ($now ?? new DateTimeImmutable('today'));
		$deadlines = $this->fetchPendingDeadlines();

		$dispatched = 0;
		foreach ($deadlines as $deadline) {
			$window = $this->reminderWindow(deadline: $deadline, today: $today);
			if ($window === null) {
				continue;
			}

			if ($this->dispatch(deadline: $deadline, daysBefore: $window) === true) {
				$dispatched++;
			}
		}

		return $dispatched;
	}//end dispatchDueReminders()

	/**
	 * Determine the reminder window (one of the reminder days) a deadline falls into today, or null.
	 *
	 * @param array<string,mixed> $deadline The TaxDeadline record.
	 * @param DateTimeInterface $today Reference date.
	 *
	 * @return int|null The matching window in days, or null when no window matches.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-vpb-corporate-tax/tasks.md#task-37
	 */
	public function reminderWindow(array $deadline, DateTimeInterface $today): ?int {
		$deadlineDate = (string)($deadline['deadlineDate'] ?? '');
		if ($deadlineDate === '') {
			return null;
		}

		$due = strtotime($deadlineDate);
		if ($due === false) {
			return null;
		}

		$dueDay = (new DateTimeImmutable('@' . $due))->setTime(0, 0);
		$todayDay = DateTimeImmutable::createFromInterface($today)->setTime(0, 0);
		$diffDays = (int)$todayDay->diff($dueDay)->format('%r%a');

		if (in_array($diffDays, $this->reminderDays(), true) === true) {
			return $diffDays;
		}

		return null;
	}//end reminderWindow()

	/**
	 * The days before a deadline a reminder goes out: what the administrator
	 * set on the admin page, else 7 and 1 (REQ-VPB-013).
	 *
	 * @return array<int,int>
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	private function reminderDays(): array {
		return (new ReminderDays())->fromStored(
			value: $this->appConfig->getValueString(AppIdentity::APP_ID, SettingsService::REMINDER_DAYS_KEY, '')
		);
	}//end reminderDays()

	/**
	 * Emit a notification for one deadline + window via the NC notification manager.
	 *
	 * @param array<string,mixed> $deadline The TaxDeadline record.
	 * @param int $daysBefore The reminder window in days.
	 *
	 * @return bool True when the notification was handed to the manager.
	 */
	private function dispatch(array $deadline, int $daysBefore): bool {
		$objectId = (string)($deadline['@self']['slug'] ?? ($deadline['id'] ?? ''));
		if ($objectId === '') {
			return false;
		}

		try {
			$notification = $this->notificationMgr->createNotification();
			$notification->setApp(AppIdentity::APP_ID)
				->setObject('tax-deadline', $objectId)
				->setSubject(
					'vpb_deadline_reminder',
					[
						'deadlineType' => (string)($deadline['deadlineType'] ?? ''),
						'daysBefore' => $daysBefore,
						'deadlineDate' => (string)($deadline['deadlineDate'] ?? ''),
					]
				)
				->setDateTime(new DateTime());
			$this->notificationMgr->notify($notification);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'TaxNotificationService: failed to dispatch deadline reminder',
				['objectId' => $objectId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try

		return true;
	}//end dispatch()

	/**
	 * Fetch deadlines that are still open (pending or submitted).
	 *
	 * @return array<int,array<string,mixed>> Open TaxDeadline records.
	 */
	private function fetchPendingDeadlines(): array {
		$deadlines = ObjectRows::all(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('TaxDeadline')
			->findAll([]));

		$open = [];
		foreach ($deadlines as $deadline) {
			$status = (string)($deadline['status'] ?? 'pending');
			if ($status === 'pending' || $status === 'submitted') {
				$open[] = $deadline;
			}
		}

		return $open;
	}//end fetchPendingDeadlines()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
