<?php

/**
 * LeaseAuditPackExportRecorder: the audit entry names the operator and the lease.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail\RegisterAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\Shillinq\Service\LeaseAuditPackExportRecorder;
use OCA\Shillinq\Service\LeaseAuditPackRequest;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\LeaseAuditPackExportRecorder::class)]
#[UsesClass(\OCA\Shillinq\Service\LeaseAuditPackRequest::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class LeaseAuditPackExportRecorderTest extends TestCase {

	/**
	 * The entry names the operator, the lease and the administration, under the pack's own action.
	 *
	 * @return void
	 */
	public function testTheEntryNamesTheOperatorAndTheLease(): void {
		if (class_exists(RegisterAuditEvent::class) === false || class_exists(RegisterMapper::class) === false || class_exists(AuditTrailMapper::class) === false) {
			$this->markTestSkipped('OpenRegister is not installed');
		}

		$register = new Register();
		$register->setId(12);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$trail = $this->createMock(AuditTrailMapper::class);
		$recorded = [];
		$trail->method('recordRegisterEvent')->willReturnCallback(
			function (RegisterAuditEvent $event) use (&$recorded) {
				$recorded[] = $event;
				return new \stdClass();
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([[RegisterMapper::class, $registers], [AuditTrailMapper::class, $trail]]);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		(new LeaseAuditPackExportRecorder($container, $config))->record(new LeaseAuditPackRequest('l-1', 'adm-1', 'auditor'));

		$this->assertCount(1, $recorded);
		$this->assertSame(12, $recorded[0]->register);
		$this->assertSame('lease.audit_pack_exported', $recorded[0]->action);
		$this->assertSame(['leaseContractId' => 'l-1', 'administrationId' => 'adm-1'], $recorded[0]->details);
		$this->assertSame('auditor', $recorded[0]->actor->id);
	}//end testTheEntryNamesTheOperatorAndTheLease()
}//end class
