<?php

/**
 * Signed contract billing job
 *
 * Drafts the signing invoices of a signed pipelinq contract after the write
 * that created it (ADR-078). SignedContractBillingListener defers here
 * through OpenRegister's ListenerDeferralService; ActorForwardedJob restores
 * the acting user first, so the invoices are written as that user. Each
 * entry carries only the contract uuid: the biller re-reads the contract, so
 * a contract deleted in between bills nothing.
 *
 * @category BackgroundJob
 * @package  OCA\Shillinq\BackgroundJob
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

namespace OCA\Shillinq\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ActorForwardedJob;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Shillinq\Service\Billing\ContractSigningBiller;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bills each deferred signed contract, fail-soft per contract.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class SignedContractBillingJob extends ActorForwardedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory          $time         Time factory.
	 * @param IUserSession          $userSession  Restores the acting user.
	 * @param IUserManager          $userManager  Looks the acting user up.
	 * @param OrganisationService   $organisation Restores the acting organisation.
	 * @param LoggerInterface       $logger       Logger.
	 * @param ContractSigningBiller $biller       Bills one contract by uuid.
	 */
	public function __construct(
		ITimeFactory $time,
		IUserSession $userSession,
		IUserManager $userManager,
		OrganisationService $organisation,
		LoggerInterface $logger,
		private readonly ContractSigningBiller $biller,
	) {
		parent::__construct(
			time: $time,
			userSession: $userSession,
			userManager: $userManager,
			organisation: $organisation,
			logger: $logger
		);
	}//end __construct()

	/**
	 * Bill every buffered contract.
	 *
	 * @param DeferredListenerContext $context The buffered entries and the actor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	protected function runDeferred(DeferredListenerContext $context): void {
		foreach ($context->getEntries() as $entry) {
			$this->runEntry(entry: $entry);
		}
	}//end runDeferred()

	/**
	 * Bill one buffered contract; a failure is logged and the next one runs.
	 *
	 * @param array<string, mixed> $entry The entry, with the contract uuid.
	 *
	 * @return void
	 */
	private function runEntry(array $entry): void {
		$uuid = (string) ($entry['uuid'] ?? '');
		try {
			$this->biller->billByUuid(uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->warning('SignedContractBillingJob: contract not billed (fail-soft)', ['uuid' => $uuid, 'exception' => $e->getMessage()]);
		}
	}//end runEntry()
}//end class
