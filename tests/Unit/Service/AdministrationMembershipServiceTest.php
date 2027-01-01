<?php

/**
 * Tests for AdministrationMembershipService.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DomainException;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\AdministrationMembershipService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Membership rows are written with a valid role, once per user and administration.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-12
 */
#[CoversClass(\OCA\Shillinq\Service\AdministrationMembershipService::class)]
final class AdministrationMembershipServiceTest extends TestCase {

	/**
	 * A new member is saved with the role, the granter and the options.
	 *
	 * @return void
	 */
	public function testAddsAMembership(): void {
		$store = $this->store(existing: []);

		$this->service($store)->addMember('adm-a', 'bert', ['role' => 'boekhouder', 'grantedBy' => 'anna', 'validFrom' => '2026-11-01', 'mayPostJournalEntries' => true]);

		self::assertCount(1, $store->saved);
		self::assertSame(
			['userId' => 'bert', 'administrationId' => 'adm-a', 'role' => 'boekhouder', 'grantedBy' => 'anna', 'validFrom' => '2026-11-01', 'mayPostJournalEntries' => true],
			$store->saved[0]['object']
		);
		self::assertSame('AdministrationMembership', $store->saved[0]['schema']);

	}//end testAddsAMembership()

	/**
	 * An unknown role is refused.
	 *
	 * @return void
	 */
	public function testUnknownRoleIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service($this->store(existing: []))->addMember('adm-a', 'bert', ['role' => 'superuser', 'grantedBy' => 'anna']);

	}//end testUnknownRoleIsRefused()

	/**
	 * A user who is already a member is not added twice.
	 *
	 * @return void
	 */
	public function testExistingMemberIsNotAddedAgain(): void {
		$store = $this->store(existing: [['userId' => 'bert', 'administrationId' => 'adm-a']]);
		$this->expectException(DomainException::class);

		try {
			$this->service($store)->addMember('adm-a', 'bert', ['role' => 'inkijker', 'grantedBy' => 'anna']);
		} finally {
			self::assertSame([], $store->saved);
		}

	}//end testExistingMemberIsNotAddedAgain()

	/**
	 * A malformed validFrom / validUntil is refused before anything is read or written.
	 *
	 * @return void
	 */
	public function testMalformedDateIsRefused(): void {
		$store = $this->store(existing: []);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Dates are written as YYYY-MM-DD.');

		try {
			$this->service($store)->addMember('adm-a', 'bert', ['role' => 'boekhouder', 'grantedBy' => 'anna', 'validFrom' => '2026-11-01', 'validUntil' => '31-12-2026']);
		} finally {
			self::assertSame([], $store->saved);
		}

	}//end testMalformedDateIsRefused()

	/**
	 * A saved entity serialising to a non-array answers the membership as written,
	 * and an empty register slug falls back to shillinq.
	 *
	 * @return void
	 */
	public function testNonArraySerialisationAnswersTheWrittenMembership(): void {
		$store = $this->store(existing: []);
		$store->serialised = 'opaque';
		$store->register = '';

		$result = $this->service($store)->addMember('adm-a', 'bert', ['role' => 'inkijker', 'grantedBy' => 'anna', 'mayCloseFiscalYear' => 'yes', 'mayPostJournalEntries' => null]);

		self::assertSame(
			['userId' => 'bert', 'administrationId' => 'adm-a', 'role' => 'inkijker', 'grantedBy' => 'anna', 'mayCloseFiscalYear' => false],
			$result
		);
		self::assertSame(['shillinq', 'shillinq'], $store->registers);

	}//end testNonArraySerialisationAnswersTheWrittenMembership()

	/**
	 * Build the service over a recording store.
	 *
	 * @param object $store The recording store: `existing` rows and a `saved` list.
	 *
	 * @return AdministrationMembershipService
	 */
	private function service(object $store): AdministrationMembershipService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnCallback(
			static function (string $register) use ($store, &$objects) {
				$store->registers[] = $register;
				return $objects;
			}
		);
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(static fn (): array => $store->existing);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($store): ObjectEntityInterface {
				$store->registers[] = $options->target->register;
				$extend = $options->extend;
				$register = $options->target->register;
				$schema = $options->target->schema;
				$store->saved[] = ['object' => $object, 'schema' => $schema];
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn($store->serialised ?? $object);
				return $entity;
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($store->register ?? 'shillinq');

		return new AdministrationMembershipService(objectService: $objects, appConfig: $config);

	}//end service()

	/**
	 * A recording store.
	 *
	 * @param array<int,array<string,mixed>> $existing Rows findAll answers with.
	 *
	 * @return object
	 */
	private function store(array $existing): object {
		$store = new \stdClass();
		$store->existing = $existing;
		$store->saved = [];
		$store->registers = [];

		return $store;

	}//end store()
}//end class
