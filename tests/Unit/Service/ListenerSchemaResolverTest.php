<?php

/**
 * Tests for {@see \OCA\Shillinq\Service\ListenerSchemaResolver}.
 *
 * These are POSITIVE controls for the id-vs-slug listener defect: each one
 * asserts the resolver actually PRODUCES the slug a listener guard compares
 * against, given the id-shaped entity OpenRegister really emits. A test that
 * only asserted "an unrelated schema is ignored" would pass against a resolver
 * that returned '' unconditionally — which is exactly how the original defect
 * stayed invisible.
 *
 * The id/slug pairs below are the real values on the development instance
 * (`oc_openregister_schemas`): LeaseContract=1089, ACMReport=1102,
 * SalesOrder=1119, and the two colliding `automation` schemas 71 / 5103.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCA\Shillinq\Service\ListenerSlugContract;
use OCA\Shillinq\Service\RegisterLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Covers slug resolution, register scoping and the default-off gate.
 */
#[CoversClass(ListenerSchemaResolver::class)]
class ListenerSchemaResolverTest extends TestCase {

	/**
	 * Build a resolver over a fixed id => slug map.
	 *
	 * @param array<string,string> $schemas Schema id => slug.
	 * @param array<string,string> $registers Register id => slug.
	 * @param bool $enabled Whether the slug contract is on.
	 * @param string $ownSlug shillinq's configured register slug.
	 *
	 * @return ListenerSchemaResolver
	 */
	private function resolver(
		array $schemas,
		array $registers,
		bool $enabled = true,
		string $ownSlug = 'shillinq',
	): ListenerSchemaResolver {
		$schemaMapper = $this->mapperReturning(map: $schemas);
		$registerMapper = $this->mapperReturning(map: $registers);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $service) use ($schemaMapper, $registerMapper) {
				if (str_contains($service, 'SchemaMapper') === true) {
					return $schemaMapper;
				}

				return $registerMapper;
			}
		);

		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn($ownSlug);

		$contract = $this->createMock(ListenerSlugContract::class);
		$contract->method('isEnabled')->willReturn($enabled);

		return new ListenerSchemaResolver(
			container: $container,
			registerLocation: $settings,
			contract: $contract,
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end resolver()

	/**
	 * A stand-in mapper whose find() resolves ids from a map.
	 *
	 * @param array<string,string> $map Id => slug.
	 *
	 * @return object
	 */
	private function mapperReturning(array $map): object {
		return new class($map) {
			/**
			 * Constructor.
			 *
			 * @param array<string,string> $map Id => slug.
			 */
			public function __construct(
				private array $map,
			) {
			}

			/**
			 * Every lookup's RBAC and organisation flags, in order.
			 *
			 * @var list<array{0: bool, 1: bool}>
			 */
			public array $flags = [];

			/**
			 * Resolve an id to a slug-bearing entity.
			 *
			 * @param string $id            The id to resolve.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether the organisation filter applies.
			 *
			 * @return object
			 *
			 * @throws \RuntimeException When the id is unknown.
			 */
			public function find(string $id, bool $_rbac = true, bool $_multitenancy = true): object {
				$this->flags[] = [$_rbac, $_multitenancy];
				if (array_key_exists($id, $this->map) === false) {
					throw new \RuntimeException('not found');
				}

				return new class($this->map[$id]) {
					/**
					 * Constructor.
					 *
					 * @param string $slug The slug.
					 */
					public function __construct(
						private string $slug,
					) {
					}

					/**
					 * The slug.
					 *
					 * @return string
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}
		};

	}//end mapperReturning()

	/**
	 * An ObjectEntity-shaped stub carrying ids, exactly as MagicMapper emits.
	 *
	 * @param string $registerId The register id.
	 * @param string $schemaId The schema id.
	 *
	 * @return object
	 */
	private function entity(string $registerId, string $schemaId): object {
		return new class($registerId, $schemaId) {
			/**
			 * Constructor.
			 *
			 * @param string $registerId The register id.
			 * @param string $schemaId The schema id.
			 */
			public function __construct(
				private string $registerId,
				private string $schemaId,
			) {
			}

			/**
			 * The register id, as OpenRegister stamps it.
			 *
			 * @return string
			 */
			public function getRegister(): string {
				return $this->registerId;
			}

			/**
			 * The schema id, as OpenRegister stamps it.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return $this->schemaId;
			}
		};

	}//end entity()

	/**
	 * POSITIVE CONTROL: an id-shaped entity resolves to the slug the listeners
	 * compare against. Before the fix this returned the id '1089'.
	 *
	 * @return void
	 */
	public function testResolvesSchemaIdToSlug(): void {
		$resolver = $this->resolver(
			schemas: ['1089' => 'LeaseContract'],
			registers: ['264' => 'shillinq'],
		);

		$slug = $resolver->schemaSlug(entity: $this->entity(registerId: '264', schemaId: '1089'));

		$this->assertSame('LeaseContract', $slug);
		// And the listeners' own normalisation still matches.
		$this->assertSame('leasecontract', strtolower($slug));

	}//end testResolvesSchemaIdToSlug()

	/**
	 * POSITIVE CONTROL: an uppercase slug survives verbatim. `ACMReport` and
	 * `AnnualReport` really are the slugs (ids 1102 / 1008) — 891 of this
	 * instance's schema slugs contain uppercase, so kebab-casing them would
	 * BREAK the guards rather than fix them.
	 *
	 * @return void
	 */
	public function testUppercaseSlugIsPreservedVerbatim(): void {
		$resolver = $this->resolver(
			schemas: ['1102' => 'ACMReport'],
			registers: ['264' => 'shillinq'],
		);

		$this->assertSame(
			'ACMReport',
			$resolver->schemaSlug(entity: $this->entity(registerId: '264', schemaId: '1102'))
		);

	}//end testUppercaseSlugIsPreservedVerbatim()

	/**
	 * The register scope is what stops a schema-only literal firing on another
	 * app's objects. Schema 5103 is also slugged `automation`, exactly like
	 * schema 71 — but it lives in a different register.
	 *
	 * @return void
	 */
	public function testForeignRegisterYieldsEmptySlug(): void {
		$resolver = $this->resolver(
			schemas: [
				'71' => 'automation',
				'5103' => 'automation',
			],
			registers: [
				'264' => 'shillinq',
				'9' => 'scholiq',
			],
		);

		// Same slug, foreign register -> refused.
		$this->assertSame(
			'',
			$resolver->schemaSlug(entity: $this->entity(registerId: '9', schemaId: '5103'))
		);

		// Positive control for the same call shape: own register -> resolved.
		$this->assertSame(
			'automation',
			$resolver->schemaSlug(entity: $this->entity(registerId: '264', schemaId: '71'))
		);

	}//end testForeignRegisterYieldsEmptySlug()

	/**
	 * With the contract disabled the resolver reproduces the pre-fix behaviour
	 * exactly: it hands back the raw id, so every listener guard still misses.
	 *
	 * @return void
	 */
	public function testDisabledContractReturnsTheRawIdSoListenersStayDead(): void {
		$resolver = $this->resolver(
			schemas: ['1089' => 'LeaseContract'],
			registers: ['264' => 'shillinq'],
			enabled: false,
		);

		$this->assertSame(
			'1089',
			$resolver->schemaSlug(entity: $this->entity(registerId: '264', schemaId: '1089'))
		);

	}//end testDisabledContractReturnsTheRawIdSoListenersStayDead()

	/**
	 * OpenRegister is a soft dependency: an absent mapper must degrade to '',
	 * never throw into the object-write path.
	 *
	 * @return void
	 */
	public function testUnresolvableSchemaDegradesToEmptyString(): void {
		$resolver = $this->resolver(
			schemas: [],
			registers: ['264' => 'shillinq'],
		);

		$this->assertSame(
			'',
			$resolver->schemaSlug(entity: $this->entity(registerId: '264', schemaId: '9999'))
		);

	}//end testUnresolvableSchemaDegradesToEmptyString()

	/**
	 * A null entity is not a match.
	 *
	 * @return void
	 */
	public function testNullEntityIsNotAMatch(): void {
		$resolver = $this->resolver(schemas: [], registers: []);

		$this->assertSame('', $resolver->schemaSlug(entity: null));
		$this->assertFalse($resolver->isOwnRegister(entity: null));

	}//end testNullEntityIsNotAMatch()

	/**
	 * An entity that already carries a slug (a hand-built one, or a future
	 * OpenRegister that stops stamping ids) is still recognised.
	 *
	 * @return void
	 */
	public function testRegisterSlugIsAcceptedDirectly(): void {
		$resolver = $this->resolver(
			schemas: ['1089' => 'LeaseContract'],
			registers: [],
		);

		$this->assertTrue(
			$resolver->isOwnRegister(entity: $this->entity(registerId: 'shillinq', schemaId: '1089'))
		);

	}//end testRegisterSlugIsAcceptedDirectly()
	/**
	 * POSITIVE CONTROL for a foreign register: integriq saves its CloudEvents
	 * in register `integriq`, schema `event`, stamped as ids. The match holds
	 * with the slug contract OFF, the default, so a listener built on it fires.
	 *
	 * @return void
	 */
	public function testMatchesAForeignRegisterAndSchemaFromIds(): void {
		$resolver = $this->resolver(
			schemas: ['4101' => 'event', '4102' => 'source'],
			registers: ['7' => 'integriq', '264' => 'shillinq'],
			enabled: false,
		);

		$this->assertTrue(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: '7', schemaId: '4101'), registerSlug: 'integriq', schemaSlug: 'event')
		);

	}//end testMatchesAForeignRegisterAndSchemaFromIds()

	/**
	 * The guard reads the register and schema without RBAC and without the
	 * organisation filter, so an event raised without a session (a sandbox
	 * checkout, a provider webhook) still matches its register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-payer-returns-to-the-raising-app/tasks.md#task-3
	 */
	public function testTheGuardLooksUpWithoutTheOrganisationFilter(): void {
		$schemaMapper   = $this->mapperReturning(map: ['4101' => 'event']);
		$registerMapper = $this->mapperReturning(map: ['7' => 'integriq']);
		$container      = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $service): object => (str_contains($service, 'SchemaMapper') === true ? $schemaMapper : $registerMapper)
		);
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$resolver = new ListenerSchemaResolver(
			container: $container,
			registerLocation: $settings,
			contract: $this->createMock(ListenerSlugContract::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertTrue(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: '7', schemaId: '4101'), registerSlug: 'integriq', schemaSlug: 'event')
		);
		$this->assertSame([[false, false]], $registerMapper->flags);
		$this->assertSame([[false, false]], $schemaMapper->flags);
	}//end testTheGuardLooksUpWithoutTheOrganisationFilter()

	/**
	 * Both halves must match: the right schema in another register, the right
	 * register with another schema, and an unresolvable id are all refused.
	 *
	 * @return void
	 */
	public function testForeignMatchNeedsBothTheRegisterAndTheSchema(): void {
		$resolver = $this->resolver(
			schemas: ['4101' => 'event', '4102' => 'source'],
			registers: ['7' => 'integriq', '264' => 'shillinq'],
		);

		$this->assertFalse(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: '264', schemaId: '4101'), registerSlug: 'integriq', schemaSlug: 'event')
		);
		$this->assertFalse(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: '7', schemaId: '4102'), registerSlug: 'integriq', schemaSlug: 'event')
		);
		$this->assertFalse(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: '99', schemaId: '4101'), registerSlug: 'integriq', schemaSlug: 'event')
		);
		$this->assertFalse(
			$resolver->matchesRegisterAndSchema(entity: null, registerSlug: 'integriq', schemaSlug: 'event')
		);

	}//end testForeignMatchNeedsBothTheRegisterAndTheSchema()

	/**
	 * An entity that already carries the slugs matches without a mapper.
	 *
	 * @return void
	 */
	public function testForeignMatchAcceptsSlugShapedValues(): void {
		$resolver = $this->resolver(schemas: [], registers: []);

		$this->assertTrue(
			$resolver->matchesRegisterAndSchema(entity: $this->entity(registerId: 'integriq', schemaId: 'event'), registerSlug: 'integriq', schemaSlug: 'event')
		);

	}//end testForeignMatchAcceptsSlugShapedValues()

	/**
	 * matchesSchema() never matches an empty expected slug, even for a resolvable entity.
	 *
	 * @return void
	 */
	public function testMatchesSchemaRefusesAnEmptyExpectedSlug(): void {
		$resolver = $this->resolver(schemas: ['1089' => ''], registers: ['264' => 'shillinq']);

		$this->assertFalse($resolver->matchesSchema(entity: $this->entity(registerId: '264', schemaId: '1089'), expectedSlug: ''));

	}//end testMatchesSchemaRefusesAnEmptyExpectedSlug()

	/**
	 * An entity without a schema value never matches.
	 *
	 * @return void
	 */
	public function testMatchesSchemaRefusesAnEntityWithoutSchema(): void {
		$resolver = $this->resolver(schemas: ['' => 'LeaseContract'], registers: ['264' => 'shillinq']);

		$this->assertFalse($resolver->matchesSchema(entity: $this->entity(registerId: '264', schemaId: ''), expectedSlug: 'LeaseContract'));

	}//end testMatchesSchemaRefusesAnEntityWithoutSchema()

	/**
	 * A raw schema value that already is the slug matches case-insensitively,
	 * without consulting the register or a mapper.
	 *
	 * @return void
	 */
	public function testMatchesSchemaAcceptsASlugShapedValueDirectly(): void {
		$resolver = $this->resolver(schemas: [], registers: []);

		$this->assertTrue(
			$resolver->matchesSchema(entity: $this->entity(registerId: 'elsewhere', schemaId: 'orderfulfilment'), expectedSlug: 'OrderFulfilment')
		);

	}//end testMatchesSchemaAcceptsASlugShapedValueDirectly()

	/**
	 * A schema id that resolves to the expected slug matches only in shillinq's own register.
	 *
	 * @return void
	 */
	public function testMatchesSchemaIsScopedToTheOwnRegister(): void {
		$resolver = $this->resolver(schemas: ['71' => 'OrderFulfilment'], registers: ['264' => 'shillinq', '9' => 'scholiq']);

		$this->assertFalse($resolver->matchesSchema(entity: $this->entity(registerId: '9', schemaId: '71'), expectedSlug: 'OrderFulfilment'));
		$this->assertTrue($resolver->matchesSchema(entity: $this->entity(registerId: '264', schemaId: '71'), expectedSlug: 'orderfulfilment'));

	}//end testMatchesSchemaIsScopedToTheOwnRegister()

	/**
	 * An accessor that throws (Entity::__call on an unknown property) or answers
	 * a non-scalar reads as "no value".
	 *
	 * @return void
	 */
	public function testThrowingOrNonScalarAccessorsReadAsAbsent(): void {
		$resolver = $this->resolver(schemas: [], registers: []);
		$throwing = new class {
			/**
			 * Magic accessor that knows no property.
			 *
			 * @param string $name The method.
			 * @param array  $args Its arguments.
			 *
			 * @return never
			 */
			public function __call(string $name, array $args): never {
				throw new \BadFunctionCallException($name);
			}
		};
		$nonScalar = new class {
			/**
			 * A non-scalar schema.
			 *
			 * @return array<int,string>
			 */
			public function getSchema(): array {
				return ['OrderFulfilment'];
			}

			/**
			 * A non-scalar register.
			 *
			 * @return object
			 */
			public function getRegister(): object {
				return new \stdClass();
			}
		};

		$this->assertSame('', $resolver->schemaSlug(entity: $throwing));
		$this->assertFalse($resolver->isOwnRegister(entity: $throwing));
		$this->assertFalse($resolver->matchesSchema(entity: $nonScalar, expectedSlug: 'OrderFulfilment'));
		$this->assertFalse($resolver->isOwnRegister(entity: $nonScalar));

	}//end testThrowingOrNonScalarAccessorsReadAsAbsent()

	/**
	 * matchesRegisterAndSchema() never matches an empty register or schema slug.
	 *
	 * @return void
	 */
	public function testForeignMatchRefusesEmptyExpectedSlugs(): void {
		$resolver = $this->resolver(schemas: [], registers: []);
		$entity = $this->entity(registerId: 'integriq', schemaId: 'event');

		$this->assertFalse($resolver->matchesRegisterAndSchema(entity: $entity, registerSlug: '', schemaSlug: 'event'));
		$this->assertFalse($resolver->matchesRegisterAndSchema(entity: $entity, registerSlug: 'integriq', schemaSlug: ''));

	}//end testForeignMatchRefusesEmptyExpectedSlugs()
}//end class
