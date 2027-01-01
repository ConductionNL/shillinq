<?php

/**
 * Tests for SetupStatusStateListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Controller\SetupController;
use OCA\Shillinq\Listener\SetupStatusStateListener;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * An administrator's own page carries the setup status the shell would request.
 *
 *
 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
 */
#[CoversClass(\OCA\Shillinq\Listener\SetupStatusStateListener::class)]
final class SetupStatusStateListenerTest extends TestCase {

	/**
	 * Run the listener for one page render and collect the lazy state it provided, resolved.
	 *
	 * @param string       $app      The app whose page renders.
	 * @param bool         $loggedIn Whether the page is a logged-in one.
	 * @param bool         $isAdmin  Whether the signed-in user is an administrator.
	 * @param DataResponse $status   What the setup controller answers.
	 * @param bool         $user     Whether anybody is signed in.
	 *
	 * @return array<string, mixed> The provided state.
	 */
	private function provided(string $app, bool $loggedIn, bool $isAdmin, DataResponse $status, bool $user=true): array {
		$provided     = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$provided): void {
				$provided[$key] = $data();
			}
		);

		$signedIn = null;
		if ($user === true) {
			$signedIn = $this->createMock(IUser::class);
			$signedIn->method('getUID')->willReturn('boekhouder');
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$setup = $this->createMock(SetupController::class);
		$setup->method('status')->willReturn($status);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(SetupController::class)->willReturn($setup);

		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		(new SetupStatusStateListener($initialState, $session, $groups, $container))->handle($event);

		return $provided;
	}//end provided()

	/**
	 * An administrator's own page carries the status document.
	 *
	 * @return void
	 */
	public function testAnAdministratorsPageCarriesTheSetupStatus(): void {
		$document = ['version' => 1, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]];

		$this->assertSame(
			['setup_status' => $document],
			$this->provided(app: 'shillinq', loggedIn: true, isAdmin: true, status: new DataResponse($document))
		);
	}//end testAnAdministratorsPageCarriesTheSetupStatus()

	/**
	 * Anyone else, nobody signed in and a failed read carry null: the shell asks the endpoint.
	 *
	 * @return void
	 */
	public function testAnyoneElseOrAFailedReadCarriesNull(): void {
		$ok = new DataResponse(['version' => 1]);

		$this->assertNull($this->provided(app: 'shillinq', loggedIn: true, isAdmin: false, status: $ok)['setup_status']);
		$this->assertNull($this->provided(app: 'shillinq', loggedIn: true, isAdmin: true, status: $ok, user: false)['setup_status']);
		$this->assertNull($this->provided(app: 'shillinq', loggedIn: true, isAdmin: true, status: new DataResponse(['message' => 'no'], 500))['setup_status']);
	}//end testAnyoneElseOrAFailedReadCarriesNull()

	/**
	 * Another app's page, a logged-out page and another event carry nothing.
	 *
	 * @return void
	 */
	public function testOtherRendersCarryNothing(): void {
		$ok = new DataResponse(['version' => 1]);

		$this->assertSame([], $this->provided(app: 'files', loggedIn: true, isAdmin: true, status: $ok));
		$this->assertSame([], $this->provided(app: 'shillinq', loggedIn: false, isAdmin: true, status: $ok));

		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->never())->method('provideLazyInitialState');
		(new SetupStatusStateListener(
			$initialState,
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ContainerInterface::class)
		))->handle(new Event());
	}//end testOtherRendersCarryNothing()
}//end class
