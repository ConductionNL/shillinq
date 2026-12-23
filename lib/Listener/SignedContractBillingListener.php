<?php

/**
 * Signed Contract Billing Listener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote the client signs becomes a pipelinq salesContract (pipelinq
 * QuoteContract::make, sourceQuoteRef set). When that contract is created,
 * this listener drafts its signing invoices: the one-off lines, hosting for
 * the rest of the signing year and, on or after the billing day, the next
 * year ({@see ContractInvoices::atSigning()} on an instance).
 *
 * The customer billed is the one CustomerMaster whose externalReference is the
 * contract's clientRef, the same link BillablePeriodInvoiceService uses for
 * another app's account. No customer, or more than one, means no invoice and a
 * warning: billing the wrong customer is worse than billing late.
 *
 * Idempotent through ContractInvoiceWriter: a number already written answers
 * with the existing invoice, so a replayed event bills nobody twice.
 * Fail-soft: the contract is already saved when this runs.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractInvoices;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Drafts the signing invoices of a newly created pipelinq contract.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContractInvoices' rules are pure static functions, called as such.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class SignedContractBillingListener implements IEventListener {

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
	private const DRAFTED = 'SignedContractBillingListener: signing invoices drafted';

	/**
	 * The warning when no single customer matches.
	 *
	 * @var string
	 */
	private const NO_CUSTOMER = 'SignedContractBillingListener: no single customer has the clientRef as externalReference, not billed';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the entity's register and schema.
	 * @param ContractBillingPlan             $plan           The configured billing day.
	 * @param ContractInvoiceWriter           $writer         Writes each invoice once.
	 * @param ContractCustomers               $customers      Maps the client to its shillinq customer.
	 * @param LoggerInterface                 $logger         Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ContractBillingPlan $plan,
		private readonly ContractInvoiceWriter $writer,
		private readonly ContractCustomers $customers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OR ObjectCreatedEvent on a pipelinq salesContract.
	 *
	 * @param Event $event OR object lifecycle event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false || $this->isContract(entity: $event->getObject()) === false) {
			return;
		}

		try {
			$this->bill(entity: $event->getObject());
		} catch (Throwable $e) {
			$this->logger->warning(
				'SignedContractBillingListener: signing invoices not drafted (fail-soft)',
				['exception' => $e->getMessage()]
			);
		}

	}//end handle()

	/**
	 * Whether the entity is a pipelinq salesContract.
	 *
	 * @param object $entity The created object.
	 *
	 * @return bool
	 */
	private function isContract(object $entity): bool {
		return $this->schemaResolver->matchesRegisterAndSchema(
			entity: $entity,
			registerSlug: self::SOURCE_REGISTER,
			schemaSlug: self::SOURCE_SCHEMA
		);
	}//end isContract()

	/**
	 * Draft the invoices of one signed contract.
	 *
	 * @param object $entity The contract entity.
	 *
	 * @return void
	 */
	private function bill(object $entity): void {
		$contract = ContractCustomers::dataOf(row: $entity);
		if (ContractCustomers::billable(contract: $contract) === false) {
			return;
		}

		$context = $this->customers->contextFor(row: $entity, billingDay: $this->plan->billingDay());
		if ($context === null) {
			$this->logger->warning(self::NO_CUSTOMER, ['contract' => ObjectIdentifier::resolve(saved: $entity), 'client' => $contract['clientRef'] ?? '']);
			return;
		}

		$written = $this->writer->write(invoices: (new ContractInvoices(context: $context))->atSigning(contract: $contract));
		$this->logger->info(self::DRAFTED, ['contract' => $context->contractId, 'invoices' => array_keys($written)]);

	}//end bill()
}//end class
