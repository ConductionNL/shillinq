<?php

/**
 * Shillinq BookingType
 *
 * The seven booking types and the side each fixes (REQ-LBT-001, design D1).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * A booking type: which side its main ledger and its lines take.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Pure value helpers (sides, VAT split) with no state to inject.
 */
enum BookingType: int {
	case InvoiceReceived = 1;
	case InvoiceSent     = 2;
	case PaymentReceived = 3;
	case PaymentSent     = 4;
	case MoneyReceived   = 5;
	case MoneySpent      = 6;
	case Memorial        = 7;

	/**
	 * The side of the main ledger, or null for a memorial (no main ledger).
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function mainSide(): ?string {
		return match ($this) {
			self::InvoiceReceived, self::PaymentSent, self::MoneySpent => JournalBalance::CREDIT,
			self::InvoiceSent, self::PaymentReceived, self::MoneyReceived => JournalBalance::DEBIT,
			self::Memorial => null,
		};
	}//end mainSide()

	/**
	 * The side of the lines, or null for a memorial (each line its own side).
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function lineSide(): ?string {
		$main = $this->mainSide();
		if ($main === null) {
			return null;
		}

		return JournalBalance::opposite(side: $main);
	}//end lineSide()

	/**
	 * Whether the lines carry VAT: a payment settles an open item and carries none.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function carriesVat(): bool {
		return ($this !== self::PaymentReceived && $this !== self::PaymentSent);
	}//end carriesVat()
}//end enum
