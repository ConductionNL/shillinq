<?php

/**
 * Unit tests for EuExpenditureGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\EuExpenditureGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/GuardObjectServiceStub.php';

/**
 * Tests for EuExpenditureGuard.
 *
 * Covers REQ-EUF-011 (cost-eligibility on declare) and REQ-EUF-004/005
 * (verplichte bewijsstukken + aanbestedingsdossier on submit).
 */
class EuExpenditureGuardTest extends TestCase {

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IAppConfig.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The guard under test.
	 *
	 * @var EuExpenditureGuard
	 */
	private EuExpenditureGuard $guard;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		$this->appConfig->method('getValueString')->willReturn('shillinq');

		$this->guard = $this->buildGuard(store: GuardObjectServiceStub::make([]));
	}//end setUp()

	/**
	 * Build the guard over a seeded in-memory store.
	 *
	 * ADR-084 injects the ObjectService through the constructor, so a test's
	 * store has to be present when the guard is built — parking it on the
	 * container after the fact leaves the guard reading an empty world.
	 *
	 * @param object $store The duck-typed in-memory ObjectService double.
	 *
	 * @return EuExpenditureGuard
	 */
	private function buildGuard(object $store): EuExpenditureGuard {
		return new EuExpenditureGuard(
			appConfig: $this->appConfig,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
		);
	}//end buildGuard()

	/**
	 * Rebuild the guard over a schema-aware ObjectService stub.
	 *
	 * @param array<string,array<mixed>> $recordsBySchema Records keyed by schema slug.
	 *
	 * @return void
	 */
	private function wireObjectService(array $recordsBySchema): void {
		$this->guard = $this->buildGuard(store: GuardObjectServiceStub::make($recordsBySchema));
	}//end wireObjectService()

	/**
	 * An eligible, confirmed expenditure may be declared (REQ-EUF-011).
	 *
	 * @return void
	 */
	public function testEligibleConfirmedExpenditureCanDeclare(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'applicableCostCategories' => ['externe_dienstverlening']]],
			]
		);

		$object = [
			'id' => 'exp-1',
			'euProjectId' => 'eu-1',
			'costCategory' => 'externe_dienstverlening',
			'eligibilityConfirmed' => true,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canDeclare(euExpenditureId: 'exp-1', object: $object));
	}//end testEligibleConfirmedExpenditureCanDeclare()

	/**
	 * A non-eligible cost-category is blocked at declare (REQ-EUF-011 scenario 2).
	 *
	 * @return void
	 */
	public function testNonEligibleCostCategoryCannotDeclare(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ESF+']],
				'EligibilityRule' => [['fonds' => 'ESF+', 'state' => 'active', 'applicableCostCategories' => ['personeel', 'externe_dienstverlening']]],
			]
		);

		// kapitaal is not in the ESF+ applicable categories.
		$object = [
			'id' => 'exp-2',
			'euProjectId' => 'eu-1',
			'costCategory' => 'kapitaal',
			'eligibilityConfirmed' => true,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-2', object: $object));
	}//end testNonEligibleCostCategoryCannotDeclare()

	/**
	 * An unconfirmed-eligibility expenditure cannot declare (REQ-EUF-011).
	 *
	 * @return void
	 */
	public function testUnconfirmedEligibilityCannotDeclare(): void {
		$object = [
			'id' => 'exp-3',
			'euProjectId' => 'eu-1',
			'costCategory' => 'externe_dienstverlening',
			'eligibilityConfirmed' => false,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-3', object: $object));
	}//end testUnconfirmedEligibilityCannotDeclare()

	/**
	 * Submit succeeds when every verplicht bewijsstuk for the cost-category is present (REQ-EUF-004).
	 *
	 * @return void
	 */
	public function testSubmitSucceedsWithCompleteEvidence(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['personeel' => ['contract', 'salaris_specificatie', 'urenstaat']]]],
				'SupportingDocument' => [
					['documentType' => 'contract'],
					['documentType' => 'salaris_specificatie'],
					['documentType' => 'urenstaat'],
				],
			]
		);

		$object = [
			'id' => 'exp-4',
			'euProjectId' => 'eu-1',
			'costCategory' => 'personeel',
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-4', object: $object));
	}//end testSubmitSucceedsWithCompleteEvidence()

	/**
	 * Submit is blocked when a verplicht bewijsstuk is missing (REQ-EUF-004).
	 *
	 * @return void
	 */
	public function testSubmitBlockedOnMissingEvidence(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['personeel' => ['contract', 'salaris_specificatie', 'urenstaat']]]],
				'SupportingDocument' => [
					['documentType' => 'contract'],
					['documentType' => 'urenstaat'],
				],
			]
		);

		$object = [
			'id' => 'exp-5',
			'euProjectId' => 'eu-1',
			'costCategory' => 'personeel',
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-5', object: $object));
	}//end testSubmitBlockedOnMissingEvidence()

	/**
	 * A declared personnel expenditure of 18,000.00 with its contract and salary specification is refused
	 * at submit until its timesheet is linked, and then submits.
	 *
	 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md#scenario-a-personnel-expenditure-waits-for-its-timesheet
	 *
	 * @return void
	 */
	public function testAPersonnelExpenditureWaitsForItsTimesheet(): void {
		$world = [
			'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
			'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['personeel' => ['contract', 'salaris_specificatie', 'urenstaat']]]],
			'SupportingDocument' => [
				['documentType' => 'contract'],
				['documentType' => 'salaris_specificatie'],
			],
		];
		$object = ['id' => 'exp-18k', 'euProjectId' => 'eu-1', 'costCategory' => 'personeel', 'grossAmount' => 18000.00, 'state' => 'declared'];

		$this->wireObjectService($world);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-18k', object: $object));

		$world['SupportingDocument'][] = ['documentType' => 'urenstaat'];
		$this->wireObjectService($world);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-18k', object: $object));
	}//end testAPersonnelExpenditureWaitsForItsTimesheet()

	/**
	 * An aanbestedingsplichtige uitgave is blocked without an aanbestedingsdossier (REQ-EUF-005).
	 *
	 * @return void
	 */
	public function testSubmitBlockedWithoutProcurementDossier(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['kapitaal' => ['factuur', 'betaalbewijs']]]],
				'SupportingDocument' => [
					['documentType' => 'factuur'],
					['documentType' => 'betaalbewijs'],
				],
			]
		);

		$object = [
			'id' => 'exp-6',
			'euProjectId' => 'eu-1',
			'costCategory' => 'kapitaal',
			'procurementRequired' => true,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-6', object: $object));
	}//end testSubmitBlockedWithoutProcurementDossier()

	/**
	 * An aanbestedingsplichtige uitgave with a complete dossier may submit (REQ-EUF-005).
	 *
	 * @return void
	 */
	public function testSubmitSucceedsWithProcurementDossier(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['kapitaal' => ['factuur', 'betaalbewijs']]]],
				'SupportingDocument' => [
					['documentType' => 'factuur'],
					['documentType' => 'betaalbewijs'],
					['documentType' => 'aanbestedingsdossier'],
				],
			]
		);

		$object = [
			'id' => 'exp-7',
			'euProjectId' => 'eu-1',
			'costCategory' => 'kapitaal',
			'procurementRequired' => true,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-7', object: $object));
	}//end testSubmitSucceedsWithProcurementDossier()

	/**
	 * An exception in the declare path fails closed (REQ-EUF-011 / CWE-863).
	 *
	 * @return void
	 */
	public function testDeclareExceptionFailsClosed(): void {
		$this->guard = $this->buildGuard(store: $this->buildUnavailableObjectServiceStub());
		$this->logger->expects($this->once())->method('error');

		$object = [
			'id' => 'exp-8',
			'euProjectId' => 'eu-1',
			'costCategory' => 'personeel',
			'eligibilityConfirmed' => true,
		];

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-8', object: $object));
	}//end testDeclareExceptionFailsClosed()

	/**
	 * Build a store that models an unavailable OpenRegister.
	 *
	 * Before ADR-084 this scenario was expressed as
	 * `$container->method('get')->willThrowException(...)`. The container is no
	 * longer consulted, so the refusal has to come from the store itself; every
	 * read throws exactly as a downed ObjectService would, which is what the
	 * guard's fail-closed arm is there to catch.
	 *
	 * @return object
	 */
	private function buildUnavailableObjectServiceStub(): object {
		return new class {
			/**
			 * Fluent register setter — returns self.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter — returns self.
			 *
			 * @param string $schema Schema name.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Refuse every list query.
			 *
			 * @param array<string,mixed> $params Query parameters (unused).
			 *
			 * @return array<mixed>
			 *
			 * @throws \RuntimeException Always.
			 */
			public function findAll(array $params = []): array {
				throw new \RuntimeException('ObjectService down');
			}//end findAll()

			/**
			 * Refuse every single-object lookup.
			 *
			 * @param string|int $id Object ID.
			 *
			 * @return object|null
			 *
			 * @throws \RuntimeException Always.
			 */
			public function find(string|int $id): ?object {
				throw new \RuntimeException('ObjectService down');
			}//end find()
		};
	}//end buildUnavailableObjectServiceStub()
	/**
	 * An expenditure that cannot be resolved, lacks a cost category or
	 * project, or whose project is fundless, cannot be declared.
	 *
	 * @return void
	 */
	public function testIncompleteOrUnresolvedExpendituresCannotDeclare(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'applicableCostCategories' => ['externe_dienstverlening']]],
			]
		);
		$complete = ['euProjectId' => 'eu-1', 'costCategory' => 'externe_dienstverlening', 'eligibilityConfirmed' => true];

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canDeclare(euExpenditureId: 'exp-1', object: $complete));
		self::assertFalse($this->guard->canDeclare(euExpenditureId: ''));
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-unknown'));
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-1', object: ['costCategory' => ''] + $complete));

		$this->wireObjectService(['EuProject' => [['id' => 'eu-1']]]);
		self::assertFalse($this->guard->canDeclare(euExpenditureId: 'exp-1', object: $complete), 'a project without a fund');
		// phpcs:enable CustomSniffs.Functions.NamedParameters

	}//end testIncompleteOrUnresolvedExpendituresCannotDeclare()

	/**
	 * Without a project the fonds is unknown, so submit falls back to the
	 * built-in evidence list for the cost category (REQ-EUF-004).
	 *
	 * @return void
	 */
	public function testSubmitWithoutProjectUsesDefaultEvidence(): void {
		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['kapitaal' => ['contract']]]],
				'SupportingDocument' => [['documentType' => 'factuur'], ['documentType' => 'betaalbewijs']],
			]
		);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-9', object: ['id' => 'exp-9', 'costCategory' => 'kapitaal']));

		$this->wireObjectService(
			[
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['kapitaal' => ['contract']]]],
				'SupportingDocument' => [['documentType' => 'factuur'], ['documentType' => 'contract']],
			]
		);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-9', object: ['id' => 'exp-9', 'costCategory' => 'kapitaal']));
	}//end testSubmitWithoutProjectUsesDefaultEvidence()

	/**
	 * An amount at or above the fund's threshold for the beneficiary type
	 * needs the aanbestedingsdossier even with procurementRequired unset
	 * (REQ-EUF-005); below it, or for a private party, the flag decides.
	 *
	 * @return void
	 */
	public function testThresholdMakesExpenditureProcurementBound(): void {
		$base = [
			'EligibilityRule' => [
				[
					'fonds' => 'ERDF',
					'state' => 'active',
					'procurementThresholdCentral' => 143000,
					'procurementThresholdDecentral' => 221000,
				],
				['fonds' => 'ERDF', 'state' => 'active', 'procurementThresholdDecentral' => 'n/a'],
			],
			'SupportingDocument' => [['documentType' => 'factuur'], ['documentType' => 'betaalbewijs']],
		];
		$exp = ['id' => 'exp-t', 'euProjectId' => 'eu-1', 'costCategory' => 'kapitaal'];
		$project = static fn (string $type): array => ['EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF', 'beneficiaryType' => $type]]];

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->wireObjectService($project('decentrale_overheid') + $base);
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 285000.0] + $exp), 'above decentral');
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => '221000'] + $exp), 'at the threshold');
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 220999.99] + $exp), 'below decentral');
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 'veel'] + $exp), 'no numeric amount');

		$this->wireObjectService($project('centrale_overheid') + $base);
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 150000] + $exp), 'above central');

		$this->wireObjectService($project('private_partij') + $base);
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 900000] + $exp), 'private party: flag decides');
		$flagged = ['grossAmount' => 900000, 'procurementRequired' => true] + $exp;
		self::assertFalse($this->guard->canSubmit(euExpenditureId: 'exp-t', object: $flagged), 'the flag still binds');

		$withDossier = $base;
		$withDossier['SupportingDocument'][] = ['documentType' => 'aanbestedingsdossier'];
		$this->wireObjectService($project('centrale_overheid') + $withDossier);
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 285000] + $exp), 'dossier linked');

		$this->wireObjectService($project('centrale_overheid') + ['SupportingDocument' => $base['SupportingDocument']]);
		self::assertTrue($this->guard->canSubmit(euExpenditureId: 'exp-t', object: ['grossAmount' => 285000] + $exp), 'no threshold rule');
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testThresholdMakesExpenditureProcurementBound()
}
