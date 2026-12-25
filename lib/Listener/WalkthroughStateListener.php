<?php

/**
 * Walkthrough State Listener
 *
 * Hands shillinq's own page the two walkthrough preferences the shell reads
 * on every page, so that page's boot burst loses two requests.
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

use OCA\Shillinq\Kernel\AppIdentity;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use OCP\IUserSession;

/**
 * Provides `walkthrough_preferences` when shillinq's own logged-in page renders.
 *
 * The page is OpenRegister's AppHost GenericDashboardController, so the
 * state comes from this render listener. nextcloud-vue's CnAppRoot reads
 * `walkthrough_preferences` (`{seen, progress}`, each the stored value or
 * null) before it asks `GET /api/preferences/{key}` for them; carried here,
 * those two requests leave every page's boot burst (filinq#2644,
 * learniq#3047). The values are the user values that endpoint
 * answers, under its stored key spelling (lower case, only a-z, 0-9 and `-`).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
 */
class WalkthroughStateListener implements IEventListener {

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state of the page.
	 * @param IConfig       $config       Holds the per-user preferences.
	 * @param IUserSession  $userSession  Names the caller.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IConfig $config,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Provide the preferences, lazily, on shillinq's own logged-in page only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 */
	public function handle(Event $event): void {
		if ($this->isShillinqPage(event: $event) === false) {
			return;
		}

		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): ?array => $this->preferences());
		$this->initialState->provideLazyInitialState('user_preferences', fn (): ?array => $this->userPreferences());
	}//end handle()

	/**
	 * Whether the event renders shillinq's own page for a signed-in user.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool True on shillinq's logged-in page.
	 */
	private function isShillinqPage(Event $event): bool {
		return ($event instanceof BeforeTemplateRenderedEvent)
			&& $event->isLoggedIn() === true
			&& $event->getResponse()->getApp() === AppIdentity::APP_ID;
	}//end isShillinqPage()

	/**
	 * One stored user value when its key is addressable by the endpoint and set.
	 *
	 * @param string $uid The user id.
	 * @param string $key The stored key.
	 *
	 * @return string|null The value, or null when the key is not carried or empty.
	 */
	private function carriedValue(string $uid, string $key): ?string {
		if (preg_match(pattern: '/^[a-z0-9-]{1,64}$/', subject: $key) !== 1) {
			return null;
		}

		$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $key, default: '');
		if ($value === '') {
			return null;
		}

		return $value;
	}//end carriedValue()

	/**
	 * Every preference the signed-in user stored, in the shape nextcloud-vue reads from the page, or null.
	 *
	 * `{values: {<stored key>: <value>}}`, each key as `GET /api/preferences/{key}`
	 * answers it (this app stores them without a prefix; only keys the endpoint can
	 * address, lower case a-z, 0-9 and `-`, are carried); a key never set is absent,
	 * which reads as `{value: null}`. `values` is always a JSON object, an empty one
	 * too, since the library answers only from a carried object (saved views, list
	 * columns).
	 *
	 * @return array{values: object}|null The carried preferences, or null with no user.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 */
	public function userPreferences(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$values = [];
		foreach ($this->config->getUserKeys(userId: $user->getUID(), appName: AppIdentity::APP_ID) as $key) {
			$value = $this->carriedValue(uid: $user->getUID(), key: $key);
			if ($value !== null) {
				$values[$key] = $value;
			}
		}

		return ['values' => (object) $values];
	}//end userPreferences()

	/**
	 * The two stored walkthrough preferences, `{seen, progress}`, or null with no user.
	 *
	 * @return array{seen: string|null, progress: string|null}|null The preferences, or null.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 */
	public function preferences(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$read = function (string $key) use ($user): ?string {
			$stored = (string)preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key));
			$value  = $this->config->getUserValue(
				userId: $user->getUID(),
				appName: AppIdentity::APP_ID,
				key: $stored,
				default: ''
			);
			if ($value === '') {
				return null;
			}

			return $value;
		};

		return [
			'seen'     => $read(self::WALKTHROUGH_KEY),
			'progress' => $read(self::WALKTHROUGH_KEY.'-progress'),
		];
	}//end preferences()
}//end class
