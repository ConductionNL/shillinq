<?php

/**
 * BbvProgrammeRegisterSchemaTest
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
 * A water board's BBV programme is saved as an active programme of its administration.
 *
 * The register schema is the whole implementation: OpenRegister stores what the
 * merged `BBVProgramme` schema accepts and fills the defaults it declares.
 *
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 */
#[CoversNothing]
final class BbvProgrammeRegisterSchemaTest extends TestCase {

	/**
	 * Programme 1.1 "Watersysteem" for 2026 of administration ws-1 is accepted and starts active.
	 *
	 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
	 *
	 * @return void
	 */
	public function testAProgrammeIsRegisteredAsAnActiveProgrammeOfItsAdministration(): void {
		$programme = [
			'administrationId' => 'ws-1',
			'programmeCode'    => '1.1',
			'programmeName'    => 'Watersysteem',
			'fiscalYear'       => 2026,
			'status'           => 'active',
		];

		self::assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BBVProgramme', object: $programme));

		$status = RegisterSchema::schema(slug: 'BBVProgramme')['properties']['status'];
		self::assertSame(expected: 'active', actual: $status['default']);
	}//end testAProgrammeIsRegisteredAsAnActiveProgrammeOfItsAdministration()

	/**
	 * A programme without its administration is refused, so it cannot be stored unscoped.
	 *
	 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
	 *
	 * @return void
	 */
	public function testAProgrammeWithoutItsAdministrationIsRefused(): void {
		$programme = [
			'programmeCode' => '1.1',
			'programmeName' => 'Watersysteem',
			'fiscalYear'    => 2026,
			'status'        => 'active',
		];

		self::assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'BBVProgramme', object: $programme));
	}//end testAProgrammeWithoutItsAdministrationIsRefused()
}//end class
