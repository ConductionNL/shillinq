<?php

/**
 * Shillinq ChartRoleAccounts
 *
 * The account a posting role (receivables, revenue, output VAT, input VAT,
 * payables, advances, bank, bank fees, reinvestment reserve) books to in one administration. A chart seed marks its
 * role accounts with `postingRole`, and the mark travels with each account
 * into the administration, so an administration seeded from the ZZP chart
 * books input VAT on 1210 and one seeded from the MKB chart on 1230, in the
 * same installation (ledger-booking-types task 8.6c3, design D8e).
 *
 * Order: the role's app-config override, when it has one and it is set, wins
 * for every administration; then the administration's own account marked
 * with the role. An
 * administration whose chart marks roles but has no account for this one is
 * refused, naming the role and the administration. An administration whose
 * accounts carry no role mark at all was seeded before the marks existed and
 * keeps the RGS 3.5 MKB default it used until now.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger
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

namespace OCA\Shillinq\Service\Ledger;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Asset\ReinvestmentReserves;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;

/**
 * Resolves posting roles to an administration's own accounts.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class ChartRoleAccounts {

	/**
	 * Each posting role a chart can mark, with the RGS 3.5 MKB account used
	 * for an administration seeded before the marks existed.
	 *
	 * @var array<string, string>
	 */
	public const DEFAULTS = [
		'receivables' => '1100',
		'revenue' => '8000',
		'output-vat' => '2110',
		'input-vat' => '1230',
		'payables' => '2000',
		'advances' => '2310',
		'bank' => '1020',
		'bank-fees' => '4720',
		'reinvestment-reserve' => '0640',
		'rou-vehicles' => '1570',
		'rou-real-estate' => '1571',
		'rou-IT' => '1572',
		'rou-other' => '1573',
		'lease-liability-current' => '2340',
		'lease-liability-noncurrent' => '2440',
		'lease-restoration-obligation' => '2540',
		'lease-modification-gain-loss' => '4950',
		'opening-retained-earnings' => '3210',
	];

	/**
	 * The app-config key that overrides a role for the whole installation, for the roles that have one.
	 *
	 * @var array<string, string>
	 */
	public const CONFIG_KEYS = [
		'receivables' => MaterialiseGlTransactionAction::CFG_AR_CONTROL_ACCOUNT,
		'revenue' => MaterialiseGlTransactionAction::CFG_REVENUE_ACCOUNT,
		'output-vat' => MaterialiseGlTransactionAction::CFG_OUTPUT_VAT_ACCOUNT,
		'input-vat' => MaterialiseGlTransactionAction::CFG_INPUT_VAT_ACCOUNT,
		'payables' => MaterialiseGlTransactionAction::CFG_AP_CONTROL_ACCOUNT,
		'advances' => MaterialiseGlTransactionAction::CFG_ADVANCES_ACCOUNT,
		'reinvestment-reserve' => ReinvestmentReserves::CFG_RESERVE_ACCOUNT,
		'rou-vehicles' => 'ledger_rou_vehicles_account',
		'rou-real-estate' => 'ledger_rou_real_estate_account',
		'rou-IT' => 'ledger_rou_it_account',
		'rou-other' => 'ledger_rou_other_account',
		'lease-liability-current' => 'ledger_lease_liability_current_account',
		'lease-liability-noncurrent' => 'ledger_lease_liability_noncurrent_account',
		'lease-restoration-obligation' => 'ledger_lease_restoration_obligation_account',
		'lease-modification-gain-loss' => 'ledger_lease_modification_gain_loss_account',
		'opening-retained-earnings' => 'ledger_opening_retained_earnings_account',
	];

	/**
	 * Role marks per administration, read once per request.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $marks = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     The register slug and the role overrides.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The account number of a role in an administration.
	 *
	 * @param string $role             A key of DEFAULTS.
	 * @param string $administrationId The administration that posts; '' for the configured or default account.
	 *
	 * @return string
	 *
	 * @throws ChartRoleMissingException When the administration's chart has no account for the role.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function accountFor(string $role, string $administrationId): string {
		$configured = trim($this->appConfig->getValueString(AppIdentity::APP_ID, (self::CONFIG_KEYS[$role] ?? ''), ''));
		if ($configured !== '') {
			return $configured;
		}

		if ($administrationId === '') {
			return self::DEFAULTS[$role];
		}

		return $this->chartAccount(role: $role, administrationId: $administrationId);
	}//end accountFor()

	/**
	 * The role marks of a list of accounts: role => account number, the lowest number when two share a role.
	 *
	 * @param list<array<string, mixed>> $accounts The administration's accounts.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function marksOf(array $accounts): array {
		$numbers = [];
		foreach ($accounts as $account) {
			$role   = trim((string) ($account['postingRole'] ?? ''));
			$number = trim((string) ($account['accountNumber'] ?? ''));
			if ($role !== '' && $number !== '') {
				$numbers[$role][] = $number;
			}
		}

		return array_map(static fn (array $marked): string => (string) min($marked), $numbers);
	}//end marksOf()

	/**
	 * The administration's own account for a role, the default for a chart without marks.
	 *
	 * @param string $role             The role.
	 * @param string $administrationId The administration.
	 *
	 * @return string
	 *
	 * @throws ChartRoleMissingException When the chart marks roles but not this one.
	 */
	private function chartAccount(string $role, string $administrationId): string {
		if (isset($this->marks[$administrationId]) === false) {
			$this->marks[$administrationId] = self::marksOf(accounts: $this->accountsOf(administrationId: $administrationId));
		}

		$marks = $this->marks[$administrationId];
		if ($marks === []) {
			return self::DEFAULTS[$role];
		}

		if (isset($marks[$role]) === true) {
			return $marks[$role];
		}

		throw new ChartRoleMissingException(
			sprintf('Administration %s has no account for the posting role "%s": mark one of its accounts with that role.', $administrationId, $role)
		);
	}//end chartAccount()

	/**
	 * The administration's accounts.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function accountsOf(string $administrationId): array {
		$books = new BookingConfiguration(objectService: $this->objectService, register: RegisterSlug::fromConfig(config: $this->appConfig));

		return $books->rows(schema: 'Account', query: ['filters' => ['administrationId' => $administrationId], 'limit' => 5000]);
	}//end accountsOf()
}//end class
