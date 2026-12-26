<?php

/**
 * Provides the `config` initial state, with the year Shillinq reports on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Listener
 * @package   OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.app
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\AppIdentity;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;

/**
 * Carries `config` (`{fiscalYear}`) on Shillinq's own logged-in page.
 *
 * The shell hands it to every manifest page as `cnAppConfig`, so a filter
 * written as `@config.fiscalYear` counts the year an administrator set the
 * app to report on (the `fiscalYear` app setting), and the current calendar
 * year while none is set. In January that keeps the dashboard on the year being closed.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
 */
class ReportingYearStateListener implements IEventListener {

	/**
	 * The app setting that holds the reporting year.
	 *
	 * @var string
	 */
	public const SETTING = 'fiscalYear';

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state of the page.
	 * @param IAppConfig    $appConfig    Holds the app settings.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Provide the config on shillinq's own logged-in page only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
	 */
	public function handle(Event $event): void {
		if (($event instanceof BeforeTemplateRenderedEvent) === false
			|| $event->isLoggedIn() === false
			|| $event->getResponse()->getApp() !== AppIdentity::APP_ID
		) {
			return;
		}

		$this->initialState->provideLazyInitialState('config', fn (): array => $this->config());
	}//end handle()

	/**
	 * The config the manifest pages read.
	 *
	 * @return array{fiscalYear: string} The reporting year, four digits.
	 *
	 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
	 */
	public function config(): array {
		$year = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SETTING, ''));
		if (preg_match('/^\d{4}$/', $year) !== 1) {
			$year = (new DateTimeImmutable())->format('Y');
		}

		return ['fiscalYear' => $year];
	}//end config()
}//end class
