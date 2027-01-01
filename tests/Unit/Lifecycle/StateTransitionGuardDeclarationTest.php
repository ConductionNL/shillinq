<?php

/**
 * The register declares a guard on the transitions only a service may make.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-authorization/spec.md#scenario-a-patched-approval-is-refused
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use PHPUnit\Framework\TestCase;

/**
 * A state patched through the object API runs the transition's `requires` guard, so a
 * transition without one can be made by any user who may write the object.
 */
class StateTransitionGuardDeclarationTest extends TestCase {

	/**
	 * The transition of a schema's lifecycle that moves between two states.
	 *
	 * @param string $fragment The register.d file name.
	 * @param string $schema   The schema name.
	 * @param string $from     The state it leaves.
	 * @param string $to       The state it enters.
	 *
	 * @return array<string, mixed> The transition declaration.
	 */
	private function transition(string $fragment, string $schema, string $from, string $to): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/' . $fragment;
		$register = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$transitions = $register['components']['schemas'][$schema]['x-openregister-lifecycle']['transitions'];
		foreach ($transitions as $transition) {
			if ($transition['from'] === $from && $transition['to'] === $to) {
				return $transition;
			}
		}

		self::fail(sprintf('%s has no transition %s to %s', $schema, $from, $to));
	}//end transition()

	/**
	 * Patching a payment run to a state the approval, export or reconciliation makes runs a guard.
	 *
	 * @return void
	 */
	public function testAPaymentRunStateCannotBePatchedPastItsGuards(): void {
		$file = 'bookkeeping-accounts-payable-core.json';
		$guards = [
			['draft', 'approved', 'OCA\Shillinq\Lifecycle\FourEyesPaymentRunGuard'],
			['approved', 'exported', 'OCA\Shillinq\Lifecycle\PaymentRunDuplicateGuard'],
			['exported', 'reconciled', 'OCA\Shillinq\Lifecycle\PaymentRunReconcileGuard'],
		];
		foreach ($guards as [$from, $to, $guard]) {
			$transition = $this->transition(fragment: $file, schema: 'PaymentRun', from: $from, to: $to);
			self::assertSame($guard, $transition['requires'] ?? null, "PaymentRun $from to $to must require its guard");
			self::assertTrue(class_exists($guard), "$guard must exist, or the transition refuses nothing");
		}
	}//end testAPaymentRunStateCannotBePatchedPastItsGuards()

	/**
	 * A supplier invoice in exception reaches approved only through the exception approval guard.
	 *
	 * @return void
	 */
	public function testASupplierInvoiceInExceptionCannotBePatchedToApproved(): void {
		$transition = $this->transition(
			fragment: 'bookkeeping-purchase-order-3way-01-schemas-and-registers.json',
			schema: 'SupplierInvoice',
			from: 'exception',
			to: 'approved'
		);

		self::assertSame('OCA\Shillinq\Lifecycle\SupplierInvoiceExceptionApprovalGuard', $transition['requires'] ?? null);
		self::assertTrue(class_exists($transition['requires']));
	}//end testASupplierInvoiceInExceptionCannotBePatchedToApproved()
}//end class
