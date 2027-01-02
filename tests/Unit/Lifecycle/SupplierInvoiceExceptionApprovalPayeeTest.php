<?php

/**
 * Supplier Invoice Exception Approval Guard payee tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Lifecycle\SupplierInvoiceExceptionApprovalGuard;
use OCA\Shillinq\Service\ServerWriteAuthority;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-AP-002: a blocked payee's invoice in exception is not approved by hand.
 *
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
 */
class SupplierInvoiceExceptionApprovalPayeeTest extends TestCase {

	/**
	 * An invoice in exception.
	 *
	 * @return array<string, mixed>
	 */
	private function invoice(): array {
		return ['id' => 'si-1', 'supplierId' => 'payee-1'];

	}//end invoice()

	/**
	 * Run the guard under the acceptance grant, over a payee lookup that answers with the given payee.
	 *
	 * @param array<string, mixed>|null $payee The payee, null for an unknown one.
	 *
	 * @return \OCA\OpenRegister\Lifecycle\GuardResult
	 */
	private function checkUnderGrant(array|null $payee): \OCA\OpenRegister\Lifecycle\GuardResult {
		$checks = $this->createStub(SupplierInvoiceChecksInterface::class);
		$checks->method('payee')->willReturn($payee);

		$authority = new ServerWriteAuthority();
		$guard = new SupplierInvoiceExceptionApprovalGuard($authority, $checks);

		return $authority->during(
			SupplierInvoiceExceptionApprovalGuard::PURPOSE,
			'si-1',
			fn () => $guard->check($this->invoice(), 'approveException', 'alice')
		);

	}//end checkUnderGrant()

	/**
	 * A blocked payee is refused even under the acceptance grant, naming the recorded reason when there is one.
	 *
	 * @return void
	 */
	public function testABlockedPayeesExceptionIsNotApprovedByHand(): void {
		$withReason = $this->checkUnderGrant(['id' => 'payee-1', 'lifecycleState' => 'blocked', 'paymentBlockReason' => 'credit hold']);
		$this->assertFalse($withReason->isAllowed());
		$this->assertStringContainsString('blocked (credit hold)', (string)$withReason->getMessage());

		$noReason = $this->checkUnderGrant(['id' => 'payee-1', 'lifecycleState' => 'blocked']);
		$this->assertFalse($noReason->isAllowed());
		$this->assertStringContainsString('its supplier is blocked. Unblock', (string)$noReason->getMessage());

	}//end testABlockedPayeesExceptionIsNotApprovedByHand()

	/**
	 * An active or unknown payee leaves the decision to the acceptance grant, as before.
	 *
	 * @return void
	 */
	public function testAnActivePayeesExceptionIsDecidedByTheGrantAsBefore(): void {
		$this->assertTrue($this->checkUnderGrant(['id' => 'payee-1', 'lifecycleState' => 'active'])->isAllowed());
		$this->assertTrue($this->checkUnderGrant(null)->isAllowed());

		$checks = $this->createStub(SupplierInvoiceChecksInterface::class);
		$checks->method('payee')->willReturn(['lifecycleState' => 'active']);
		$withoutGrant = (new SupplierInvoiceExceptionApprovalGuard(new ServerWriteAuthority(), $checks))->check($this->invoice(), 'approveException', 'mallory');
		$this->assertFalse($withoutGrant->isAllowed());
		$this->assertSame(SupplierInvoiceExceptionApprovalGuard::MESSAGE, $withoutGrant->getMessage());

	}//end testAnActivePayeesExceptionIsDecidedByTheGrantAsBefore()

	/**
	 * A payee lookup that fails refuses the approval rather than letting a held payee through.
	 *
	 * @return void
	 */
	public function testAFailedPayeeLookupRefuses(): void {
		$checks = $this->createStub(SupplierInvoiceChecksInterface::class);
		$checks->method('payee')->willThrowException(new RuntimeException('down'));
		$authority = new ServerWriteAuthority();
		$guard = new SupplierInvoiceExceptionApprovalGuard($authority, $checks);

		$result = $authority->during(
			SupplierInvoiceExceptionApprovalGuard::PURPOSE,
			'si-1',
			fn () => $guard->check($this->invoice(), 'approveException', 'alice')
		);

		$this->assertFalse($result->isAllowed());

	}//end testAFailedPayeeLookupRefuses()
}//end class
