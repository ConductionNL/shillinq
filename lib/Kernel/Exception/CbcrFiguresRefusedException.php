<?php

/**
 * Cbcr Figures Refused Exception
 *
 * Country-by-country figures the entered-figures service refuses: an entity
 * that keeps its books in Shillinq, an unknown or repeated figure, a value
 * that is not a number or a currency that is not a code. Its message is
 * written for the caller and its slug is stable, so the controller may
 * answer both; any other exception is logged and answered generically. It
 * extends InvalidArgumentException so earlier callers that catch that still
 * do.
 *
 * @category Exception
 * @package  OCA\Shillinq\Kernel\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Exception;

use InvalidArgumentException;

/**
 * A refusal with its stable slug.
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 */
final class CbcrFiguresRefusedException extends InvalidArgumentException {

	/**
	 * Constructor.
	 *
	 * @param string $slug    The stable, machine-readable reason.
	 * @param string $message The reason, written for the caller.
	 */
	public function __construct(
		public readonly string $slug,
		string $message,
	) {
		parent::__construct(message: $message);
	}//end __construct()
}//end class
