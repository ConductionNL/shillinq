<?php

/**
 * Run Lease Transition Action
 *
 * Runs on the LeaseTransition `run` transition (REQ-DGAAP-007): reads the
 * administration's active lease contracts, computes their IFRS 16 opening
 * balances with LeaseTransitionWizard for the chosen method and practical
 * expedients, and returns the transition record with the totals on it.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/lease-transition-wired/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Service\LeaseTransitionWizard;
use RuntimeException;

/**
 * The `run` transition's executor for a LeaseTransition record.
 *
 * @spec openspec/changes/lease-transition-wired/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
class RunLeaseTransitionAction implements LifecycleActionInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface    $objectService The object store the lease contracts are read from.
	 * @param RegisterLocationInterface $location      Where shillinq's register lives.
	 * @param LeaseTransitionWizard     $wizard        The IFRS 16 transition calculation.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $location,
		private readonly LeaseTransitionWizard $wizard,
	) {
	}//end __construct()

	/**
	 * Compute the transition and return the record with its opening balances.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the LeaseTransition record.
	 *
	 * @return array<string,mixed> The record to save.
	 *
	 * @throws RuntimeException When the record names no administration or no transition date.
	 *
	 * @spec openspec/changes/lease-transition-wired/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$record         = $context->objectData;
		$administration = (string)($record['administrationId'] ?? '');
		$transitionDate = (string)($record['transitionDate'] ?? '');
		if ($administration === '' || $transitionDate === '') {
			throw new RuntimeException('A lease transition needs an administration and a transition date.');
		}

		$result = $this->wizard->compute(
			leases: $this->activeLeases(administration: $administration),
			method: (string)($record['method'] ?? ''),
			transitionDate: $transitionDate,
			practicalExpedients: (array)($record['practicalExpedients'] ?? []),
		);

		return array_merge(
			$record,
			[
				'method'                            => $result['method'],
				'practicalExpedients'               => $result['practicalExpedients'],
				'leaseCount'                        => count($result['recognitions']),
				'recognitions'                      => $result['recognitions'],
				'totalRouAsset'                     => $result['totalRouAsset'],
				'totalLeaseLiability'               => $result['totalLeaseLiability'],
				'openingRetainedEarningsAdjustment' => $result['openingRetainedEarningsAdjustment'],
				'disclosureNoteSeed'                => $result['disclosureNoteSeed'],
			]
		);

	}//end execute()

	/**
	 * The administration's active lease contracts.
	 *
	 * @param string $administration The administration id.
	 *
	 * @return list<array<string,mixed>> The contracts.
	 */
	private function activeLeases(string $administration): array {
		$rows = $this->objectService
			->setRegister($this->location->getRegisterSlug())
			->setSchema('LeaseContract')
			->findAll(['filters' => ['administrationId' => $administration, 'status' => 'active']]);

		$leases = [];
		foreach ($rows as $row) {
			$data = $row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$data = $row->jsonSerialize();
			}

			// The store filters already; a row of another administration or state is still left out.
			if (is_array($data) === true
				&& ($data['administrationId'] ?? null) === $administration
				&& ($data['status'] ?? null) === 'active'
			) {
				$leases[] = $data;
			}
		}

		return $leases;

	}//end activeLeases()
}//end class
