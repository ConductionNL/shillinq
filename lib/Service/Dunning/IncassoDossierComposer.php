<?php

/**
 * Incasso Dossier Composer
 *
 * REQ-CCD-008. Assembles the dossier bundle POSTed to a configured incasso
 * bureau (Bos Incasso, Atradius Collections, Intrum) when the operator
 * triggers the stage-5 overdracht action. The bundle is the full audit
 * record needed by a bureau to take over the claim under Wki + Wsnp.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Dunning
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-20
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Dunning;

use OCA\Shillinq\Kernel\Contracts\IncassoDossierComposerInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Composes the dossier-bundle JSON for a stage-5 overdracht.
 *
 * The actual POST is delegated to a DunningChannelAdapterInterface implementation
 * keyed by INCASSOBUREAU_API; this composer's only job is to gather all
 * audit-trail bits per REQ-CCD-008 into a single, self-describing payload.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-20
 */
class IncassoDossierComposer implements IncassoDossierComposerInterface {
	/**
	 * Construct the composer with its DI dependencies.
	 *
	 * @param ContainerInterface $container DI for OR ObjectService.
	 * @param IAppConfig $appConfig App config.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Assemble the bundle.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $invoiceId Invoice FK.
	 * @param string $customerId Klant FK.
	 *
	 * @return array{invoiceId:string,content:array<string,mixed>}
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-20
	 */
	public function compose(string $administrationId, string $invoiceId, string $customerId): array {
		$invoice = [
			'invoiceId' => $invoiceId,
			'customerId' => $customerId,
			'administrationId' => $administrationId,
		];

		return ['invoiceId' => $invoiceId, 'content' => $this->dossierContent(invoice: $invoice)];

	}//end compose()

	/**
	 * Gather the audit trail for one invoice into the dossier content.
	 *
	 * @param array{invoiceId:string,customerId:string,administrationId:string} $invoice Invoice header.
	 *
	 * @return array<string,mixed>
	 */
	private function dossierContent(array $invoice): array {
		$register = $this->register();
		$filters = ['administrationId' => $invoice['administrationId'], 'invoiceId' => $invoice['invoiceId']];
		$dunningRuns = $this->findAll(register: $register, schema: 'DunningRun', filters: $filters);
		$costs = $this->findAll(register: $register, schema: 'IncassoKostenBerekening', filters: $filters);

		return [
			'invoice' => $invoice,
			'dunningRuns' => $dunningRuns,
			'incassoKosten' => $this->latestCalculation(calculations: $costs),
			'pauseEvents' => $this->findAll(register: $register, schema: 'DunningPauseDispute', filters: $filters),
			'klantGegevens' => ['customerId' => $invoice['customerId']],
			'evidenceRefs' => $this->evidenceRefs(runs: $dunningRuns),
		];

	}//end dossierContent()

	/**
	 * Pick the latest IncassoKostenBerekening (highest calculatedOn date).
	 *
	 * @param array<int,array<string,mixed>> $calculations Calculations for the invoice.
	 *
	 * @return array<string,mixed>|null
	 */
	private function latestCalculation(array $calculations): ?array {
		usort(
			$calculations,
			static function (array $a, array $b): int {
				return strcmp(
					(string)($b['statutoryRente']['calculatedOn'] ?? ''),
					(string)($a['statutoryRente']['calculatedOn'] ?? '')
				);
			}
		);
		if ($calculations === []) {
			return null;
		}

		return $calculations[0];

	}//end latestCalculation()

	/**
	 * Evidence references for every rendered letter and PostNL barcode.
	 *
	 * @param array<int,array<string,mixed>> $runs Dunning runs.
	 *
	 * @return list<string>
	 */
	private function evidenceRefs(array $runs): array {
		$evidenceRefs = [];
		foreach ($runs as $run) {
			$hash = (string)($run['renderedPdfHash'] ?? '');
			if ($hash !== '') {
				$evidenceRefs[] = 'dunning-run:' . ((string)($run['id'] ?? '')) . ':sha256=' . $hash;
			}

			$barcode = (string)($run['postageStatus']['barcode'] ?? '');
			if ($barcode !== '') {
				$evidenceRefs[] = 'postnl:' . $barcode;
			}
		}

		return $evidenceRefs;

	}//end evidenceRefs()

	/**
	 * Find all matching records via the canonical OR ObjectService API.
	 *
	 * @param string $register OR register slug.
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $filters Filter map.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function findAll(string $register, string $schema, array $filters): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $objectService
				->setRegister($register)
				->setSchema($schema)
				->findAll(['filters' => $filters]);

			// OpenRegister findAll() hands back ObjectEntity rows, not arrays: read each
			// one through its payload, or every caller below fails on
			// $row['...'] with "Cannot use object of type ObjectEntity as array".
			return ObjectRows::all(rows: $rows);
		} catch (\Throwable $e) {
			$this->logger->warning('Shillinq: IncassoDossierComposer findAll(' . $schema . ') failed: ' . $e->getMessage());
			return [];
		}

	}//end findAll()

	/**
	 * Resolve the configured register slug.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
