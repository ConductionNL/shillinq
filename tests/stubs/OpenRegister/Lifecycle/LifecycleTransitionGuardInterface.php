<?php

/**
 * Minimal test stub mirroring OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface.
 *
 * Mirrors openregister/lib/Lifecycle/LifecycleTransitionGuardInterface.php: a guard that
 * judges a transition with the stored object as well as the incoming data.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

interface LifecycleTransitionGuardInterface extends LifecycleGuardInterface {
	public function checkTransition(LifecycleGuardContext $context): GuardResult;
}//end interface
