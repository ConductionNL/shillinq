<?php

/**
 * LeaseExemptionSupersedeListenerTest — a new exemption policy marks the one it supersedes.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\LeaseExemptionSupersedeListener;
use OCA\Shillinq\Service\LeaseExemptionClassifier;
use OCP\IAppConfig;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;

/**
 * Covers OCA\Shillinq\Listener\LeaseExemptionSupersedeListener.
 */
#[CoversClass(LeaseExemptionSupersedeListener::class)]
#[UsesClass(LeaseExemptionClassifier::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class LeaseExemptionSupersedeListenerTest extends TestCase {

	/**
	 * The objects saved.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * A listener over a register holding the given policies.
	 *
	 * @param list<array<string,mixed>> $policies The stored policies.
	 *
	 * @return LeaseExemptionSupersedeListener
	 */
	private function listener(array $policies): LeaseExemptionSupersedeListener {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturnCallback(
			static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === 'LeasePortfolioExemption'
		);
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn($policies);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntityInterface {
				$this->saved[] = $object;
				return $this->createMock(originalClassName: ObjectEntityInterface::class);
			}
		);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new LeaseExemptionSupersedeListener(
			schemaResolver: $resolver,
			classifier: new LeaseExemptionClassifier(),
			objectService: $objects,
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			container: $this->containerWithoutDeferral()
		);
	}//end listener()

	/**
	 * A container that cannot build the deferral service, so the stamp runs inline.
	 *
	 * @return ContainerInterface
	 */
	private function containerWithoutDeferral(): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(
			new class ('no deferral') extends \RuntimeException implements NotFoundExceptionInterface {
			}
		);

		return $container;
	}//end containerWithoutDeferral()

	/**
	 * The created event of a policy with an id.
	 *
	 * @param string              $uuid The policy id.
	 * @param array<string,mixed> $data The policy.
	 *
	 * @return ObjectCreatedEvent
	 */
	private static function created(string $uuid, array $data): ObjectCreatedEvent {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return new ObjectCreatedEvent($entity);
	}//end created()

	/**
	 * Scenario: raising the threshold on 2024-07-01 marks the 2024-01-01 policy as superseded by the new one.
	 *
	 * @return void
	 */
	public function testTheEarlierPolicyIsMarkedSuperseded(): void {
		$old = ['id' => 'lpe-old', 'policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000, 'administrationId' => 'adm-1'];
		$new = ['policyEffectiveDate' => '2024-07-01', 'lowValueThreshold' => 7000, 'administrationId' => 'adm-1'];

		$this->listener(policies: [$old, ['id' => 'lpe-new'] + $new])->handle(event: self::created(uuid: 'lpe-new', data: $new));

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		self::assertSame(expected: 'lpe-old', actual: $this->saved[0]['id']);
		self::assertSame(expected: 'lpe-new', actual: $this->saved[0]['supersededBy']);
		self::assertSame(expected: 5000, actual: $this->saved[0]['lowValueThreshold']);
	}//end testTheEarlierPolicyIsMarkedSuperseded()

	/**
	 * The first policy, or an earlier one that already names a successor, is not saved again.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWithoutAnUnlinkedEarlierPolicy(): void {
		$new = ['policyEffectiveDate' => '2024-07-01', 'administrationId' => 'adm-1'];
		$this->listener(policies: [])->handle(event: self::created(uuid: 'lpe-new', data: $new));

		$linked = ['id' => 'lpe-old', 'policyEffectiveDate' => '2024-01-01', 'administrationId' => 'adm-1', 'supersededBy' => 'lpe-mid'];
		$this->listener(policies: [$linked])->handle(event: self::created(uuid: 'lpe-new', data: $new));

		self::assertSame(expected: [], actual: $this->saved);
	}//end testNothingIsSavedWithoutAnUnlinkedEarlierPolicy()

	/**
	 * A deferred entry stamps the earlier policy exactly as the inline path does.
	 *
	 * @return void
	 */
	public function testADeferredEntryMarksTheEarlierPolicySuperseded(): void {
		$old = ['id' => 'lpe-old', 'policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000, 'administrationId' => 'adm-1'];
		$new = ['id' => 'lpe-new', 'policyEffectiveDate' => '2024-07-01', 'lowValueThreshold' => 7000, 'administrationId' => 'adm-1'];

		$this->listener(policies: [$old, $new])->runDeferredStamp(entry: ['policy' => $new]);

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		self::assertSame(expected: 'lpe-new', actual: $this->saved[0]['supersededBy']);
	}//end testADeferredEntryMarksTheEarlierPolicySuperseded()

	/**
	 * An entry without a policy id or administration saves nothing.
	 *
	 * @return void
	 */
	public function testAnIncompleteDeferredEntrySavesNothing(): void {
		$listener = $this->listener(policies: [['id' => 'lpe-old', 'administrationId' => 'adm-1']]);
		$listener->runDeferredStamp(entry: []);
		$listener->runDeferredStamp(entry: ['policy' => ['id' => 'lpe-new']]);

		self::assertSame(expected: [], actual: $this->saved);
	}//end testAnIncompleteDeferredEntrySavesNothing()
}//end class
