<?php

/**
 * Shillinq ExpenseClaimSwitchCheck
 *
 * Reads an administration's approved expense claims and lists what a type 1 booking would refuse (task 8.4c2a).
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
use OCA\Shillinq\Kernel\Contracts\MaterialiseGlTransactionActionInterface;
use OCA\Shillinq\Lifecycle\Action\ExpenseClaimPosting;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\ExpenseAccountResolver;
use OCA\Shillinq\Service\Ledger\Booking\AccountLedgers;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use OCA\Shillinq\Service\Ledger\Booking\UnbookableEntryLines;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\IAppConfig;
use RuntimeException;

/**
 * The read-only check before the ExpenseClaimEntry post declaration switches to the journal path.
 *
 * An approved claim is the one a switched-on `post` books. Each is mapped as the action maps it
 * (`ExpenseClaimPosting`); a claim that cannot be mapped is listed with the mapper's reason, and a
 * mapped line whose account number names no single account with the journal's refusal. It writes nothing.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class ExpenseClaimSwitchCheck {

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
	 * @param ExpenseAccountResolver $expenseAccounts  The account of each claim line.
	 * @param IAppConfig             $appConfig        The app configuration.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly ExpenseAccountResolver $expenseAccounts,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The approved claims of the administration that the journal would refuse, per line.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return list<array{id:string,journalNumber:string,accountNumber:string,reason:string}>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(string $administrationId): array {
		$register = new BookingConfiguration(objectService: $this->objectService, register: $this->registerLocation->getRegisterSlug());
		$scope    = ['filters' => ['administrationId' => $administrationId], 'limit' => self::LIMIT];
		$approved = static fn (array $claim): bool => ($claim['state'] ?? '') === 'approved';
		$claims   = array_values(array_filter($register->rows(schema: 'ExpenseClaimEntry', query: $scope), $approved));
		$scan     = new UnbookableEntryLines(ledgers: new AccountLedgers(accounts: $register->rows(schema: 'Account', query: $scope)));
		$rows     = [];
		foreach ($claims as $claim) {
			$rows = array_merge($rows, $this->ofClaim(claim: $claim, scan: $scan));
		}

		return $rows;
	}//end run()

	/**
	 * The refused lines of one claim, or the reason it cannot be mapped.
	 *
	 * @param array<string,mixed>  $claim The claim.
	 * @param UnbookableEntryLines $scan  The scan over the administration's accounts.
	 *
	 * @return list<array{id:string,journalNumber:string,accountNumber:string,reason:string}>
	 */
	private function ofClaim(array $claim, UnbookableEntryLines $scan): array {
		$id     = (string) ($claim['id'] ?? '');
		$number = (string) ($claim['claimNumber'] ?? '');
		try {
			$mapped = $this->posting()->map(claim: $claim, sourceId: $id);
		} catch (RuntimeException $exception) {
			$reason = 'Cannot be mapped, on either path: '.$exception->getMessage();
			return [['id' => $id, 'journalNumber' => $number, 'accountNumber' => '', 'reason' => $reason]];
		}

		return $scan->inEntries(entries: [['id' => $id, 'journalNumber' => $number, 'lines' => $mapped['lines']]]);
	}//end ofClaim()

	/**
	 * The claim mapper the materialise action uses, with the configured input VAT account.
	 *
	 * @return ExpenseClaimPosting
	 */
	private function posting(): ExpenseClaimPosting {
		$key      = MaterialiseGlTransactionActionInterface::CFG_INPUT_VAT_ACCOUNT;
		$inputVat = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		if ($inputVat === '') {
			$inputVat = MaterialiseGlTransactionAction::DEFAULT_ACCOUNTS[$key];
		}

		return new ExpenseClaimPosting(
			objectService: $this->objectService,
			register: $this->registerLocation->getRegisterSlug(),
			accounts: $this->expenseAccounts,
			inputVatAccount: $inputVat
		);
	}//end posting()
}//end class
