<?php

/**
 * Shillinq PaymentMemorialCheck
 *
 * The read-only check run before a match's payment posting is switched on (task 8.5c3).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Bank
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

namespace OCA\Shillinq\Service\Bank;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\PaymentMemorials;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\IAppConfig;

/**
 * Lists an administration's hand-booked payment memorials in open periods. It only reads (design D8d).
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class PaymentMemorialCheck {

	/**
	 * The most objects read per schema.
	 *
	 * @var integer
	 */
	private const LIMIT = 100000;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    The object service.
	 * @param RegisterLocation       $registerLocation The register.
	 * @param IAppConfig             $appConfig        The app configuration.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The memorials a switched-on payment posting would count twice, oldest first.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array{id:string,journalNumber:string,entryDate:string,bankAccount:string,controlAccount:string,amount:float}>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(string $administrationId): array {
		$register = new BookingConfiguration(objectService: $this->objectService, register: $this->registerLocation->getRegisterSlug());
		$scope    = ['filters' => ['administrationId' => $administrationId], 'limit' => self::LIMIT];
		$scan     = new PaymentMemorials(
			bankAccounts: self::numbers(rows: $register->rows(schema: 'BankAccount', query: $scope), field: 'ledgerAccountNumber'),
			controlAccounts: $this->controlAccounts(accounts: $register->rows(schema: 'Account', query: $scope))
		);

		return $scan->inOpenPeriods(
			entries: $register->rows(schema: 'JournalEntry', query: array_merge_recursive($scope, ['filters' => ['state' => 'posted']])),
			periods: $register->rows(schema: 'FiscalPeriod', query: $scope)
		);
	}//end run()

	/**
	 * The accounts marked receivables or payables, and the configured control accounts.
	 *
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 *
	 * @return list<string>
	 */
	private function controlAccounts(array $accounts): array {
		$isControl = static fn (array $account): bool => in_array(($account['controlAccountFor'] ?? null), ['receivables', 'payables'], true);
		$marked    = self::numbers(rows: array_values(array_filter($accounts, $isControl)), field: 'accountNumber');
		$found     = array_merge($marked, array_values((new MatchControlAccounts(appConfig: $this->appConfig))->byMatchType()));

		return array_values(array_unique($found));
	}//end controlAccounts()

	/**
	 * The non-empty values of a field.
	 *
	 * @param list<array<string,mixed>> $rows  The rows.
	 * @param string                    $field The field.
	 *
	 * @return list<string>
	 */
	private static function numbers(array $rows, string $field): array {
		$values = array_map(static fn (array $row): string => trim((string) ($row[$field] ?? '')), $rows);

		return array_values(array_unique(array_filter($values, static fn (string $value): bool => $value !== '')));
	}//end numbers()
}//end class
