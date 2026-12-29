<?php

/**
 * Unit tests for TenderNedAwardDetectedListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Verifies the eligibility filter for the REQ-002 auto-promotion path:
 *
 *  - Non-aanbesteding schema -> NO promotion.
 *  - Aanbesteding NOT in `gegund` status -> NO promotion.
 *  - Contract value below €1 -> NO promotion.
 *  - No tenant KvK configured -> NO promotion (ambiguous).
 *  - Tenant KvK does NOT match the awarded supplier -> NO promotion.
 *  - Tenant KvK MATCHES + value valid + OR available -> promotion attempted
 *    (saveObject invoked on Commitment + emitter fires).
 *  - Idempotency: when an existing Commitment carries the bronReferentie,
 *    no new saveObject is issued; the budget event IS re-emitted.
 *  - Handler swallows all downstream exceptions (fail-soft).
 *
 * The OR ObjectService is stubbed with a tiny fluent in-memory recorder so
 * the test verifies side-effects without booting NC.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-tenderned-integratie/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Shillinq\BackgroundJob\TenderNedAwardPromotionJob;
use OCA\Shillinq\Listener\TenderNedAwardDetectedListener;
use OCA\Shillinq\Service\BudgetImpactEmitter;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCA\Shillinq\Service\MilestoneTemplateService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for the REQ-002 auto-promotion path.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class TenderNedAwardDetectedListenerTest extends TestCase {

	/**
	 * Build a recording IEventDispatcher.
	 *
	 * @return IEventDispatcher
	 */
	private function recordingDispatcher(): IEventDispatcher {
		return new class implements IEventDispatcher {
			/**
			 * @var array<int, array{name: string, event: Event}>
			 */
			public array $events = [];

			public function dispatch(string $eventName, Event $event): void {
				$this->events[] = ['name' => $eventName, 'event' => $event];

			}

			public function dispatchTyped(Event $event): void {
			}

			public function addListener(string $eventName, callable $listener, int $priority = 0): void {
			}

			public function addServiceListener(string $eventName, string $className, int $priority = 0): void {
			}

			public function hasListeners(string $eventName): bool {
				return false;
			}

			public function removeListener(string $eventName, callable $listener): void {
			}
		};

	}//end recordingDispatcher()

	/**
	 * Build an IAppConfig returning the configured tenant KvK.
	 *
	 * @param string $tenantKvk Tenant KvK.
	 *
	 * @return IAppConfig
	 */
	private function appConfigWithTenantKvk(string $tenantKvk): IAppConfig {
		$cfg = $this->createMock(IAppConfig::class);
		$cfg->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($tenantKvk): string {
				return ($key === 'tenant_kvk' ? $tenantKvk : $default);
			}
		);
		return $cfg;
	}//end appConfigWithTenantKvk()

	/**
	 * Build a container that resolves the OR ObjectService to a recording
	 * fluent stub. Returns an array $commitmentRows on the Commitment
	 * lookup.
	 *
	 * @param array<int, array<string, mixed>> $commitmentRows Existing matching obligations.
	 * @param ListenerDeferralService|null     $deferral       Bind OR's deferral service, or leave it unresolvable.
	 *
	 * @return array{0: ContainerInterface, 1: object} Container and the recorder so the test can inspect saveObject() calls.
	 */
	private function containerAndRecorder(
		array $commitmentRows,
		?ListenerDeferralService $deferral = null,
	): array {
		$recorder = new class($commitmentRows) {

			/**
			 * @var array<int, array<string, mixed>>
			 */
			private array $commitmentRows;

			/**
			 * @var string
			 */
			private string $currentSchema = '';

			/**
			 * @var array<int, array{schema: string, object: array<string, mixed>}>
			 */
			public array $saves = [];

			/**
			 * @param array<int, array<string, mixed>> $rows Existing rows.
			 */
			public function __construct(array $rows) {
				$this->commitmentRows = $rows;
			}

			public function setRegister(string $register): self {
				return $this;
			}

			public function setSchema(string $schema): self {
				$this->currentSchema = $schema;
				return $this;
			}

			public function findAll(array $opts = []): array {
				if (in_array('findAll', $this->failOn, true) === true) {
					throw new \RuntimeException('index gone');
				}

				if ($this->currentSchema === 'Commitment') {
					return $this->commitmentRows;
				}
				return [];
			}

			/**
			 * Current body the deferred re-read resolves to, or null for gone.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $dossier = null;

			/**
			 * Soft-delete marker returned by the re-read.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $dossierDeleted = null;

			/**
			 * Whether the re-read answers a body that is not an array.
			 *
			 * @var bool
			 */
			public bool $dossierBodyBroken = false;

			/**
			 * Schemas whose saves throw, plus 'find' to make the re-read throw.
			 *
			 * @var array<int, string>
			 */
			public array $failOn = [];

			/**
			 * Records what the deferred re-read asked for.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $finds = [];

			/**
			 * Stand in for ObjectService::find(). Parameter NAMES matter — the
			 * listener calls this with named arguments.
			 *
			 * @param string|int   $id       Object uuid.
			 * @param array|null   $_extend  Unused.
			 * @param bool         $files    Unused.
			 * @param string|null  $register Register slug.
			 * @param string|null  $schema   Schema slug.
			 *
			 * @return object|null
			 */
			public function find(
				string | int $id,
				?ObjectFindOptions $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$this->finds[] = ['id' => $id, 'register' => $register, 'schema' => ($schema ?? $this->currentSchema)];
				if (in_array('find', $this->failOn, true) === true) {
					throw new \RuntimeException('database gone');
				}

				if ($this->dossier === null) {
					return null;
				}

				if ($this->dossierBodyBroken === true) {
					return new class {

						/**
						 * A body that is not an object.
						 *
						 * @return string
						 */
						public function getObject(): string {
							return 'broken';
						}

						/**
						 * Not deleted.
						 *
						 * @return array<string, mixed>|null
						 */
						public function getDeleted(): ?array {
							return null;
						}
					};
				}

				return new class($this->dossier, $this->dossierDeleted) {

					/**
					 * @param array<string, mixed>      $body    Object body.
					 * @param array<string, mixed>|null $deleted Delete marker.
					 */
					public function __construct(
						private readonly array $body,
						private readonly ?array $deleted,
					) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function getObject(): array {
						return $this->body;
					}

					/**
					 * @return array<string, mixed>|null
					 */
					public function getDeleted(): ?array {
						return $this->deleted;
					}
				};
			}

			public function saveObject(array $object): array {
				if (in_array($this->currentSchema, $this->failOn, true) === true) {
					throw new \RuntimeException('disk full');
				}

				$this->saves[] = ['schema' => $this->currentSchema, 'object' => $object];
				return $object;
			}
		};

		$container = new class($recorder, $deferral) implements ContainerInterface {

			public function __construct(
				private readonly object $objectService,
				private readonly ?ListenerDeferralService $deferral,
			) {
			}

			public function get(string $id): mixed {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $this->objectService;
				}

				// Left UNBOUND by default on purpose. Every test written
				// before the promotion was deferred (#1198) asserts the
				// Commitment write happened during handle(), and reaches it
				// through the listener's inline fallback — which is only
				// honest as long as the fallback is what an unresolvable
				// deferral service actually produces.
				if ($id === ListenerDeferralService::class && $this->deferral !== null) {
					return $this->deferral;
				}

				throw new class('not bound') extends \Exception implements \Psr\Container\NotFoundExceptionInterface {
				};
			}

			public function has(string $id): bool {
				if ($id === ListenerDeferralService::class) {
					return $this->deferral !== null;
				}

				return $id === 'OCA\\OpenRegister\\Service\\ObjectService';
			}
		};

		return [$container, $recorder];
	}//end containerAndRecorder()

	/**
	 * Build a listener with the supplied container + tenant KvK.
	 *
	 * @param ContainerInterface $container Container.
	 * @param string $tenantKvk Tenant KvK (default empty).
	 * @param string $schemaSlug Slug the schema resolver reports for the event entity.
	 * @param \Psr\Log\LoggerInterface|null $logger Logger, a NullLogger when null.
	 *
	 * @return array{0: TenderNedAwardDetectedListener, 1: IEventDispatcher} Listener + dispatcher to inspect.
	 */
	private function listener(
		ContainerInterface $container,
		string $tenantKvk = '',
		string $schemaSlug = 'TenderNedProcurement',
		?\Psr\Log\LoggerInterface $logger = null,
	): array {
		$dispatcher = $this->recordingDispatcher();
		$emitter = new BudgetImpactEmitter($dispatcher, new NullLogger());
		$templates = new MilestoneTemplateService();
		$listener = new TenderNedAwardDetectedListener(
			$templates,
			$emitter,
			$container,
			$this->appConfigWithTenantKvk($tenantKvk),
			$this->resolver($schemaSlug),
			($logger ?? new NullLogger())
		);
		return [$listener, $dispatcher];
	}//end listener()

	/**
	 * Build a ListenerSchemaResolver stub that reports a given schema slug.
	 *
	 * @param string $slug Slug the resolver resolves the entity's id to.
	 *
	 * @return ListenerSchemaResolver
	 */
	private function resolver(string $slug): ListenerSchemaResolver {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('schemaSlug')->willReturn($slug);
		return $resolver;
	}//end resolver()

	/**
	 * Build an ObjectEntity carrying a numeric schema **id**, exactly as
	 * OpenRegister stamps it (`setSchema((string) $schema->getId())`).
	 *
	 * A hand-built entity carrying the slug is a shape production never
	 * produces; the slug arrives through {@see ListenerSchemaResolver}.
	 *
	 * @param string $schemaId Numeric schema id as OR stamps it.
	 * @param array<string,mixed> $payload Payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schemaId, array $payload, string $uuid = 'dossier-uuid-1'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema($schemaId);
		$entity->setObject($payload);
		// A uuid is not decoration here: it is the identity the deferred
		// promotion re-reads by. Without it the listener cannot honour the
		// at-least-once contract and deliberately stays inline.
		$entity->setUuid($uuid);
		return $entity;
	}//end entity()

	/**
	 * Non-aanbesteding schema is ignored.
	 *
	 * @return void
	 */
	public function testNonAanbestedingSchemaIsIgnored(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353', 'Commitment');

		$event = new ObjectCreatedEvent(
			$this->entity('1089', ['status' => 'gegund', 'contractValue' => 100.0])
		);

		$listener->handle($event);

		$this->assertCount(0, $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testNonAanbestedingSchemaIsIgnored()

	/**
	 * A non-`gegund` status is ignored.
	 *
	 * @return void
	 */
	public function testNonGegundStatusIsIgnored(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'open',
				'contractValue' => 50000.0,
				'awardedSupplier' => '30280353 Test BV',
				'tenderId' => 'TN-2026-0001',
			])
		);

		$listener->handle($event);

		$this->assertCount(0, $recorder->saves);

	}//end testNonGegundStatusIsIgnored()

	/**
	 * Contract value below €1 is ignored.
	 *
	 * @return void
	 */
	public function testZeroValueIsIgnored(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'gegund',
				'contractValue' => 0.0,
				'awardedSupplier' => '30280353 Test BV',
				'tenderId' => 'TN-2026-0001',
			])
		);

		$listener->handle($event);

		$this->assertCount(0, $recorder->saves);

	}//end testZeroValueIsIgnored()

	/**
	 * Empty tenant KvK is treated as "do not promote".
	 *
	 * @return void
	 */
	public function testEmptyTenantKvkSkipsPromotion(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'gegund',
				'contractValue' => 50000.0,
				'awardedSupplier' => '30280353 Test BV',
				'tenderId' => 'TN-2026-0001',
			])
		);

		$listener->handle($event);

		$this->assertCount(0, $recorder->saves);

	}//end testEmptyTenantKvkSkipsPromotion()

	/**
	 * A supplier KvK mismatch skips promotion.
	 *
	 * @return void
	 */
	public function testSupplierMismatchSkipsPromotion(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '99999999');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'gegund',
				'contractValue' => 50000.0,
				'awardedSupplier' => '30280353 Test BV',
				'tenderId' => 'TN-2026-0001',
			])
		);

		$listener->handle($event);

		$this->assertCount(0, $recorder->saves);

	}//end testSupplierMismatchSkipsPromotion()

	/**
	 * A KvK match writes a Commitment + emits the budget event (REQ-002 / REQ-007).
	 *
	 * @return void
	 */
	public function testMatchingKvkPromotesAndEmits(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'gegund',
				'contractValue' => 50000.0,
				'awardedSupplier' => '30280353 Conduction B.V.',
				'tenderId' => 'TN-2026-0001',
				'title' => 'Schoonmaak',
				'assignmentType' => 'delivery-in-phases',
				'termStart' => '2026-01-01',
				'termEnd' => '2026-12-31',
				'administrationId' => 'adm-x',
			])
		);

		$listener->handle($event);

		// 1 Commitment + 1 update of the aanbesteding to in-uitvoering = 2 saves.
		$this->assertGreaterThanOrEqual(1, count($recorder->saves));
		$commitmentSave = null;
		foreach ($recorder->saves as $save) {
			if ($save['schema'] === 'Commitment') {
				$commitmentSave = $save['object'];
				break;
			}
		}
		$this->assertNotNull($commitmentSave);
		$this->assertSame('tenderned', $commitmentSave['source']);
		$this->assertSame('TN-2026-0001', $commitmentSave['sourceReference']);
		$this->assertSame('active', $commitmentSave['status']);
		$this->assertNotEmpty($commitmentSave['milestones']);

		// Budget impact event emitted.
		$this->assertCount(1, $dispatcher->events);
		$this->assertSame(BudgetImpactEmitter::EVENT_OBLIGATION_ACTIVATED, $dispatcher->events[0]['name']);

	}//end testMatchingKvkPromotesAndEmits()

	/**
	 * An existing Commitment with the same bronReferentie is idempotent —
	 * no new Commitment is written; the budget event IS re-emitted.
	 *
	 * @return void
	 */
	public function testIdempotentOnExistingBronReferentie(): void {
		$existing = [
			'commitmentNumber' => 'TN-TN-2026-0001',
			'source' => 'tenderned',
			'sourceReference' => 'TN-2026-0001',
			'status' => 'active',
			'amount' => 50000.0,
			'administrationId' => 'adm-x',
		];
		[$container, $recorder] = $this->containerAndRecorder([$existing]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$event = new ObjectCreatedEvent(
			$this->entity('1090', [
				'status' => 'gegund',
				'contractValue' => 50000.0,
				'awardedSupplier' => '30280353 Conduction B.V.',
				'tenderId' => 'TN-2026-0001',
				'administrationId' => 'adm-x',
			])
		);

		$listener->handle($event);

		// No NEW Commitment save.
		foreach ($recorder->saves as $save) {
			$this->assertNotSame('Commitment', $save['schema'], 'No new Commitment should be created on idempotent re-event');
		}

		// Budget impact event WAS re-emitted to nudge launchpad.
		$this->assertCount(1, $dispatcher->events);

	}//end testIdempotentOnExistingBronReferentie()

	/**
	 * Build the canonical eligible award event.
	 *
	 * @param string $tenderId Source reference to award.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function eligibleAward(string $tenderId = 'TN-2026-0001'): ObjectCreatedEvent {
		return new ObjectCreatedEvent(
			$this->entity('1090', [
				'status'           => 'gegund',
				'contractValue'    => 50000.0,
				'awardedSupplier'  => '30280353 Conduction B.V.',
				'tenderId'         => $tenderId,
				'title'            => 'Schoonmaak',
				'assignmentType'   => 'delivery-in-phases',
				'termStart'        => '2026-01-01',
				'termEnd'          => '2026-12-31',
				'administrationId' => 'adm-x',
			])
		);

	}//end eligibleAward()

	/**
	 * With deferral available the promotion leaves the caller's write path.
	 *
	 * This is the ADR-078 contract from #1198 and the DEFAULT path in
	 * production. Asserting `saves === []` is the whole point: every other
	 * test in this class asserts the opposite, and would keep passing if the
	 * deferral were wired up but never consulted.
	 *
	 * @return void
	 */
	public function testPromotionIsDeferredWhenDeferralIsEnabled(): void {
		$deferral = $this->deferral(enabled: true);
		[$container, $recorder] = $this->containerAndRecorder([], $deferral);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle($this->eligibleAward());

		// Nothing was written, and no CloudEvent was emitted, DURING the
		// OpenRegister write that raised the event.
		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

		// It was queued instead — onto the job, carrying the payload, keyed
		// so the Created + Transitioned surfaces collapse into one promotion.
		$this->assertCount(1, $deferral->deferred);
		$this->assertSame(
			TenderNedAwardPromotionJob::class,
			$deferral->deferred[0]['jobClass']
		);
		$this->assertSame(
			'TN-2026-0001',
			$deferral->deferred[0]['entry']['payload']['tenderId']
		);
		$this->assertSame(
			TenderNedAwardDetectedListener::HANDLER_KEY . '|TN-2026-0001',
			$deferral->deferred[0]['dedupeKey']
		);

	}//end testPromotionIsDeferredWhenDeferralIsEnabled()

	/**
	 * The buffered entry must survive the job-argument JSON round-trip.
	 *
	 * `defer()` serialises the entry into job arguments. A payload that only
	 * works in-process would defer cleanly here and then arrive at the job
	 * with fields missing — a failure with no error at either end.
	 *
	 * @return void
	 */
	public function testDeferredEntrySurvivesJsonRoundTrip(): void {
		$deferral = $this->deferral(enabled: true);
		[$container] = $this->containerAndRecorder([], $deferral);
		[$listener] = $this->listener($container, '30280353');

		$listener->handle($this->eligibleAward());

		$entry   = $deferral->deferred[0]['entry'];
		$encoded = json_encode($entry);
		$this->assertIsString($encoded);

		$decoded = json_decode($encoded, true);

		// No field is dropped crossing the boundary.
		$this->assertSame(
			array_keys($entry['payload']),
			array_keys($decoded['payload'])
		);
		$this->assertEquals($entry, $decoded);

		// The values survive but their PHP TYPES do not: json_encode(50000.0)
		// writes `50000`, which decodes as int. Measured here, not assumed.
		// It is harmless today only because promote() casts on the way in
		// (`'amount' => (float)($payload['contractValue'] ?? 0)`). A future
		// field where int-vs-float decides behaviour would arrive at the job
		// silently retyped — no error at either end — so the coercion is
		// pinned rather than papered over with a loose comparison.
		$this->assertSame(50000.0, $entry['payload']['contractValue']);
		$this->assertSame(50000, $decoded['payload']['contractValue']);

	}//end testDeferredEntrySurvivesJsonRoundTrip()

	/**
	 * Admin-selected inline mode still promotes, on the caller's path.
	 *
	 * @return void
	 */
	public function testInlineModePromotesSynchronously(): void {
		$deferral = $this->deferral(enabled: false);
		[$container, $recorder] = $this->containerAndRecorder([], $deferral);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle($this->eligibleAward());

		$this->assertSame([], $deferral->deferred);
		$this->assertNotEmpty($recorder->saves);
		$this->assertCount(1, $dispatcher->events);

	}//end testInlineModePromotesSynchronously()

	/**
	 * The deferred entry point performs the same promotion as the inline one.
	 *
	 * Guards the seam the job calls through: if `runDeferredPromotion()` ever
	 * stops reaching `promote()`, deferral becomes a silent drop — the
	 * listener would report nothing wrong and no Commitment would appear.
	 *
	 * @return void
	 */
	public function testRunDeferredPromotionWritesTheCommitment(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		// The dossier as it stands NOW — this, not the buffered payload, is
		// what the promotion must be built from.
		$recorder->dossier = $this->awardBody('TN-2026-0002');

		$listener->runDeferredPromotion([
			'uuid'    => 'dossier-uuid-1',
			'schema'  => 'TenderNedProcurement',
			'payload' => ['tenderId' => 'STALE-SHOULD-NOT-BE-USED'],
		]);

		$commitmentSave = null;
		foreach ($recorder->saves as $save) {
			if ($save['schema'] === 'Commitment') {
				$commitmentSave = $save['object'];
				break;
			}
		}

		$this->assertNotNull($commitmentSave);
		// Proves the promotion used the re-read body, not the buffered one.
		$this->assertSame('TN-2026-0002', $commitmentSave['sourceReference']);
		$this->assertSame('active', $commitmentSave['status']);
		$this->assertCount(1, $dispatcher->events);

		// And it re-read by the identity captured at dispatch time.
		$this->assertSame('dossier-uuid-1', $recorder->finds[0]['id']);
		$this->assertSame('TenderNedProcurement', $recorder->finds[0]['schema']);

	}//end testRunDeferredPromotionWritesTheCommitment()

	/**
	 * A dossier deleted between the event and the job must not promote.
	 *
	 * Deferred delivery is at-least-once, so the job can land after a delete
	 * or a same-uuid re-create. Promoting the buffered snapshot would create
	 * a Commitment referencing an award that no longer exists — and because
	 * the promotion is fail-soft, nothing downstream would report it.
	 *
	 * @return void
	 */
	public function testDeletedDossierIsNotPromoted(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$recorder->dossier = null;

		$listener->runDeferredPromotion([
			'uuid'    => 'dossier-uuid-1',
			'schema'  => 'TenderNedProcurement',
			'payload' => $this->awardBody('TN-2026-0003'),
		]);

		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testDeletedDossierIsNotPromoted()

	/**
	 * A soft-deleted dossier counts as gone.
	 *
	 * `find()` still returns the entity for a soft-deleted object, so a null
	 * check alone would sail straight past it and promote a deleted dossier.
	 *
	 * @return void
	 */
	public function testSoftDeletedDossierIsNotPromoted(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$recorder->dossier        = $this->awardBody('TN-2026-0004');
		$recorder->dossierDeleted = ['deletedAt' => '2026-08-24T05:00:00Z'];

		$listener->runDeferredPromotion([
			'uuid'    => 'dossier-uuid-1',
			'schema'  => 'TenderNedProcurement',
			'payload' => $this->awardBody('TN-2026-0004'),
		]);

		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testSoftDeletedDossierIsNotPromoted()

	/**
	 * An award reverted before the job runs must not promote.
	 *
	 * The buffered payload said `gegund`; the dossier no longer does. The
	 * eligibility rules have to be re-applied to the CURRENT body, or moving
	 * the work to cron would quietly promote awards that were taken back.
	 *
	 * @return void
	 */
	public function testAwardRevertedBeforeTheJobRunsIsNotPromoted(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$reverted           = $this->awardBody('TN-2026-0005');
		$reverted['status'] = 'open';
		$recorder->dossier  = $reverted;

		$listener->runDeferredPromotion([
			'uuid'    => 'dossier-uuid-1',
			'schema'  => 'TenderNedProcurement',
			'payload' => $this->awardBody('TN-2026-0005'),
		]);

		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testAwardRevertedBeforeTheJobRunsIsNotPromoted()

	/**
	 * An eligible award body, as stored on the dossier.
	 *
	 * @param string $tenderId Tender id.
	 *
	 * @return array<string, mixed>
	 */
	private function awardBody(string $tenderId): array {
		return [
			'status'          => 'gegund',
			'contractValue'   => 12000.0,
			'awardedSupplier' => '30280353 Conduction B.V.',
			'tenderId'        => $tenderId,
			'title'           => 'Onderhoud',
			'assignmentType'  => 'other',
			'termStart'       => '2026-02-01',
			'termEnd'         => '2026-11-30',
		];

	}//end awardBody()

	/**
	 * A deferral service that is enabled or not and records what it was asked to defer.
	 *
	 * @param bool $enabled Whether deferral is enabled.
	 *
	 * @return ListenerDeferralService&object{deferred: array<int, array<string, mixed>>}
	 */
	private function deferral(bool $enabled): ListenerDeferralService {
		return new class($enabled) extends ListenerDeferralService {
			/**
			 * What was deferred, in call order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $deferred = [];

			/**
			 * Constructor.
			 *
			 * @param bool $enabled Whether deferral is enabled.
			 */
			public function __construct(private readonly bool $enabled) {
			}

			/**
			 * Whether deferral is enabled.
			 *
			 * @return bool
			 */
			public function isDeferralEnabled(): bool {
				return $this->enabled;
			}

			/**
			 * Record the deferred entry.
			 *
			 * @param string               $jobClass  The job class.
			 * @param array<string, mixed> $entry     The entry.
			 * @param int                  $chunkSize Entries per job.
			 * @param string|null          $dedupeKey Key that collapses duplicates.
			 *
			 * @return void
			 */
			public function defer(
				string $jobClass,
				array $entry,
				int $chunkSize = self::DEFAULT_CHUNK_SIZE,
				?string $dedupeKey = null,
			): void {
				$this->deferred[] = ['jobClass' => $jobClass, 'entry' => $entry, 'chunkSize' => $chunkSize, 'dedupeKey' => $dedupeKey];
			}
		};
	}//end deferral()

	/**
	 * Every write and every emitted event of a promotion, field for field,
	 * against a recorded golden; a commitment save that fails writes nothing
	 * else and emits nothing.
	 *
	 * Regenerate (only for an intended change) with
	 * `TENDERNED_GOLDEN_WRITE=1 vendor/bin/phpunit -c phpunit-unit.xml tests/Unit/Listener/TenderNedAwardDetectedListenerTest.php`.
	 *
	 * @return void
	 */
	public function testThePromotionWritesMatchTheGolden(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle(
			new ObjectCreatedEvent(
				$this->entity('1090', [
					'status' => 'gegund',
					'contractValue' => '1250.5',
					'awardedSupplier' => '30280353 Conduction B.V.',
					'tenderId' => 'TN-2026-0009',
					'assignmentType' => 'subscription',
					'termStart' => '2026-03-01',
					'termEnd' => 'not-a-date',
					'administrationId' => 'adm-y',
				])
			)
		);

		$actual = json_encode(['saves' => $recorder->saves, 'events' => $dispatcher->events], JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION) . "\n";
		$golden = __DIR__ . '/fixtures/tenderned-promotion-golden.json';
		if (getenv('TENDERNED_GOLDEN_WRITE') === '1') {
			file_put_contents($golden, $actual);
		}

		$this->assertSame(file_get_contents($golden), $actual);

	}//end testThePromotionWritesMatchTheGolden()
	/**
	 * A logger that keeps [level, message] of every record.
	 *
	 * @return \Psr\Log\LoggerInterface
	 */
	private function recordingLogger(): \Psr\Log\LoggerInterface {
		return new class extends \Psr\Log\AbstractLogger {
			/**
			 * The records.
			 *
			 * @var array<int,array{0:string,1:string}>
			 */
			public array $records = [];

			/**
			 * Record a log call.
			 *
			 * @param mixed $level Level.
			 * @param \Stringable|string $message Message.
			 * @param array<string,mixed> $context Context.
			 *
			 * @return void
			 */
			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->records[] = [(string)$level, (string)$message];
			}
		};
	}//end recordingLogger()

	/**
	 * A failed Commitment save emits nothing; a failed bump of the dossier
	 * still keeps the Commitment and its budget event. Both are logged.
	 *
	 * @return void
	 */
	public function testFailedWritesAreLogged(): void {
		$logger = $this->recordingLogger();
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353', logger: $logger);

		$recorder->failOn = ['Commitment'];
		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $this->awardBody('TN-2026-0100'))));

		$this->assertSame([], $recorder->saves);
		$this->assertSame([], $dispatcher->events);
		$this->assertContains(['warning', 'TenderNedAwardDetectedListener: saveObject failed — fail-soft'], $logger->records);

		$recorder->failOn = ['TenderNedProcurement'];
		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $this->awardBody('TN-2026-0101'))));

		$this->assertSame(['Commitment'], array_column($recorder->saves, 'schema'));
		$this->assertCount(1, $dispatcher->events);
		$this->assertContains(['info', 'TenderNedAwardDetectedListener: failed to bump aanbesteding to in-uitvoering'], $logger->records);

	}//end testFailedWritesAreLogged()

	/**
	 * Without OpenRegister's ObjectService the award is not promoted, and that is logged.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceNothingIsPromoted(): void {
		$logger = $this->recordingLogger();
		$container = $this->createStub(ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->method('get')->willThrowException(new \RuntimeException('openregister is disabled'));
		[$listener, $dispatcher] = $this->listener($container, '30280353', logger: $logger);

		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $this->awardBody('TN-2026-0102'))));

		$this->assertSame([], $dispatcher->events);
		$this->assertContains(['info', 'TenderNedAwardDetectedListener: OR ObjectService unavailable — skipping promotion'], $logger->records);

		$listener->runDeferredPromotion(['uuid' => 'dossier-uuid-1', 'schema' => 'TenderNedProcurement', 'payload' => []]);
		$this->assertSame([], $dispatcher->events, 'the deferred run cannot re-read the dossier either');

	}//end testWithoutAnObjectServiceNothingIsPromoted()

	/**
	 * A deferred run that cannot re-read the dossier, or has no identity, promotes nothing.
	 *
	 * @return void
	 */
	public function testADeferredRunWithoutADossierPromotesNothing(): void {
		$logger = $this->recordingLogger();
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353', logger: $logger);
		$recorder->dossier = $this->awardBody('TN-2026-0103');

		$listener->runDeferredPromotion(['uuid' => '', 'schema' => 'TenderNedProcurement', 'payload' => []]);
		$this->assertSame([], $recorder->finds, 'no identity, no re-read');

		$recorder->failOn = ['find'];
		$listener->runDeferredPromotion(['uuid' => 'dossier-uuid-1', 'schema' => 'TenderNedProcurement', 'payload' => []]);

		$this->assertSame([], $recorder->saves);
		$this->assertSame([], $dispatcher->events);
		$this->assertContains(['warning', 'TenderNedAwardDetectedListener: could not re-read the dossier — promotion skipped'], $logger->records);

	}//end testADeferredRunWithoutADossierPromotesNothing()

	/**
	 * Events that carry no award are ignored, and a failure while reading one is swallowed.
	 *
	 * @return void
	 */
	public function testNonAwardEventsAndReadFailures(): void {
		$logger = $this->recordingLogger();
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353', logger: $logger);

		$listener->handle(new Event());
		$transitioned = $this->createStub(\OCA\OpenRegister\Event\ObjectTransitionedEvent::class);
		$transitioned->method('getTo')->willReturn('ingetrokken');
		$listener->handle($transitioned);
		$noObject = $this->createStub(ObjectCreatedEvent::class);
		$noObject->method('getObject')->willReturn(null);
		$listener->handle($noObject);

		$this->assertSame([], $recorder->saves);
		$this->assertSame([], $logger->records);

		$broken = $this->createStub(ObjectCreatedEvent::class);
		$broken->method('getObject')->willThrowException(new \RuntimeException('entity gone'));
		$listener->handle($broken);

		$this->assertSame([['warning', 'TenderNedAwardDetectedListener: promotion failed — fail-soft']], $logger->records);
		$this->assertSame([], $dispatcher->events);

	}//end testNonAwardEventsAndReadFailures()

	/**
	 * A tenant KvK is configured but the award names no supplier: skipped.
	 *
	 * @return void
	 */
	public function testAwardWithoutSupplierIsSkipped(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');
		$body = $this->awardBody('TN-2026-0001');
		$body['awardedSupplier'] = '  ';

		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $body)));

		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testAwardWithoutSupplierIsSkipped()

	/**
	 * With deferral enabled but no uuid on the dossier the promotion runs
	 * inline rather than deferring an entry it could not re-read.
	 *
	 * @return void
	 */
	public function testDossierWithoutUuidIsPromotedInline(): void {
		$deferral = $this->deferral(enabled: true);
		[$container, $recorder] = $this->containerAndRecorder([], $deferral);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $this->awardBody('TN-2026-0003'), '')));

		$this->assertSame([], $deferral->deferred);
		$this->assertSame('Commitment', $recorder->saves[0]['schema']);
		$this->assertCount(1, $dispatcher->events);

	}//end testDossierWithoutUuidIsPromotedInline()

	/**
	 * A deferral binding of the wrong type is ignored: the promotion runs inline.
	 *
	 * @return void
	 */
	public function testForeignDeferralBindingFallsBackToInline(): void {
		[, $recorder] = $this->containerAndRecorder([]);
		$container = new class($recorder) implements ContainerInterface {

			/**
			 * @param object $objectService The recording store.
			 */
			public function __construct(private readonly object $objectService) {
			}

			/**
			 * The store, or a stdClass where the deferral service should be.
			 *
			 * @param string $id Service id.
			 *
			 * @return mixed
			 */
			public function get(string $id): mixed {
				if ($id === ListenerDeferralService::class) {
					return new \stdClass();
				}

				return $this->objectService;
			}

			/**
			 * Everything is bound.
			 *
			 * @param string $id Service id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return true;
			}
		};
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle($this->eligibleAward());

		$this->assertSame('Commitment', $recorder->saves[0]['schema']);
		$this->assertCount(1, $dispatcher->events);

	}//end testForeignDeferralBindingFallsBackToInline()

	/**
	 * An award without a tenderId cannot be promoted.
	 *
	 * @return void
	 */
	public function testAwardWithoutTenderIdIsNotPromoted(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');

		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $this->awardBody(''))));

		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testAwardWithoutTenderIdIsNotPromoted()

	/**
	 * Without a term there is no milestone plan, and a failing existence
	 * check is read as "not promoted yet".
	 *
	 * @return void
	 */
	public function testNoTermMeansNoMilestonesAndAFailedLookupStillPromotes(): void {
		[$container, $recorder] = $this->containerAndRecorder([['sourceReference' => 'TN-2026-0004']]);
		$recorder->failOn = ['findAll'];
		[$listener, $dispatcher] = $this->listener($container, '30280353');
		$body = $this->awardBody('TN-2026-0004');
		unset($body['termStart']);

		$listener->handle(new ObjectCreatedEvent($this->entity('1090', $body)));

		$this->assertSame('Commitment', $recorder->saves[0]['schema']);
		$this->assertSame([], $recorder->saves[0]['object']['milestones']);
		$this->assertSame('', $recorder->saves[0]['object']['termStart']);
		$this->assertCount(1, $dispatcher->events);

	}//end testNoTermMeansNoMilestonesAndAFailedLookupStillPromotes()

	/**
	 * A re-read whose body is not an object promotes nothing.
	 *
	 * @return void
	 */
	public function testDeferredRunWithUnreadableBodyPromotesNothing(): void {
		[$container, $recorder] = $this->containerAndRecorder([]);
		[$listener, $dispatcher] = $this->listener($container, '30280353');
		$recorder->dossier = $this->awardBody('TN-2026-0005');
		$recorder->dossierBodyBroken = true;

		$listener->runDeferredPromotion(['uuid' => 'dossier-uuid-1', 'schema' => 'TenderNedProcurement']);

		$this->assertCount(1, $recorder->finds);
		$this->assertSame([], $recorder->saves);
		$this->assertCount(0, $dispatcher->events);

	}//end testDeferredRunWithUnreadableBodyPromotesNothing()
}//end class
