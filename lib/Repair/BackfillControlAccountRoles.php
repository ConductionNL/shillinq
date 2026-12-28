<?php

/**
 * Backfill Control Account Roles
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `Account.controlAccountFor` names the ledger that owns a control account,
 * and a journal entry by hand on such an account is refused
 * (ledger-booking-rules REQ-LBR-001, REQ-LBR-002). New administrations get
 * the role from the RGS MKB seed. This step gives it to accounts that exist
 * already: the four accounts the sub-ledgers book to (receivables 1100,
 * payables 2000, input VAT 1230, output VAT 2110), and only where the
 * account still carries the seed's name, so an administration on another
 * chart whose 1100 means something else is left alone. An account that
 * already has a role is never changed. Every account it sets is logged.
 *
 * Payroll accounts get no role here: humaniq's payroll journal does not yet
 * say it comes from humaniq, so a payroll role would refuse it.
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
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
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
 * Sets controlAccountFor on the existing control accounts of the seed chart.
 *
 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
 */
class BackfillControlAccountRoles implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * Account number => [the seed chart's name, the control role].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public const CONTROL_ACCOUNTS = [
		'1100' => ['Debiteuren', 'receivables'],
		'2000' => ['Crediteuren', 'payables'],
		'1230' => ['BTW-vordering', 'vat'],
		'2110' => ['BTW-schuld', 'vat'],
	];

	/**
	 * The register the accounts live in, set when the step runs.
	 *
	 * @var string
	 */
	protected string $registerSlug = '';

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $settingsService Where the register lives (slug + OpenRegister availability).
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 */
	public function __construct(
		protected readonly RegisterLocationInterface $settingsService,
		protected readonly LoggerInterface $logger,
		protected readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The repair-step display name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
	 */
	public function getName(): string {
		return 'Shillinq: mark the receivables, payables and VAT accounts as control accounts';
	}//end getName()

	/**
	 * Set the role on every matching account that has none.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
	 */
	public function run(IOutput $output): void {
		try {
			$registerSlug = $this->settingsService->getRegisterSlug();
			$this->registerSlug = $registerSlug;
			$set = 0;
			foreach (self::CONTROL_ACCOUNTS as $number => $nameAndRole) {
				$set += $this->markControlAccounts(output: $output, registerSlug: $registerSlug, seed: [(string)$number, ...$nameAndRole]);
			}

			$output->info(sprintf('Shillinq: %d control account(s) marked.', $set));
		} catch (Throwable $e) {
			$output->warning('Shillinq: marking the control accounts failed: ' . $e->getMessage());
			$this->logger->warning('Shillinq: marking the control accounts failed', ['exception' => $e->getMessage()]);
		}//end try
	}//end run()

	/**
	 * Set the role on the accounts with one seed number that have none.
	 *
	 * @param IOutput $output The repair-step output.
	 * @param string $registerSlug The register slug.
	 * @param array{0: string, 1: string, 2: string} $seed The seed account number, its name and the control role.
	 *
	 * @return int The number of accounts marked.
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
	 */
	private function markControlAccounts(IOutput $output, string $registerSlug, array $seed): int {
		[$number, $name, $role] = $seed;
		$marked = 0;
		$rows = $this->readAllRows(
			objectService: $this->objectService,
			registerSlug: $registerSlug,
			schema: 'Account',
			filters: ['accountNumber' => (string)$number]
		);
		foreach ($rows as $row) {
			$account = $this->rowPayload(row: $row);
			$uuid = ObjectIdentifier::resolve(saved: $row);
			if ($uuid === '' || $this->needsRole(account: $account, name: $name) === false) {
				continue;
			}

			$account['controlAccountFor'] = $role;
			$this->saveAccount(account: $account, uuid: $uuid);
			$marked++;
			$output->info(
				sprintf(
					'Shillinq: account %s %s in administration %s is now the %s control account.',
					(string)$number,
					$name,
					(string)($account['administrationId'] ?? ''),
					$role
				)
			);
		}//end foreach

		return $marked;
	}//end markControlAccounts()

	/**
	 * Whether an account still carries the seed's name and has no role yet.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param string $name The seed chart's name for its number.
	 *
	 * @return bool
	 */
	private function needsRole(array $account, string $name): bool {
		if ((string)($account['controlAccountFor'] ?? '') !== '') {
			return false;
		}

		return mb_strtolower(trim((string)($account['name'] ?? ''))) === mb_strtolower($name);
	}//end needsRole()

	/**
	 * Save an account back over its own record.
	 *
	 * @param array<string, mixed> $account The account as read.
	 * @param string               $uuid    The record to overwrite.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
	 */
	protected function saveAccount(array $account, string $uuid): void {
		$this->objectService->saveObject(
			object: $this->withoutMetadata(row: $account),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->registerSlug, schema: 'Account'),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveAccount()

	/**
	 * A row without its id and OpenRegister metadata, ready to save back.
	 *
	 * @param array<string, mixed> $row The row as read.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/bookkeeping-chart-of-accounts/spec.md
	 */
	protected function withoutMetadata(array $row): array {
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
