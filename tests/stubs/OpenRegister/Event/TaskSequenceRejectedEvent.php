<?php

/**
 * Minimal TaskSequenceRejectedEvent stub for unit tests. Mirrors the public
 * surface of OCA\OpenRegister\Event\TaskSequenceRejectedEvent; the sequence
 * and the task are plain objects here (the real ones are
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
 * Stub for OCA\OpenRegister\Event\TaskSequenceRejectedEvent.
 */
class TaskSequenceRejectedEvent extends Event {

	/**
	 * @param object $sequence The closed sequence.
	 * @param object $task     The task that rejected it.
	 */
	public function __construct(
		private readonly object $sequence,
		private readonly object $task,
	) {
		parent::__construct();
	}

	public function getSequence(): object {
		return $this->sequence;
	}

	public function getTask(): object {
		return $this->task;
	}
}
