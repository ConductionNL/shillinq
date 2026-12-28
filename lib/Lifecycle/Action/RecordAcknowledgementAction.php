<?php

/**
 * Record Acknowledgement Action
 *
 * Stamps a purchase order with the moment and the supplier of its acknowledgement.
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

namespace OCA\Shillinq\Lifecycle\Action;

use DateTimeInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Lifecycle\PurchaseOrderAcknowledgementRule;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;

/**
 * Writes acknowledgedAt and keeps the acknowledging supplier on the order; refuses an order the rule refuses.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
class RecordAcknowledgementAction implements LifecycleActionInterface {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The clock.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function __construct(
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Stamp the order; the supplier id arrives as the transition input.
	 *
	 * @param LifecycleActionContext $context The transition context.
	 *
	 * @return array<string, mixed> The order data with the stamps set.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$objectData = $context->objectData;

		$refusal = (new PurchaseOrderAcknowledgementRule())->refusal(order: $objectData);
		if ($refusal !== null) {
			throw new RuntimeException($refusal);
		}

		$objectData['acknowledgedAt'] = $this->time->getDateTime()->format(DateTimeInterface::ATOM);
		$objectData['acknowledgedBySupplierId'] = trim((string)($objectData['acknowledgedBySupplierId'] ?? ''));

		return $objectData;
	}//end execute()
}//end class
