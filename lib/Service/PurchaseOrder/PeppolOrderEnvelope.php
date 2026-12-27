<?php

/**
 * Peppol Order Envelope
 *
 * Who sends an order to whom, and on which day: the buyer's and the
 * supplier's Peppol participant ids (`scheme:identifier`) and the issue date
 * that {@see PeppolBisOrderMapper} writes around a purchase order.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\PurchaseOrder
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\PurchaseOrder;

/**
 * The parties and date of one Peppol order.
 */
final class PeppolOrderEnvelope {
	/**
	 * Construct the envelope.
	 *
	 * @param string $buyerParticipantId    Buyer Peppol participant id (`scheme:identifier`).
	 * @param string $supplierParticipantId Supplier Peppol participant id (`scheme:identifier`).
	 * @param string $issueDate             ISO date (Y-m-d) the order is issued.
	 */
	public function __construct(
		public readonly string $buyerParticipantId,
		public readonly string $supplierParticipantId,
		public readonly string $issueDate,
	) {
	}//end __construct()
}//end class
