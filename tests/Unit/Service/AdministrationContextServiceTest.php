<?php

/**
 * Unit tests for AdministrationContextService.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests administratie-aware RBAC resolution and IDOR-safe access checks.
 *
 * Covers REQ-MA-001 (isolation + masked access), REQ-MA-003 (per-administratie
 * roles + switcher target validation).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class AdministrationContextServiceTest extends TestCase {

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * User preferences as stored, keyed "uid/app/key".
	 *
	 * @var array<string, string>
	 */
	private array $preferences = [];

	/**
	 * User config over $preferences.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(ContainerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn('shillinq');
		$this->preferences = [];
		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, mixed $default = ''): mixed => ($this->preferences[$uid . '/' . $app . '/' . $key] ?? $default)
		);
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, mixed $value): void {
				$this->preferences[$uid . '/' . $app . '/' . $key] = (string)$value;
			}
		);

	}//end setUp()

	/**
	 * Authenticate a user with the given uid (or anonymous when null).
	 *
	 * @param string|null $uid The uid to authenticate, or null for anonymous.
	 *
	 * @return void
	 */
	private function authenticateAs(?string $uid): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

	}//end authenticateAs()

	/**
	 * Build the service with an ObjectService stub backed by the given records.
	 *
	 * @param array<int,array<string,mixed>> $memberships AdministrationMembership records.
	 * @param array<int,array<string,mixed>> $administrations Administration records.
	 *
	 * @return AdministrationContextService
	 */
	private function buildService(array $memberships, array $administrations): AdministrationContextService {
		$stub = new class($memberships, $administrations) {

			/**
			 * Data sets keyed by schema slug.
			 *
			 * @var array<string,array<int,array<string,mixed>>>
			 */
			private array $data;

			/**
			 * Active schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $memberships Membership records.
			 * @param array<int,array<string,mixed>> $administrations Administration records.
			 */
			public function __construct(array $memberships, array $administrations) {
				$this->data = [
					'AdministrationMembership' => $memberships,
					'Administration' => $administrations,
				];
			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Single-object lookup.
			 *
			 * ⚠️ THROWS on a miss — it does not return null, and it only ever
			 * answers to a uuid. Real ObjectService raises
			 * DoesNotExistException, so a caller that wants a fallback must
			 * wrap this in its own try/catch. The double omitted this method
			 * entirely, which meant the find()-then-fall-back path the service
			 * actually takes was never exercised here.
			 *
			 * @param string $id Object uuid.
			 *
			 * @return array<string,mixed>
			 *
			 * @throws DoesNotExistException When no object matches.
			 */
			public function find(string $id): array {
				foreach (($this->data[$this->schema] ?? []) as $row) {
					if (($row['id'] ?? null) === $id) {
						return $row;
					}
				}

				throw new DoesNotExistException(
					sprintf("Object with identifier '%s' not found in any magic table", $id)
				);
			}//end find()

			/**
			 * Return the data set for the active schema with simple equality filters.
			 *
			 * ⚠️ `filters` addresses JSON PROPERTIES only. The ObjectEntity's
			 * `id` is its own column, so real OpenRegister matches ZERO rows for
			 * `['filters' => ['id' => ...]]` at every value — silently. Mirrored
			 * below so this double cannot bless a lookup the engine would answer
			 * with nothing.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				$rows = ($this->data[$this->schema] ?? []);
				$filters = ($params['filters'] ?? []);
				if ($filters === []) {
					return $rows;
				}

				if (array_key_exists('id', $filters) === true) {
					return [];
				}

				return array_values(
					array_filter(
						$rows,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()
		};

		$this->container->method('get')->willReturn($stub);

		return new AdministrationContextService(
			container: $this->container,
			userSession: $this->userSession,
			appConfig: $this->appConfig,
			logger: $this->createMock(LoggerInterface::class),
			config: $this->config,
		);

	}//end buildService()

	/**
	 * Sample administrations: Werk + Beheer.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function sampleAdministrations(): array {
		// ⚠️ `administrationCode` carries the identifier the memberships
		// reference, because that is the id space the service resolves on.
		//
		// findAdministration() looks the record up by find($id) — which only
		// answers to a uuid — and otherwise falls back to filtering on
		// `administrationCode`. Production agrees: buildContext() echoes the
		// code back as `activeAdministrationId`, and ci-seed.sh stamps fixtures
		// with it. These rows previously carried `administrationCode` values
		// ('WERK-001') that nothing referenced, while the memberships pointed at
		// the `id` — which no lookup path can match — so both role tests
		// resolved zero administrations.
		return [
			['id' => '3f1c8a90-0000-4000-8000-000000000001', 'administrationCode' => 'adm-werk-001', 'name' => 'Werk B.V.', 'status' => 'actief'],
			['id' => '3f1c8a90-0000-4000-8000-000000000002', 'administrationCode' => 'adm-beheer-001', 'name' => 'Beheer B.V.', 'status' => 'actief'],
		];
	}//end sampleAdministrations()

	/**
	 * An anonymous user gets an empty context (REQ-MA-001).
	 *
	 * @return void
	 */
	public function testAnonymousGetsEmptyContext(): void {
		$this->authenticateAs(null);
		$service = $this->buildService([], $this->sampleAdministrations());

		$context = $service->buildContext();
		self::assertNull($context['userId']);
		self::assertSame([], $context['administrations']);
		self::assertNull($context['activeAdministrationId']);
		self::assertFalse($service->canAccess('adm-werk-001'));

	}//end testAnonymousGetsEmptyContext()

	/**
	 * A controller with two memberships sees both administrations with per-administratie roles (REQ-MA-003).
	 *
	 * @return void
	 */
	public function testPerAdministrationRoles(): void {
		$this->authenticateAs('controller');
		$memberships = [
			['userId' => 'controller', 'administrationId' => 'adm-werk-001', 'role' => 'controller', 'mayPostJournalEntries' => true],
			['userId' => 'controller', 'administrationId' => 'adm-beheer-001', 'role' => 'inkijker', 'mayPostJournalEntries' => false],
			// A membership for a different user must NOT leak in.
			['userId' => 'someone-else', 'administrationId' => 'adm-werk-001', 'role' => 'eigenaar'],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		$context = $service->buildContext();
		self::assertSame('controller', $context['userId']);
		self::assertCount(2, $context['administrations']);
		self::assertSame('adm-werk-001', $context['activeAdministrationId']);

		$byId = [];
		foreach ($context['administrations'] as $administration) {
			$byId[$administration['administrationId']] = $administration;
		}

		self::assertSame('controller', $byId['adm-werk-001']['role']);
		self::assertSame('inkijker', $byId['adm-beheer-001']['role']);
		self::assertTrue($byId['adm-werk-001']['mayPostJournalEntries']);
		self::assertFalse($byId['adm-beheer-001']['mayPostJournalEntries']);

	}//end testPerAdministrationRoles()

	/**
	 * Posting rights respect role + flag (REQ-MA-003).
	 *
	 * @return void
	 */
	public function testCanPostJournalEntry(): void {
		$this->authenticateAs('controller');
		$memberships = [
			['userId' => 'controller', 'administrationId' => 'adm-werk-001', 'role' => 'controller', 'mayPostJournalEntries' => true],
			['userId' => 'controller', 'administrationId' => 'adm-beheer-001', 'role' => 'inkijker', 'mayPostJournalEntries' => false],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		// Controller may post in Werk but only views Beheer (REQ-MA-003 scenario).
		self::assertTrue($service->canPostJournalEntry('adm-werk-001'));
		self::assertFalse($service->canPostJournalEntry('adm-beheer-001'));

	}//end testCanPostJournalEntry()

	/**
	 * A user cannot access — and the switcher cannot target — an administration
	 * they have no membership for; the result is masked as denial (REQ-MA-001).
	 *
	 * @return void
	 */
	public function testNoMembershipDeniesAccessAndSwitch(): void {
		$this->authenticateAs('controller');
		$memberships = [
			['userId' => 'controller', 'administrationId' => 'adm-werk-001', 'role' => 'controller', 'mayPostJournalEntries' => true],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		self::assertTrue($service->canAccess('adm-werk-001'));
		self::assertFalse($service->canAccess('adm-beheer-001'));

		// Switcher: valid target returns the id; an inaccessible target returns null (masked 404).
		self::assertSame('adm-werk-001', $service->resolveSwitchTarget('adm-werk-001'));
		self::assertNull($service->resolveSwitchTarget('adm-beheer-001'));
		self::assertNull($service->resolveSwitchTarget('adm-does-not-exist'));

	}//end testNoMembershipDeniesAccessAndSwitch()

	/**
	 * The accessible set is the user's own memberships and nothing else, so a
	 * journal query scoped to it never reaches another administration.
	 *
	 * @spec openspec/specs/bookkeeping-multi-administratie/spec.md
	 *
	 * @return void
	 */
	public function testTheAccessibleSetHoldsOnlyTheMembershipsOfTheUser(): void {
		$this->authenticateAs('controller');
		$memberships = [
			['userId' => 'controller', 'administrationId' => 'adm-werk-001', 'role' => 'controller'],
			['userId' => 'controller', 'administrationId' => 'adm-beheer-001', 'role' => 'inkijker'],
			['userId' => 'someone-else', 'administrationId' => 'adm-privaat-001', 'role' => 'eigenaar'],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		$accessible = $service->accessibleAdministrationIds();
		sort($accessible);

		self::assertSame(['adm-beheer-001', 'adm-werk-001'], $accessible);
		self::assertNotContains('adm-privaat-001', $accessible);
		self::assertFalse($service->canAccess('adm-privaat-001'));

	}//end testTheAccessibleSetHoldsOnlyTheMembershipsOfTheUser()

	/**
	 * An expired membership is excluded from the accessible set (REQ-MA-003).
	 *
	 * @return void
	 */
	public function testExpiredMembershipExcluded(): void {
		$this->authenticateAs('temp');
		$memberships = [
			[
				'userId' => 'temp',
				'administrationId' => 'adm-werk-001',
				'role' => 'accountant_extern',
				'validFrom' => '2020-01-01',
				'validUntil' => '2020-12-31',
			],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		self::assertSame([], $service->accessibleAdministrationIds());
		self::assertFalse($service->canAccess('adm-werk-001'));

	}//end testExpiredMembershipExcluded()

	/**
	 * Only a currently valid `eigenaar` membership of that administration makes an owner.
	 *
	 * @return void
	 */
	public function testIsOwnerOfNeedsAValidOwnerMembershipOfThatAdministration(): void {
		$this->authenticateAs('anna');
		$memberships = [
			['userId' => 'anna', 'administrationId' => 'adm-werk-001', 'role' => 'eigenaar'],
			['userId' => 'anna', 'administrationId' => 'adm-beheer-001', 'role' => 'boekhouder'],
			['userId' => 'anna', 'administrationId' => 'adm-oud-001', 'role' => 'eigenaar', 'validUntil' => '2020-12-31'],
		];
		$service = $this->buildService($memberships, $this->sampleAdministrations());

		self::assertTrue($service->isOwnerOf('adm-werk-001'));
		self::assertFalse($service->isOwnerOf('adm-beheer-001'));
		self::assertFalse($service->isOwnerOf('adm-oud-001'));
		self::assertFalse($service->isOwnerOf(''));

	}//end testIsOwnerOfNeedsAValidOwnerMembershipOfThatAdministration()

	/**
	 * Two current memberships of `bob`: Bakkerij Jansen first, Kapsalon Mooi second.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
	 */
	private static function twoAdministrations(): array {
		return [
			[
				['userId' => 'bob', 'administrationId' => 'adm-bakker', 'role' => 'boekhouder'],
				['userId' => 'bob', 'administrationId' => 'adm-kapper', 'role' => 'boekhouder'],
			],
			[
				['id' => 'adm-bakker', 'administrationCode' => 'BAK', 'name' => 'Bakkerij Jansen', 'status' => 'actief'],
				['id' => 'adm-kapper', 'administrationCode' => 'KAP', 'name' => 'Kapsalon Mooi', 'status' => 'actief'],
			],
		];
	}//end twoAdministrations()

	/**
	 * A stored choice the user is still a member of is the active one, in a
	 * fresh service as after a reload or a new login (REQ-LMA-001).
	 *
	 * @return void
	 */
	public function testTheStoredChoiceIsActiveAfterAReload(): void {
		$this->authenticateAs('bob');
		[$memberships, $administrations] = self::twoAdministrations();

		$this->buildService($memberships, $administrations)->rememberActiveAdministration(administrationId: 'adm-kapper');

		self::assertSame(['bob/shillinq/activeAdministrationId' => 'adm-kapper'], $this->preferences);
		$context = $this->buildService($memberships, $administrations)->buildContext();
		self::assertSame('adm-kapper', $context['activeAdministrationId']);
		self::assertSame(['adm-bakker', 'adm-kapper'], array_column($context['administrations'], 'administrationId'));
	}//end testTheStoredChoiceIsActiveAfterAReload()

	/**
	 * Without a stored choice the first membership is active.
	 *
	 * @return void
	 */
	public function testWithoutAStoredChoiceTheFirstMembershipIsActive(): void {
		$this->authenticateAs('bob');
		[$memberships, $administrations] = self::twoAdministrations();

		self::assertSame('adm-bakker', $this->buildService($memberships, $administrations)->buildContext()['activeAdministrationId']);
	}//end testWithoutAStoredChoiceTheFirstMembershipIsActive()

	/**
	 * A stored choice the user lost access to, or whose membership expired,
	 * falls back to the first membership.
	 *
	 * @return void
	 */
	public function testAStaleChoiceFallsBackToTheFirstMembership(): void {
		$this->authenticateAs('bob');
		[$memberships, $administrations] = self::twoAdministrations();

		$this->preferences['bob/shillinq/activeAdministrationId'] = 'adm-elders';
		self::assertSame('adm-bakker', $this->buildService($memberships, $administrations)->buildContext()['activeAdministrationId']);

		$this->setUp();
		$this->authenticateAs('bob');
		$this->preferences['bob/shillinq/activeAdministrationId'] = 'adm-kapper';
		$memberships[1]['validUntil'] = '2000-01-01';
		self::assertSame('adm-bakker', $this->buildService($memberships, $administrations)->buildContext()['activeAdministrationId']);
	}//end testAStaleChoiceFallsBackToTheFirstMembership()

	/**
	 * Without memberships there is no active administration, whatever is stored;
	 * an anonymous request or an empty id stores nothing.
	 *
	 * @return void
	 */
	public function testNothingIsActiveWithoutMembershipsAndNothingIsStoredAnonymously(): void {
		$this->authenticateAs(null);
		[$memberships, $administrations] = self::twoAdministrations();
		$service = $this->buildService($memberships, $administrations);
		$service->rememberActiveAdministration(administrationId: 'adm-kapper');
		self::assertSame([], $this->preferences);

		$this->setUp();
		$this->authenticateAs('bob');
		$this->preferences['bob/shillinq/activeAdministrationId'] = 'adm-kapper';
		$lonely = $this->buildService([], $administrations);
		self::assertNull($lonely->buildContext()['activeAdministrationId']);
		$lonely->rememberActiveAdministration(administrationId: '');
		self::assertSame(['bob/shillinq/activeAdministrationId' => 'adm-kapper'], $this->preferences);
	}//end testNothingIsActiveWithoutMembershipsAndNothingIsStoredAnonymously()

	/**
	 * Build the service over the given container answer and logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return AdministrationContextService
	 */
	private function serviceLoggingTo(LoggerInterface $logger): AdministrationContextService {
		return new AdministrationContextService(
			container: $this->container,
			userSession: $this->userSession,
			appConfig: $this->appConfig,
			logger: $logger,
			config: $this->config,
		);

	}//end serviceLoggingTo()

	/**
	 * Memberships without an administration id are skipped, one naming an
	 * administration that does not resolve is logged and skipped, and the
	 * id-level helpers answer consistently.
	 *
	 * @return void
	 */
	public function testUnusableMembershipsAreSkipped(): void {
		$this->authenticateAs('ann');
		$memberships = [
			['userId' => 'ann', 'administrationId' => '', 'role' => 'eigenaar'],
			['userId' => 'ann', 'administrationId' => 'adm-ghost', 'role' => 'eigenaar'],
			['userId' => 'ann', 'administrationId' => 'adm-werk-001', 'role' => 'boekhouder'],
		];
		$this->buildService($memberships, $this->sampleAdministrations());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'AdministrationContextService: membership names an administration that does not resolve',
			['administrationId' => 'adm-ghost']
		);
		$service = $this->serviceLoggingTo($logger);

		$context = $service->buildContext();

		self::assertSame(['adm-werk-001'], array_column($context['administrations'], 'administrationId'));
		self::assertFalse($service->canPostJournalEntry('adm-ghost'));
		self::assertFalse($service->canPostJournalEntry('adm-unknown'));
		self::assertNull($service->defaultAdministrationIdForUser(''));
		self::assertSame('adm-ghost', $service->defaultAdministrationIdForUser('ann'));
		self::assertFalse($service->canAccess(''));
		self::assertTrue($service->canAccess('adm-werk-001'));

	}//end testUnusableMembershipsAreSkipped()

	/**
	 * A failing membership query is logged and yields an empty context; the
	 * failure is not cached, so a later call retries.
	 *
	 * @return void
	 */
	public function testFailingMembershipQueryYieldsEmptyContext(): void {
		$this->authenticateAs('ann');
		$this->container->expects(self::exactly(2))->method('get')->willThrowException(new \RuntimeException('or down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(2))->method('error')->with(
			'AdministrationContextService: failed to load memberships',
			['userId' => 'ann', 'exception' => 'or down']
		);
		$service = $this->serviceLoggingTo($logger);

		self::assertSame([], $service->buildContext()['administrations']);
		self::assertSame([], $service->accessibleAdministrationIds());

	}//end testFailingMembershipQueryYieldsEmptyContext()

	/**
	 * A failing administration query is logged and the membership skipped.
	 *
	 * @return void
	 */
	public function testFailingAdministrationQuerySkipsTheMembership(): void {
		$this->authenticateAs('ann');
		$memberships = new class {

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter; the Administration schema is down.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				if ($schema === 'Administration') {
					throw new \RuntimeException('schema down');
				}

				return $this;
			}//end setSchema()

			/**
			 * One membership.
			 *
			 * @param array<string,mixed> $params Query.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				return [['userId' => 'ann', 'administrationId' => 'adm-werk-001', 'role' => 'eigenaar']];
			}//end findAll()
		};
		$this->container->method('get')->willReturn($memberships);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'AdministrationContextService: failed to load administration',
			['administrationId' => 'adm-werk-001', 'exception' => 'schema down']
		);

		$context = $this->serviceLoggingTo($logger)->buildContext();

		self::assertSame([], $context['administrations']);
		self::assertNull($context['activeAdministrationId']);

	}//end testFailingAdministrationQuerySkipsTheMembership()

	/**
	 * Entity rows are normalised: jsonSerialize() and getObject() arrays are
	 * kept, anything that does not normalise to an array is dropped.
	 *
	 * @return void
	 */
	public function testEntityMembershipRowsAreNormalised(): void {
		$this->authenticateAs('ann');
		$rows = [
			new class implements \JsonSerializable {

				/**
				 * Not an array.
				 *
				 * @return mixed
				 */
				public function jsonSerialize(): mixed {
					return 'scalar';
				}//end jsonSerialize()
			},
			new class {

				/**
				 * An array payload.
				 *
				 * @return array<string,mixed>
				 */
				public function getObject(): array {
					return ['userId' => 'ann', 'administrationId' => 'adm-from-entity'];
				}//end getObject()
			},
			new class {

				/**
				 * Not an array.
				 *
				 * @return mixed
				 */
				public function getObject(): mixed {
					return null;
				}//end getObject()
			},
			new \stdClass(),
			42,
		];
		$store = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnSelf();
		$store->method('findAll')->willReturn($rows);
		$this->container->method('get')->willReturn($store);

		$service = $this->serviceLoggingTo($this->createMock(LoggerInterface::class));

		self::assertSame(['adm-from-entity'], $service->accessibleAdministrationIds());

	}//end testEntityMembershipRowsAreNormalised()

	// phpcs:enable CustomSniffs.Functions.NamedParameters

	/**
	 * The set a journal query may be scoped to is exactly the user's own valid memberships.
	 *
	 * Another user's membership and an unknown administration add nothing, so a query filtered on
	 * an administration outside the set has no accessible scope to run in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-multi-administratie/spec.md
	 */
	public function testTheAccessibleSetIsExactlyTheUsersOwnMemberships(): void {
		$this->authenticateAs(uid: 'controller');
		$memberships = [
			['userId' => 'controller', 'administrationId' => 'adm-werk-001', 'role' => 'controller', 'mayPostJournalEntries' => true],
			['userId' => 'controller', 'administrationId' => 'adm-beheer-001', 'role' => 'inkijker', 'mayPostJournalEntries' => false],
			['userId' => 'someone-else', 'administrationId' => 'adm-privaat-001', 'role' => 'eigenaar', 'mayPostJournalEntries' => true],
		];
		$service = $this->buildService(memberships: $memberships, administrations: $this->sampleAdministrations());

		$accessible = $service->accessibleAdministrationIds();
		sort($accessible);

		self::assertSame(expected: ['adm-beheer-001', 'adm-werk-001'], actual: $accessible);
		self::assertTrue(condition: $service->canAccess(administrationId: 'adm-werk-001'));
		self::assertFalse(condition: $service->canAccess(administrationId: 'adm-privaat-001'));
		self::assertFalse(condition: $service->canUserAccess(userId: 'controller', administrationId: 'adm-privaat-001'));

	}//end testTheAccessibleSetIsExactlyTheUsersOwnMemberships()
}//end class
