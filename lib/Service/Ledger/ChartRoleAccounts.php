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
 * Order: the app-config override, when set, wins for every administration;
 * then the administration's own account marked with the role. An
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
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Resolves posting roles to an administration's own accounts.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class ChartRoleAccounts {

	/**
	 * The posting roles a chart can mark.
	 *
	 * @var list<string>
	 */
	public const ROLES = [
		'receivables',
		'revenue',
		'output-vat',
		'input-vat',
		'payables',
		'advances',
		'bank',
		'bank-fees',
		'reinvestment-reserve',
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
	 * The account of a role: the app-config value under its key when set, else
	 * the administration's own account for the role, else the default.
	 *
	 * @param string $configKey        The app-config key that overrides the role for the whole installation.
	 * @param string $role             One of ROLES.
	 * @param string $administrationId The administration that posts; '' for the configured or default account.
	 * @param string $default          The RGS 3.5 MKB default.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the administration's chart has no account for the role.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function roleAccount(string $configKey, string $role, string $administrationId, string $default): string {
		$configured = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $configKey, ''));
		if ($configured !== '') {
			return $configured;
		}

		return $this->accountFor(role: $role, administrationId: $administrationId, default: $default);
	}//end roleAccount()

	/**
	 * The account number of a role in an administration.
	 *
	 * @param string $role             One of ROLES.
	 * @param string $administrationId The administration that posts.
	 * @param string $default          The RGS 3.5 MKB default, for an administration seeded before role marks.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the administration's chart has no account for the role.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function accountFor(string $role, string $administrationId, string $default): string {
		if ($administrationId === '') {
			return $default;
		}

		if (isset($this->marks[$administrationId]) === false) {
			$this->marks[$administrationId] = self::marksOf(accounts: $this->accountsOf(administrationId: $administrationId));
		}

		return self::resolve(marks: $this->marks[$administrationId], role: $role, administrationId: $administrationId, default: $default);
	}//end accountFor()

	/**
	 * The role marks of a list of accounts: role => account number, the lowest number first.
	 *
	 * @param list<array<string, mixed>> $accounts The administration's accounts.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function marksOf(array $accounts): array {
		$marks = [];
		foreach ($accounts as $account) {
			$role   = trim((string) ($account['postingRole'] ?? ''));
			$number = trim((string) ($account['accountNumber'] ?? ''));
			if ($role === '' || $number === '') {
				continue;
			}

			if (isset($marks[$role]) === false || strcmp($number, $marks[$role]) < 0) {
				$marks[$role] = $number;
			}
		}

		return $marks;
	}//end marksOf()

	/**
	 * The account of a role, given an administration's marks.
	 *
	 * @param array<string, string> $marks            Role => account number.
	 * @param string                $role             The role.
	 * @param string                $administrationId The administration, for the refusal.
	 * @param string                $default          The default for an unmarked chart.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the chart marks roles but not this one.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function resolve(array $marks, string $role, string $administrationId, string $default): string {
		if ($marks === []) {
			return $default;
		}

		if (isset($marks[$role]) === true) {
			return $marks[$role];
		}

		throw new RuntimeException(
			sprintf(
				'Administration %s has no account for the posting role "%s": '
				. 'mark one of its accounts with that posting role, or set the account in the app configuration.',
				$administrationId,
				$role
			)
		);
	}//end resolve()

	/**
	 * The administration's accounts.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function accountsOf(string $administrationId): array {
		$found = $this->objectService
			->setRegister(RegisterSlug::fromConfig(config: $this->appConfig))
			->setSchema('Account')
			->findAll(['filters' => ['administrationId' => $administrationId], 'limit' => 5000]);

		$rows = [];
		foreach ($found as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end accountsOf()
}//end class
