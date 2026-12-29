<?php

/**
 * Runs a declared lifecycle transition on an object through OpenRegister.
 *
 * OpenRegister's TransitionEngine is the one path that honours a schema's
 * declared `from` states, guards and actions and then dispatches
 * ObjectTransitionedEvent. Writing the state field directly skips all of it.
 * The engine is resolved lazily so shillinq still boots when OpenRegister is
 * older than the engine.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Lifecycle;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Thin seam over OpenRegister's TransitionEngine.
 *
 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
 */
class ObjectTransitionRunner implements ObjectTransitionRunnerInterface {
	/**
	 * The engine's container id.
	 *
	 * @var string
	 */
	public const ENGINE_CLASS = 'OCA\\OpenRegister\\Service\\Lifecycle\\TransitionEngine';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Server container, for the lazy engine lookup.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Run one declared transition.
	 *
	 * @param string $objectId The object's uuid.
	 * @param string $action   The transition name as the schema declares it.
	 * @param array<string,mixed> $data Declared transition inputs, if any.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the engine is not available.
	 * @throws \Throwable Whatever the engine throws: a refused guard, a state it cannot leave.
	 *
	 * @spec openspec/specs/bookkeeping-bank-reconciliation/spec.md
	 */
	public function run(string $objectId, string $action, array $data = []): void {
		if ($this->container->has(self::ENGINE_CLASS) === false) {
			throw new RuntimeException('OpenRegister TransitionEngine is not available');
		}

		$engine = $this->container->get(self::ENGINE_CLASS);
		$engine->transition($objectId, $action, $data);

	}//end run()

	/**
	 * Run one declared transition as the system, after shillinq checked the caller itself.
	 *
	 * OpenRegister skips its own read and update checks on the subject; the
	 * transition's declared guards still run. Only for callers shillinq has
	 * authorised by other means, such as a redeemed confirmation token.
	 *
	 * @param string $objectId The object's uuid.
	 * @param string $action   The transition name as the schema declares it.
	 * @param array<string,mixed> $data Declared transition inputs, if any.
	 *
	 * @return mixed The saved object as the engine returns it.
	 *
	 * @throws RuntimeException When the engine is not available.
	 * @throws \Throwable Whatever the engine throws: a refused guard, a state it cannot leave.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function runAsSystem(string $objectId, string $action, array $data = []): mixed {
		if ($this->container->has(self::ENGINE_CLASS) === false) {
			throw new RuntimeException('OpenRegister TransitionEngine is not available');
		}

		$engine = $this->container->get(self::ENGINE_CLASS);
		if (method_exists($engine, 'transitionAsSystem') === false) {
			throw new RuntimeException('OpenRegister TransitionEngine cannot run a transition as the system');
		}

		return $engine->transitionAsSystem($objectId, $action, AppIdentity::APP_ID, $data);

	}//end runAsSystem()
	/**
	 * Run one declared transition on behalf of a named user.
	 *
	 * Passes the actor to OpenRegister's `TransitionEngine::transition()`,
	 * which runs the whole move through `ObjectService::runAs()`: the
	 * permission checks, the lifecycle guards and the audit entry see that
	 * user, and nothing is granted.
	 *
	 * @param IUser               $actor    The user the move is made as.
	 * @param string              $objectId The object's uuid.
	 * @param string              $action   The transition name as the schema declares it.
	 * @param array<string,mixed> $data     Declared transition inputs, if any.
	 *
	 * @return mixed The saved object as the engine returns it.
	 *
	 * @throws RuntimeException When the engine is not available.
	 * @throws \Throwable Whatever the engine throws: a refused check or guard, a state it cannot leave.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
	 */
	public function runOnBehalfOf(IUser $actor, string $objectId, string $action, array $data = []): mixed {
		if ($this->container->has(self::ENGINE_CLASS) === false) {
			throw new RuntimeException('OpenRegister TransitionEngine is not available');
		}

		$engine = $this->container->get(self::ENGINE_CLASS);
		return $engine->transition($objectId, $action, $data, $actor);

	}//end runOnBehalfOf()
}//end class
