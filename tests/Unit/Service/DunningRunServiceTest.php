<?php

/**
 * Unit tests for DunningRunService.
 *
 * Tests the orchestration logic with an in-memory ObjectService stub so the
 * tests stay hermetic — no Nextcloud bootstrap, no OR runtime. Covers:
 *   - resolveLadderForKlant() with and without an active override (REQ-CCD-001)
 *   - executeStage() refuses while a pause is active (REQ-CCD-004)
 *   - executeStage() materialises lifecycleState=executed (REQ-CCD-002)
 *   - pause() sets the 60-day hard deadline (REQ-CCD-004)
 *   - resumePause() flips to resolved / hardDeadlineExpired (REQ-CCD-004)
 *   - writeOff() captures art29OBVerklaring (REQ-CCD-010)
 *   - detectAdminError() flags good customers + admin error context (REQ-CCD-011)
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
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md#req-ccd-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Dunning\DunningChannelAdapterInterface;
use OCA\Shillinq\Kernel\Model\DunningChannelSendResult;
use OCA\Shillinq\Service\Dunning\DunningStageDispatcher;
use OCA\Shillinq\Service\Dunning\DunningStageSelector;
use OCA\Shillinq\Service\Dunning\IncassoBureauAdapterInterface;
use OCA\Shillinq\Service\Dunning\LogDunningChannelAdapter;
use OCA\Shillinq\Service\Dunning\PostNLAdapterInterface;
use OCA\Shillinq\Service\Dunning\DunningRecords;
use OCA\Shillinq\Service\DunningRunService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\OpenRegisterFaithfulObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * DunningRunService unit tests.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DunningRunServiceTest extends TestCase {
	/**
	 * @return DunningRunService
	 */
	private function makeService(
		InMemoryObjectService $os,
		?IncassoBureauAdapterInterface $incasso = null,
		?PostNLAdapterInterface $postnl = null,
		?DunningChannelAdapterInterface $channel = null,
		array $config = [],
	): DunningRunService {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($os, $incasso, $postnl, $channel) {
				if ($id === DunningStageDispatcher::class) {
					// The real dispatcher over the production binding (Application.php:
					// LogDunningChannelAdapter) unless a test supplies its own adapter.
					$adapter = $channel;
					if ($adapter === null) {
						$adapter = new LogDunningChannelAdapter(logger: new NullLogger());
					}
					return new DunningStageDispatcher(adapter: $adapter, logger: new NullLogger());
				}
				if ($id === IncassoBureauAdapterInterface::class) {
					return ($incasso !== null) ? $incasso : new class implements IncassoBureauAdapterInterface {
						public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
							return new DunningChannelSendResult(
								channel: 'COLLECTION_AGENCY_API',
								deliveryStatus: 'DELIVERED',
								providerMessageId: 'noop',
								extras: ['dossierId' => 'test-dossier'],
							);
						}
					};
				}
				if ($id === PostNLAdapterInterface::class) {
					return ($postnl !== null) ? $postnl : new class implements PostNLAdapterInterface {
						public function sendRegisteredLetter(array $payload): DunningChannelSendResult {
							return new DunningChannelSendResult(
								channel: 'REGISTERED_POST',
								deliveryStatus: 'DELIVERED',
								providerMessageId: 'noop',
								extras: ['barcode' => '3S1234567890123', 'trackingUrl' => 'https://postnl.nl/tracktrace/3S1234567890123'],
							);
						}
					};
				}
				return $os;
			}
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				$values = $config + [
					'register' => 'shillinq',
					'dunning.dispute_pause_hard_deadline_days' => '60',
					'dunning.admin_error_lookback_days' => '90',
					'dunning.template.stage_3' => 'tpl-deployment-stage3',
				];
				return $values[$key] ?? $default;
			}
		);

		return new DunningRunService(
			container: $container,
			appConfig: $appConfig,
			logger: new NullLogger(),
			records: new DunningRecords(new DuckObjectServiceAdapter($os), $appConfig, new NullLogger()),
		);

	}//end makeService()

	/**
	 * REQ-CCD-001: resolveLadderForKlant returns base ladder when no override.
	 *
	 * @return void
	 */
	public function testResolveLadderFallsBackToBaseWhenNoOverride(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			[
				'id' => 'ladder-1',
				'stages' => [['nr' => 1, 'daysAfterExpiryDate' => 0, 'name' => 'Reminder', 'channel' => 'EMAIL']],
			],
		]);

		$service = $this->makeService(os: $os);
		$resolved = $service->resolveLadderForKlant(administrationId: 'adm-1', customerId: 'klant-1', baseLadderId: 'ladder-1');

		self::assertSame('base', $resolved['source']);
		self::assertNull($resolved['override']);
		self::assertCount(1, $resolved['stages']);

	}//end testResolveLadderFallsBackToBaseWhenNoOverride()

	/**
	 * REQ-CCD-001: active override replaces the base ladder's stages.
	 *
	 * @return void
	 */
	public function testResolveLadderUsesActiveOverride(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['nr' => 1, 'channel' => 'EMAIL']]],
		]);
		$os->seed(schema: 'KlantLadderOverride', rows: [
			[
				'id' => 'ovr-1',
				'customerId' => 'klant-1',
				'baseLadderId' => 'ladder-1',
				'lifecycleState' => 'active',
				'overrides' => [
					'stages' => [
						['nr' => 1, 'channel' => 'EMAIL'],
						['nr' => 2, 'channel' => 'EMAIL'],
					],
				],
			],
		]);

		$service = $this->makeService(os: $os);
		$resolved = $service->resolveLadderForKlant(administrationId: 'adm-1', customerId: 'klant-1', baseLadderId: 'ladder-1');

		self::assertSame('override', $resolved['source']);
		self::assertCount(2, $resolved['stages']);

	}//end testResolveLadderUsesActiveOverride()

	/**
	 * REQ-CCD-004: executeStage refuses while an active pause exists.
	 *
	 * @return void
	 */
	public function testExecuteStageRefusesWhilePaused(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			[
				'id' => 'pause-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'lifecycleState' => 'active',
			],
		]);

		$service = $this->makeService(os: $os);
		$this->expectException(RuntimeException::class);
		$service->executeStage(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => 1,
			'templateId' => 'tpl-1',
			'channel' => 'EMAIL',
		]);

	}//end testExecuteStageRefusesWhilePaused()

	/**
	 * REQ-CCD-002: executeStage persists a DunningRun in lifecycleState=executed.
	 *
	 * @return void
	 */
	public function testExecuteStagePersistsExecutedRun(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$persisted = $service->executeStage(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => 1,
			'templateId' => 'tpl-stage1',
			'channel' => 'EMAIL',
			'recipientEmail' => 'klant@example.nl',
			'renderedSubject' => 'Reminder factuur',
			'renderedBody' => 'Vriendelijk verzoek',
			'deliveryStatus' => 'DELIVERED',
			'invoiceAmount' => 1234.56,
		]);

		self::assertSame('executed', $persisted['lifecycleState']);
		self::assertSame('EMAIL', $persisted['channel']);
		self::assertSame(1234.56, $persisted['invoiceAmount']);
		self::assertNotNull($persisted['executedOn']);

	}//end testExecuteStagePersistsExecutedRun()

	/**
	 * Execute a run with no template anywhere, or with the given one.
	 *
	 * @param int         $stageNr    The stage.
	 * @param string|null $templateId The caller's template, or none.
	 *
	 * @return array<string,mixed> The persisted run.
	 */
	private function runWithTemplate(int $stageNr, ?string $templateId): array {
		$params = [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => $stageNr,
			'channel' => 'EMAIL',
			'recipientEmail' => 'klant@example.nl',
		];
		if ($templateId !== null) {
			$params['templateId'] = $templateId;
		}

		return $this->makeService(os: new OpenRegisterFaithfulObjectService())->executeStage(administrationId: 'adm-1', params: $params);
	}//end runWithTemplate()

	/**
	 * A run whose caller and stage name no template records the registry's
	 * default for the stage (REQ-CCD-016).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-016)
	 */
	public function testAStageWithoutATemplateGetsTheRegistryDefault(): void {
		self::assertSame('tpl-stage2-herinnering-nl', $this->runWithTemplate(stageNr: 2, templateId: null)['templateId']);
		self::assertSame('tpl-stage1-vriendelijk-nl', $this->runWithTemplate(stageNr: 1, templateId: '')['templateId']);
	}//end testAStageWithoutATemplateGetsTheRegistryDefault()

	/**
	 * The registry honours the deployment's app config override (REQ-CCD-016).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-016)
	 */
	public function testTheRegistryDefaultHonoursTheAppConfigOverride(): void {
		self::assertSame('tpl-deployment-stage3', $this->runWithTemplate(stageNr: 3, templateId: null)['templateId']);
	}//end testTheRegistryDefaultHonoursTheAppConfigOverride()

	/**
	 * A template the caller names wins over the registry (REQ-CCD-016).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-016)
	 */
	public function testANamedTemplateWinsOverTheRegistry(): void {
		self::assertSame('tpl-custom', $this->runWithTemplate(stageNr: 2, templateId: 'tpl-custom')['templateId']);
	}//end testANamedTemplateWinsOverTheRegistry()

	/**
	 * Issue #1687: executeStage() dispatches the run through the bound
	 * DunningChannelAdapterInterface and records the adapter's outcome, not a
	 * status the caller supplied (REQ-RAD-003, design D6).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 */
	public function testExecuteStageDispatchesThroughTheChannelAdapterAndRecordsItsOutcome(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$adapter = $this->createMock(DunningChannelAdapterInterface::class);
		$adapter->expects($this->once())
			->method('send')
			->with(
				'EMAIL',
				$this->callback(
					static function (array $payload): bool {
						return ($payload['invoiceId'] ?? null) === 'inv-1'
							&& ($payload['administrationId'] ?? null) === 'adm-1'
							&& ($payload['stageNr'] ?? null) === 1
							&& ($payload['recipientEmail'] ?? null) === 'klant@example.nl'
							&& ($payload['subject'] ?? null) === 'Reminder factuur'
							&& ($payload['body'] ?? null) === 'Vriendelijk verzoek';
					}
				)
			)
			->willReturn(new DunningChannelSendResult(channel: 'EMAIL', deliveryStatus: 'FAILED', errorMessage: 'Mailbox unavailable'));
		$service = $this->makeService(os: $os, channel: $adapter);

		$persisted = $service->executeStage(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => 1,
			'templateId' => 'tpl-stage1',
			'channel' => 'EMAIL',
			'recipientEmail' => 'klant@example.nl',
			'renderedSubject' => 'Reminder factuur',
			'renderedBody' => 'Vriendelijk verzoek',
			// A caller's claim is not evidence: the adapter's outcome wins.
			'deliveryStatus' => 'DELIVERED',
		]);

		self::assertSame('FAILED', $persisted['deliveryStatus']);
		self::assertSame('executed', $persisted['lifecycleState']);

	}//end testExecuteStageDispatchesThroughTheChannelAdapterAndRecordsItsOutcome()

	/**
	 * Issue #1687: a delivered dispatch is recorded as delivered, with the
	 * provider's postage evidence stamped on the run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 */
	public function testExecuteStageRecordsTheAdaptersDeliveredStatusAndPostageEvidence(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$adapter = $this->createMock(DunningChannelAdapterInterface::class);
		$adapter->expects($this->once())
			->method('send')
			->with('REGISTERED_POST', $this->anything())
			->willReturn(
				new DunningChannelSendResult(
					channel: 'REGISTERED_POST',
					deliveryStatus: 'DELIVERED',
					providerMessageId: 'postnl-1',
					extras: ['barcode' => '3S0000000000001', 'trackingUrl' => 'https://postnl.nl/tracktrace/3S0000000000001'],
				)
			);
		$service = $this->makeService(os: $os, channel: $adapter);

		$persisted = $service->executeStage(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => 4,
			'templateId' => 'tpl-stage4',
			'channel' => 'REGISTERED_POST',
		]);

		self::assertSame('DELIVERED', $persisted['deliveryStatus']);
		self::assertSame('3S0000000000001', $persisted['postageStatus']['barcode']);

	}//end testExecuteStageRecordsTheAdaptersDeliveredStatusAndPostageEvidence()

	/**
	 * Issue #1687: an adapter that throws leaves a FAILED run, never a run that
	 * reads as sent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 */
	public function testExecuteStageRecordsFailedWhenTheAdapterThrows(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$adapter = $this->createMock(DunningChannelAdapterInterface::class);
		$adapter->expects($this->once())
			->method('send')
			->willThrowException(new RuntimeException('SMTP connection refused'));
		$service = $this->makeService(os: $os, channel: $adapter);

		$persisted = $service->executeStage(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'ladderId' => 'ladder-1',
			'stageNr' => 1,
			'templateId' => 'tpl-stage1',
			'channel' => 'EMAIL',
			'deliveryStatus' => 'DELIVERED',
		]);

		self::assertSame('FAILED', $persisted['deliveryStatus']);

	}//end testExecuteStageRecordsFailedWhenTheAdapterThrows()

	/**
	 * Issue #1687: a paused invoice is refused before anything is dispatched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 */
	public function testExecuteStageDispatchesNothingWhilePaused(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-1', 'administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'lifecycleState' => 'active'],
		]);
		$adapter = $this->createMock(DunningChannelAdapterInterface::class);
		$adapter->expects($this->never())->method('send');
		$service = $this->makeService(os: $os, channel: $adapter);

		$this->expectException(RuntimeException::class);
		$service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-1', 'stageNr' => 1, 'channel' => 'EMAIL']);

	}//end testExecuteStageDispatchesNothingWhilePaused()

	/**
	 * Issue #1687: the log-only production binding sends nothing, so a run it
	 * handles never records DELIVERED (task 2.3: no channel that did not send
	 * ever records delivered).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-2.3
	 */
	public function testTheLogOnlyChannelAdapterNeverRecordsDelivered(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		foreach (['EMAIL', 'eMAILPostRegistration', 'REGISTERED_POST', 'COLLECTION_AGENCY_API'] as $nr => $channel) {
			$persisted = $service->executeStage(administrationId: 'adm-1', params: [
				'invoiceId' => 'inv-1',
				'ladderId' => 'ladder-1',
				'stageNr' => ($nr + 1),
				'templateId' => 'tpl',
				'channel' => $channel,
				'recipientEmail' => 'klant@example.nl',
			]);
			self::assertSame('PENDING', $persisted['deliveryStatus'], $channel . ' was recorded as delivered while nothing was sent');
			self::assertNull($persisted['postageStatus'], $channel . ' carries postage evidence for a letter that was never posted');
		}

	}//end testTheLogOnlyChannelAdapterNeverRecordsDelivered()

	/**
	 * REQ-CCD-004: pause sets hardDeadlineEindigt at pauzeStart + 60 days.
	 *
	 * @return void
	 */
	public function testPauseSetsSixtyDayHardDeadline(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$pause = $service->pause(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dispute: ['reason' => 'DISPUTED', 'details' => 'Klant betwist', 'pausedBy' => 'user-1'],
		);

		self::assertSame('active', $pause['lifecycleState']);
		self::assertSame(['DISPUTED', 'Klant betwist', 'user-1'], [$pause['reason'], $pause['details'], $pause['pausedBy']]);
		$start = new \DateTimeImmutable((string)$pause['pauseStart']);
		$deadline = new \DateTimeImmutable((string)$pause['hardDeadlineEindigt']);
		self::assertSame(60, (int)$start->diff($deadline)->days);

	}//end testPauseSetsSixtyDayHardDeadline()

	/**
	 * A payment plan hands its own hard deadline; it replaces the configured 60 days.
	 *
	 * @return void
	 */
	public function testPauseKeepsAGivenHardDeadline(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$pause = $service->pause(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dispute: ['reason' => 'PAYMENT_PLAN', 'pausedBy' => 'user-1', 'hardDeadline' => new \DateTimeImmutable('2027-04-15T00:00:00+00:00')],
		);

		self::assertSame('2027-04-15', substr((string)$pause['hardDeadlineEindigt'], 0, 10));
		self::assertSame('', $pause['details']);

	}//end testPauseKeepsAGivenHardDeadline()

	/**
	 * REQ-CCD-004: resumePause flips lifecycleState (resolve / expire).
	 *
	 * @return void
	 */
	public function testResumePauseFlipsLifecycleState(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-1', 'administrationId' => 'adm-1', 'lifecycleState' => 'active'],
		]);
		$service = $this->makeService(os: $os);

		$resolved = $service->resumePause(administrationId: 'adm-1', pauseId: 'pause-1', resolution: 'resolve');
		self::assertSame('resolved', $resolved['lifecycleState']);
		self::assertNotNull($resolved['pauseEnd']);

		$os2 = new OpenRegisterFaithfulObjectService();
		$os2->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-2', 'administrationId' => 'adm-1', 'lifecycleState' => 'active'],
		]);
		$service2 = $this->makeService(os: $os2);
		$expired = $service2->resumePause(administrationId: 'adm-1', pauseId: 'pause-2', resolution: 'expire');
		self::assertSame('hardDeadlineExpired', $expired['lifecycleState']);

	}//end testResumePauseFlipsLifecycleState()

	/**
	 * resumePause() must refuse a pause belonging to another administration.
	 *
	 * The $administrationId parameter was accepted and then IGNORED —
	 * fetchById() resolves by id alone, so before the guard the parameter
	 * appeared exactly once in the method, its own declaration. A dead tenant
	 * parameter reads as scoped at every call site while scoping nothing, and
	 * that is precisely what enabled the resumePause IDOR.
	 *
	 * The refusal message is deliberately identical to the not-found case, so
	 * the guard cannot be used as an existence oracle.
	 *
	 * @return void
	 */
	public function testResumePauseRefusesAnotherAdministrationsPause(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-b', 'administrationId' => 'adm-B', 'lifecycleState' => 'active'],
		]);
		$service = $this->makeService(os: $os);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('DunningPauseDispute pause-b not found.');
		$service->resumePause(administrationId: 'adm-A', pauseId: 'pause-b', resolution: 'resolve');

	}//end testResumePauseRefusesAnotherAdministrationsPause()

	/**
	 * The paired must-PASS control: the OWNING administration still resolves.
	 *
	 * Without this, a guard that refused everything would look identical to a
	 * guard that refuses correctly.
	 *
	 * @return void
	 */
	public function testResumePauseStillResolvesForTheOwningAdministration(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-own', 'administrationId' => 'adm-A', 'lifecycleState' => 'active'],
		]);
		$service = $this->makeService(os: $os);

		$resolved = $service->resumePause(administrationId: 'adm-A', pauseId: 'pause-own', resolution: 'resolve');
		self::assertSame('resolved', $resolved['lifecycleState']);

	}//end testResumePauseStillResolvesForTheOwningAdministration()

	/**
	 * REQ-CCD-010: writeOff materialises the OninbaarAfschrijving record.
	 *
	 * @return void
	 */
	public function testWriteOffPersistsRecord(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 4200.00,
			'vatAmount' => 882.00,
			'art29OBDeclaration' => 'Faillissement vonnis 2026-04-12',
			'vatTaxReturnPeriod' => '2026-Q2',
		]);

		self::assertSame('posted', $persisted['lifecycleState']);
		self::assertSame(4200.0, $persisted['principalDepreciated']);
		self::assertStringContainsString('Faillissement', (string)$persisted['art29OBDeclaration']);

	}//end testWriteOffPersistsRecord()

	/**
	 * Task-12: DunningStageSelector::highestReached (was stageForOverdueDays) picks the highest stage whose threshold has been reached.
	 *
	 * @return void
	 */
	public function testStageForOverdueDaysPicksHighestApplicable(): void {
		$service = new DunningStageSelector();
		$stages = [
			['nr' => 1, 'daysAfterExpiryDate' => 0,  'channel' => 'EMAIL'],
			['nr' => 2, 'daysAfterExpiryDate' => 14, 'channel' => 'EMAIL'],
			['nr' => 3, 'daysAfterExpiryDate' => 30, 'channel' => 'eMAILPostRegistration'],
			['nr' => 4, 'daysAfterExpiryDate' => 60, 'channel' => 'REGISTERED_POST'],
			['nr' => 5, 'daysAfterExpiryDate' => 90, 'channel' => 'COLLECTION_AGENCY_API'],
		];

		self::assertSame(1, (int)$service->highestReached(stages: $stages, daysInArrears: 0)['nr']);
		self::assertSame(2, (int)$service->highestReached(stages: $stages, daysInArrears: 20)['nr']);
		self::assertSame(3, (int)$service->highestReached(stages: $stages, daysInArrears: 45)['nr']);
		self::assertSame(5, (int)$service->highestReached(stages: $stages, daysInArrears: 200)['nr']);
		self::assertNull($service->highestReached(stages: $stages, daysInArrears: -1));

	}//end testStageForOverdueDaysPicksHighestApplicable()

	/**
	 * Task-12: tickInvoice emits a DunningRun for the applicable stage when the
	 * invoice has crossed the threshold and no prior run exists.
	 *
	 * @return void
	 */
	public function testTickInvoiceEmitsRunForApplicableStage(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			[
				'id' => 'ladder-1',
				'stages' => [
					['nr' => 1, 'daysAfterExpiryDate' => 0,  'channel' => 'EMAIL', 'templateId' => 'tpl-1'],
					['nr' => 2, 'daysAfterExpiryDate' => 14, 'channel' => 'EMAIL', 'templateId' => 'tpl-2'],
				],
			],
		]);
		$service = $this->makeService(os: $os);

		$now = new \DateTimeImmutable('2026-06-09T12:00:00Z');
		$invoice = [
			'id' => 'inv-1',
			'dueDate' => '2026-05-20',
			'grossAmount' => 8400.00,
			'customerReference' => 'klant-1',
		];

		$run = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $invoice,
			baseLadderId: 'ladder-1', params: [],
			now: $now
		);

		// Stage 1 first, although 20 days also reach stage 2: stages escalate
		// one at a time (receivables-automatic-dunning REQ-RAD-002).
		self::assertNotNull($run);
		self::assertSame(1, (int)$run['stageNr']);
		self::assertSame('EMAIL', $run['channel']);
		self::assertSame(8400.0, (float)$run['invoiceAmount']);
		self::assertSame('executed', $run['lifecycleState']);

	}//end testTickInvoiceEmitsRunForApplicableStage()

	/**
	 * The dispatch overrides passed to tickInvoice() reach the run it writes.
	 *
	 * @return void
	 */
	public function testTickInvoiceCarriesTheDispatchOverrides(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['nr' => 1, 'daysAfterExpiryDate' => 0, 'channel' => 'EMAIL', 'templateId' => 'tpl-1']]],
		]);
		$service = $this->makeService(os: $os);

		$run = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: ['id' => 'inv-1', 'dueDate' => '2026-05-20', 'grossAmount' => 8400.00, 'customerReference' => 'klant-1'],
			baseLadderId: 'ladder-1', params: ['renderedSubject' => 'S-OVR', 'renderedBody' => 'B-OVR'],
			now: new \DateTimeImmutable('2026-06-09T12:00:00Z')
		);

		self::assertNotNull($run);
		self::assertSame('S-OVR', $run['renderedSubject']);
		self::assertSame('B-OVR', $run['renderedBody']);

	}//end testTickInvoiceCarriesTheDispatchOverrides()

	/**
	 * Characterisation: previewInvoice() returns the chosen stage with the
	 * stage's channel and template, and nothing when no ladder resolves or
	 * the invoice has no id.
	 *
	 * @return void
	 */
	public function testPreviewChoosesTheStageOrNothing(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			[
				'id' => 'ladder-1',
				'stages' => [
					['nr' => 1, 'daysAfterExpiryDate' => 0, 'channel' => 'LETTER', 'templateId' => 'tpl-1'],
				],
			],
		]);
		$service = $this->makeService(os: $os);
		$now = new \DateTimeImmutable('2026-06-09T12:00:00Z');
		$invoice = ['id' => 'inv-9', 'dueDate' => '2026-05-20', 'grossAmount' => 10.0, 'customerReference' => 'klant-9'];

		self::assertSame(
			['dryRun' => true, 'invoiceId' => 'inv-9', 'ladderId' => 'ladder-1', 'stageNr' => 1, 'channel' => 'LETTER', 'templateId' => 'tpl-1'],
			$service->previewInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: 'ladder-1', now: $now)
		);
		self::assertNull($service->previewInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: '', now: $now));
		self::assertNull($service->previewInvoice(administrationId: 'adm-1', invoice: ['dueDate' => '2026-05-20'], baseLadderId: 'ladder-1', now: $now));

	}//end testPreviewChoosesTheStageOrNothing()

	/**
	 * Task-12: tickInvoice is a no-op while an active DunningPauseDispute exists.
	 *
	 * @return void
	 */
	public function testTickInvoiceSkipsWhilePaused(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['nr' => 1, 'daysAfterExpiryDate' => 0, 'channel' => 'EMAIL']]],
		]);
		$os->seed(schema: 'DunningPauseDispute', rows: [
			[
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'lifecycleState' => 'active',
			],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: ['id' => 'inv-1', 'dueDate' => '2026-05-20', 'grossAmount' => 100.0],
			baseLadderId: 'ladder-1', params: [],
			now: new \DateTimeImmutable('2026-06-09T12:00:00Z')
		);

		self::assertNull($result);

	}//end testTickInvoiceSkipsWhilePaused()

	/**
	 * Task-12: tickInvoice is a no-op when the same stage has already fired for the invoice.
	 *
	 * @return void
	 */
	public function testTickInvoiceIsIdempotentPerStage(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['nr' => 1, 'daysAfterExpiryDate' => 0, 'channel' => 'EMAIL']]],
		]);
		$os->seed(schema: 'DunningRun', rows: [
			[
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 1,
				'lifecycleState' => 'executed',
			],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: ['id' => 'inv-1', 'dueDate' => '2026-05-20', 'grossAmount' => 100.0],
			baseLadderId: 'ladder-1', params: [],
			now: new \DateTimeImmutable('2026-06-09T12:00:00Z')
		);

		self::assertNull($result);

	}//end testTickInvoiceIsIdempotentPerStage()

	/**
	 * Idempotency holds for a ladder whose stage carries no number: the
	 * selector reads it as stage 0, the run reads it as stage 1, and a
	 * stage 1 that already went out is not proposed again.
	 *
	 * @return void
	 */
	public function testAnUnnumberedStageThatAlreadyWentOutIsNotProposedAgain(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['daysAfterExpiryDate' => 0, 'channel' => 'EMAIL', 'templateId' => 'tpl-1']]],
		]);
		$service = $this->makeService(os: $os);
		$now = new \DateTimeImmutable('2026-06-09T12:00:00Z');
		$invoice = ['id' => 'inv-1', 'dueDate' => '2026-05-20', 'grossAmount' => 100.0];

		$before = $service->previewInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: 'ladder-1', now: $now);
		self::assertNotNull($before);
		self::assertSame(1, $before['stageNr']);

		$os->seed(schema: 'DunningRun', rows: [
			['administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'stageNr' => 1, 'lifecycleState' => 'executed', 'executedOn' => '2026-06-01'],
		]);

		self::assertNull($service->previewInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: 'ladder-1', now: $now));

	}//end testAnUnnumberedStageThatAlreadyWentOutIsNotProposedAgain()

	/**
	 * Task-12: tickInvoice is a no-op when the invoice is still within terms.
	 *
	 * @return void
	 */
	public function testTickInvoiceSkipsWhenWithinTerms(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			['id' => 'ladder-1', 'stages' => [['nr' => 1, 'daysAfterExpiryDate' => 0, 'channel' => 'EMAIL']]],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: ['id' => 'inv-1', 'dueDate' => '2026-07-01', 'grossAmount' => 100.0],
			baseLadderId: 'ladder-1', params: [],
			now: new \DateTimeImmutable('2026-06-09T12:00:00Z')
		);

		self::assertNull($result);

	}//end testTickInvoiceSkipsWhenWithinTerms()

	/**
	 * The seeded "Standaard" ladder of receivables-automatic-dunning (design, Seed Data).
	 *
	 * @param string $id            The ladder id.
	 * @param string $customerGroup The customer group.
	 *
	 * @return array<string, mixed> The ladder.
	 */
	private function standaardLadder(string $id = 'ladder-std', string $customerGroup = 'DEFAULT'): array {
		return [
			'id' => $id,
			'administrationId' => 'adm-1',
			'customerGroup' => $customerGroup,
			'lifecycleState' => 'active',
			'stages' => [
				['nr' => 1, 'daysAfterExpiryDate' => 7, 'channel' => 'EMAIL'],
				['nr' => 2, 'daysAfterExpiryDate' => 21, 'channel' => 'EMAIL'],
				['nr' => 3, 'daysAfterExpiryDate' => 35, 'channel' => 'EMAIL', 'statutoryEffect' => '14_DAYS_BRIEF_BIK'],
				['nr' => 4, 'daysAfterExpiryDate' => 56, 'channel' => 'REGISTERED_POST'],
				['nr' => 5, 'daysAfterExpiryDate' => 70, 'channel' => 'COLLECTION_AGENCY_API', 'action' => 'TRANSFER_INCASSO'],
			],
		];
	}//end standaardLadder()

	/**
	 * An invoice 120 days overdue at 2026-06-10 (due 2026-02-10).
	 *
	 * @param string $state The invoice's lifecycle state.
	 *
	 * @return array<string, mixed> The invoice.
	 */
	private function longOverdueInvoice(string $state = 'overdue'): array {
		return [
			'id' => 'inv-120',
			'administrationId' => 'adm-1',
			'dueDate' => '2026-02-10',
			'grossAmount' => 1210.0,
			'customerId' => 'cm-kade',
			'lifecycleState' => $state,
		];
	}//end longOverdueInvoice()

	/**
	 * A 120-day invoice that never had a reminder gets stage 1, the friendly
	 * reminder, not the collection-agency stage (REQ-RAD-002, design D3).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 */
	public function testALongOverdueInvoiceStartsAtTheFriendlyReminder(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder()]);
		$service = $this->makeService(os: $os);

		$run = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->longOverdueInvoice(),
			baseLadderId: 'ladder-std',
			now: new \DateTimeImmutable('2026-06-10T09:00:00Z')
		);

		self::assertNotNull($run);
		self::assertSame(1, (int)$run['stageNr']);
		self::assertSame('EMAIL', $run['channel']);
	}//end testALongOverdueInvoiceStartsAtTheFriendlyReminder()

	/**
	 * Stage 2 waits until its threshold gap (21 - 7 = 14 days) has passed since
	 * stage 1 went out, then goes (REQ-RAD-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 */
	public function testTheSecondStageWaitsForTheGapSinceTheFirst(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder()]);
		$os->seed(schema: 'DunningRun', rows: [
			[
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-120',
				'stageNr' => 1,
				'lifecycleState' => 'executed',
				'deliveryStatus' => 'DELIVERED',
				'executedOn' => '2026-06-01T09:00:00+00:00',
			],
		]);
		$service = $this->makeService(os: $os);

		$tooEarly = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->longOverdueInvoice(),
			baseLadderId: 'ladder-std',
			now: new \DateTimeImmutable('2026-06-10T09:00:00Z')
		);
		self::assertNull($tooEarly);
		self::assertCount(1, $os->dump(schema: 'DunningRun'));

		$onTime = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->longOverdueInvoice(),
			baseLadderId: 'ladder-std',
			now: new \DateTimeImmutable('2026-06-15T09:00:00Z')
		);
		self::assertNotNull($onTime);
		self::assertSame(2, (int)$onTime['stageNr']);
	}//end testTheSecondStageWaitsForTheGapSinceTheFirst()

	/**
	 * A stage whose send failed has not been sent: the next run tries it again
	 * (REQ-RAD-003), while a stage that went out is never sent twice.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 */
	public function testAFailedStageIsTriedAgain(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder()]);
		$os->seed(schema: 'DunningRun', rows: [
			[
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-120',
				'stageNr' => 1,
				'lifecycleState' => 'executed',
				'deliveryStatus' => 'FAILED',
				'executedOn' => '2026-06-09T09:00:00+00:00',
			],
		]);
		$service = $this->makeService(os: $os);

		$run = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->longOverdueInvoice(),
			baseLadderId: 'ladder-std',
			now: new \DateTimeImmutable('2026-06-10T09:00:00Z')
		);

		self::assertNotNull($run);
		self::assertSame(1, (int)$run['stageNr']);
	}//end testAFailedStageIsTriedAgain()

	/**
	 * A dry run answers the stage and channel the next run would send and
	 * writes nothing (REQ-RAD-008).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.1
	 */
	public function testADryRunWritesNothing(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder()]);
		$service = $this->makeService(os: $os);

		$preview = $service->previewInvoice(
			administrationId: 'adm-1',
			invoice: $this->longOverdueInvoice(),
			baseLadderId: 'ladder-std',
			now: new \DateTimeImmutable('2026-06-10T09:00:00Z')
		);

		self::assertSame(
			['dryRun' => true, 'invoiceId' => 'inv-120', 'ladderId' => 'ladder-std', 'stageNr' => 1, 'channel' => 'EMAIL'],
			array_intersect_key($preview, array_flip(['dryRun', 'invoiceId', 'ladderId', 'stageNr', 'channel']))
		);
		self::assertSame([], $os->dump(schema: 'DunningRun'));
	}//end testADryRunWritesNothing()

	/**
	 * The customer's own ladder (dunningPolicyRef) wins over the
	 * administration's default; without one the default ladder is used, an
	 * active override still applies on top, and without any ladder the invoice
	 * is skipped (REQ-RAD-004, design D4).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.2
	 */
	public function testTheLadderComesFromTheCustomerThenTheAdministration(): void {
		$gentle = $this->standaardLadder(id: 'ladder-gentle', customerGroup: 'GOVERNMENT');
		$gentle['stages'] = [['nr' => 1, 'daysAfterExpiryDate' => 7, 'channel' => 'eMAILPostRegistration']];
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder(), $gentle]);
		$os->seed(schema: 'CustomerMaster', rows: [
			['id' => 'cm-gemeente', 'administrationId' => 'adm-1', 'dunningPolicyRef' => 'ladder-gentle'],
			['id' => 'cm-kade', 'administrationId' => 'adm-1'],
		]);
		$service = $this->makeService(os: $os);
		$now = new \DateTimeImmutable('2026-06-10T09:00:00Z');

		$own = $this->longOverdueInvoice();
		$own['id'] = 'inv-gemeente';
		$own['customerId'] = 'cm-gemeente';
		$run = $service->previewInvoice(administrationId: 'adm-1', invoice: $own, now: $now);
		self::assertSame('ladder-gentle', $run['ladderId']);
		self::assertSame('eMAILPostRegistration', $run['channel']);

		$run = $service->previewInvoice(administrationId: 'adm-1', invoice: $this->longOverdueInvoice(), now: $now);
		self::assertSame('ladder-std', $run['ladderId']);
		self::assertSame('EMAIL', $run['channel']);

		$os->seed(schema: 'KlantLadderOverride', rows: [
			[
				'customerId' => 'cm-kade',
				'baseLadderId' => 'ladder-std',
				'lifecycleState' => 'active',
				'overrides' => ['stages' => [['nr' => 1, 'daysAfterExpiryDate' => 14, 'channel' => 'eMAILPostRegistration']]],
			],
		]);
		$run = $service->previewInvoice(administrationId: 'adm-1', invoice: $this->longOverdueInvoice(), now: $now);
		self::assertSame('eMAILPostRegistration', $run['channel']);

		$elsewhere = $this->longOverdueInvoice();
		$elsewhere['id'] = 'inv-other';
		self::assertNull($service->tickInvoice(administrationId: 'adm-2', invoice: $elsewhere, now: $now));
		self::assertSame([], $os->dump(schema: 'DunningRun'));
	}//end testTheLadderComesFromTheCustomerThenTheAdministration()

	/**
	 * The invoice is read again when the stage is sent: one paid, written off
	 * or disputed since it was listed gets nothing (REQ-RAD-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-automatic-dunning/tasks.md#task-1.3
	 */
	public function testAnInvoiceSettledSinceItWasListedIsNotChased(): void {
		foreach (['paid', 'written-off', 'disputed'] as $state) {
			$os = new OpenRegisterFaithfulObjectService();
			$os->seed(schema: 'DunningLadder', rows: [$this->standaardLadder()]);
			$os->seed(schema: 'ARInvoice', rows: [$this->longOverdueInvoice(state: $state)]);
			$service = $this->makeService(os: $os);

			$run = $service->tickInvoice(
				administrationId: 'adm-1',
				invoice: $this->longOverdueInvoice(state: 'overdue'),
				baseLadderId: 'ladder-std',
				now: new \DateTimeImmutable('2026-06-10T09:00:00Z')
			);

			self::assertNull($run, $state);
			self::assertSame([], $os->dump(schema: 'DunningRun'), $state);
		}
	}//end testAnInvoiceSettledSinceItWasListedIsNotChased()

	/**
	 * REQ-CCD-010 / task-26: writeOff materialises a balanced GLTransaction
	 * (debit bad-debt + VAT-recover, credit AR control).
	 *
	 * @return void
	 */
	public function testWriteOffMaterialisesBalancedGlPosting(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 4200.00,
			'vatAmount' => 882.00,
			'art29OBDeclaration' => 'Faillissement vonnis 2026-04-12',
			'vatTaxReturnPeriod' => '2026-Q2',
		]);

		$glRows = $os->dump(schema: 'GLTransaction');
		self::assertCount(1, $glRows, 'one GL transaction materialised');
		$journal = $glRows[0];

		// boekingId on the OninbaarAfschrijving points at the GL transaction.
		self::assertSame($journal['id'], $persisted['entryId']);
		self::assertSame('inv-1', $journal['sourceReference']);
		self::assertSame('adm-1', $journal['administrationId']);
		self::assertSame('posted', $journal['state']);
		self::assertTrue((bool)$journal['isBalanced']);

		// 3 postings: debit bad-debt 420000c + debit VAT-recover 88200c, credit AR 508200c.
		$postings = (array)$journal['postings'];
		self::assertCount(3, $postings);

		$debit = 0;
		$credit = 0;
		foreach ($postings as $line) {
			$debit += (int)$line['debitCents'];
			$credit += (int)$line['creditCents'];
		}
		self::assertSame($debit, $credit, 'GL posting must balance');
		self::assertSame(508200, $debit, 'debit total = hoofdsom + btw in cents');

	}//end testWriteOffMaterialisesBalancedGlPosting()

	/**
	 * A write-off of EUR 500 without VAT debits the bad-debt account and credits the AR control account by 500 each.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#scenario-written-off-invoice-posts-a-compensating-gl-entry
	 *
	 * @return void
	 */
	public function testAWriteOffOfFiveHundredDebitsBadDebtAndCreditsReceivables(): void {
		$os      = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-500',
			'principalDepreciated' => 500.00,
			'art29OBDeclaration' => 'Faillissement vonnis 2026-04-12',
			'vatTaxReturnPeriod' => '2026-Q2',
		]);

		$journal  = $os->dump(schema: 'GLTransaction')[0];
		$postings = (array)$journal['postings'];

		self::assertSame('inv-500', $journal['sourceReference']);
		self::assertCount(2, $postings);
		self::assertSame(
			['accountNumber' => '7220', 'debitCents' => 50000, 'creditCents' => 0],
			array_intersect_key($postings[0], array_flip(['accountNumber', 'debitCents', 'creditCents']))
		);
		self::assertSame(
			['accountNumber' => '1300', 'debitCents' => 0, 'creditCents' => 50000],
			array_intersect_key($postings[1], array_flip(['accountNumber', 'debitCents', 'creditCents']))
		);
	}//end testAWriteOffOfFiveHundredDebitsBadDebtAndCreditsReceivables()

	/**
	 * REQ-CCD-010 / task-27: writeOff queues a `VATLine` correction line keyed
	 * to the next aangifte period with the FK back to the OninbaarAfschrijving.
	 *
	 * @return void
	 */
	public function testWriteOffQueuesArt29ObCorrectionVatLine(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 4200.00,
			'vatAmount' => 882.00,
			'art29OBDeclaration' => 'Faillissement vonnis 2026-04-12',
			'vatTaxReturnPeriod' => '2026-Q2',
		]);

		$lines = $os->dump(schema: 'VATLine');
		self::assertCount(1, $lines);
		$line = $lines[0];
		self::assertSame('2026-Q2', $line['returnId']);
		self::assertSame('CORRECTION_ART_29_OB', $line['type']);
		self::assertSame(-882.0, (float)$line['vatAmount']);
		self::assertSame($persisted['id'], $line['sourceOninbaarRef']);
		self::assertSame('inv-1', $line['sourceInvoiceRef']);
		self::assertSame('adm-1', $line['administrationId']);
		// The correction links the materialised write-off posting.
		self::assertNotNull($persisted['entryId']);
		self::assertSame($persisted['entryId'], $line['glTransactionId']);

	}//end testWriteOffQueuesArt29ObCorrectionVatLine()

	/**
	 * Task-22: when the caller supplies its own `boekingId`, the write-off
	 * reuses it instead of materialising a duplicate GL posting (idempotent
	 * for callers that already produced the journal upstream).
	 *
	 * @return void
	 */
	public function testWriteOffHonorsCallerProvidedBoekingId(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 1000.00,
			'vatAmount' => 210.00,
			'art29OBDeclaration' => 'Schuldsanering',
			'entryId' => 'caller-gl-7',
		]);

		self::assertSame('caller-gl-7', $persisted['entryId']);
		self::assertCount(0, $os->dump(schema: 'GLTransaction'), 'caller boekingId skips re-posting');

	}//end testWriteOffHonorsCallerProvidedBoekingId()

	/**
	 * REQ-CCD-011: detectAdminError flags good customers + admin-error trigger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md#scenario-admin-error-detector-halts-escalation-on-good-customer
	 */
	public function testAdminErrorDetectorFlagsGoodCustomers(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'deliveryStatus' => 'DELIVERED',
				'executedOn' => (new \DateTimeImmutable('-30 days'))->format(DATE_ATOM),
			],
		]);

		$service = $this->makeService(os: $os);

		self::assertTrue($service->detectAdminError(
			administrationId: 'adm-1',
			customerId: 'klant-1',
			triggerContext: ['ibanInvalid' => true]
		));

		// No trigger context — no flag, even with prior runs.
		self::assertFalse($service->detectAdminError(
			administrationId: 'adm-1',
			customerId: 'klant-1',
			triggerContext: []
		));

	}//end testAdminErrorDetectorFlagsGoodCustomers()

	/**
	 * Task-23: detectAdminError prefers the AR `Invoice.paid` history over the
	 * legacy DunningRun heuristic once the AR core is present.
	 *
	 * @return void
	 */
	public function testAdminErrorDetectorPrefersInvoicePaidHistory(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'Invoice', rows: [
			[
				'id' => 'inv-1',
				'administrationId' => 'adm-1',
				'customerReference' => 'klant-1',
				'status' => 'paid',
				'paidOn' => (new \DateTimeImmutable('-15 days'))->format('Y-m-d'),
			],
		]);
		$service = $this->makeService(os: $os);

		self::assertTrue($service->detectAdminError(
			administrationId: 'adm-1',
			customerId: 'klant-1',
			triggerContext: ['paymentRefMissing' => true]
		));

		// No matching paid invoice + no DunningRun history → no flag.
		$os2 = new OpenRegisterFaithfulObjectService();
		$service2 = $this->makeService(os: $os2);
		self::assertFalse($service2->detectAdminError(
			administrationId: 'adm-1',
			customerId: 'klant-other',
			triggerContext: ['paymentRefMissing' => true]
		));

	}//end testAdminErrorDetectorPrefersInvoicePaidHistory()

	/**
	 * REQ-CCD-008 / task-20: transferToIncasso seals the DunningRun on DELIVERED.
	 *
	 * @return void
	 */
	public function testTransferToIncassoLocksRunOnDelivery(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 5,
				'channel' => 'COLLECTION_AGENCY_API',
				'lifecycleState' => 'executed',
				'deliveryStatus' => 'PENDING',
			],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: ['invoiceId' => 'inv-1', 'content' => []],
			dunningRunId: 'dr-1'
		);

		self::assertSame('DELIVERED', $result->deliveryStatus);
		$sealed = $os->dump(schema: 'DunningRun');
		// The last persisted version is the sealed copy.
		$last = end($sealed);
		self::assertSame('locked', $last['lifecycleState']);
		self::assertSame('test-dossier', $last['postageStatus']['dossierId']);

	}//end testTransferToIncassoLocksRunOnDelivery()

	/**
	 * Task-20: transferToIncasso leaves the run on `executed` when the adapter fails.
	 *
	 * @return void
	 */
	public function testTransferToIncassoKeepsRunExecutedOnFailure(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 5,
				'lifecycleState' => 'executed',
			],
		]);
		$incasso = new class implements IncassoBureauAdapterInterface {
			public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
				return new DunningChannelSendResult(
					channel: 'COLLECTION_AGENCY_API',
					deliveryStatus: 'FAILED',
					errorMessage: 'connection refused',
				);
			}
		};
		$service = $this->makeService(os: $os, incasso: $incasso);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: ['invoiceId' => 'inv-1', 'content' => []],
			dunningRunId: 'dr-1'
		);

		self::assertSame('FAILED', $result->deliveryStatus);
		$rows = $os->dump(schema: 'DunningRun');
		self::assertSame('executed', end($rows)['lifecycleState']);

	}//end testTransferToIncassoKeepsRunExecutedOnFailure()

	/**
	 * REQ-CCD-008: the seal is PERSISTED BEFORE the dossier leaves.
	 *
	 * 🔑 This is the assertion the shipped code could not pass. It called the
	 * adapter first and sealed afterwards, with a lookup real OpenRegister
	 * answers with zero rows — so the dossier went to the collection agency
	 * and the run was never sealed at all. The spy reads the store from INSIDE
	 * `transfer()`, which is the only moment at which "sealed before dispatch"
	 * is distinguishable from "sealed after dispatch".
	 *
	 * @return void
	 */
	public function testTransferToIncassoSealsTheRunBeforeDispatching(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 5,
				'lifecycleState' => 'executed',
			],
		]);

		$incasso = new class ($os) implements IncassoBureauAdapterInterface {
			public array $stateAtDispatch = [];

			public function __construct(private OpenRegisterFaithfulObjectService $store) {
			}

			public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
				foreach ($this->store->dump('DunningRun') as $row) {
					$this->stateAtDispatch[] = (string)($row['lifecycleState'] ?? '');
				}

				return new DunningChannelSendResult(
					channel: 'COLLECTION_AGENCY_API',
					deliveryStatus: 'DELIVERED',
					extras: ['dossierId' => 'dossier-9'],
				);
			}
		};

		$service = $this->makeService(os: $os, incasso: $incasso);
		$service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: ['invoiceId' => 'inv-1', 'content' => []],
			dunningRunId: 'dr-1'
		);

		self::assertSame(['locked'], $incasso->stateAtDispatch);

	}//end testTransferToIncassoSealsTheRunBeforeDispatching()

	/**
	 * REQ-CCD-008: an unresolvable run is NOT dispatched.
	 *
	 * A dossier sent against a run this app cannot find has no evidence trail
	 * and no re-dispatch guard, so the refusal has to happen before the
	 * adapter is reached — not be logged after it.
	 *
	 * @return void
	 */
	public function testTransferToIncassoRefusesToDispatchWhenTheRunIsAbsent(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$incasso = new class implements IncassoBureauAdapterInterface {
			public int $calls = 0;

			public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
				$this->calls++;
				return new DunningChannelSendResult(
					channel: 'COLLECTION_AGENCY_API',
					deliveryStatus: 'DELIVERED',
					extras: ['dossierId' => 'must-not-happen'],
				);
			}
		};

		$service = $this->makeService(os: $os, incasso: $incasso);
		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: ['invoiceId' => 'inv-1', 'content' => []],
			dunningRunId: 'dr-does-not-exist'
		);

		self::assertSame(0, $incasso->calls);
		self::assertSame('FAILED', $result->deliveryStatus);
		self::assertStringContainsString('not dispatched', (string)$result->errorMessage);

	}//end testTransferToIncassoRefusesToDispatchWhenTheRunIsAbsent()

	/**
	 * REQ-CCD-008: a sealed run is never handed to the agency a second time.
	 *
	 * @return void
	 */
	public function testTransferToIncassoRefusesToRedispatchASealedRun(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 5,
				'lifecycleState' => 'locked',
				'deliveryStatus' => 'DELIVERED',
				'postageStatus' => ['dossierId' => 'dossier-first'],
			],
		]);
		$incasso = new class implements IncassoBureauAdapterInterface {
			public int $calls = 0;

			public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
				$this->calls++;
				return new DunningChannelSendResult(
					channel: 'COLLECTION_AGENCY_API',
					deliveryStatus: 'DELIVERED',
					extras: ['dossierId' => 'dossier-second'],
				);
			}
		};

		$service = $this->makeService(os: $os, incasso: $incasso);
		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: ['invoiceId' => 'inv-1', 'content' => []],
			dunningRunId: 'dr-1'
		);

		self::assertSame(0, $incasso->calls);
		self::assertSame('dossier-first', $result->extras['dossierId']);
		self::assertCount(1, $os->dump(schema: 'DunningRun'));

	}//end testTransferToIncassoRefusesToRedispatchASealedRun()

	/**
	 * REQ-CCD-009 / task-21: sendRegisteredLetter captures barcode + tracking on the DunningRun.
	 *
	 * @return void
	 */
	public function testSendRegisteredLetterCapturesPostNLTrackingOnRun(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-1',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-1',
				'stageNr' => 4,
				'channel' => 'REGISTERED_POST',
				'lifecycleState' => 'executed',
				'deliveryStatus' => 'PENDING',
			],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->sendRegisteredLetter(
			administrationId: 'adm-1',
			dunningRunId: 'dr-1',
			payload: ['recipientAdres' => 'Voorbeeldstraat 1, 1234 AB Amsterdam', 'letterPdfRef' => 'docudesk:tpl-stage4-letter.pdf']
		);

		self::assertSame('DELIVERED', $result->deliveryStatus);
		$rows = $os->dump(schema: 'DunningRun');
		$last = end($rows);
		self::assertSame('3S1234567890123', $last['postageStatus']['barcode']);
		self::assertSame('https://postnl.nl/tracktrace/3S1234567890123', $last['postageStatus']['trackingUrl']);
		self::assertSame('DELIVERED', $last['deliveryStatus']);

	}//end testSendRegisteredLetterCapturesPostNLTrackingOnRun()

	/**
	 * Task-25: pause() rejects an evidenceRefs URI that does not match the
	 * `bookkeeping-document-attachment-integration` URI schemes (fail closed).
	 *
	 * @return void
	 */
	public function testPauseRejectsMalformedEvidenceUri(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$this->expectException(\InvalidArgumentException::class);
		$service->pause(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dispute: ['reason' => 'DISPUTED', 'details' => 'Klant betwist', 'pausedBy' => 'user-1', 'evidenceRefs' => ['s3://my-bucket/evidence.pdf']]
		);

	}//end testPauseRejectsMalformedEvidenceUri()

	/**
	 * Task-25: pause() accepts a well-formed evidenceRefs URI.
	 *
	 * @return void
	 */
	public function testPauseAcceptsWellFormedEvidenceUri(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os);

		$pause = $service->pause(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dispute: ['reason' => 'DISPUTED', 'details' => 'Klant betwist', 'pausedBy' => 'user-1', 'evidenceRefs' => ['docudesk:files/dispute/email-2026-06-02-disputereactie.eml']]
		);

		self::assertSame('active', $pause['lifecycleState']);
		self::assertCount(1, (array)$pause['evidenceRefs']);

	}//end testPauseAcceptsWellFormedEvidenceUri()

	/**
	 * A store with a three-stage ladder and one voluntary contribution invoice.
	 *
	 * @return OpenRegisterFaithfulObjectService The store.
	 */
	private function voluntaryStore(): OpenRegisterFaithfulObjectService {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningLadder', rows: [
			[
				'id' => 'ladder-1',
				'stages' => [
					['nr' => 1, 'daysAfterExpiryDate' => 0,  'channel' => 'EMAIL', 'templateId' => 'tpl-friendly'],
					['nr' => 2, 'daysAfterExpiryDate' => 14, 'channel' => 'EMAIL', 'templateId' => 'tpl-firm'],
					['nr' => 3, 'daysAfterExpiryDate' => 60, 'channel' => 'REGISTERED_POST', 'templateId' => 'tpl-final'],
				],
			],
		]);
		$os->seed(schema: 'ARInvoice', rows: [$this->voluntaryInvoice()]);

		return $os;
	}//end voluntaryStore()

	/**
	 * A voluntary ouderbijdrage invoice, 60 days past due on 2026-12-31.
	 *
	 * @return array<string, mixed> The invoice.
	 */
	private function voluntaryInvoice(): array {
		return [
			'id' => 'inv-vol',
			'dueDate' => '2026-11-01',
			'grossAmount' => 60.0,
			'customerId' => 'cm-1',
			'lifecycleState' => 'overdue',
			'contribution' => ['kind' => 'parental-contribution', 'voluntary' => true],
		];
	}//end voluntaryInvoice()

	/**
	 * A voluntary contribution 60 days late gets the first, friendly stage once,
	 * without costs; a later tick runs nothing; stage 2 is refused even when
	 * asked for directly; a compulsory invoice of the same age still reaches
	 * stage 3 (REQ-SCON-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-008)
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-012)
	 */
	public function testAVoluntaryContributionGetsOneReminderAtMost(): void {
		$os = $this->voluntaryStore();
		$service = $this->makeService(os: $os);
		$now = new \DateTimeImmutable('2026-12-31T12:00:00Z');

		$first = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->voluntaryInvoice(),
			baseLadderId: 'ladder-1', params: ['collectionCostAmount' => 40.0, 'interestAmount' => 1.5],
			now: $now
		);

		self::assertNotNull($first);
		self::assertSame(1, (int)$first['stageNr']);
		// Its own letter, not the ladder's stage 1 template (REQ-SCON-012).
		self::assertSame('tpl-dunning-voluntary-contribution-nl', $first['templateId']);
		self::assertStringContainsString('vrijwillig', (string)$first['renderedBody']);
		self::assertNull($first['collectionCostAmount']);
		self::assertNull($first['interestAmount']);

		$second = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $this->voluntaryInvoice(),
			baseLadderId: 'ladder-1', params: [],
			now: $now->modify('+30 days')
		);
		self::assertNull($second);
		self::assertCount(1, $os->dump(schema: 'DunningRun'));

		try {
			$service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-vol', 'stageNr' => 2]);
			self::fail('stage 2 ran for a voluntary contribution');
		} catch (\RuntimeException $e) {
			self::assertStringContainsString('one reminder at most', $e->getMessage());
		}

		self::assertCount(1, $os->dump(schema: 'DunningRun'));

		$compulsory = $this->voluntaryInvoice();
		$compulsory['id'] = 'inv-comp';
		$compulsory['contribution']['voluntary'] = false;
		$run = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $compulsory,
			baseLadderId: 'ladder-1', params: [],
			now: $now
		);
		// Dunned as before: stage 1 first, as every invoice (REQ-RAD-002), and
		// not capped at it, so the next stage follows its gap.
		self::assertSame(1, (int)$run['stageNr']);
		$next = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: $compulsory,
			baseLadderId: 'ladder-1', params: [],
			now: $now->modify('+14 days')
		);
		self::assertSame(2, (int)$next['stageNr']);
	}//end testAVoluntaryContributionGetsOneReminderAtMost()

	/**
	 * A tick records its run at the moment it runs for, so the gap to the next
	 * stage counts from that moment, whatever the wall clock says.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-017)
	 */
	public function testATickRecordsItsRunAtTheTickMoment(): void {
		$os = $this->voluntaryStore();
		$service = $this->makeService(os: $os);
		$moment = new \DateTimeImmutable('2030-03-01T09:30:00Z');
		$invoice = $this->voluntaryInvoice();
		$invoice['id'] = 'inv-comp';
		$invoice['contribution']['voluntary'] = false;

		$first = $service->tickInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: 'ladder-1', params: [], now: $moment);
		self::assertSame(1, (int)$first['stageNr']);
		self::assertSame($moment->format(DATE_ATOM), $first['executedOn']);

		$next = $service->tickInvoice(administrationId: 'adm-1', invoice: $invoice, baseLadderId: 'ladder-1', params: [], now: $moment->modify('+14 days'));
		self::assertSame(2, (int)$next['stageNr']);
		self::assertSame($moment->modify('+14 days')->format(DATE_ATOM), $next['executedOn']);
	}//end testATickRecordsItsRunAtTheTickMoment()

	/**
	 * The HTTP route records its run at the wall clock, and a caller cannot
	 * set `executedOn` through the request params.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md (REQ-CCD-017)
	 */
	public function testExecuteStageRecordsItsRunAtTheWallClock(): void {
		$service = $this->makeService(os: $this->voluntaryStore());
		$before = new \DateTimeImmutable();

		$run = $service->executeStage(
			administrationId: 'adm-1',
			params: ['invoiceId' => 'inv-vol', 'stageNr' => 1, 'executedOn' => '2001-01-01T00:00:00+00:00']
		);

		$executedOn = new \DateTimeImmutable((string)$run['executedOn']);
		self::assertGreaterThanOrEqual($before->getTimestamp(), $executedOn->getTimestamp());
		self::assertLessThanOrEqual(time() + 1, $executedOn->getTimestamp());
	}//end testExecuteStageRecordsItsRunAtTheWallClock()

	/**
	 * Asked directly, executeStage runs the first stage for a voluntary
	 * contribution only once: a second first-stage run is refused too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-008)
	 */
	public function testExecuteStageRefusesASecondReminderForAVoluntaryContribution(): void {
		$service = $this->makeService(os: $this->voluntaryStore());

		$run = $service->executeStage(
			administrationId: 'adm-1',
			params: ['invoiceId' => 'inv-vol', 'stageNr' => 1, 'collectionCostAmount' => 40.0]
		);
		self::assertNull($run['collectionCostAmount']);

		$this->expectException(\RuntimeException::class);
		$service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-vol', 'stageNr' => 1]);
	}//end testExecuteStageRefusesASecondReminderForAVoluntaryContribution()

	/**
	 * A voluntary contribution is never handed to a collection agency: the
	 * transfer is refused, the run stays unsealed and the agency adapter is
	 * never called (REQ-SCON-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-008)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-voluntary-contribution-is-never-handed-to-a-collection-agency
	 */
	public function testAVoluntaryContributionIsNeverHandedToACollectionAgency(): void {
		$os = $this->voluntaryStore();
		$os->seed(schema: 'DunningRun', rows: [
			[
				'id' => 'dr-vol',
				'administrationId' => 'adm-1',
				'invoiceId' => 'inv-vol',
				'stageNr' => 1,
				'lifecycleState' => 'executed',
			],
		]);
		$agency = new class implements IncassoBureauAdapterInterface {
			/**
			 * Dossiers the agency received.
			 *
			 * @var int
			 */
			public int $calls = 0;

			public function transfer(string $administrationId, string $invoiceId, array $dossier): DunningChannelSendResult {
				$this->calls++;
				return new DunningChannelSendResult(channel: 'COLLECTION_AGENCY_API', deliveryStatus: 'DELIVERED');
			}
		};
		$service = $this->makeService(os: $os, incasso: $agency);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-vol',
			dossier: ['invoiceId' => 'inv-vol'],
			dunningRunId: 'dr-vol'
		);

		self::assertSame('FAILED', $result->deliveryStatus);
		self::assertStringContainsString('collection agency', (string)$result->errorMessage);
		self::assertSame(0, $agency->calls);
		$runs = $os->dump(schema: 'DunningRun');
		self::assertSame('executed', end($runs)['lifecycleState']);
	}//end testAVoluntaryContributionIsNeverHandedToACollectionAgency()

	/**
	 * Asked directly with the generic stage 1 letter, executeStage still saves
	 * the voluntary letter in the invoice's language; a compulsory invoice
	 * keeps the template it was given (REQ-SCON-012).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-012)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-an-operator-cannot-send-the-generic-letter-by-hand
	 */
	public function testExecuteStageAlwaysUsesTheVoluntaryTemplate(): void {
		$os = $this->voluntaryStore();
		$english = $this->voluntaryInvoice();
		$english['id'] = 'inv-vol-en';
		$english['contribution']['language'] = 'en';
		$compulsory = $this->voluntaryInvoice();
		$compulsory['id'] = 'inv-comp';
		$compulsory['contribution']['voluntary'] = false;
		$os->seed(schema: 'ARInvoice', rows: [$english, $compulsory]);
		$service = $this->makeService(os: $os);
		$generic = [
			'stageNr' => 1,
			'templateId' => 'tpl-dunning-stage1-nl',
			'renderedSubject' => 'Vriendelijke herinnering',
			'renderedBody' => 'Maak het bedrag over naar IBAN NL00BANK0123456789.',
		];

		$run = $service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-vol'] + $generic);
		self::assertSame('tpl-dunning-voluntary-contribution-nl', $run['templateId']);
		self::assertStringNotContainsString('IBAN', (string)$run['renderedBody']);
		self::assertStringContainsString('Deze bijdrage is vrijwillig.', (string)$run['renderedBody']);
		self::assertNotSame('Vriendelijke herinnering', $run['renderedSubject']);

		$run = $service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-vol-en'] + $generic);
		self::assertSame('tpl-dunning-voluntary-contribution-en', $run['templateId']);
		self::assertStringContainsString('This contribution is voluntary.', (string)$run['renderedBody']);

		$run = $service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-comp'] + $generic);
		self::assertSame('tpl-dunning-stage1-nl', $run['templateId']);
		self::assertStringContainsString('IBAN', (string)$run['renderedBody']);
	}//end testExecuteStageAlwaysUsesTheVoluntaryTemplate()

	/**
	 * A contribution the parent declined is never reminded: the tick runs
	 * nothing and a direct call is refused, so no run exists (REQ-SCON-014).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md (REQ-SCON-014)
	 */
	public function testADeclinedContributionIsNeverReminded(): void {
		$declined = $this->voluntaryInvoice();
		$declined['lifecycleState'] = 'declined';
		$os = $this->voluntaryStore();
		$os->seed(schema: 'ARInvoice', rows: [array_merge($declined, ['id' => 'inv-declined'])]);
		$service = $this->makeService(os: $os);

		$tick = $service->tickInvoice(
			administrationId: 'adm-1',
			invoice: array_merge($declined, ['id' => 'inv-declined']),
			baseLadderId: 'ladder-1', params: [],
			now: new \DateTimeImmutable('2026-12-31T12:00:00Z')
		);
		self::assertNull($tick);

		try {
			$service->executeStage(administrationId: 'adm-1', params: ['invoiceId' => 'inv-declined', 'stageNr' => 1]);
			self::fail('a declined contribution was reminded');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('will not pay', $e->getMessage());
		}

		self::assertSame([], $os->dump(schema: 'DunningRun'));
	}//end testADeclinedContributionIsNeverReminded()

	/**
	 * An in-memory store whose writes and scopes fail on chosen schemas.
	 *
	 * @param array<int,string> $failSave  Schemas whose saveObject() throws.
	 * @param array<int,string> $failScope Schemas whose setSchema() throws.
	 * @param array<int,int>    $failOnSaveNr Global 1-based save numbers that throw.
	 *
	 * @return InMemoryObjectService
	 */
	private function failingStore(array $failSave = [], array $failScope = [], array $failOnSaveNr = []): InMemoryObjectService {
		return new class($failSave, $failScope, $failOnSaveNr) extends InMemoryObjectService {
			/**
			 * Saves seen so far.
			 *
			 * @var integer
			 */
			public int $saves = 0;

			/**
			 * The schema set last.
			 *
			 * @var string
			 */
			private string $current = '';

			/**
			 * @param array<int,string> $failSave     Schemas whose saves throw.
			 * @param array<int,string> $failScope    Schemas whose scope throws.
			 * @param array<int,int>    $failOnSaveNr Save numbers that throw.
			 */
			public function __construct(
				private array $failSave,
				private array $failScope,
				private array $failOnSaveNr,
			) {
			}

			/**
			 * @param string $schema Active schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				if (in_array($schema, $this->failScope, true) === true) {
					throw new RuntimeException('scope down: ' . $schema);
				}

				$this->current = $schema;
				return parent::setSchema($schema);
			}

			/**
			 * @param array<string,mixed> $data Record body.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				$this->saves++;
				if (in_array($this->current, $this->failSave, true) === true
					|| in_array($this->saves, $this->failOnSaveNr, true) === true
				) {
					throw new RuntimeException('save down: ' . $this->current);
				}

				return parent::saveObject($data);
			}
		};

	}//end failingStore()

	/**
	 * A failed GL posting and a failed VATLine queue do not roll back the
	 * write-off: the record is still persisted, with no entryId.
	 *
	 * @return void
	 */
	public function testWriteOffSurvivesFailedGlAndVatLineWrites(): void {
		$os = $this->failingStore(failSave: ['GLTransaction', 'VATLine']);
		$service = $this->makeService(os: $os);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 100.00,
			'vatAmount' => 21.00,
			'art29OBDeclaration' => 'Faillissement',
			'vatTaxReturnPeriod' => '2026-Q2',
		]);

		self::assertSame('posted', $persisted['lifecycleState']);
		self::assertNull($persisted['entryId']);
		self::assertCount(1, $os->dump(schema: 'OninbaarAfschrijving'));
		self::assertSame([], $os->dump(schema: 'GLTransaction'));
		self::assertSame([], $os->dump(schema: 'VATLine'));

	}//end testWriteOffSurvivesFailedGlAndVatLineWrites()

	/**
	 * Without an explicit period, the app-config override names the VAT period.
	 *
	 * @return void
	 */
	public function testWriteOffUsesTheConfiguredDefaultVatPeriod(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$service = $this->makeService(os: $os, config: ['dunning.write_off_default_btw_periode' => '2030-Q4']);

		$persisted = $service->writeOff(administrationId: 'adm-1', params: [
			'invoiceId' => 'inv-1',
			'principalDepreciated' => 100.00,
		]);

		self::assertSame('2030-Q4', $persisted['vatTaxReturnPeriod']);
		self::assertSame('2030-Q4', $os->dump(schema: 'GLTransaction')[0]['periodId']);

	}//end testWriteOffUsesTheConfiguredDefaultVatPeriod()

	/**
	 * resolveLadderForKlant throws when the base ladder does not exist.
	 *
	 * @return void
	 */
	public function testResolveLadderThrowsForAnUnknownBaseLadder(): void {
		$service = $this->makeService(os: new OpenRegisterFaithfulObjectService());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('DunningLadder ladder-x not found.');
		$service->resolveLadderForKlant(administrationId: 'adm-1', customerId: 'k-1', baseLadderId: 'ladder-x');

	}//end testResolveLadderThrowsForAnUnknownBaseLadder()

	/**
	 * A failing register scope reads as an absent record, not an exception.
	 *
	 * @return void
	 */
	public function testResolveLadderTreatsAFailedScopeAsNotFound(): void {
		$service = $this->makeService(os: $this->failingStore(failScope: ['DunningLadder']));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('DunningLadder ladder-1 not found.');
		$service->resolveLadderForKlant(administrationId: 'adm-1', customerId: 'k-1', baseLadderId: 'ladder-1');

	}//end testResolveLadderTreatsAFailedScopeAsNotFound()

	/**
	 * executeStage refuses a call without an invoice id.
	 *
	 * @return void
	 */
	public function testExecuteStageRequiresAnInvoiceId(): void {
		$service = $this->makeService(os: new OpenRegisterFaithfulObjectService());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('executeStage requires factuurId.');
		$service->executeStage(administrationId: 'adm-1', params: []);

	}//end testExecuteStageRequiresAnInvoiceId()

	/**
	 * resumePause throws for an unknown pause.
	 *
	 * @return void
	 */
	public function testResumePauseThrowsForAnUnknownPause(): void {
		$service = $this->makeService(os: new OpenRegisterFaithfulObjectService());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('DunningPauseDispute pause-x not found.');
		$service->resumePause(administrationId: 'adm-1', pauseId: 'pause-x');

	}//end testResumePauseThrowsForAnUnknownPause()

	/**
	 * A partial settlement is appended to the pause details.
	 *
	 * @return void
	 */
	public function testResumePauseRecordsAPartialSettlement(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'DunningPauseDispute', rows: [
			['id' => 'pause-1', 'administrationId' => 'adm-1', 'details' => 'Disputed', 'lifecycleState' => 'active'],
		]);
		$service = $this->makeService(os: $os);

		$saved = $service->resumePause(administrationId: 'adm-1', pauseId: 'pause-1', resolution: 'resolve', partialSettlement: 12.5);

		self::assertSame('resolved', $saved['lifecycleState']);
		self::assertSame('Disputed | partial settlement saldo 12.50', $saved['details']);

	}//end testResumePauseRecordsAPartialSettlement()

	/**
	 * detectAdminError skips runs and invoices without a usable date, and a
	 * failing lookup reads as no history.
	 *
	 * @return void
	 */
	public function testAdminErrorDetectorIgnoresUndatedAndUnparseableHistory(): void {
		$os = new OpenRegisterFaithfulObjectService();
		$os->seed(schema: 'Invoice', rows: [
			['id' => 'i-1', 'administrationId' => 'adm-1', 'customerReference' => 'k-1', 'status' => 'paid'],
			['id' => 'i-2', 'administrationId' => 'adm-1', 'customerReference' => 'k-1', 'status' => 'paid', 'paidOn' => 'not a date'],
			['id' => 'i-3', 'administrationId' => 'adm-1', 'customerReference' => 'k-1', 'status' => 'paid', 'paidOn' => '2001-01-01'],
		]);
		$os->seed(schema: 'DunningRun', rows: [
			['id' => 'r-1', 'administrationId' => 'adm-1', 'deliveryStatus' => 'DELIVERED'],
			['id' => 'r-2', 'administrationId' => 'adm-1', 'deliveryStatus' => 'DELIVERED', 'executedOn' => 'garbage'],
			['id' => 'r-3', 'administrationId' => 'adm-1', 'deliveryStatus' => 'DELIVERED', 'executedOn' => '2001-01-01'],
		]);
		$service = $this->makeService(os: $os);

		self::assertFalse($service->detectAdminError(administrationId: 'adm-1', customerId: 'k-1', triggerContext: ['bounce' => true]));

		$failing = $this->makeService(os: $this->failingStore(failScope: ['Invoice', 'DunningRun']));
		self::assertFalse($failing->detectAdminError(administrationId: 'adm-1', customerId: 'k-1', triggerContext: ['bounce' => true]));

	}//end testAdminErrorDetectorIgnoresUndatedAndUnparseableHistory()

	/**
	 * When the seal cannot be written, the dossier is not dispatched.
	 *
	 * @return void
	 */
	public function testTransferToIncassoDoesNotDispatchWhenTheSealFails(): void {
		$os = $this->failingStore(failSave: ['DunningRun']);
		$os->seed(schema: 'DunningRun', rows: [
			['id' => 'dr-1', 'administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'lifecycleState' => 'executed'],
		]);
		$incasso = $this->createMock(IncassoBureauAdapterInterface::class);
		$incasso->expects(self::never())->method('transfer');
		$service = $this->makeService(os: $os, incasso: $incasso);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: [],
			dunningRunId: 'dr-1'
		);

		self::assertSame('FAILED', $result->deliveryStatus);
		self::assertSame('Could not seal DunningRun dr-1 — dossier not dispatched.', $result->errorMessage);
		self::assertSame('executed', $os->dump(schema: 'DunningRun')[0]['lifecycleState']);

	}//end testTransferToIncassoDoesNotDispatchWhenTheSealFails()

	/**
	 * When stamping the dossierId fails after dispatch, the result is still
	 * returned and the run stays sealed.
	 *
	 * @return void
	 */
	public function testTransferToIncassoKeepsTheSealWhenStampingFails(): void {
		$os = $this->failingStore(failOnSaveNr: [2]);
		$os->seed(schema: 'DunningRun', rows: [
			['id' => 'dr-1', 'administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'lifecycleState' => 'executed'],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: [],
			dunningRunId: 'dr-1'
		);

		self::assertSame('DELIVERED', $result->deliveryStatus);
		$row = $os->dump(schema: 'DunningRun')[0];
		self::assertSame('locked', $row['lifecycleState']);
		self::assertSame('PENDING', $row['deliveryStatus']);
		self::assertArrayNotHasKey('postageStatus', $row);

	}//end testTransferToIncassoKeepsTheSealWhenStampingFails()

	/**
	 * When the seal cannot be released after a failed transfer, the run stays locked.
	 *
	 * @return void
	 */
	public function testTransferToIncassoStaysLockedWhenTheReleaseFails(): void {
		$os = $this->failingStore(failOnSaveNr: [2]);
		$os->seed(schema: 'DunningRun', rows: [
			['id' => 'dr-1', 'administrationId' => 'adm-1', 'invoiceId' => 'inv-1', 'lifecycleState' => 'executed'],
		]);
		$incasso = $this->createStub(IncassoBureauAdapterInterface::class);
		$incasso->method('transfer')->willReturn(
			new DunningChannelSendResult(channel: 'COLLECTION_AGENCY_API', deliveryStatus: 'BOUNCED', errorMessage: 'nope')
		);
		$service = $this->makeService(os: $os, incasso: $incasso);

		$result = $service->transferToIncasso(
			administrationId: 'adm-1',
			invoiceId: 'inv-1',
			dossier: [],
			dunningRunId: 'dr-1'
		);

		self::assertSame('BOUNCED', $result->deliveryStatus);
		self::assertSame('locked', $os->dump(schema: 'DunningRun')[0]['lifecycleState']);

	}//end testTransferToIncassoStaysLockedWhenTheReleaseFails()

	/**
	 * A failing evidence update does not lose the PostNL result.
	 *
	 * @return void
	 */
	public function testSendRegisteredLetterReturnsTheResultWhenTheRunUpdateFails(): void {
		$os = $this->failingStore(failSave: ['DunningRun']);
		$os->seed(schema: 'DunningRun', rows: [
			['id' => 'dr-1', 'administrationId' => 'adm-1', 'deliveryStatus' => 'PENDING'],
		]);
		$service = $this->makeService(os: $os);

		$result = $service->sendRegisteredLetter(administrationId: 'adm-1', dunningRunId: 'dr-1', payload: []);

		self::assertSame('DELIVERED', $result->deliveryStatus);
		self::assertSame('PENDING', $os->dump(schema: 'DunningRun')[0]['deliveryStatus']);

	}//end testSendRegisteredLetterReturnsTheResultWhenTheRunUpdateFails()

}//end class
