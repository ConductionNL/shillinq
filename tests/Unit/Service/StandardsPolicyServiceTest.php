<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StandardsPolicyService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Unit tests for the pure ranking logic of StandardsPolicyService (REQ-ASP-003).
 */
#[CoversClass(\OCA\Shillinq\Service\StandardsPolicyService::class)]
class StandardsPolicyServiceTest extends TestCase {

	/**
	 * Subject under test (the container is never touched by resolveFromPolicy).
	 *
	 * @var StandardsPolicyService
	 */
	private StandardsPolicyService $service;

	/**
	 * Build the service with a mock container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = new StandardsPolicyService($this->createMock(ObjectServiceInterface::class));

	}//end setUp()

	/**
	 * The lowest-precedence enabled framework wins.
	 *
	 * @return void
	 */
	public function testHighestPrecedenceEnabledWins(): void {
		$frameworks = [
			['key' => 'ifrs', 'enabled' => true, 'precedence' => 1],
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 2],
		];

		$this->assertSame('ifrs', $this->service->resolveFromPolicy($frameworks, 'leases'));

	}//end testHighestPrecedenceEnabledWins()

	/**
	 * Reordering the precedence changes the winner.
	 *
	 * @return void
	 */
	public function testReorderingChangesWinner(): void {
		$frameworks = [
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 1],
			['key' => 'ifrs', 'enabled' => true, 'precedence' => 2],
		];

		$this->assertSame('dutch-gaap', $this->service->resolveFromPolicy($frameworks, 'leases'));

	}//end testReorderingChangesWinner()

	/**
	 * Disabled frameworks are skipped even at a lower precedence.
	 *
	 * @return void
	 */
	public function testDisabledFrameworksAreIgnored(): void {
		$frameworks = [
			['key' => 'ifrs', 'enabled' => false, 'precedence' => 1],
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 2],
		];

		$this->assertSame('dutch-gaap', $this->service->resolveFromPolicy($frameworks, 'revenue'));

	}//end testDisabledFrameworksAreIgnored()

	/**
	 * Precedence — not array order — decides the winner.
	 *
	 * @return void
	 */
	public function testPrecedenceBeatsArrayOrder(): void {
		$frameworks = [
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 5],
			['key' => 'ifrs', 'enabled' => true, 'precedence' => 2],
		];

		$this->assertSame('ifrs', $this->service->resolveFromPolicy($frameworks, null));

	}//end testPrecedenceBeatsArrayOrder()

	/**
	 * No enabled framework resolves to null.
	 *
	 * @return void
	 */
	public function testEmptyPolicyResolvesToNull(): void {
		$this->assertNull($this->service->resolveFromPolicy([], 'leases'));
		$this->assertNull(
			$this->service->resolveFromPolicy(
				[['key' => 'ifrs', 'enabled' => false, 'precedence' => 1]],
				'leases'
			)
		);

	}//end testEmptyPolicyResolvesToNull()

	/**
	 * Saving writes only the named administration's policy, never another's.
	 *
	 * @return void
	 */
	public function testSaveUpdatesOnlyTheNamedAdministrationsPolicy(): void {
		$rows = [
			['@self' => ['id' => 'pol-a'], 'administrationId' => 'adm-a', 'frameworks' => []],
			['@self' => ['id' => 'pol-b'], 'administrationId' => 'adm-b', 'frameworks' => []],
		];
		$saved = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => array_values(
				array_filter($rows, static fn (array $row): bool => $row['administrationId'] === ($config['filters']['administrationId'] ?? null))
			)
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntityInterface {
				$extend = $options->extend;
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$saved[] = ['object' => $object, 'uuid' => $uuid];
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['@self' => ['id' => $uuid]] + $object);
				return $entity;
			}
		);
		$service = new StandardsPolicyService($objects);

		$result = $service->savePolicy('adm-b', [['key' => 'ifrs', 'enabled' => true, 'precedence' => 1]]);

		self::assertSame('pol-b', $result['id']);
		self::assertCount(1, $saved);
		self::assertSame('pol-b', $saved[0]['uuid']);
		self::assertSame('adm-b', $saved[0]['object']['administrationId']);
		self::assertSame([['key' => 'ifrs', 'enabled' => true, 'precedence' => 1]], $saved[0]['object']['frameworks']);

	}//end testSaveUpdatesOnlyTheNamedAdministrationsPolicy()

	/**
	 * A malformed or repeated framework is refused before anything is written.
	 *
	 * @return void
	 */
	public function testSaveRefusesMalformedFrameworks(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->service->savePolicy(
			'adm-a',
			[
				['key' => 'ifrs', 'enabled' => true, 'precedence' => 1],
				['key' => 'ifrs', 'enabled' => false, 'precedence' => 2],
			]
		);

	}//end testSaveRefusesMalformedFrameworks()
	/**
	 * Each malformed entry is refused with the shape message.
	 *
	 * @return void
	 */
	public function testSaveRefusesEachMalformedEntry(): void {
		$malformed = [
			'not an entry' => 'ifrs',
			'no key' => ['enabled' => true, 'precedence' => 1],
			'empty key' => ['key' => '', 'enabled' => true, 'precedence' => 1],
			'enabled not a bool' => ['key' => 'ifrs', 'enabled' => 'yes', 'precedence' => 1],
			'precedence not an int' => ['key' => 'ifrs', 'enabled' => true, 'precedence' => '1'],
			'negative precedence' => ['key' => 'ifrs', 'enabled' => true, 'precedence' => -1],
		];
		foreach ($malformed as $label => $entry) {
			try {
				$this->service->savePolicy('adm-a', [$entry]);
				self::fail($label . ' was accepted');
			} catch (\InvalidArgumentException $e) {
				self::assertSame('Each framework needs a key, an enabled flag and a precedence of 0 or more.', $e->getMessage(), $label);
			}
		}

	}//end testSaveRefusesEachMalformedEntry()
}//end class
