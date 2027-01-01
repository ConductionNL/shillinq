<?php

/**
 * Unit tests for the lifecycles the BADO control protocol declares in the register: a protocol is adopted
 * only through the adopt guard, and a frozen materiality has no way back (REQ-003, REQ-004).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BadoControleprotocolService;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Reads the merged register the way the app imports it.
 */
class BadoControleprotocolLifecycleTest extends TestCase {

	/**
	 * The transitions of a schema's lifecycle that lead into a state.
	 *
	 * @param string $slug  The schema slug.
	 * @param string $state The target state.
	 *
	 * @return array<string,array<string,mixed>> The transitions by name.
	 */
	private static function transitionsInto(string $slug, string $state): array {
		$lifecycle = RegisterSchema::schema($slug)['x-openregister-lifecycle'];

		return array_filter(
			$lifecycle['transitions'],
			static fn (array $transition): bool => ($transition['to'] === $state)
		);

	}//end transitionsInto()

	/**
	 * A protocol reaches "adopted" only from "in-review", and only through the adopt guard.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md#scenario-raadsbesluit-linkage-required-for-adoption
	 */
	public function testAProtocolIsAdoptedOnlyFromInReviewThroughTheAdoptGuard(): void {
		$into = self::transitionsInto('Controleprotocol', 'adopted');

		self::assertSame(['adopt'], array_keys($into));
		self::assertSame('in-review', $into['adopt']['from']);

		[$class, $method] = explode('::', $into['adopt']['requires']);
		self::assertSame(BadoControleprotocolService::class, $class);
		self::assertTrue(method_exists($class, $method), 'The guard named in the register is a real method.');
		self::assertSame('canAdopt', $method);

	}//end testAProtocolIsAdoptedOnlyFromInReviewThroughTheAdoptGuard()

	/**
	 * Materiality is frozen once and never leaves the frozen state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md#scenario-materialiteit-frozen-on-adoption
	 */
	public function testAFrozenMaterialityHasNoTransitionOut(): void {
		$lifecycle = RegisterSchema::schema('Materialiteit')['x-openregister-lifecycle'];

		self::assertSame('draft', $lifecycle['initialState']);
		self::assertSame(['freeze'], array_keys(self::transitionsInto('Materialiteit', 'frozen')));

		$leavingFrozen = array_filter(
			$lifecycle['transitions'],
			static fn (array $transition): bool => ($transition['from'] === 'frozen')
		);
		self::assertSame([], $leavingFrozen);

	}//end testAFrozenMaterialityHasNoTransitionOut()
}//end class
