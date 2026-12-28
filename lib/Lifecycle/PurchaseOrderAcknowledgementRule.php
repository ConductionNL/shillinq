<?php

/**
 * Purchase Order Acknowledgement Rule
 *
 * When an issued purchase order may be acknowledged.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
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

namespace OCA\Shillinq\Lifecycle;

/**
 * An order is acknowledged once, and only while it is issued.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
final class PurchaseOrderAcknowledgementRule {

	public const REFUSAL_ALREADY = 'This purchase order has already been acknowledged.';

	public const REFUSAL_NOT_ISSUED = 'Only an issued purchase order can be acknowledged.';

	/**
	 * The reason an order cannot be acknowledged, or null when it can.
	 *
	 * @param array<string, mixed> $order The purchase order.
	 *
	 * @return string|null The refusal message, or null when the order may be acknowledged.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public static function refusal(array $order): ?string {
		if ((string)($order['statusCode'] ?? '') !== 'sent') {
			return self::REFUSAL_NOT_ISSUED;
		}

		if (trim((string)($order['acknowledgedAt'] ?? '')) !== '') {
			return self::REFUSAL_ALREADY;
		}

		return null;
	}//end refusal()
}//end class
