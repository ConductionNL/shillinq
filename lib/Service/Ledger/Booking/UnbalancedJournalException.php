<?php

/**
 * Shillinq UnbalancedJournalException
 *
 * Raised when a journal entry's debit total differs from its credit total (REQ-LBT-003).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use RuntimeException;

/**
 * A journal entry that does not balance; it is refused, not stored.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
class UnbalancedJournalException extends RuntimeException {

	/**
	 * Name both totals, in cents.
	 *
	 * @param int $debit  The debit total in cents.
	 * @param int $credit The credit total in cents.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function __construct(
		public readonly int $debit,
		public readonly int $credit,
	) {
		parent::__construct(
			message: sprintf('Journal entry does not balance: debit %d cents, credit %d cents.', $debit, $credit)
		);
	}//end __construct()
}//end class
