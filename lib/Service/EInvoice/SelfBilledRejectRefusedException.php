<?php

/**
 * Self-billed Reject Refused Exception
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A reason the review refuses to reject a self-billed invoice. Its message is
 * written for the bookkeeper and its slug is stable, so the controller may
 * answer both; any other exception is logged and answered generically.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

use RuntimeException;

/**
 * A refused rejection with its stable slug.
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 */
final class SelfBilledRejectRefusedException extends RuntimeException {

	/**
	 * Slug for a missing or inaccessible invoice.
	 */
	public const NOT_FOUND = 'self-billed-invoice-not-found';

	/**
	 * Constructor.
	 *
	 * @param string $slug    The stable, machine-readable reason.
	 * @param string $message The reason, written for the bookkeeper.
	 */
	public function __construct(
		public readonly string $slug,
		string $message,
	) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * Whether the refusal means the invoice is not there for this caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
	 */
	public function isNotFound(): bool {
		return $this->slug === self::NOT_FOUND;
	}//end isNotFound()
}//end class
