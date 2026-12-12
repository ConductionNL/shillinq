<?php

/**
 * Bindings of the Kernel contracts to their Reporting implementations
 *
 * @category  Reporting
 * @package   OCA\Shillinq\Reporting
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use OCA\Shillinq\Kernel\Contracts\ReportGenerationServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ReportRecipientPolicyInterface;
use OCA\Shillinq\Kernel\Contracts\ReportScheduleServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ScheduledReportDeliveryInterface;
use OCA\Shillinq\Kernel\Contracts\ScheduledReportRunnerInterface;
use OCA\Shillinq\Kernel\Contracts\XafAuditfileGeneratorInterface;
use OCA\Shillinq\Reporting\Generator\XafAuditfileGenerator;
use OCA\Shillinq\Reporting\Schedule\ReportRecipientPolicy;
use OCA\Shillinq\Reporting\Schedule\ReportScheduleService;
use OCA\Shillinq\Reporting\Schedule\ScheduledReportDelivery;
use OCA\Shillinq\Reporting\Schedule\ScheduledReportRunner;
use OCA\Shillinq\Service\Cbcr\CbcXmlDocument;
use OCA\Shillinq\Service\Cbcr\GirXmlDocument;
use OCA\Shillinq\Service\Cbcr\OecdXsdFolders;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Nextcloud autowires concrete classes but not interfaces, so every contract
 * in OCA\Shillinq\Kernel\Contracts that a caller type-hints needs an alias to
 * the class that implements it. An alias resolves to the same shared instance
 * as the implementation itself.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */
final class ReportingContractRegistrar {

	/**
	 * Alias every contract to its implementation.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Structural contract wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(ReportGenerationServiceInterface::class, ReportGenerationService::class);
		$context->registerServiceAlias(ReportRecipientPolicyInterface::class, ReportRecipientPolicy::class);
		$context->registerServiceAlias(ReportScheduleServiceInterface::class, ReportScheduleService::class);
		$context->registerServiceAlias(ScheduledReportDeliveryInterface::class, ScheduledReportDelivery::class);
		$context->registerServiceAlias(ScheduledReportRunnerInterface::class, ScheduledReportRunner::class);
		$context->registerServiceAlias(XafAuditfileGeneratorInterface::class, XafAuditfileGenerator::class);
		$this->registerOecdDocuments(context: $context);
	}//end register()

	/**
	 * Build the CbC and GIR documents over the schema folders OecdXsdFolders
	 * finds (bundled, else the admin-set folder), so Generate XML validates
	 * against the set an admin pointed the app to.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	private function registerOecdDocuments(IRegistrationContext $context): void {
		$context->registerService(
			CbcXmlDocument::class,
			static fn (ContainerInterface $c): CbcXmlDocument => new CbcXmlDocument(xsd: $c->get(OecdXsdFolders::class)->cbc())
		);
		$context->registerService(
			GirXmlDocument::class,
			static fn (ContainerInterface $c): GirXmlDocument => new GirXmlDocument(xsdFolder: $c->get(OecdXsdFolders::class)->girFolder())
		);
	}//end registerOecdDocuments()
}//end class
