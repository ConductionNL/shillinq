<?php

/**
 * Post Lease Transition Action
 *
 * Runs on the LeaseTransition `run` transition: moves the active leases onto IFRS 16 and posts the opening entries.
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
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Service\LeaseTransitionPosting;

/**
 * The `run` transition's executor.
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
class PostLeaseTransitionAction implements LifecycleActionInterface {

	/**
	 * Constructor.
	 *
	 * @param LeaseTransitionPosting $posting Computes and posts the transition.
	 */
	public function __construct(
		private readonly LeaseTransitionPosting $posting,
	) {
	}//end __construct()

	/**
	 * Post the transition and return the record with its totals and journal entry.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the LeaseTransition record.
	 *
	 * @return array<string,mixed> The record to save.
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		return $this->posting->post(transition: $context->objectData);

	}//end execute()
}//end class
