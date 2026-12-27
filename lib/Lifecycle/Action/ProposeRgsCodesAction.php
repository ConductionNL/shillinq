<?php

/**
 * Proposes an RGS-decentraal code for every unmapped account on the move into BBV mode
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Declared as the action of the Administration `enterBbv` transition, after
 * RgsMappingGuard has let it through. For each account without
 * `rgsDecentraalCode` it writes the code RgsAccountMapper proposes, with its
 * confidence, to `proposedRgsDecentraalCode` and `rgsProposalConfidence`; the
 * bookkeeper's approval then sets `rgsDecentraalCode` through a normal save.
 * The administration itself is returned with `bbvCompliance` set.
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
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Guard\RgsMappingGuard;
use OCA\Shillinq\Service\BbvMigration\RgsAccountMapper;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Writes the proposed RGS-decentraal code onto every unmapped account.
 *
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */
class ProposeRgsCodesAction implements LifecycleActionInterface {

	/**
	 * The name the action is registered under.
	 *
	 * @var string
	 */
	public const NAME = 'propose-rgs-codes';

	/**
	 * Constructor.
	 *
	 * @param RgsAccountMapper       $mapper        The RGS-decentraal proposals.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param IAppConfig             $appConfig     The register slug.
	 */
	public function __construct(
		private readonly RgsAccountMapper $mapper,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Propose a code for every unmapped account and mark the administration BBV.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the administration.
	 *
	 * @return array<string, mixed> The administration with `bbvCompliance` true.
	 *
	 * @throws RuntimeException When the accounts cannot be read, or an account has no proposal.
	 *
	 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$objectData = $context->objectData;
		$self = (array)($objectData['@self'] ?? []);
		$result = $this->mapper->suggestMappings(administrationId: (string)($objectData['id'] ?? $objectData['uuid'] ?? $self['id'] ?? ''));
		if ($result['success'] !== true) {
			throw new RuntimeException('REQ-BBV-001: the ledger accounts could not be read: '.($result['message'] ?? ''));
		}

		if (($result['unmatched'] ?? []) !== []) {
			throw new RuntimeException(RgsMappingGuard::DENY_MESSAGE.' Without a proposal: '.implode(', ', $result['unmatched']).'.');
		}

		$registerSlug = RegisterSlug::fromConfig(config: $this->appConfig);
		foreach ($result['suggestions'] as $suggestion) {
			$this->propose(registerSlug: $registerSlug, suggestion: $suggestion);
		}

		$objectData['bbvCompliance'] = true;
		return $objectData;
	}//end execute()

	/**
	 * Write one proposal onto its account.
	 *
	 * @param string               $registerSlug The register.
	 * @param array<string, mixed> $suggestion   The mapper's suggestion row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the account is gone.
	 */
	private function propose(string $registerSlug, array $suggestion): void {
		$found = ObjectIdentifier::findScopedOrNull(
			scoped: $this->objectService->setRegister($registerSlug)->setSchema('Account'),
			id: (string)$suggestion['accountId']
		);
		if ($found === null) {
			throw new RuntimeException('REQ-BBV-001: account '.$suggestion['accountNumber'].' could not be read.');
		}

		$account = (array)$found->jsonSerialize();
		$account['proposedRgsDecentraalCode'] = (string)(((array)$suggestion['candidate'])['rgsDecentraalCode'] ?? '');
		$account['rgsProposalConfidence'] = (int)$suggestion['confidence'];

		$this->objectService->saveObject(
			object: $account,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'Account'))
		);
	}//end propose()
}//end class
