<?php

/**
 * Backfill Posting Roles
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `Account.postingRole` names the role an account plays in automatic
 * postings, and ChartRoleAccounts resolves a posting's role accounts from the
 * administration's own chart (ledger-booking-types task 8.6c3, design D8e).
 * New administrations get the marks from their chart seed. This step gives
 * them to accounts that exist already: every account whose number and name
 * match a role-marked account of a shipped chart seed (RGS 3.5 MKB, RGS 3.5
 * ZZP, BBV). Matching the name too keeps the charts apart: 1210 is input VAT
 * in the ZZP chart and prepaid costs in the MKB chart. An account that
 * already has a role is never changed. Every account it sets is logged.
 *
 * Runs post-migration, after InitializeSettings has imported the property.
 * Best-effort: a failure warns and never blocks the upgrade.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sets postingRole on existing accounts that match a shipped chart's role account.
 *
 * Reuses BackfillControlAccountRoles' batched read and save-back of an account.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class BackfillPostingRoles extends BackfillControlAccountRoles {

	/**
	 * The shipped chart seeds whose role marks are copied.
	 *
	 * @var list<string>
	 */
	public const SEEDS = ['rgs-3.5-mkb.json', 'rgs-3.5-zzp.json', 'rgs-bbv.json'];

	/**
	 * The administrations that had an account marked in this run.
	 *
	 * @var array<string, true>
	 */
	private array $markedAdministrations = [];

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $settingsService Where the register lives.
	 * @param LoggerInterface           $logger          The logger.
	 * @param ObjectServiceInterface    $objectService   OpenRegister's object service (ADR-083).
	 * @param string                    $seedDirectory   The directory of the chart seeds.
	 */
	public function __construct(
		RegisterLocationInterface $settingsService,
		LoggerInterface $logger,
		ObjectServiceInterface $objectService,
		private readonly string $seedDirectory = __DIR__ . '/../Settings/seeds',
	) {
		parent::__construct(settingsService: $settingsService, logger: $logger, objectService: $objectService);
	}//end __construct()

	/**
	 * The repair-step display name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function getName(): string {
		return 'Shillinq: mark the posting role accounts of existing administrations';
	}//end getName()

	/**
	 * Set the role on every matching account that has none, logging each one.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(IOutput $output): void {
		try {
			$this->registerSlug = $this->settingsService->getRegisterSlug();
			$marked = [];
			foreach ($this->seedRoles() as $number => $byName) {
				$marked = array_merge($marked, $this->markAccounts(number: (string)$number, byName: $byName));
			}

			array_map(static fn (string $line) => $output->info($line), $marked);
			$this->warnUnmarkedRoles(output: $output);
			$this->addLeaseAccounts(output: $output);
			$output->info(sprintf('Shillinq: %d posting role account(s) marked.', count($marked)));
		} catch (Throwable $e) {
			$output->warning('Shillinq: marking the posting role accounts failed: ' . $e->getMessage());
			$this->logger->warning('Shillinq: marking the posting role accounts failed', ['exception' => $e->getMessage()]);
		}//end try
	}//end run()

	/**
	 * Warn, per administration marked in this run, about the roles of the shipped seeds it still has no account for.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	private function warnUnmarkedRoles(IOutput $output): void {
		$seedRoles = $this->seedRoleNames();
		foreach (array_keys($this->markedAdministrations) as $administrationId) {
			$left = array_diff($seedRoles, $this->rolesPresent(administrationId: (string)$administrationId));
			if ($left !== []) {
				$output->warning(self::unmarkedMessage(administrationId: (string)$administrationId, roles: $left));
			}
		}

		$this->markedAdministrations = [];
	}//end warnUnmarkedRoles()

	/**
	 * The upgrade-log line naming the roles an administration has no account for.
	 *
	 * @param string       $administrationId The administration.
	 * @param array<mixed> $roles            The roles left unmarked.
	 *
	 * @return string
	 */
	private static function unmarkedMessage(string $administrationId, array $roles): string {
		$names = array_values($roles);
		sort($names);

		return sprintf(
			'Shillinq: administration %s has no account marked for the role(s) %s; mark one of its accounts before the first posting that needs it.',
			$administrationId,
			implode(', ', $names)
		);
	}//end unmarkedMessage()

	/**
	 * The distinct roles the shipped seeds mark.
	 *
	 * @return list<string>
	 */
	private function seedRoleNames(): array {
		$roles = [];
		foreach ($this->seedRoles() as $byName) {
			$roles = [...$roles, ...array_values($byName)];
		}

		return array_values(array_unique($roles));
	}//end seedRoleNames()

	/**
	 * The roles an administration's accounts are marked with.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<string>
	 */
	private function rolesPresent(string $administrationId): array {
		$filters = ['administrationId' => $administrationId];
		$rows    = $this->readAllRows(objectService: $this->objectService, registerSlug: $this->registerSlug, schema: 'Account', filters: $filters);

		return array_map(fn (mixed $row): string => trim((string)($this->rowPayload(row: $row)['postingRole'] ?? '')), $rows);
	}//end rolesPresent()

	/**
	 * The role-marked accounts of the shipped seeds: number => [lower-case name => role].
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function seedRoles(): array {
		$roles = [];
		foreach (self::SEEDS as $seed) {
			$data = json_decode((string)file_get_contents($this->seedDirectory . '/' . $seed), true);
			foreach (($data['accounts'] ?? []) as $account) {
				$role = (string)($account['postingRole'] ?? '');
				if ($role !== '') {
					$roles[(string)$account['accountNumber']][mb_strtolower(trim((string)$account['name']))] = $role;
				}
			}
		}

		return $roles;
	}//end seedRoles()

	/**
	 * Mark the accounts with one number whose name matches a seed's role account.
	 *
	 * @param string                $number The account number.
	 * @param array<string, string> $byName Lower-case seed name => role.
	 *
	 * @return list<string> One log line per account marked.
	 */
	private function markAccounts(string $number, array $byName): array {
		$lines   = [];
		$filters = ['accountNumber' => $number];
		foreach ($this->readAllRows(objectService: $this->objectService, registerSlug: $this->registerSlug, schema: 'Account', filters: $filters) as $row) {
			$line = $this->markRow(row: $row, byName: $byName);
			if ($line !== '') {
				$lines[] = $line;
			}
		}

		return $lines;
	}//end markAccounts()

	/**
	 * Mark one account when its name matches a seed's role account and it has no role yet.
	 *
	 * @param mixed                 $row    The account row as read.
	 * @param array<string, string> $byName Lower-case seed name => role.
	 *
	 * @return string The log line, '' when the account is left alone.
	 */
	private function markRow(mixed $row, array $byName): string {
		$account = $this->rowPayload(row: $row);
		$role    = $this->roleFor(account: $account, byName: $byName);
		$uuid    = ObjectIdentifier::resolve(saved: $row);
		if ($role === '' || $uuid === '') {
			return '';
		}

		$this->saveAccount(account: ['postingRole' => $role] + $account, uuid: $uuid);
		$this->markedAdministrations[(string)($account['administrationId'] ?? '')] = true;
		$what = trim(($account['accountNumber'] ?? '') . ' ' . ($account['name'] ?? ''));
		return sprintf('Shillinq: account %s in administration %s is now the %s account.', $what, (string)($account['administrationId'] ?? ''), $role);
	}//end markRow()

	/**
	 * The role an account gets: its seed role when its name matches and it has no role yet, else ''.
	 *
	 * @param array<string, mixed>  $account The account.
	 * @param array<string, string> $byName  Lower-case seed name => role.
	 *
	 * @return string
	 */
	private function roleFor(array $account, array $byName): string {
		if ((string)($account['postingRole'] ?? '') !== '') {
			return '';
		}

		return ($byName[mb_strtolower(trim((string)($account['name'] ?? '')))] ?? '');
	}//end roleFor()

	/**
	 * Add the lease accounts of its chart seed to each administration that has none of them.
	 *
	 * The chart an administration was seeded from is the shipped seed its accounts match most; a
	 * chart without lease accounts (the BBV seed) adds nothing. A number already in use is left
	 * as it is and its role is named in a warning.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 */
	private function addLeaseAccounts(IOutput $output): void {
		$read = $this->readAllRows(objectService: $this->objectService, registerSlug: $this->registerSlug, schema: 'Account');
		$rows = array_map(fn (mixed $row): array => $this->rowPayload(row: $row), $read);
		$byAdministration = [];
		foreach ($rows as $account) {
			$administrationId = (string)($account['administrationId'] ?? '');
			if ($administrationId !== '' && $administrationId !== 'template') {
				$byAdministration[$administrationId][] = $account;
			}
		}

		$seeds = $this->seedAccounts();
		foreach ($byAdministration as $administrationId => $accounts) {
			$this->addLeaseAccountsTo(output: $output, administrationId: (string)$administrationId, accounts: $accounts, seeds: $seeds);
		}
	}//end addLeaseAccounts()

	/**
	 * Add the missing lease accounts of one administration's chart seed.
	 *
	 * @param IOutput                                     $output           The repair-step output.
	 * @param string                                      $administrationId The administration.
	 * @param list<array<string, mixed>>                  $accounts         Its accounts.
	 * @param array<string, list<array<string, mixed>>>   $seeds            The seeds' accounts by seed file.
	 *
	 * @return void
	 */
	private function addLeaseAccountsTo(IOutput $output, string $administrationId, array $accounts, array $seeds): void {
		$used  = array_column($accounts, 'accountNumber');
		$roles = array_column($accounts, 'postingRole');
		foreach (self::leaseAccountsOf(seed: $this->chartSeedOf(accounts: $accounts, seeds: $seeds)) as $leaseAccount) {
			if (in_array($leaseAccount['postingRole'], $roles, true) === true) {
				continue;
			}

			if (in_array($leaseAccount['accountNumber'], $used, true) === true) {
				$output->warning(
					sprintf(
						'Shillinq: administration %s uses account number %s for something else, so the %s role is still unmarked; '
						.'mark one of its accounts before the first lease posting.',
						$administrationId,
						$leaseAccount['accountNumber'],
						$leaseAccount['postingRole']
					)
				);
				continue;
			}

			$this->objectService->saveObject(
				object: ['administrationId' => $administrationId] + $leaseAccount,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->registerSlug, schema: 'Account')),
				_rbac: false,
				_multitenancy: false
			);
			$output->info(
				sprintf(
					'Shillinq: account %s %s added to administration %s as the %s account.',
					$leaseAccount['accountNumber'],
					$leaseAccount['name'],
					$administrationId,
					$leaseAccount['postingRole']
				)
			);
		}
	}//end addLeaseAccountsTo()

	/**
	 * The shipped seed an administration's accounts match most, by account number and name.
	 *
	 * @param list<array<string, mixed>>                $accounts The administration's accounts.
	 * @param array<string, list<array<string, mixed>>> $seeds    The seeds' accounts by seed file.
	 *
	 * @return list<array<string, mixed>> The seed's accounts, none when no seed matches.
	 */
	private function chartSeedOf(array $accounts, array $seeds): array {
		$have = [];
		foreach ($accounts as $account) {
			$have[self::identity(account: $account)] = true;
		}

		$best  = [];
		$score = 0;
		foreach ($seeds as $seedAccounts) {
			$matches = count(array_filter($seedAccounts, static fn (array $seedAccount): bool => isset($have[self::identity(account: $seedAccount)])));
			if ($matches > $score) {
				$best  = $seedAccounts;
				$score = $matches;
			}
		}

		return $best;
	}//end chartSeedOf()

	/**
	 * An account's identity in a chart: its number and lower-case name.
	 *
	 * @param array<string, mixed> $account The account.
	 *
	 * @return string
	 */
	private static function identity(array $account): string {
		return ((string)($account['accountNumber'] ?? '') . '|' . mb_strtolower(trim((string)($account['name'] ?? ''))));
	}//end identity()

	/**
	 * The accounts of a seed that carry a lease role.
	 *
	 * @param list<array<string, mixed>> $seed The seed's accounts.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function leaseAccountsOf(array $seed): array {
		$lease = array_filter(
			$seed,
			static fn (array $account): bool => preg_match('/^(lease|rou)-/', (string)($account['postingRole'] ?? '')) === 1
		);

		return array_values(array_map(static fn (array $account): array => ['accountNumber' => (string)$account['accountNumber']] + $account, $lease));
	}//end leaseAccountsOf()

	/**
	 * The accounts of every shipped seed, by seed file.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function seedAccounts(): array {
		$seeds = [];
		foreach (self::SEEDS as $seed) {
			$data         = json_decode((string)file_get_contents($this->seedDirectory . '/' . $seed), true);
			$seeds[$seed] = array_values(($data['accounts'] ?? []));
		}

		return $seeds;
	}//end seedAccounts()
}//end class
