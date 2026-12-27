<?php

/**
 * Pins the switch of ledger-booking-types task 8.5c2e.
 *
 * Confirming an invoice match posts its payment as booking type 3 or 4 only
 * when the confirm declaration says `booking: journal`. This test pins that the
 * shipped declaration says so, and that the schema version moved so an
 * existing instance re-imports it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Validation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Validation;

use OCA\Shillinq\Lifecycle\Action\PostMatchPaymentAction;
use PHPUnit\Framework\TestCase;

/**
 * The ReconciliationMatch confirm transition books the payment through the journal.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class ReconciliationMatchPaymentBookingTest extends TestCase {

	/**
	 * Read one register fragment.
	 *
	 * @param string $name The fragment's file name under lib/Settings/register.d.
	 *
	 * @return array<string,mixed>
	 */
	private static function fragment(string $name): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/' . $name);
		self::assertIsString(actual: $raw);

		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

	}//end fragment()

	/**
	 * The confirm transition runs PostMatchPaymentAction with `booking: journal`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function testConfirmPostsThePaymentThroughTheJournal(): void {
		$schema  = self::fragment(name: 'add-shillinq-bookkeeping-compliance.json')['components']['schemas']['ReconciliationMatch'];
		$actions = $schema['x-openregister-lifecycle']['transitions']['confirm']['actions'];

		$bookings = [];
		foreach ($actions as $action) {
			if ($action['action'] === PostMatchPaymentAction::class) {
				$bookings[] = (string) ($action['actionParameters']['booking'] ?? '');
			}
		}

		self::assertSame(expected: ['journal'], actual: $bookings);

	}//end testConfirmPostsThePaymentThroughTheJournal()

	/**
	 * Every fragment that versions ReconciliationMatch carries a version past
	 * 0.3.0, the last one shipped without the switch, so an upgrade re-imports it
	 * whichever fragment's version the import keeps.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function testTheSchemaVersionMovedPastTheDeclarationWithoutTheSwitch(): void {
		$versions = [];
		foreach (glob(__DIR__ . '/../../../lib/Settings/register.d/*.json') as $file) {
			$schema = (self::fragment(name: basename($file))['components']['schemas']['ReconciliationMatch'] ?? null);
			if (is_array($schema) === true && isset($schema['version']) === true) {
				$versions[basename($file)] = (string) $schema['version'];
			}
		}

		self::assertNotSame(expected: [], actual: $versions);
		$sorted = array_values($versions);
		usort($sorted, 'version_compare');
		$highest = end($sorted);
		self::assertTrue(
			condition: version_compare($highest, '0.3.0', '>'),
			message: 'ReconciliationMatch must move past 0.3.0: ' . json_encode($versions)
		);
		self::assertSame(
			expected: $highest,
			actual: end($versions),
			message: 'The last fragment, whose version the register loader keeps, must carry the highest version.'
		);

	}//end testTheSchemaVersionMovedPastTheDeclarationWithoutTheSwitch()

}//end class
