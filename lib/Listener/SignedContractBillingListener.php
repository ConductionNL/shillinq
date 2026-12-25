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
 * year ({@see \OCA\Shillinq\Service\Billing\ContractInvoices::atSigning()}).
 *
 * The customer billed is the one CustomerMaster whose externalReference is the
 * contract's clientRef, the same link BillablePeriodInvoiceService uses for
 * another app's account. No customer, or more than one, means no invoice and a
 * warning: billing the wrong customer is worse than billing late.
 *
 * The work runs off the write that created the contract (ADR-078): the
 * listener defers the contract uuid through OpenRegister's
 * ListenerDeferralService to SignedContractBillingJob, which re-reads the
 * contract and bills it through ContractSigningBiller. Only when deferral is
 * unavailable, switched off or the contract has no uuid does it bill inline,
 * so a signed contract is never left unbilled.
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
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Shillinq\BackgroundJob\SignedContractBillingJob;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractSigningBiller;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Defers the signing invoices of a newly created pipelinq contract.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContractCustomers' row helpers are pure static functions.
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
	public const SOURCE_REGISTER = ContractSigningBiller::SOURCE_REGISTER;

	/**
	 * The contract schema slug.
	 *
	 * @var string
	 */
	public const SOURCE_SCHEMA = ContractSigningBiller::SOURCE_SCHEMA;

	/**
	 * The deferral dedupe prefix: one billing job per contract.
	 *
	 * @var string
	 */
	private const HANDLER_KEY = 'shillinq.signed-contract-billing';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the entity's register and schema.
	 * @param ContractSigningBiller           $biller         Bills a contract (inline fallback).
	 * @param ContainerInterface              $container      Resolves the deferral service lazily.
	 * @param LoggerInterface                 $logger         Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ContractSigningBiller $biller,
		private readonly ContainerInterface $container,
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
			$this->dispatch(entity: $event->getObject());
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
	 * Defer the billing of a contract made from a quote; bill inline when deferral is unavailable.
	 *
	 * @param object $entity The contract entity.
	 *
	 * @return void
	 */
	private function dispatch(object $entity): void {
		if (ContractCustomers::billable(contract: ContractCustomers::dataOf(row: $entity)) === false) {
			return;
		}

		$uuid     = self::uuidOf(entity: $entity);
		$deferral = $this->resolveDeferral();
		if ($deferral === null || $uuid === '' || $deferral->isDeferralEnabled() === false) {
			$this->biller->bill(row: $entity);
			return;
		}

		$deferral->defer(jobClass: SignedContractBillingJob::class, entry: ['uuid' => $uuid], dedupeKey: self::HANDLER_KEY.'|'.$uuid);
	}//end dispatch()

	/**
	 * The contract's uuid, or '' when the entity has none.
	 *
	 * @param object $entity The contract entity.
	 *
	 * @return string
	 */
	private static function uuidOf(object $entity): string {
		if (method_exists($entity, 'getUuid') === false) {
			return '';
		}

		return (string) $entity->getUuid();
	}//end uuidOf()

	/**
	 * OpenRegister's deferral service, or null when it cannot be resolved.
	 *
	 * @return ListenerDeferralService|null
	 */
	private function resolveDeferral(): ?ListenerDeferralService {
		try {
			$deferral = $this->container->get(ListenerDeferralService::class);
		} catch (Throwable $e) {
			return null;
		}

		if (($deferral instanceof ListenerDeferralService) === false) {
			return null;
		}

		return $deferral;
	}//end resolveDeferral()
}//end class
