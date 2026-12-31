<?php

/**
 * VatCorrectionRegisterSchemaTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A suppletie for an underreported Q1 return is saved and can be submitted like a return.
 *
 * The register is the whole implementation: OpenRegister stores what the merged
 * `VatCorrection` schema accepts and runs the lifecycle it declares.
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */
#[CoversNothing]
final class VatCorrectionRegisterSchemaTest extends TestCase {

	/**
	 * A correction of -1500 that references the Q1 return passes the merged schema.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @return void
	 */
	public function testACorrectionOfTheQ1ReturnIsSaved(): void {
		$correction = [
			'administrationId'    => 'adm-1',
			'originalVatReturnId' => 'vatreturn-q1-2026',
			'correctionAmount'    => -1500,
			'reason'              => 'Voorbelasting Q1 2026 onderrapporteerd',
			'correctionReason'    => 'underreporting',
			'periodType'          => 'quarter',
			'periodYear'          => 2026,
			'periodQuarter'       => 1,
			'state'               => 'draft',
		];

		self::assertSame(expected: [], actual: RegisterSchema::errors(slug: 'VatCorrection', object: $correction));
	}//end testACorrectionOfTheQ1ReturnIsSaved()

	/**
	 * A correction without the return it corrects is refused.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @return void
	 */
	public function testACorrectionWithoutItsReturnIsRefused(): void {
		$correction = [
			'administrationId' => 'adm-1',
			'correctionAmount' => -1500,
			'reason'           => 'Voorbelasting Q1 2026 onderrapporteerd',
			'correctionReason' => 'underreporting',
			'periodType'       => 'quarter',
			'periodYear'       => 2026,
			'state'            => 'draft',
		];

		self::assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'VatCorrection', object: $correction));
	}//end testACorrectionWithoutItsReturnIsRefused()

	/**
	 * A new correction starts in draft and reaches submitted through `submit`, as a return does.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @return void
	 */
	public function testACorrectionIsSubmittedLikeAReturn(): void {
		$correction = RegisterSchema::schema(slug: 'VatCorrection')['x-openregister-lifecycle'];
		$return     = RegisterSchema::schema(slug: 'VatReturn')['x-openregister-lifecycle'];

		self::assertSame(expected: 'state', actual: $correction['field']);
		self::assertSame(expected: 'draft', actual: $correction['initialState']);
		self::assertSame(
			expected: ['from' => 'draft', 'to' => 'submitted'],
			actual: ['from' => $correction['transitions']['submit']['from'], 'to' => $correction['transitions']['submit']['to']]
		);
		self::assertSame(
			expected: [$return['transitions']['submit']['from'], $return['transitions']['submit']['to']],
			actual: [$correction['transitions']['submit']['from'], $correction['transitions']['submit']['to']]
		);
	}//end testACorrectionIsSubmittedLikeAReturn()
}//end class
