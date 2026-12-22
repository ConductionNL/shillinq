<?php

/**
 * RgsRegisterReadsTest — accounts and mapping candidates are read from the register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\BbvMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\BbvMigration;

use OCA\Shillinq\Service\BbvMigration\RgsRegisterReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\BbvMigration\RgsRegisterReads.
 */
#[CoversClass(RgsRegisterReads::class)]
final class RgsRegisterReadsTest extends TestCase {

	/**
	 * Build an object-service double that records its calls and fails on listed schemas.
	 *
	 * @param array<int, string> $failing Schemas whose findAll throws.
	 *
	 * @return object
	 */
	private static function objectService(array $failing=[]): object {
		return new class ($failing) {
			/**
			 * Recorded calls as [register, schema, query].
			 *
			 * @var array<int, array{0: string, 1: string, 2: array}>
			 */
			public array $calls = [];

			/**
			 * The selected register.
			 *
			 * @var string
			 */
			private string $register = '';

			/**
			 * The selected schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int, string> $failing Schemas whose findAll throws.
			 */
			public function __construct(private readonly array $failing) {
			}//end __construct()

			/**
			 * Select the register.
			 *
			 * @param string $register The register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}//end setRegister()

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Record the query and return one row naming the schema.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function findAll(array $query): array {
				$this->calls[] = [$this->register, $this->schema, $query];
				if (in_array($this->schema, $this->failing, true) === true) {
					throw new \RuntimeException('no schema');
				}

				return [['schema' => $this->schema]];
			}//end findAll()
		};
	}//end objectService()

	/**
	 * Accounts are read from the Account schema, filtered on the administration.
	 *
	 * @return void
	 */
	public function testAccountsFilterOnTheAdministration(): void {
		$service = self::objectService();
		$rows    = (new RgsRegisterReads(objectService: $service, registerSlug: 'books'))->accounts(administrationId: 'adm-1');

		self::assertSame(expected: [['schema' => 'Account']], actual: $rows);
		self::assertSame(
			expected: [['books', 'Account', ['filters' => ['administrationId' => 'adm-1'], 'limit' => 5000]]],
			actual: $service->calls
		);
	}//end testAccountsFilterOnTheAdministration()

	/**
	 * Candidates come from the RGS decentraal schema when it exists.
	 *
	 * @return void
	 */
	public function testCandidatesPreferTheRgsSchema(): void {
		$service = self::objectService();
		$rows    = (new RgsRegisterReads(objectService: $service, registerSlug: 'books'))->candidates();

		self::assertSame(expected: [['schema' => 'RgsDecentraalRekening']], actual: $rows);
		self::assertSame(expected: [['books', 'RgsDecentraalRekening', ['limit' => 5000]]], actual: $service->calls);
	}//end testCandidatesPreferTheRgsSchema()

	/**
	 * Candidates fall back to the BBV mapping schema when the RGS read fails.
	 *
	 * @return void
	 */
	public function testCandidatesFallBackToTheMappingSchema(): void {
		$service = self::objectService(failing: ['RgsDecentraalRekening']);
		$rows    = (new RgsRegisterReads(objectService: $service, registerSlug: 'books'))->candidates();

		self::assertSame(expected: [['schema' => 'BbvAccountMapping']], actual: $rows);
		self::assertSame(expected: 'BbvAccountMapping', actual: $service->calls[1][1]);
	}//end testCandidatesFallBackToTheMappingSchema()
}//end class
