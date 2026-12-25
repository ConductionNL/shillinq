<?php

/**
 * Contract signing biller
 *
 * Drafts the signing invoices of a pipelinq salesContract made from a signed
 * quote: the one-off part and the rest of the signing year, to the one
 * CustomerMaster whose externalReference is the contract's clientRef. Runs
 * from SignedContractBillingJob, off the write that created the contract
 * (ADR-078), and re-reads the contract there; inline only when deferral is
 * unavailable.
 *
 * Billing runs in system context: the deferred job restores the portal client
 * who accepted the quote as the actor, and the client's RBAC must not decide
 * whether the contract, the customer or an earlier invoice is found.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Billing;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bills one signed contract, by row or by uuid.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContractCustomers' row helpers are pure static functions.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractSigningBiller {

	/**
	 * The register that holds the contracts.
	 *
	 * @var string
	 */
	public const SOURCE_REGISTER = 'pipelinq';

	/**
	 * The contract schema slug.
	 *
	 * @var string
	 */
	public const SOURCE_SCHEMA = 'salesContract';

	/**
	 * The log line when a contract's signing invoices are drafted.
	 *
	 * @var string
	 */
	private const DRAFTED = 'ContractSigningBiller: signing invoices drafted';

	/**
	 * The warning when no single customer matches.
	 *
	 * @var string
	 */
	private const NO_CUSTOMER = 'ContractSigningBiller: no single customer has the clientRef as externalReference, not billed';

	/**
	 * Constructor.
	 *
	 * @param ContractBillingPlan    $plan          The configured billing day.
	 * @param ContractCustomers      $customers     Maps the client to its shillinq customer.
	 * @param ContractInvoiceWriter  $writer        Writes each invoice once.
	 * @param ObjectServiceInterface $objectService Re-reads the contract by uuid.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private readonly ContractBillingPlan $plan,
		private readonly ContractCustomers $customers,
		private readonly ContractInvoiceWriter $writer,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Draft the signing invoices of the contract with this uuid, as it is now.
	 *
	 * Does nothing when the contract is gone. Safe to repeat: the writer
	 * writes each invoice number once.
	 *
	 * @param string $uuid The contract uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function billByUuid(string $uuid): void {
		$row = $this->current(uuid: $uuid);
		if ($row !== null) {
			$this->bill(row: $row);
		}
	}//end billByUuid()

	/**
	 * Draft the signing invoices of one contract row, array or entity.
	 *
	 * @param mixed $row The contract.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function bill(mixed $row): void {
		$contract = ContractCustomers::dataOf(row: $row);
		if (ContractCustomers::billable(contract: $contract) === false) {
			return;
		}

		$context = $this->customers->contextFor(row: $row, billingDay: $this->plan->billingDay());
		if ($context === null) {
			$this->logger->warning(self::NO_CUSTOMER, ['contract' => ObjectIdentifier::resolve(saved: $row), 'client' => $contract['clientRef'] ?? '']);
			return;
		}

		$written = $this->writer->write(invoices: (new ContractInvoices(context: $context))->atSigning(contract: $contract));
		$this->logger->info(self::DRAFTED, ['contract' => $context->contractId, 'invoices' => array_keys($written)]);
	}//end bill()

	/**
	 * The contract with this uuid as stored now, or null when it is gone or unreadable.
	 *
	 * @param string $uuid The contract uuid.
	 *
	 * @return mixed The entity, or null.
	 */
	private function current(string $uuid): mixed {
		if ($uuid === '') {
			return null;
		}

		try {
			$scoped = $this->objectService->setRegister(self::SOURCE_REGISTER)->setSchema(self::SOURCE_SCHEMA);
			return $scoped->find($uuid, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning('ContractSigningBiller: contract could not be re-read', ['uuid' => $uuid, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end current()
}//end class
