<?php

/**
 * Shillinq PayoutPostingRule.
 *
 * The one balanced journal entry that books a provider payout: debit the bank
 * account for the net amount, debit the fee account for the fees, debit the
 * debtors for each refund and chargeback, and credit the clearing account,
 * where the captures were booked, for the gross amount.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Payout
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.4
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Payout;

use InvalidArgumentException;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\PaymentRevenueAccountResolver;
use OCP\IAppConfig;
use RuntimeException;
use OCA\Shillinq\Support\Cents;

/**
 * Builds the journal entry of a provider payout.
 *
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.4
 */
class PayoutPostingRule {

	/**
	 * App config key holding the payout posting accounts, as JSON per provider:
	 * `{"mollie": {"bank": "1020", "fees": "4720", "debtors": "1100"}}`.
	 */
	public const CONFIG_KEY = 'payoutPostingAccounts';

	/**
	 * The accounts used when a provider names none: the RGS bank, bank costs and debtors accounts.
	 *
	 * @var array{bank: string, fees: string, debtors: string}
	 */
	public const DEFAULT_ACCOUNTS = [
		'bank' => ChartRoleAccounts::DEFAULTS['bank'],
		'fees' => ChartRoleAccounts::DEFAULTS['bank-fees'],
		'debtors' => ChartRoleAccounts::DEFAULTS['receivables'],
	];

	/**
	 * The chart role of each posting account, resolved per administration (ledger-booking-types task 8.6c3).
	 *
	 * @var array{bank: string, fees: string, debtors: string}
	 */
	private const CHART_ROLES = [
		'bank' => 'bank',
		'fees' => 'bank-fees',
		'debtors' => 'receivables',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig    App config for the posting accounts.
	 * @param ChartRoleAccounts|null $roleAccounts The role accounts of the administration's chart; without it the RGS 3.5 MKB defaults apply.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.4
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?ChartRoleAccounts $roleAccounts = null,
	) {
	}//end __construct()

	/**
	 * The posting accounts of a provider: bank, fees, debtors and clearing.
	 *
	 * The clearing account is the one the captures are booked to
	 * (`paymentRevenueAccounts.clearing`).
	 *
	 * A provider's configured account wins; else the administration's own
	 * chart account for the role; else the RGS 3.5 MKB default.
	 *
	 * @param string $provider         The payment provider, e.g. `mollie`.
	 * @param string $administrationId The administration the payout belongs to; '' for the defaults.
	 *
	 * @return array{bank: string, fees: string, debtors: string, clearing: string}
	 *
	 * @throws RuntimeException When the administration's chart has no account for a role.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.4
	 */
	public function accounts(string $provider, string $administrationId = ''): array {
		$configured = $this->configuredFor(provider: $provider);
		$accounts   = [];
		foreach (self::CHART_ROLES as $key => $role) {
			$accounts[$key] = trim((string)($configured[$key] ?? ''));
			if ($accounts[$key] === '') {
				$accounts[$key] = $this->chartAccount(role: $role, administrationId: $administrationId);
			}
		}

		$accounts['clearing'] = ((new PaymentRevenueAccountResolver(appConfig: $this->appConfig))->resolve(requestType: 'clearing') ?? 'clearing');
		return $accounts;
	}//end accounts()

