<?php

/**
 * Invoice Batch Refused Exception
 *
 * An invoice batch the service refuses for a reason the caller can fix: no
 * charge, an invalid date, a batch reference that is taken or malformed. Its
 * message is written for the caller and its slug is stable, so the
 * controller may answer both; any other exception is logged and answered
 * generically. It extends InvalidArgumentException so earlier callers that
 * catch that still do.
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
 * A refused invoice batch with its stable slug.
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 */
final class InvoiceBatchRefusedException extends InvalidArgumentException {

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
