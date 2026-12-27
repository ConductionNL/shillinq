<?php

/**
 * Contract of PurchaseOrderAcknowledgementService
 *
 * What a portal controller calls to acknowledge a purchase order for a supplier.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Contract of PurchaseOrderAcknowledgementService.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
interface PurchaseOrderAcknowledgementServiceInterface {

	/**
	 * The order is acknowledged now.
	 *
	 * @var string
	 */
	public const ACKNOWLEDGED = 'acknowledged';

	/**
	 * Not an order of this supplier, or not a supplier subject.
	 *
	 * @var string
	 */
	public const FORBIDDEN = 'forbidden';

	/**
	 * The supplier's own order, but not in state `sent` or already acknowledged.
	 *
	 * @var string
	 */
	public const NOT_ACKNOWLEDGEABLE = 'not_acknowledgeable';

	/**
	 * OpenRegister failed.
	 *
	 * @var string
	 */
	public const DOWNSTREAM_ERROR = 'downstream_error';

	/**
	 * Acknowledge an issued purchase order for the supplier the assertion proves.
	 *
	 * @param array<string, mixed> $claims  The verified portal claims.
	 * @param string               $orderId The purchase order's id.
	 *
	 * @return string One of the constants above.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function acknowledge(array $claims, string $orderId): string;
}//end interface
