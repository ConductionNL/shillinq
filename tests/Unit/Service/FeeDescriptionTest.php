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
		$fees = new FeeDescription();

		self::assertSame(expected: 'Leges bouwvergunning', actual: $fees->describe(typeValue: 'bouwvergunning', name: 'Bouwen', citation: ''));
		self::assertSame(
			expected: 'Leges omgevingsvergunning (Legesverordening 2026, article 2.3.1)',
			actual: $fees->describe(typeValue: 'omgevingsvergunning', name: '', citation: 'Legesverordening 2026, article 2.3.1')
		);
	}//end testAReadableTypeNamesTheFee()

	/**
	 * A case type keyed by uuid (dossiq) is named by the schedule, not the uuid.
	 *
	 * @return void
	 */
	public function testAUuidTypeIsNamedByTheSchedule(): void {
		$uuid = '0c1fd066-de25-40af-ab8f-f375d76300ad';
		$fees = new FeeDescription();

		self::assertSame(
			expected: 'Leges Kappen (Verordening, article 2.3.8)',
			actual: $fees->describe(typeValue: $uuid, name: 'Kappen', citation: 'Verordening, article 2.3.8')
		);
		self::assertSame(expected: 'Leges omgevingsvergunning', actual: $fees->describe(typeValue: $uuid, name: 'Leges omgevingsvergunning', citation: ''));
		self::assertStringNotContainsString(needle: $uuid, haystack: $fees->describe(typeValue: $uuid, name: '', citation: ''));
		self::assertSame(expected: 'Leges application', actual: $fees->describe(typeValue: $uuid, name: '', citation: ''));
	}//end testAUuidTypeIsNamedByTheSchedule()

	/**
	 * A schedule without a type at all still reads as an application fee.
	 *
	 * @return void
	 */
	public function testNoTypeIsAnApplication(): void {
		self::assertSame(expected: 'Leges application', actual: (new FeeDescription())->describe(typeValue: '', name: '', citation: ''));
	}//end testNoTypeIsAnApplication()
}//end class
