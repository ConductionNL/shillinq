<?php

/**
 * Balance Guard
 *
 * ADR-031 exception-path lifecycle guard for GLTransaction balance invariant.
 * This guard is registered because OpenRegister's x-openregister-lifecycle
 * engine cannot yet express cross-schema aggregation queries (cross-line SUM)
 * inside the declarative `requires:` clause. The single method isBalanced()
 * performs the balance check in PHP and is referenced from the GLTransaction
 * schema's x-openregister-lifecycle.transitions.post.requires clause.
 *
 * ADR-031 exception reason: cross-schema aggregation (SUM of child GLLine rows
 * grouped by side) is not yet expressible in the declarative lifecycle DSL.
 * When the engine gains that capability, replace this reference with a
 * declarative condition and delete this file.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookkeeping-general-ledger/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Support\Cents;

/**
 * Lifecycle precondition guard for GLTransaction balance invariant.
 *
 * Referenced from shillinq_register.json GLTransaction.x-openregister-lifecycle
 * transitions.post.requires as OCA\Shillinq\Lifecycle\BalanceGuard::isBalanced.
 *
 * @spec openspec/changes/bookkeeping-general-ledger/tasks.md#task-7
 */
class BalanceGuard {
	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param IAppConfig $appConfig App config for register slug.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns true iff the GLTransaction's child lines are balanced (debit = credit).
	 *
	 * Queries all GLLine records for the given transactionId and computes
	 * SUM(amount WHERE side='debit') == SUM(amount WHERE side='credit') using
	 * integer-cent arithmetic to avoid IEEE-754 float equality issues.
	 *
	 * Fail-closed: returns false on any exception (REQ-GL-005 / CWE-863).
	 *
	 * @param string $transactionId The GLTransaction.id to check.
	 *
	 * @return bool True when the transaction is balanced and may be posted.
	 *
	 * @spec openspec/changes/bookkeeping-general-ledger/tasks.md#task-7
	 */
	public function isBalanced(string $transactionId): bool {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($register === '') {
				$register = 'shillinq';
			}

			$lines = $objectService
				->setRegister($register)
				->setSchema('GLLine')
				->findAll(['filters' => ['transactionId' => $transactionId]]);

			$debitCents = 0;
			$creditCents = 0;
			foreach ($lines as $row) {
				$line = self::lineOf(row: $row);
				$cents = Cents::fromAmount(amount: ($line['amount'] ?? 0));
				if (($line['side'] ?? '') === 'debit') {
					$debitCents += $cents;
					continue;
				}

				$creditCents += $cents;
			}

			return $debitCents === $creditCents;
		} catch (\Throwable $e) {
			$this->logger->error(
				'BalanceGuard: balance check failed — denying post transition (fail-closed)',
				['transactionId' => $transactionId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end isBalanced()

	/**
	 * A findAll() row as its payload.
	 *
	 * ObjectService::findAll() hands back ObjectEntity rows. Reading one as an
	 * array threw, the catch above denied the post, and so every GLTransaction
	 * `post` was refused as unbalanced however its lines added up.
	 *
	 * @param mixed $row An array row or an ObjectEntity.
	 *
	 * @return array<string,mixed> The row's payload.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
	 */
	private static function lineOf(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end lineOf()

	/**
	 * Returns true iff an AP invoice's own amounts add up: the sum of
	 * `lines[].amount` plus `taxAmount` equals `totalAmount`, in integer cents.
	 *
	 * This is the guard `APTransaction.issue` declares. It takes the object
	 * array RegisterRequiresGuardAdapter hands it; isBalanced() cannot serve
	 * that transition because it takes a GLTransaction id, and an AP invoice
	 * has no GL lines before it is issued (REQ-BPR-001).
	 *
	 * Fail-closed: returns false when the invoice has no lines or a line
	 * carries no numeric amount.
	 *
	 * @param array<string,mixed> $object The APTransaction being issued.
	 *
	 * @return bool True when the invoice's amounts add up and it may be issued.
	 *
	 * @spec openspec/changes/archive/2026-09-29-banking-payment-run/tasks.md#task-1.1
	 */
	public function isInvoiceBalanced(array $object): bool {
		$lineCents = self::lineCents(lines: ($object['lines'] ?? []));
		if ($lineCents === null) {
			return false;
		}

		$taxCents = Cents::fromAmount(amount: ($object['taxAmount'] ?? 0));
		$totalCents = Cents::fromAmount(amount: ($object['totalAmount'] ?? 0));

		if (($lineCents + $taxCents) === $totalCents) {
			return true;
		}

		$this->logger->info(
			'BalanceGuard: AP invoice does not add up, denying issue',
			[
				'invoiceNumber' => (string)($object['invoiceNumber'] ?? ''),
				'linesPlusTax' => sprintf('%.2f', (($lineCents + $taxCents) / 100)),
				'totalAmount' => sprintf('%.2f', ($totalCents / 100)),
			]
		);
		return false;
	}//end isInvoiceBalanced()

	/**
	 * The summed line amounts in cents, or null when there are no lines or a line carries no numeric amount.
	 *
	 * @param mixed $lines The invoice's lines.
	 *
	 * @return int|null
	 */
	private static function lineCents(mixed $lines): int|null {
		if (is_array($lines) === false || $lines === []) {
			return null;
		}

		$lineCents = 0;
		foreach ($lines as $line) {
			if (self::hasNumericAmount(line: $line) === false) {
				return null;
			}

			$lineCents += Cents::fromAmount(amount: $line['amount']);
		}

		return $lineCents;
	}//end lineCents()

	/**
	 * Whether a line is an object with a numeric amount.
	 *
	 * @param mixed $line One invoice line.
	 *
	 * @return bool
	 */
	private static function hasNumericAmount(mixed $line): bool {
		return (is_array($line) === true && is_numeric($line['amount'] ?? null) === true);
	}//end hasNumericAmount()
}//end class
