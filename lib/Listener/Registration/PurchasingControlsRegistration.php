<?php

/**
 * Purchasing Controls Registration
 *
 * Wires the pre-save listener that keeps a purchase order's approval chain in
 * the hands of the approval service.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener\Registration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener\Registration;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Listener\ApprovalDecisionActivityListener;
use OCA\Shillinq\Listener\PurchaseOrderDecisionLockListener;
use OCA\Shillinq\Listener\SupplierInvoiceApBindingLockListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the purchasing controls.
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.4
 */
final class PurchasingControlsRegistration {

	/**
	 * Register the listeners.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.4
	 */
	public function register(IRegistrationContext $context): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: PurchaseOrderDecisionLockListener::class);
		}

		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: SupplierInvoiceApBindingLockListener::class);

		// A closed approval chain becomes an approved or rejected Activity entry (REQ-RAP-006).
		// The events are named as strings: their classes only exist once OpenRegister does.
		foreach ([ApprovalDecisionActivityListener::COMPLETED_EVENT, ApprovalDecisionActivityListener::REJECTED_EVENT] as $event) {
			$context->registerEventListener(event: $event, listener: ApprovalDecisionActivityListener::class);
		}
	}//end register()
}//end class
