<?php

/**
 * Minimal test stub mirroring OCA\OpenRegister\Lifecycle\LifecycleGuardContext.
 *
 * Mirrors openregister/lib/Lifecycle/LifecycleGuardContext.php: the incoming data, the
 * stored object, the action and the caller of a transition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;

final class LifecycleGuardContext {
	/**
	 * @param array<string,mixed> $object The incoming data.
	 * @param ObjectEntity        $stored The stored object.
	 * @param string              $action The transition.
	 * @param string              $userId The caller.
	 */
	public function __construct(
		public readonly array $object,
		public readonly ObjectEntity $stored,
		public readonly string $action,
		public readonly string $userId,
	) {
	}//end __construct()

	public function uuid(): string {
		return (string)$this->stored->getUuid();
	}//end uuid()

	/**
	 * @return array<string,mixed>
	 */
	public function storedData(): array {
		return ($this->stored->getObject() ?? []);
	}//end storedData()
}//end class
