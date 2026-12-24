<?php

/**
 * Setup Status State Listener
 *
 * Hands shillinq's own page the setup status an administrator's shell
 * would otherwise request, so that page's boot burst loses one request.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\Shillinq\Controller\SetupController;
use OCA\Shillinq\Kernel\AppIdentity;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Provides `setup_status` when shillinq's own logged-in page renders.
 *
 * The page is OpenRegister's AppHost GenericDashboardController, so the state
 * comes from this render listener. nextcloud-vue's `useSetupStatus` reads
 * `setup_status` before it asks `GET /api/setup/status`; for a full
 * administrator the page carries the document that endpoint answers, so the
 * request leaves every page's boot burst (opencatalogi#3154, decidiq#3178).
 * Anyone else, a delegated admin included, gets null and the shell asks the
 * endpoint, which decides. The setup controller is resolved only when the
 * template renders.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
 */
class SetupStatusStateListener implements IEventListener {

	/**
	 * The initial state key nextcloud-vue's useSetupStatus reads.
	 *
	 * @var string
	 */
	public const STATE_KEY = 'setup_status';

	/**
	 * Constructor.
	 *
	 * @param IInitialState      $initialState The initial state of the page.
	 * @param IUserSession       $userSession  Names the caller.
	 * @param IGroupManager      $groupManager Tells an administrator from anyone else.
	 * @param ContainerInterface $container    Resolves the setup controller when the page renders.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Provide the status, lazily, on shillinq's own logged-in page only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 */
	public function handle(Event $event): void {
		if (($event instanceof BeforeTemplateRenderedEvent) === false
			|| $event->isLoggedIn() === false
			|| $event->getResponse()->getApp() !== AppIdentity::APP_ID
		) {
			return;
		}

		$this->initialState->provideLazyInitialState(self::STATE_KEY, fn (): ?array => $this->payload());
	}//end handle()

	/**
	 * The document `GET /api/setup/status` answers an administrator, or null for anyone else or on failure.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 */
	private function payload(): ?array {
		try {
			$user = $this->userSession->getUser();
			if ($user === null || $this->groupManager->isAdmin($user->getUID()) !== true) {
				return null;
			}

			$response = $this->container->get(SetupController::class)->status();
		} catch (Throwable) {
			return null;
		}

		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end payload()
}//end class
