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
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sets postingRole on existing accounts that match a shipped chart's role account.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class BackfillPostingRoles implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * The shipped chart seeds whose role marks are copied.
	 *
	 * @var list<string>
	 */
	public const SEEDS = ['rgs-3.5-mkb.json', 'rgs-3.5-zzp.json', 'rgs-bbv.json'];

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $settingsService Where the register lives.
	 * @param LoggerInterface           $logger          The logger.
	 * @param ObjectServiceInterface    $objectService   OpenRegister's object service (ADR-083).
	 * @param string                    $seedDirectory   The directory of the chart seeds.
	 */
	public function __construct(
		private readonly RegisterLocationInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly string $seedDirectory = __DIR__ . '/../Settings/seeds',
	) {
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
	 * Set the role on every matching account that has none.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(IOutput $output): void {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();
			$set = 0;
			foreach ($this->seedRoles() as $number => $byName) {
				$set += $this->markAccounts(output: $output, registerSlug: $registerSlug, number: (string)$number, byName: $byName);
			}

			$output->info(sprintf('Shillinq: %d posting role account(s) marked.', $set));
		} catch (Throwable $e) {
			$output->warning('Shillinq: marking the posting role accounts failed: ' . $e->getMessage());
			$this->logger->warning('Shillinq: marking the posting role accounts failed', ['exception' => $e->getMessage()]);
		}//end try
	}//end run()

	/**
	 * The role-marked accounts of the shipped seeds: number => [lower-case name => role].
	 *
	 * @return array<string, array<string, string>>
	 */
	public function seedRoles(): array {
		$roles = [];
		foreach (self::SEEDS as $seed) {
			$data = json_decode((string)file_get_contents($this->seedDirectory . '/' . $seed), true);
			foreach (($data['accounts'] ?? []) as $account) {
				$role = (string)($account['postingRole'] ?? '');
				if ($role === '') {
					continue;
				}

				$roles[(string)$account['accountNumber']][mb_strtolower(trim((string)$account['name']))] = $role;
			}
		}

		return $roles;
	}//end seedRoles()

	/**
	 * Set the role on the accounts with one number whose name matches a seed's role account.
	 *
	 * @param IOutput               $output       The repair-step output.
	 * @param string                $registerSlug The register slug.
	 * @param string                $number       The account number.
	 * @param array<string, string> $byName       Lower-case seed name => role.
	 *
	 * @return int The number of accounts marked.
	 */
	private function markAccounts(IOutput $output, string $registerSlug, string $number, array $byName): int {
		$marked = 0;
		$rows = $this->readAllRows(
			objectService: $this->objectService,
			registerSlug: $registerSlug,
			schema: 'Account',
			filters: ['accountNumber' => $number]
		);
		foreach ($rows as $row) {
			$account = $this->rowPayload(row: $row);
			$uuid = ObjectIdentifier::resolve(saved: $row);
			$role = ($byName[mb_strtolower(trim((string)($account['name'] ?? '')))] ?? '');
			if ($uuid === '' || $role === '' || (string)($account['postingRole'] ?? '') !== '') {
				continue;
			}

			$account['postingRole'] = $role;
			$this->objectService->saveObject(
				object: $this->withoutMetadata(row: $account),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $registerSlug, schema: 'Account'),
					uuid: $uuid
				),
				_rbac: false,
				_multitenancy: false
			);
			$marked++;
			$output->info(
				sprintf(
					'Shillinq: account %s %s in administration %s is now the %s account.',
					$number,
					(string)($account['name'] ?? ''),
					(string)($account['administrationId'] ?? ''),
					$role
				)
			);
		}//end foreach

		return $marked;
	}//end markAccounts()

	/**
	 * A row without its id and OpenRegister metadata, ready to save back.
	 *
	 * @param array<string, mixed> $row The row as read.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function withoutMetadata(array $row): array {
		$data = [];
		foreach ($row as $key => $value) {
			if ($key === 'id' || str_starts_with((string)$key, '@') === true) {
				continue;
			}

			$data[$key] = $value;
		}

		return $data;
	}//end withoutMetadata()
}//end class
