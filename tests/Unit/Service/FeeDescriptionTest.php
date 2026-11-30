<?php

/**
 * Fee Description Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\FeeDescription;
use PHPUnit\Framework\TestCase;

/**
 * The payer reads a type or the schedule's name, never a uuid.
 */
final class FeeDescriptionTest extends TestCase {
	/**
	 * A readable type identifier names the fee, as before.
	 *
	 * @return void
	 */
	public function testAReadableTypeNamesTheFee(): void {
		self::assertSame('Leges bouwvergunning', FeeDescription::describe('bouwvergunning', 'Bouwen', ''));
		self::assertSame(
			'Leges omgevingsvergunning (Legesverordening 2026, article 2.3.1)',
			FeeDescription::describe('omgevingsvergunning', '', 'Legesverordening 2026, article 2.3.1')
		);
	}//end testAReadableTypeNamesTheFee()

	/**
	 * A case type keyed by uuid (dossiq) is named by the schedule, not the uuid.
	 *
	 * @return void
	 */
	public function testAUuidTypeIsNamedByTheSchedule(): void {
		$uuid = '0c1fd066-de25-40af-ab8f-f375d76300ad';

		self::assertSame('Leges Kappen (Verordening, article 2.3.8)', FeeDescription::describe($uuid, 'Kappen', 'Verordening, article 2.3.8'));
		self::assertSame('Leges omgevingsvergunning', FeeDescription::describe($uuid, 'Leges omgevingsvergunning', ''));
		self::assertStringNotContainsString($uuid, FeeDescription::describe($uuid, '', ''));
		self::assertSame('Leges application', FeeDescription::describe($uuid, '', ''));
	}//end testAUuidTypeIsNamedByTheSchedule()

	/**
	 * A schedule without a type at all still reads as an application fee.
	 *
	 * @return void
	 */
	public function testNoTypeIsAnApplication(): void {
		self::assertSame('Leges application', FeeDescription::describe('', '', ''));
	}//end testNoTypeIsAnApplication()
}//end class
