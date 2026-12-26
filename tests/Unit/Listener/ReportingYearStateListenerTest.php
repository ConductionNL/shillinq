<?php

/**
 * Tests for ReportingYearStateListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\ReportingYearStateListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReportingYearStateListener.
 */
final class ReportingYearStateListenerTest extends TestCase {

	/**
	 * An app config whose `fiscalYear` setting holds this value.
	 *
	 * @param string $stored The stored value, '' for none.
	 *
	 * @return IAppConfig The config.
	 */
	private function appConfig(string $stored): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($app === 'shillinq' && $key === 'fiscalYear') ? $stored : $default
		);
		return $config;
	}//end appConfig()

	/**
	 * Run the listener for one page render and collect the lazy state it provided, resolved.
	 *
	 * @param string $app      The app whose page renders.
	 * @param bool   $loggedIn Whether the page is a logged-in one.
	 * @param string $stored   The stored reporting year.
	 *
	 * @return array<string, mixed> The provided state.
	 */
	private function provided(string $app, bool $loggedIn, string $stored): array {
		$provided     = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$provided): void {
				$provided[$key] = $data();
			}
		);
		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		(new ReportingYearStateListener($initialState, $this->appConfig(stored: $stored)))->handle($event);
		return $provided;
	}//end provided()

	/**
	 * A set reporting year is the year the page carries.
	 *
	 * @return void
	 */
	public function testTheConfiguredYearIsCarried(): void {
		$this->assertSame(
			['config' => ['fiscalYear' => '2026']],
			$this->provided(app: 'shillinq', loggedIn: true, stored: '2026')
		);
	}//end testTheConfiguredYearIsCarried()

	/**
	 * With no setting, or one that is not a year, the current calendar year is carried.
	 *
	 * @return void
	 */
	public function testNoSettingFallsBackToTheCalendarYear(): void {
		$now = date('Y');
		$this->assertSame(['config' => ['fiscalYear' => $now]], $this->provided(app: 'shillinq', loggedIn: true, stored: ''));
		$this->assertSame(['config' => ['fiscalYear' => $now]], $this->provided(app: 'shillinq', loggedIn: true, stored: 'last year'));
	}//end testNoSettingFallsBackToTheCalendarYear()

	/**
	 * Another app's page, a public page and another event get nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesAndEventsGetNothing(): void {
		$this->assertSame([], $this->provided(app: 'files', loggedIn: true, stored: '2026'));
		$this->assertSame([], $this->provided(app: 'shillinq', loggedIn: false, stored: '2026'));

		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->never())->method('provideLazyInitialState');
		(new ReportingYearStateListener($initialState, $this->appConfig(stored: '2026')))->handle(new Event());
	}//end testOtherPagesAndEventsGetNothing()
}//end class
