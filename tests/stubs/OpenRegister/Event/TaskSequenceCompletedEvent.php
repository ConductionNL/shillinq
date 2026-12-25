<?php

/**
 * Minimal TaskSequenceCompletedEvent stub for unit tests. Mirrors the public
 * surface of OCA\OpenRegister\Event\TaskSequenceCompletedEvent; the sequence
 * and the final task are plain objects here (the real ones are
 * OCA\OpenRegister\Db\TaskSequence and Task, read through their getters).
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Stub for OCA\OpenRegister\Event\TaskSequenceCompletedEvent.
 */
class TaskSequenceCompletedEvent extends Event {

	/**
	 * @param object      $sequence        The closed sequence.
	 * @param object      $finalTask       The task that closed it.
	 * @param string|null $decider         Who decided the last step.
	 * @param string      $statusOnApprove The status the anchor takes.
	 */
	public function __construct(
		private readonly object $sequence,
		private readonly object $finalTask,
		private readonly ?string $decider,
		private readonly string $statusOnApprove='',
	) {
		parent::__construct();
	}

	public function getSequence(): object {
		return $this->sequence;
	}

	public function getFinalTask(): object {
		return $this->finalTask;
	}

	public function getDecider(): ?string {
		return $this->decider;
	}

	public function getStatusOnApprove(): string {
		return $this->statusOnApprove;
	}
}
