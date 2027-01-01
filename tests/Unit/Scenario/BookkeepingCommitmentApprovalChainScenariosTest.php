<?php

/**
 * Scenario tests for the approval chain of the bookkeeping-verplichtingenadministratie spec.
 *
 * Each test reads the Commitment schema the app ships and asserts the THEN of one
 * spec scenario that the declaration itself decides. The chain's steps are run by
 * OpenRegister's approval-chain listeners, so what they do with the chain stays
 * with the engine's own suite.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-verplichtingenadministratie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per commitment approval-chain scenario the Commitment schema decides.
 */
final class BookkeepingCommitmentApprovalChainScenariosTest extends TestCase {

	/**
	 * Scenario: The declared chain names a real gated transition.
	 *
	 * The chain's `transition` is `goedkeuren`, and the lifecycle declares that
	 * transition from `in_approval` to `committed`, so the chain gates a step
	 * that exists. The spec wrote the schema as Verplichting with the states
	 * in_goedkeuring and aangegaan; the schema has since been named in English.
	 *
	 * @return void
	 */
	public function testTheDeclaredChainNamesARealGatedTransition(): void {
		$schema = RegisterSchema::schema(slug: 'Commitment');

		$chains = $schema['x-openregister-approval-chains'];
		self::assertArrayHasKey('commitment-approval', $chains);
		$transition = $chains['commitment-approval']['transition'];
		self::assertSame('goedkeuren', $transition);

		$transitions = $schema['x-openregister-lifecycle']['transitions'];
		self::assertArrayHasKey($transition, $transitions);
		self::assertSame('in_approval', $transitions[$transition]['from']);
		self::assertSame('committed', $transitions[$transition]['to']);
	}//end testTheDeclaredChainNamesARealGatedTransition()
}//end class
