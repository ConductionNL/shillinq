<?php

/**
 * Unit tests for the cancellation policy snapshot an appointment keeps.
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
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CancellationPolicySnapshot;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The snapshot keeps the five policy fields, in the types an appointment stores.
 */
final class CancellationPolicySnapshotTest extends TestCase {

	/**
	 * A stored policy keeps its five fields, with the numbers as integers.
	 *
	 * @return void
	 */
	public function testAStoredPolicyKeepsItsFiveFields(): void {
		$snapshot = (new CancellationPolicySnapshot())->snapshotOf(
			policy: [
				'policyId' => 'pol-1',
				'minNoticeDays' => '2',
				'lateFeeBrackets' => [['maxNoticeDays' => 1, 'feePercent' => 50]],
				'noShowFee' => '25',
				'refundPolicy' => 'full',
				'lifecycleState' => 'active',
			]
		);

		$this->assertSame(
			expected: [
				'policyId' => 'pol-1',
				'minNoticeDays' => 2,
				'lateFeeBrackets' => [['maxNoticeDays' => 1, 'feePercent' => 50]],
				'noShowFee' => 25,
				'refundPolicy' => 'full',
			],
			actual: $snapshot
		);
	}//end testAStoredPolicyKeepsItsFiveFields()

	/**
	 * The active policy of the administration is read from the given register and filtered on the administration.
	 *
	 * @return void
	 */
	public function testTheActivePolicyOfTheAdministrationIsRead(): void {
		$service = new class() {
			/** @var array<string,mixed> */
			public array $seen = [];

			/**
			 * Record the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return static This service.
			 */
			public function setRegister(string $register): static {
				$this->seen['register'] = $register;
				return $this;
			}

			/**
			 * Record the schema.
			 *
			 * @param string $schema The schema slug.
			 *
			 * @return static This service.
			 */
			public function setSchema(string $schema): static {
				$this->seen['schema'] = $schema;
				return $this;
			}

			/**
			 * Answer one policy and record the config.
			 *
			 * @param array<string,mixed> $config The query.
			 * @param bool $_rbac Ignored.
			 * @param bool $_multitenancy Ignored.
			 *
			 * @return array<int,array<string,mixed>> The policies.
			 */
			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->seen['config'] = $config;
				return [['policyId' => 'pol-9', 'minNoticeDays' => 3, 'noShowFee' => 10, 'refundPolicy' => 'none']];
			}
		};

		$snapshot = (new CancellationPolicySnapshot())->forAdministration(objectService: $service, scope: ['registerSlug' => 'shillinq', 'administrationId' => 'adm-1']);

		$this->assertSame(expected: 'shillinq', actual: $service->seen['register']);
		$this->assertSame(expected: 'CancellationPolicy', actual: $service->seen['schema']);
		$this->assertSame(expected: ['administrationId' => 'adm-1', 'lifecycleState' => 'active'], actual: $service->seen['config']['filters']);
		$this->assertSame(expected: 'pol-9', actual: $snapshot['policyId']);
		$this->assertSame(expected: 3, actual: $snapshot['minNoticeDays']);
		$this->assertSame(expected: [], actual: $snapshot['lateFeeBrackets']);
	}//end testTheActivePolicyOfTheAdministrationIsRead()

	/**
	 * Without an active policy, and when the read fails, there is no snapshot.
	 *
	 * @return void
	 */
	public function testWithoutAnActivePolicyThereIsNoSnapshot(): void {
		$empty = new class() {
			/**
			 * Accept the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return static This service.
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Accept the schema.
			 *
			 * @param string $schema The schema slug.
			 *
			 * @return static This service.
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * Answer no policy.
			 *
			 * @param array<string,mixed> $config The query.
			 * @param bool $_rbac Ignored.
			 * @param bool $_multitenancy Ignored.
			 *
			 * @return array<int,array<string,mixed>> No policies.
			 */
			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				return [];
			}
		};
		$failing = new class() {
			/**
			 * Fail like an unavailable register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return static Never returns.
			 */
			public function setRegister(string $register): static {
				throw new RuntimeException('register unavailable');
			}
		};
		$snapshot = new CancellationPolicySnapshot();

		$this->assertNull(actual: $snapshot->forAdministration(objectService: $empty, scope: ['registerSlug' => 'shillinq', 'administrationId' => 'adm-1']));
		$this->assertNull(actual: $snapshot->forAdministration(objectService: $failing, scope: ['registerSlug' => 'shillinq', 'administrationId' => 'adm-1']));
	}//end testWithoutAnActivePolicyThereIsNoSnapshot()
}//end class
