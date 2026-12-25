<?php

/**
 * Tests for WalkthroughStateListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Controller\PreferencesController;
use OCA\Shillinq\Listener\WalkthroughStateListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WalkthroughStateListener.
 */
final class WalkthroughStateListenerTest extends TestCase {

	/**
	 * A config holding these stored values, keyed as the preferences endpoint stores them (no prefix).
	 *
	 * @param array<string, string> $stored Stored value per key.
	 *
	 * @return IConfig The config.
	 */
	private function config(array $stored): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, mixed $default=''): string => ($app === 'shillinq' && $uid === 'boekhouder') ? ($stored[$key] ?? '') : ''
		);
		$config->method('getUserKeys')->willReturnCallback(
			static fn (string $uid, string $app): array => ($app === 'shillinq' && $uid === 'boekhouder') ? array_keys($stored) : []
		);
		return $config;
	}//end config()

	/**
	 * A session for this user, or none.
	 *
	 * @param bool $signedIn Whether someone is signed in.
	 *
	 * @return IUserSession The session.
	 */
	private function session(bool $signedIn): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($signedIn === false) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('boekhouder');
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * Run the listener for one page render and collect the lazy state it provided, resolved.
	 *
	 * @param string $app      The app whose page renders.
	 * @param bool   $loggedIn Whether the page is a logged-in one.
	 * @param array<string, string> $stored Stored preference values.
	 *
	 * @return array<string, mixed> The provided state.
	 */
	private function provided(string $app, bool $loggedIn, array $stored): array {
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

		(new WalkthroughStateListener($initialState, $this->config($stored), $this->session(signedIn: true)))->handle($event);
		return $provided;
	}//end provided()

	/**
	 * Shillinq's own page carries both preferences; unset is null.
	 *
	 * @return void
	 */
	public function testShillinqsPageCarriesThePreferences(): void {
		$this->assertEquals(
			[
				'walkthrough_preferences' => ['seen' => '2', 'progress' => null],
				'user_preferences'        => ['values' => (object) ['walkthroughcompletedversion' => '2']],
			],
			$this->provided(app: 'shillinq', loggedIn: true, stored: ['walkthroughcompletedversion' => '2'])
		);
	}//end testShillinqsPageCarriesThePreferences()

	/**
	 * Another app's page and a public page get nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesGetNothing(): void {
		$this->assertSame([], $this->provided(app: 'files', loggedIn: true, stored: []));
		$this->assertSame([], $this->provided(app: 'shillinq', loggedIn: false, stored: []));
	}//end testOtherPagesGetNothing()

	/**
	 * An unrelated event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->never())->method('provideLazyInitialState');
		(new WalkthroughStateListener($initialState, $this->config([]), $this->session(signedIn: true)))->handle(new Event());
	}//end testAnotherEventIsIgnored()

	/**
	 * With nobody signed in the page carries nothing, so the shell asks as before.
	 *
	 * @return void
	 */
	public function testNoUserCarriesNothing(): void {
		$listener = new WalkthroughStateListener($this->createMock(IInitialState::class), $this->config([]), $this->session(signedIn: false));
		$this->assertNull($listener->preferences());
	}//end testNoUserCarriesNothing()

	/**
	 * The carried values are exactly what GET /api/preferences/{key} answers for the same stored data.
	 *
	 * @return void
	 */
	public function testTheValuesMatchThePreferencesEndpoint(): void {
		$stored   = ['walkthroughcompletedversion' => '0.3.1', 'walkthroughcompletedversion-progress' => '{"tour":"main","step":4}'];
		$config   = $this->config($stored);
		$session  = $this->session(signedIn: true);
		$endpoint = new PreferencesController($this->createMock(IRequest::class), $config, $session);
		$listener = new WalkthroughStateListener($this->createMock(IInitialState::class), $config, $session);

		$this->assertSame(
			[
				'seen'     => $endpoint->getPreference(WalkthroughStateListener::WALKTHROUGH_KEY)->getData()['value'],
				'progress' => $endpoint->getPreference(WalkthroughStateListener::WALKTHROUGH_KEY.'-progress')->getData()['value'],
			],
			$listener->preferences()
		);
		$this->assertSame(['seen' => '0.3.1', 'progress' => '{"tour":"main","step":4}'], $listener->preferences());
	}//end testTheValuesMatchThePreferencesEndpoint()

	/**
	 * Every stored preference the endpoint can address travels as user_preferences; the rest and empty ones do not.
	 *
	 * @return void
	 */
	public function testEveryAddressablePreferenceTravelsAsUserPreferences(): void {
		$stored   = ['cnsavedviewmenu' => '{"views":[]}', 'columnscontacts' => '["name"]', 'emptyone' => '', 'Has_Odd.Chars' => 'x'];
		$listener = new WalkthroughStateListener($this->createMock(IInitialState::class), $this->config($stored), $this->session(signedIn: true));
		$this->assertEquals(
			['values' => (object) ['cnsavedviewmenu' => '{"views":[]}', 'columnscontacts' => '["name"]']],
			$listener->userPreferences()
		);
	}//end testEveryAddressablePreferenceTravelsAsUserPreferences()

	/**
	 * Nothing stored still carries a JSON object; nobody signed in carries nothing.
	 *
	 * @return void
	 */
	public function testEmptyObjectWhenNothingStoredAndNullWithoutUser(): void {
		$listener = new WalkthroughStateListener($this->createMock(IInitialState::class), $this->config([]), $this->session(signedIn: true));
		$this->assertSame('{}', json_encode($listener->userPreferences()['values']));
		$anonymous = new WalkthroughStateListener($this->createMock(IInitialState::class), $this->config([]), $this->session(signedIn: false));
		$this->assertNull($anonymous->userPreferences());
	}//end testEmptyObjectWhenNothingStoredAndNullWithoutUser()

	/**
	 * The key is the manifest's walkthrough completion key.
	 *
	 * @return void
	 */
	public function testTheKeyIsTheManifestsCompletionKey(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__.'/../../../src/manifest.json'), true);
		$this->assertSame($manifest['walkthrough']['completionConfigKey'], WalkthroughStateListener::WALKTHROUGH_KEY);
	}//end testTheKeyIsTheManifestsCompletionKey()
}//end class
