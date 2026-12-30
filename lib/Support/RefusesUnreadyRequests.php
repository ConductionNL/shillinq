<?php

/**
 * RefusesUnreadyRequests (the refusal for a request that cannot be looked up at all).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the controllers that call it
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The refusal for an appointment request that cannot be looked up at all, for a controller
 * that holds `$this->settings` (RegisterLocationInterface).
 */
trait RefusesUnreadyRequests {

	/**
	 * The refusal for a caller or request that cannot act at all, or null.
	 *
	 * @param mixed  $userId        The caller, null when anonymous.
	 * @param string $appointmentId The trimmed appointment id.
	 *
	 * @return JSONResponse|null 401, 400 or 503, or null when the request may go on.
	 */
	private function refusalBeforeLookup(mixed $userId, string $appointmentId): ?JSONResponse {
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($appointmentId === '') {
			return new JSONResponse(['error' => 'appointmentId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->settings->isOpenRegisterAvailable() === false) {
			return new JSONResponse(['error' => 'OpenRegister unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return null;
	}//end refusalBeforeLookup()
}//end trait
