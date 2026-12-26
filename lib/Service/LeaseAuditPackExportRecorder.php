<?php

/**
 * Lease Audit Pack Export Recorder
 *
 * Writes one audit-trail entry for each audit pack that is exported, naming the
 * operator and the lease.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\RegisterAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Records a lease audit-pack export on the register's audit trail.
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */
class LeaseAuditPackExportRecorder {

	/**
	 * The audit-trail action of an exported lease audit pack.
	 *
	 * @var string
	 */
	public const ACTION = 'lease.audit_pack_exported';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container OpenRegister's mappers, resolved on use so the app loads without it.
	 * @param IAppConfig         $appConfig App config for the register slug.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Record that an operator exported the audit pack of a lease.
	 *
	 * @param string $leaseContractId  The exported lease.
	 * @param string $administrationId The administration the lease belongs to.
	 * @param string $operatorId       The operator who exported it.
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister is absent or the entry cannot be written.
	 *
	 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
	 */
	public function record(string $leaseContractId, string $administrationId, string $operatorId): void {
		$registerMapper   = $this->container->get(RegisterMapper::class);
		$auditTrailMapper = $this->container->get(AuditTrailMapper::class);
		$register         = $registerMapper->find(RegisterSlug::fromConfig(config: $this->appConfig));

		$auditTrailMapper->recordRegisterEvent(
			new RegisterAuditEvent(
				register: (int)$register->getId(),
				action: self::ACTION,
				details: ['leaseContractId' => $leaseContractId, 'administrationId' => $administrationId],
				actor: new NamedActor(id: $operatorId),
			)
		);
	}//end record()
}//end class
