<?php

/**
 * Financial Document Action Refused Exception
 *
 * An act on a financial document that was refused before anything was
 * written, with the HTTP status the controller answers with.
 *
 * @category Service
 * @package  OCA\Shillinq\Kernel\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Exception;

use DomainException;

/**
 * A refused act and its status.
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
 */
class FinancialDocumentActionRefusedException extends DomainException {
	/**
	 * Constructor.
	 *
	 * @param string $message Why, in words the panel shows.
	 * @param int $status The HTTP status: 400, 403, 404 or 409.
	 * @param string $slug A stable, machine-readable name for the refusal.
	 */
	public function __construct(
		string $message,
		private readonly int $status,
		private readonly string $slug = 'financial-document-action-refused',
	) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * The HTTP status the refusal answers with.
	 *
	 * @return int The status.
	 *
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003)
	 */
	public function getStatus(): int {
		return $this->status;
	}//end getStatus()

	/**
	 * The stable, machine-readable name of the refusal, answered as `error`.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
	 */
	public function getSlug(): string {
		return $this->slug;
	}//end getSlug()
}//end class
