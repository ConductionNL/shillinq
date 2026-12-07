<?php

/**
 * A transition runner double that records each transition and hands it to a callback.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The callback plays the lifecycle: a test that runs `submit` on a VAT return
 * moves the stored row to the state the schema's transition declares.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-mcp-action-tool-surface/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Support;

use Closure;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCP\IUser;

/**
 * Records `[objectId, action]` per run and calls the callback with them.
 */
final class CallbackTransitionRunner implements ObjectTransitionRunnerInterface {

	/**
	 * The transitions run so far, in order.
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	public array $runs = [];

	/**
	 * Constructor.
	 *
	 * @param Closure(string,string):void $onRun Called with the object id and the action.
	 */
	public function __construct(
		private readonly Closure $onRun,
	) {
	}//end __construct()

	/**
	 * Record and play one transition.
	 *
	 * @param string              $objectId The object's uuid.
	 * @param string              $action   The transition name.
	 * @param array<string,mixed> $data     Declared transition inputs.
	 *
	 * @return void
	 */
	public function run(string $objectId, string $action, array $data = []): void {
		$this->runs[] = [$objectId, $action];
		($this->onRun)($objectId, $action);
	}//end run()

	/**
	 * Record and play one transition as the system.
	 *
	 * @param string              $objectId The object's uuid.
	 * @param string              $action   The transition name.
	 * @param array<string,mixed> $data     Declared transition inputs.
	 *
	 * @return mixed Always null.
	 */
	public function runAsSystem(string $objectId, string $action, array $data = []): mixed {
		$this->run(objectId: $objectId, action: $action, data: $data);
		return null;
	}//end runAsSystem()

	/**
	 * Record and play one transition on behalf of a user.
	 *
	 * @param IUser               $actor    The user.
	 * @param string              $objectId The object's uuid.
	 * @param string              $action   The transition name.
	 * @param array<string,mixed> $data     Declared transition inputs.
	 *
	 * @return mixed Always null.
	 */
	public function runOnBehalfOf(IUser $actor, string $objectId, string $action, array $data = []): mixed {
		$this->run(objectId: $objectId, action: $action, data: $data);
		return null;
	}//end runOnBehalfOf()
}//end class
