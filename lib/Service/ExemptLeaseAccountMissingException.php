<?php

/**
 * Exempt Lease Account Missing Exception
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Raised when an exempt lease is posted in an administration that has no
 * account for its expense subtype (REQ-LE-006). The message tells the
 * operator which account to create.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use RuntimeException;

/**
 * No account carries the exempt-lease expense subtype.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
 */
class ExemptLeaseAccountMissingException extends RuntimeException {

	/**
	 * Build the exception for a missing subtype.
	 *
	 * @param string $subtype The account subtype no account carries.
	 */
	public function __construct(private readonly string $subtype) {
		$label = (string) preg_replace('/-lease-expense$/', ' lease expense', $subtype);
		parent::__construct(
			message: 'GL account for '.$label.' not found. Operator action required: create account in Chart of Accounts'
				.' with `is-lease-account=true`, subtype=`'.$subtype.'`.'
		);
	}//end __construct()

	/**
	 * The subtype no account carries.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-006-exempt-lease-gl-postings-shall-use-dedicated-account-subtypes
	 */
	public function subtype(): string {
		return $this->subtype;
	}//end subtype()
}//end class
