<?php

/**
 * Minimal NotAuthorizedException stub for unit tests.
 *
 * Same shape as OpenRegister's class: a plain Exception with a default
 * message and a 403 code, thrown when the user lacks the permission.
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;

/**
 * Stub for OCA\OpenRegister\Exception\NotAuthorizedException.
 */
class NotAuthorizedException extends Exception {

	/**
	 * Default message.
	 *
	 * @var string
	 */
	protected $message = 'You are not authorized to perform this action';

	/**
	 * Default HTTP-ish code.
	 *
	 * @var integer
	 */
	protected $code = 403;
}//end class
