<?php

/**
 * Payment Controls Registration
 *
 * Wires the pre-save listener that locks an approved payment run.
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
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener\Registration;

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Listener\LinkedObjectsLockListener;
use OCA\Shillinq\Listener\PaymentBlockReleaseListener;
use OCA\Shillinq\Listener\PaymentRunLineLockListener;
use OCA\Shillinq\Listener\VsoLockedProfitAttributionListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the payment controls, and the lock on a VSO-locked profit attribution.
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.1
 */
final class PaymentControlsRegistration {

	/**
	 * Register the listener.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.1
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: PaymentRunLineLockListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: LinkedObjectsLockListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: PaymentBlockReleaseListener::class);
		// A profit attribution of a VSO-locked year cannot be amended (REQ-IBA-008).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: VsoLockedProfitAttributionListener::class);
	}//end register()
}//end class
