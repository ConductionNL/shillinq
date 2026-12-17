<?php

/**
 * Shillinq PreferencesController.
 *
 * Generic per-user key/value preferences, backed by Nextcloud IConfig
 * user values. Used by shared @conduction/nextcloud-vue widgets (e.g.
 * CnSupportDialog's "seen" flag) that need to persist a small per-user
 * UI flag cross-device without a bespoke endpoint per feature.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/shillinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Per-user preferences controller.
 *
 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
 */
class PreferencesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IConfig $config The Nextcloud config (user values).
	 * @param IUserSession $userSession The user session.
	 */
	public function __construct(
		IRequest $request,
		private readonly IConfig $config,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Read a per-user preference value.
	 *
	 * JUSTIFY (security-endpoint-guards REQ-001): intentionally reachable by
	 * any authenticated user with no per-object/administration check. This
	 * endpoint is keyed ENTIRELY by `$user->getUID()` — the authenticated
	 * caller's own uid, resolved server-side from the session — for both the
	 * read (`getUserValue()`) and the write (`setUserValue()`/
	 * `deleteUserValue()`) below. The request supplies only a free-text
	 * preference `key`, never a target user id or object id, and
	 * `sanitizeKey()` restricts that key to `[a-z0-9-]{1,64}`. There is no
	 * cross-user or cross-administration object here for an IDOR to reach —
	 * a caller can only ever read/write their own IConfig values.
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 * @spec openspec/changes/security-endpoint-guards/specs/security-endpoint-guards/spec.md#req-001
	 * @e2e exclude API-only endpoint, no UI surface (security-endpoint-guards)
	 *
	 * @no-admin-idor-exempt No object is addressed. The read is keyed by the
	 * session user's own uid, and the only request input is a key restricted to
	 * [a-z0-9-]{1,64}, so another user's or tenant's data cannot be reached.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function getPreference(string $key): JSONResponse {
		$caller = $this->caller(key: $key);
		if ($caller instanceof JSONResponse) {
			return $caller;
		}

		[$user, $safeKey] = $caller;

		$value = $this->config->getUserValue(
			userId: $user->getUID(),
			appName: AppIdentity::APP_ID,
			key: $safeKey,
			default: ''
		);

		return new JSONResponse(data: ['key' => $safeKey, 'value' => self::storedOrNull(value: $value)]);
	}//end getPreference()

	/**
	 * Write a per-user preference value. An empty value clears it.
	 *
	 * JUSTIFY (security-endpoint-guards REQ-001): same reasoning as
	 * {@see getPreference()} — `setUserValue()`/`deleteUserValue()` below are
	 * keyed exclusively by `$user->getUID()` (the authenticated caller's own
	 * uid). No request parameter names a target user or object; a caller can
	 * only ever write their own preference value. No per-object/
	 * administration check applies.
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 * @param string $value The value to store (empty string clears it).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-mechanical-boilerplate-served-by-apphost-generics
	 * @spec openspec/changes/security-endpoint-guards/specs/security-endpoint-guards/spec.md#req-001
	 * @e2e exclude API-only endpoint, no UI surface (security-endpoint-guards)
	 *
	 * @no-admin-idor-exempt No object is addressed. The write is keyed by the
	 * session user's own uid, and the only request input is a key restricted to
	 * [a-z0-9-]{1,64}, so another user's or tenant's data cannot be written.
	 *
	 * @NoAdminRequired
	 */
	public function setPreference(string $key, string $value = ''): JSONResponse {
		$caller = $this->caller(key: $key);
		if ($caller instanceof JSONResponse) {
			return $caller;
		}

		return $this->savedPreference(caller: $caller, value: $value);
	}//end setPreference()

	/**
	 * Store the caller's value for the key, or delete it when the value is empty.
	 *
	 * @param array{0:IUser,1:string} $caller The user and the canonical key.
	 * @param string                  $value  The value to store.
	 *
	 * @return JSONResponse
	 */
	private function savedPreference(array $caller, string $value): JSONResponse {
		if ($value === '') {
			return $this->clearedPreference(caller: $caller);
		}

		[$user, $safeKey] = $caller;
		$this->config->setUserValue(
			userId: $user->getUID(),
			appName: AppIdentity::APP_ID,
			key: $safeKey,
			value: $value
		);

		return new JSONResponse(data: ['key' => $safeKey, 'value' => $value]);
	}//end savedPreference()

	/**
	 * The logged-in user and the canonical key, or the 401 or the 400.
	 *
	 * @param string $key The raw key.
	 *
	 * @return array{0:IUser,1:string}|JSONResponse
	 */
	private function caller(string $key): array|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$keyResult = $this->sanitizeKey(key: $key);
		if ($keyResult['error'] !== null) {
			return new JSONResponse(data: ['message' => $keyResult['error']], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return [$user, $keyResult['key']];
	}//end caller()

	/**
	 * Delete the caller's value for the key and answer null.
	 *
	 * @param array{0:IUser,1:string} $caller The user and the canonical key.
	 *
	 * @return JSONResponse
	 */
	private function clearedPreference(array $caller): JSONResponse {
		[$user, $safeKey] = $caller;
		$this->config->deleteUserValue(
			userId: $user->getUID(),
			appName: AppIdentity::APP_ID,
			key: $safeKey
		);

		return new JSONResponse(data: ['key' => $safeKey, 'value' => null]);
	}//end clearedPreference()

	/**
	 * The stored value, or null when it is blank.
	 *
	 * @param string $value The stored value.
	 *
	 * @return string|null
	 */
	private static function storedOrNull(string $value): string|null {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end storedOrNull()

	/**
	 * Restrict keys to a safe charset and enforce a 64-character limit.
	 *
	 * Keys are restricted to lowercase alphanumeric characters and hyphens so
	 * callers cannot reach arbitrary IConfig user values. Keys exceeding 64
	 * characters are rejected (400) rather than silently truncated, making the
	 * API contract explicit and avoiding hard-to-debug key collisions.
	 *
	 * @param string $key The raw key.
	 *
	 * @return array{key: string, error: string|null} `key` is the canonical key;
	 *                                                `error` is non-null when the key is invalid (empty or too long).
	 */
	private function sanitizeKey(string $key): array {
		$safe = (string)preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key));

		if ($safe === '') {
			return ['key' => '', 'error' => 'Invalid key: must contain at least one alphanumeric character or hyphen.'];
		}

		if (strlen($safe) > 64) {
			return [
				'key' => '',
				'error' => 'Key too long: maximum 64 characters (after stripping non-alphanumeric characters).',
			];
		}

		return ['key' => $safe, 'error' => null];
	}//end sanitizeKey()
}//end class
