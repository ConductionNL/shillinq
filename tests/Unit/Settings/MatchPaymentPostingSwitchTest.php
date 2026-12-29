<?php

/**
 * A confirmed invoice match books its payment through the booking journal.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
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

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Lifecycle\Action\PostMatchPaymentAction;
use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Task 8.5c2e: the ReconciliationMatch `confirm` transition declares
 * PostMatchPaymentAction with `booking: journal`, so a confirmed invoice match
 * posts its payment as booking type 3 or 4. Without the parameter the action
 * posts nothing, which is what these tests guard against coming back. The
 * register is merged the way SettingsService imports it.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class MatchPaymentPostingSwitchTest extends TestCase {

	/**
	 * The directory of the register fragments.
	 *
	 * @var string
	 */
	private const FRAGMENT_DIR = __DIR__ . '/../../../lib/Settings/register.d';

	/**
	 * The monolith register file.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/shillinq_register.json';

	/**
	 * The actions of the merged ReconciliationMatch `confirm` transition.
	 *
	 * @return array<int, array<string, mixed>> The declared actions.
	 */
	private function confirmActions(): array {
		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$merge->setAccessible(true);

		$config = json_decode((string) file_get_contents(self::REGISTER), true);
		self::assertIsArray($config);

		$files = glob(self::FRAGMENT_DIR . '/*.json');
		self::assertIsArray($files);
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			if (is_array($fragment) === true) {
				$config = $merge->invoke(null, $config, $fragment);
			}
		}

		$actions = $config['components']['schemas']['ReconciliationMatch']['x-openregister-lifecycle']['transitions']['confirm']['actions'] ?? null;
		self::assertIsArray($actions, 'the merged ReconciliationMatch has no confirm actions');

		return $actions;
	}//end confirmActions()

	/**
	 * The payment posting is declared exactly once on `confirm`, with `booking: journal`.
	 *
	 * @return void
	 */
	public function testConfirmPostsThePaymentThroughTheJournal(): void {
		$bookings = [];
		foreach ($this->confirmActions() as $action) {
			if (($action['action'] ?? '') === PostMatchPaymentAction::class) {
				$bookings[] = (string) ($action['actionParameters']['booking'] ?? '');
			}
		}

		self::assertSame(['journal'], $bookings);
	}//end testConfirmPostsThePaymentThroughTheJournal()

	/**
	 * The schema carries the two fields the action writes back on the match.
	 *
	 * @return void
	 */
	public function testTheMatchCarriesTheFieldsTheActionWrites(): void {
		$config = json_decode((string) file_get_contents(self::FRAGMENT_DIR . '/add-shillinq-bookkeeping-compliance.json'), true);
		self::assertIsArray($config);

		$properties = $config['components']['schemas']['ReconciliationMatch']['properties'];
		self::assertArrayHasKey('paymentJournalEntryId', $properties);
		self::assertArrayHasKey('paymentPostingFinding', $properties);
	}//end testTheMatchCarriesTheFieldsTheActionWrites()
}//end class