	/**
	 * The accounts a provider names in the app configuration.
	 *
	 * @param string $provider The payment provider.
	 *
	 * @return array<string, mixed>
	 */
	private function configuredFor(string $provider): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, ''), true);
		if (is_array($decoded) === true && is_array($decoded[$provider] ?? null) === true) {
			return $decoded[$provider];
		}

		return [];
	}//end configuredFor()

	/**
	 * A role's account in the payout's administration, the RGS default without a chart resolver.
	 *
	 * @param string $role             The chart role.
	 * @param string $administrationId The administration.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the administration's chart has no account for the role.
	 */
	private function chartAccount(string $role, string $administrationId): string {
		if ($this->roleAccounts === null) {
			return ChartRoleAccounts::DEFAULTS[$role];
		}

		return $this->roleAccounts->accountFor(role: $role, administrationId: $administrationId);
	}//end chartAccount()

	/**
	 * The journal entry that books the payout, balanced to the cent.
	 *
	 * @param array<string, mixed> $payout The matched ProviderPayout.
	 *
	 * @return array<string, mixed> A draft JournalEntry with its lines.
	 *
	 * @throws InvalidArgumentException When the payout's amounts do not add up: net + fees + refunds + chargebacks must be gross.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.4
	 */
	public function journal(array $payout): array {
		$reference = (string)($payout['settlementReference'] ?? '');
		$provider = (string)($payout['provider'] ?? '');
		$gross = $this->cents(value: ($payout['amountGross'] ?? null));
		$net = $this->cents(value: ($payout['amountNet'] ?? null));
		$fees = $this->cents(value: ($payout['amountFees'] ?? null));
		$returned = $this->returnedLines(payout: $payout);
		$returnedTotal = array_sum(array_column($returned, 'cents'));

		if ($reference === '' || $gross <= 0) {
			throw new InvalidArgumentException('A payout needs a settlement reference and a gross amount to be booked.');
		}

		if ($net + $fees + $returnedTotal !== $gross) {
			throw new InvalidArgumentException(
				sprintf(
					'Payout %s does not add up: net %s + fees %s + refunds and chargebacks %s is not the gross %s.',
					$reference,
					$this->money(cents: $net),
					$this->money(cents: $fees),
					$this->money(cents: $returnedTotal),
					$this->money(cents: $gross)
				)
			);
		}

		$accounts = $this->accounts(provider: $provider, administrationId: (string)($payout['administrationId'] ?? ''));
		$memo = sprintf('Payout %s %s', $provider, $reference);
		$lines = [$this->line(leg: ['account' => $accounts['bank'], 'side' => 'debit', 'cents' => $net], description: $memo)];
		if ($fees > 0) {
			$lines[] = $this->line(leg: ['account' => $accounts['fees'], 'side' => 'debit', 'cents' => $fees], description: $memo . ' fees');
		}

		foreach ($returned as $line) {
			$lines[] = $this->line(leg: ['account' => $accounts['debtors'], 'side' => 'debit', 'cents' => $line['cents']], description: $line['description']);
		}

		$lines[] = $this->line(leg: ['account' => $accounts['clearing'], 'side' => 'credit', 'cents' => $gross], description: $memo);

		return [
			'journalNumber' => 'PO-' . $reference,
			'entryDate' => substr((string)($payout['settledAt'] ?? ''), 0, 10),
			'description' => $memo,
			'journalType' => 'manual',
			'approvalState' => 'not-required',
			'administrationId' => (string)($payout['administrationId'] ?? ''),
			'state' => 'draft',
			'lines' => array_values(array_filter($lines, static fn (array $line): bool => $line['amount'] > 0)),
		];
	}//end journal()

	/**
	 * The refund and chargeback lines, in cents, each against the invoice it concerns.
	 *
	 * @param array<string, mixed> $payout The payout.
	 *
	 * @return list<array{cents: int, description: string}>
	 */
	private function returnedLines(array $payout): array {
		$returned = [];
		foreach ((array)($payout['lines'] ?? []) as $line) {
			if (is_array($line) === false || in_array(($line['type'] ?? ''), ['refund', 'chargeback'], true) === false) {
				continue;
			}

			$description = sprintf('%s %s', ucfirst((string)$line['type']), (string)($line['providerPaymentId'] ?? ''));
			if (trim((string)($line['matchedObjectId'] ?? '')) !== '') {
				$description .= ' on ' . (string)$line['matchedObjectId'];
			}

			$returned[] = ['cents' => abs($this->cents(value: ($line['amount'] ?? null))), 'description' => $description];
		}

		return $returned;
	}//end returnedLines()

	/**
	 * One journal line.
	 *
	 * @param array{account: string, side: string, cents: int} $leg The account number, `debit` or `credit`, and the amount in cents.
	 * @param string $description The line's description.
	 *
	 * @return array{accountNumber: string, side: string, amount: float, description: string}
	 */
	private function line(array $leg, string $description): array {
		return ['accountNumber' => $leg['account'], 'side' => $leg['side'], 'amount' => round(($leg['cents'] / 100), 2), 'description' => $description];
	}//end line()

	/**
	 * An amount in whole cents; 0 when absent.
	 *
	 * @param mixed $value The amount.
	 *
	 * @return int
	 */
	private function cents(mixed $value): int {
		if (is_numeric($value) === false) {
			return 0;
		}

		return Cents::fromEuros(amount: $value);
	}//end cents()

	/**
	 * Cents as a two-decimal amount.
	 *
	 * @param int $cents The amount in cents.
	 *
	 * @return string
	 */
	private function money(int $cents): string {
		return number_format(($cents / 100), 2, '.', '');
	}//end money()
}//end class
