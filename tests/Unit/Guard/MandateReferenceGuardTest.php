<?php

/**
 * Tests for MandateReferenceGuard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\MandateReferenceGuard;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A mandate reference is unique per creditor.
 */
#[CoversClass(MandateReferenceGuard::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class MandateReferenceGuardTest extends TestCase {

	/**
	 * The guard over the given stored mandates.
	 *
	 * @param list<array<string, mixed>> $stored The mandates already saved.
	 *
	 * @return MandateReferenceGuard
	 */
	private function guard(array $stored): MandateReferenceGuard {
		$location = $this->createConfiguredMock(type: RegisterLocation::class, configuration: ['getRegisterSlug' => 'shillinq']);

		return new MandateReferenceGuard(
			objectService: new InMemoryObjectServiceStub(data: ['SepaMandate' => $stored]),
			registerLocation: $location,
			logger: new NullLogger()
		);

	}//end guard()

	/**
	 * A mandate.
	 *
	 * @param string $id        The id.
	 * @param string $reference The reference.
	 * @param string $creditor  The creditor identifier.
	 *
	 * @return array<string, mixed>
	 */
	private static function mandate(string $id, string $reference, string $creditor='NL98ZZZ111111111111'): array {
		return ['id' => $id, 'mandateReference' => $reference, 'creditorIdentifier' => $creditor, 'status' => 'active'];

	}//end mandate()

	/**
	 * A second mandate with the same reference for the same creditor is refused.
	 *
	 * @return void
	 */
	public function testASecondMandateWithTheSameReferenceIsRefused(): void {
		$guard = $this->guard(stored: [self::mandate(id: 'm-1', reference: 'MAND-2026-0042')]);

		$this->assertFalse(condition: $guard->validateOnSave(mandate: self::mandate(id: 'm-2', reference: 'MAND-2026-0042')));

	}//end testASecondMandateWithTheSameReferenceIsRefused()

	/**
	 * Saving an existing mandate again is not a duplicate of itself.
	 *
	 * @return void
	 */
	public function testAMandateMaySaveAgainUnderItsOwnReference(): void {
		$guard = $this->guard(stored: [self::mandate(id: 'm-1', reference: 'MAND-2026-0042')]);

		$this->assertTrue(condition: $guard->validateOnSave(mandate: self::mandate(id: 'm-1', reference: 'MAND-2026-0042')));

	}//end testAMandateMaySaveAgainUnderItsOwnReference()

	/**
	 * The same reference for another creditor, or another reference, is accepted.
	 *
	 * @return void
	 */
	public function testAnotherCreditorOrReferenceIsAccepted(): void {
		$guard = $this->guard(stored: [self::mandate(id: 'm-1', reference: 'MAND-2026-0042')]);

		$otherCreditor = self::mandate(id: 'm-2', reference: 'MAND-2026-0042', creditor: 'NL00ZZZ222222222222');
		$this->assertTrue(condition: $guard->validateOnSave(mandate: $otherCreditor));
		$this->assertTrue(condition: $guard->validateOnSave(mandate: self::mandate(id: 'm-3', reference: 'MAND-2026-0043')));

	}//end testAnotherCreditorOrReferenceIsAccepted()
}//end class
