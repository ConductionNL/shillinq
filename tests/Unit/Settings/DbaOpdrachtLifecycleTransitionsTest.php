<?php

/**
 * The lifecycle of a DBA assignment declares transitions OpenRegister can read.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dba-compliance-marker/specs/dba-compliance-marker/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * OpenRegister reads a lifecycle as named transitions, each with a `from` and a `to`.
 * A map of state to target states is not read at all: every move is then refused, so
 * ending an assignment answered 500 and a saved intake never reached INTAKE_COMPLETED.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DbaOpdrachtLifecycleTransitionsTest extends TestCase {

	/**
	 * The fragment that declares the DBA schemas.
	 *
	 * @var string
	 */
	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/dba-compliance-marker.json';

	/**
	 * The lifecycle declaration of DBAOpdracht.
	 *
	 * @return array<string, mixed> The lifecycle.
	 */
	private function lifecycle(): array {
		$config = json_decode((string) file_get_contents(self::FRAGMENT), true);
		self::assertIsArray($config);

		$lifecycle = $config['components']['schemas']['DBAOpdracht']['x-openregister-lifecycle'] ?? null;
		self::assertIsArray($lifecycle, 'DBAOpdracht has no lifecycle');

		return $lifecycle;
	}//end lifecycle()

	/**
	 * Every transition is a named object that moves from declared states to a declared state.
	 *
	 * @return void
	 */
	public function testEveryTransitionIsNamedWithDeclaredFromAndTo(): void {
		$lifecycle = $this->lifecycle();
		$states    = array_keys($lifecycle['states']);

		foreach ($lifecycle['transitions'] as $name => $transition) {
			self::assertFalse(in_array($name, $states, true), 'transition "' . $name . '" is keyed by a state, a dialect OpenRegister does not read');
			self::assertIsArray($transition, 'transition "' . $name . '" is not an object');

			foreach ((array) ($transition['from'] ?? null) as $from) {
				self::assertContains($from, $states, 'transition "' . $name . '" leaves an undeclared state');
			}

			self::assertContains($transition['to'] ?? null, $states, 'transition "' . $name . '" lands on an undeclared state');
		}
	}//end testEveryTransitionIsNamedWithDeclaredFromAndTo()

	/**
	 * Every state but the last can reach ENDED, and the intake can be completed and activated.
	 *
	 * @return void
	 */
	public function testAnAssignmentCanBeEndedFromEveryOpenState(): void {
		$lifecycle = $this->lifecycle();

		$moves = [];
		foreach ($lifecycle['transitions'] as $transition) {
			foreach ((array) $transition['from'] as $from) {
				$moves[$from][] = $transition['to'];
			}
		}

		foreach (['DRAFT', 'INTAKE_REQUIRED', 'INTAKE_COMPLETED', 'ACTIVE'] as $state) {
			self::assertContains('ENDED', $moves[$state] ?? [], $state . ' cannot be ended');
		}

		self::assertContains('INTAKE_COMPLETED', $moves['INTAKE_REQUIRED']);
		self::assertContains('ACTIVE', $moves['INTAKE_COMPLETED']);
		self::assertArrayNotHasKey('ENDED', $moves, 'an ended assignment must stay ended');
	}//end testAnAssignmentCanBeEndedFromEveryOpenState()
}//end class
