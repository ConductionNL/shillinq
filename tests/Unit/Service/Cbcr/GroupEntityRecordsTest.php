<?php

/**
 * Tests for GroupEntityRecords and EntityResidence.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\Cbcr\EntityResidence;
use OCA\Shillinq\Service\Cbcr\GroupEntityRecords;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The group entity lookups of the CbC and minimum tax actions.
 */
#[CoversClass(\OCA\Shillinq\Service\Cbcr\GroupEntityRecords::class)]
#[CoversClass(\OCA\Shillinq\Service\Cbcr\EntityResidence::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(RegisterSlug::class)]
final class GroupEntityRecordsTest extends TestCase {

	/**
	 * The rows by schema the double serves.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private array $rows = [];

	/**
	 * Whether the double's reads throw.
	 *
	 * @var boolean
	 */
	private bool $broken = false;

	/**
	 * The registers the service asked for.
	 *
	 * @var array<int,string>
	 */
	private array $registers = [];

	/**
	 * The service over a double holding the rows.
	 *
	 * @param string $register The configured register.
	 * @param bool   $access   Whether the caller may use every administration.
	 *
	 * @return GroupEntityRecords
	 */
	private function records(string $register = 'shillinq', bool $access = true): GroupEntityRecords {
		$test   = $this;
		$double = new class($test) {
			/**
			 * The schema selected.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param GroupEntityRecordsTest $test The test holding the rows.
			 */
			public function __construct(private readonly GroupEntityRecordsTest $test) {
			}//end __construct()

			/**
			 * Select the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				$this->test->sawRegister(register: $register);
				return $this;
			}//end setRegister()

			/**
			 * Select the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * The rows of the selected schema.
			 *
			 * @param array<string,mixed> $config The query (ignored).
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = []): array {
				return $this->test->rowsOf(schema: $this->schema);
			}//end findAll()
		};

		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn($register);
		$context = $this->createStub(AdministrationContextServiceInterface::class);
		$context->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => $access && $administrationId === 'adm-1');

		return new GroupEntityRecords(new DuckObjectServiceAdapter($double), $context, $config);
	}//end records()

	/**
	 * The rows of a schema, or a failure when the double is broken.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function rowsOf(string $schema): array {
		if ($this->broken === true) {
			throw new RuntimeException('register down');
		}

		return ($this->rows[$schema] ?? []);
	}//end rowsOf()

	/**
	 * Record a register the service selected.
	 *
	 * @param string $register The register.
	 *
	 * @return void
	 */
	public function sawRegister(string $register): void {
		$this->registers[] = $register;
	}//end sawRegister()

	/**
	 * A group: the parent NL-1, two subsidiaries and an unrelated entity.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = [
			'GroupEntityRegistry' => [
				['id' => 'nl-1', 'name' => 'Holding', 'administrationId' => 'adm-1'],
				['id' => 'de-1', 'name' => 'GmbH', 'ultimateParentEntity' => 'nl-1'],
				['id' => 'be-1', 'name' => 'BV', 'ultimateParentEntity' => 'nl-1'],
				['id' => 'fr-9', 'name' => 'Other', 'ultimateParentEntity' => 'fr-0'],
			],
		];
		$this->broken    = false;
		$this->registers = [];
	}//end setUp()

	/**
	 * Only a member of the entity's administration may use its books.
	 *
	 * @return void
	 */
	public function testCanAccessBooksNeedsTheEntitysAdministration(): void {
		self::assertTrue($this->records()->canAccessBooks(entity: ['administrationId' => ' adm-1 ']));
		self::assertFalse($this->records()->canAccessBooks(entity: ['administrationId' => 'adm-2']));
		self::assertFalse($this->records()->canAccessBooks(entity: []));
		self::assertFalse($this->records(access: false)->canAccessBooks(entity: ['administrationId' => 'adm-1']));
	}//end testCanAccessBooksNeedsTheEntitysAdministration()

	/**
	 * The ultimate parent: the entity itself without a parent or naming itself, else the parent read from the register.
	 *
	 * @return void
	 */
	public function testUpeOfReadsTheParent(): void {
		$records = $this->records();
		$own     = ['id' => 'nl-1', 'name' => 'Holding'];

		self::assertSame($own, $records->upeOf(entity: $own));
		self::assertSame(['id' => 'nl-1', 'ultimateParentEntity' => 'nl-1'], $records->upeOf(entity: ['id' => 'nl-1', 'ultimateParentEntity' => 'nl-1']));
		self::assertSame('Holding', ($records->upeOf(entity: ['id' => 'de-1', 'ultimateParentEntity' => 'nl-1'])['name'] ?? null));
		self::assertSame([], $records->upeOf(entity: ['id' => 'x', 'ultimateParentEntity' => 'missing']));
	}//end testUpeOfReadsTheParent()

	/**
	 * A group is its parent and every entity naming that parent.
	 *
	 * @return void
	 */
	public function testGroupEntitiesAreTheParentAndItsSubsidiaries(): void {
		$ids = array_column($this->records()->groupEntities(upeId: 'nl-1'), 'id');

		self::assertSame(['nl-1', 'de-1', 'be-1'], $ids);
		self::assertSame([], $this->records()->groupEntities(upeId: 'none'));
	}//end testGroupEntitiesAreTheParentAndItsSubsidiaries()

	/**
	 * A record is read by a safe id only, and a failing read is null.
	 *
	 * @return void
	 */
	public function testRecordRefusesUnsafeIdsAndSwallowsReadFailures(): void {
		$records = $this->records();

		self::assertSame('GmbH', ($records->entityFor(id: 'de-1')['name'] ?? null));
		self::assertNull($records->entityFor(id: 'absent'));
		self::assertNull($records->record(schema: 'GroupEntityRegistry', id: 'de 1; drop'));
		self::assertNull($records->record(schema: 'GroupEntityRegistry', id: ''));

		$this->broken = true;
		self::assertNull($records->record(schema: 'GroupEntityRegistry', id: 'de-1'));
	}//end testRecordRefusesUnsafeIdsAndSwallowsReadFailures()

	/**
	 * The configured register is used, and an empty one falls back to shillinq.
	 *
	 * @return void
	 */
	public function testTheRegisterFallsBackToShillinq(): void {
		$this->records(register: 'books')->groupEntities(upeId: 'nl-1');
		$this->records(register: '')->groupEntities(upeId: 'nl-1');

		self::assertSame(['books', 'shillinq'], array_values(array_unique($this->registers)));
	}//end testTheRegisterFallsBackToShillinq()

	/**
	 * The tax residence is the residency, else the jurisdiction, else empty; only two-letter codes count.
	 *
	 * @return void
	 */
	public function testEntityResidence(): void {
		self::assertSame('NL', EntityResidence::codeOf(entity: ['taxResidency' => ' nl ', 'jurisdiction' => 'DE']));
		self::assertSame('DE', EntityResidence::codeOf(entity: ['taxResidency' => 'Netherlands', 'jurisdiction' => 'de']));
		self::assertSame('', EntityResidence::codeOf(entity: ['jurisdiction' => 'EUR']));
		self::assertSame('', EntityResidence::codeOf(entity: []));
	}//end testEntityResidence()
}//end class
