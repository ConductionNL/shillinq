<?php

/**
 * Lease Exemption Supersede Job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Runs the link from a lease exemption policy to the one that supersedes it,
 * outside the OpenRegister write that created the newer policy (ADR-078).
 * It calls back into the listener, so the inline and deferred paths cannot drift.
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
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */

declare(strict_types=1);

namespace OCA\Shillinq\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ActorForwardedJob;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Shillinq\Listener\LeaseExemptionSupersedeListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Deferred runner for the superseded-policy link of a lease exemption policy.
 *
 * @spec openspec/specs/bookkeeping-lease-exemptions/spec.md#req-le-005-policy-changes-and-overrides-are-auditable
 */
class LeaseExemptionSupersedeJob extends ActorForwardedJob {

	/**
	 * Construct the job with DI dependencies.
	 *
	 * @param ITimeFactory        $time         Job clock.
	 * @param IUserSession        $userSession  Restores the acting user.
	 * @param IUserManager        $userManager  Finds the acting user.
	 * @param OrganisationService $organisation Restores the acting organisation.
	 * @param LoggerInterface     $logger       Logs a failure.
	 * @param ContainerInterface  $container    Resolves the listener.
	 */
	public function __construct(
		ITimeFactory $time,
		IUserSession $userSession,
		IUserManager $userManager,
		OrganisationService $organisation,
		LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
		parent::__construct($time, $userSession, $userManager, $organisation, $logger);
	}//end __construct()

	/**
	 * Link every buffered policy to the one it supersedes.
	 *
	 * @param DeferredListenerContext $context The buffered entries.
	 *
	 * @return void
	 */
	protected function runDeferred(DeferredListenerContext $context): void {
		$listener = $this->listener();
		foreach ($context->getEntries() as $entry) {
			$listener?->runDeferredStamp(entry: $entry);
		}
	}//end runDeferred()

	/**
	 * The listener that holds the stamp, or null when the container cannot build it.
	 *
	 * @return LeaseExemptionSupersedeListener|null
	 */
	private function listener(): ?LeaseExemptionSupersedeListener {
		try {
			$listener = $this->container->get(LeaseExemptionSupersedeListener::class);
		} catch (Throwable $e) {
			$this->logger->warning(
				'LeaseExemptionSupersedeJob: listener could not be resolved, dropping batch',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return ($listener instanceof LeaseExemptionSupersedeListener) ? $listener : null;
	}//end listener()
}//end class
