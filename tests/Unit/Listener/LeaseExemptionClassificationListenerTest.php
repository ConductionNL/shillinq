<?php

/**
 * LeaseExemptionClassificationListenerTest — a new lease is classified from the exemption policy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\LeaseExemptionClassificationListener;
use OCA\Shillinq\Service\LeaseExemptionClassifier;
use OCP\IAppConfig;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Listener\LeaseExemptionClassificationListener.
 */
#[CoversClass(LeaseExemptionClassificationListener::class)]
#[UsesClass(LeaseExemptionClassifier::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class LeaseExemptionClassificationListenerTest extends TestCase {

	/**
	 * A 12-month vehicle lease in administration adm-1.
	 *
	 * @var array<string,mixed>
	 */
	private const LEASE = [
		'assetClass'               => 'vehicle',
		'commencementDate'         => '2024-03-01',
		'nonCancellableTermMonths' => 12,
		'classification'           => 'IFRS16-capitalised',
		'administrationId'         => 'adm-1',
	];

	/**
	 * A policy that elects the short-term exemption for vehicles.
	 *
	 * @var array<string,mixed>
	 */
	private const POLICY = [
		'id'                  => 'lpe-1',
		'policyEffectiveDate' => '2024-01-01',
		'shortTermByClass'    => ['vehicle' => true],
		'lowValueThreshold'   => 5000,
	];

	/**
	 * The filters the last policy lookup used.
	 *
	 * @var array<string,mixed>
	 */
	private array $lookup = [];

	/**
	 * A listener over an object service that answers the given policies, or throws.
	 *
	 * @param list<mixed>|null $policies The policies findAll answers; null makes it throw.
	 * @param string           $schema   The schema the entity belongs to.
	 *
	 * @return LeaseExemptionClassificationListener
	 */
	private function listener(?array $policies, string $schema='LeaseContract'): LeaseExemptionClassificationListener {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturnCallback(
			static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === $schema
		);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(
			function (array $params) use ($policies): array {
				$this->lookup = $params;
				if ($policies === null) {
					throw new RuntimeException(message: 'register down');
				}

				return $policies;
			}
		);

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new LeaseExemptionClassificationListener(
			schemaResolver: $resolver,
			classifier: new LeaseExemptionClassifier(),
			objectService: $objects,
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * A create event for an object with the given data.
	 *
	 * @param array<string,mixed> $data The object's data.
	 *
	 * @return ObjectCreatingEvent
	 */
	private static function creating(array $data): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject($data);

		return new ObjectCreatingEvent($entity);
	}//end creating()

	/**
	 * Scenario: a new 12-month vehicle lease under a short-term policy is saved short-term-exempt with the policy recorded.
	 *
	 * @return void
	 */
	public function testANewLeaseIsClassifiedFromThePolicyOfItsAdministration(): void {
		$event = self::creating(data: self::LEASE);

		$this->listener(policies: [self::POLICY])->handle(event: $event);

		$data = (array) $event->getModifiedData();
		self::assertSame(expected: 'short-term-exempt', actual: $data['classification']);
		self::assertSame(expected: 'lpe-1', actual: $data['exemptionPolicy']);
		self::assertStringContainsString(needle: 'IFRS 16.5', haystack: $data['classificationRationale']);
		self::assertArrayNotHasKey(key: 'overridden', array: $data);
		self::assertSame(expected: ['filters' => ['administrationId' => 'adm-1']], actual: $this->lookup);
	}//end testANewLeaseIsClassifiedFromThePolicyOfItsAdministration()

	/**
	 * An override with a rationale is kept as the operator wrote it.
	 *
	 * @return void
	 */
	public function testAnOverrideWithARationaleIsKept(): void {
		$lease = self::LEASE + ['classificationOverride' => true, 'classificationRationale' => 'Renewed every year.'];
		$event = self::creating(data: $lease);

		$this->listener(policies: [self::POLICY])->handle(event: $event);

		$data = (array) $event->getModifiedData();
		self::assertSame(expected: 'IFRS16-capitalised', actual: $data['classification']);
		self::assertSame(expected: 'Renewed every year.', actual: $data['classificationRationale']);
	}//end testAnOverrideWithARationaleIsKept()

	/**
	 * Another schema, an update, a lease without administration or a failing lookup leaves the data unchanged.
	 *
	 * @return void
	 */
	public function testLeavesOtherWritesUnchanged(): void {
		$other = self::creating(data: self::LEASE);
		$this->listener(policies: [self::POLICY], schema: 'InventoryItem')->handle(event: $other);
		self::assertSame(expected: [], actual: (array) $other->getModifiedData());

		$noAdministration = self::creating(data: array_merge(self::LEASE, ['administrationId' => '']));
		$this->listener(policies: [self::POLICY])->handle(event: $noAdministration);
		self::assertSame(expected: [], actual: (array) $noAdministration->getModifiedData());

		$failing = self::creating(data: self::LEASE);
		$this->listener(policies: null)->handle(event: $failing);
		self::assertSame(expected: [], actual: (array) $failing->getModifiedData());

		$entity = new ObjectEntity();
		$entity->setObject(self::LEASE);
		$update = new ObjectUpdatingEvent($entity, $entity);
		$this->listener(policies: [self::POLICY])->handle(event: $update);
		self::assertSame(expected: [], actual: (array) $update->getModifiedData());
	}//end testLeavesOtherWritesUnchanged()
}//end class
