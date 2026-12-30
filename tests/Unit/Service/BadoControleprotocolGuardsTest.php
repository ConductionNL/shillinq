<?php

/**
 * Unit tests for the BadoControleprotocolService lifecycle guards and delegators.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-bado-controleprotocol/tasks.md#task-14
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BadoControleprotocolCalculator;
use OCA\Shillinq\Service\BadoControleprotocolService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the fail-closed guards, the delegators and the materialiteit fallbacks.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\BadoControleprotocolService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class BadoControleprotocolGuardsTest extends TestCase {

	/**
	 * Calculator double.
	 *
	 * @var BadoControleprotocolCalculator&MockObject
	 */
	private BadoControleprotocolCalculator&MockObject $calculator;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->calculator = $this->createMock(BadoControleprotocolCalculator::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build the service over an in-memory store keyed by schema.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $rows Rows per schema.
	 * @param bool $throw Whether setRegister() throws.
	 *
	 * @return BadoControleprotocolService
	 */
	private function service(array $rows = [], bool $throw = false): BadoControleprotocolService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$store = new class($rows, $throw) {
			/**
			 * Current schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param array<string,array<int,array<string,mixed>>> $rows Rows per schema.
			 * @param bool $throw Whether setRegister() throws.
			 */
			public function __construct(private array $rows, private bool $throw) {
			}//end __construct()

			/**
			 * Register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				if ($this->throw === true) {
					throw new RuntimeException('store down');
				}

				return $this;
			}//end setRegister()

			/**
			 * Schema setter.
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
			 * List rows of the current schema, honouring a protocol filter.
			 *
			 * @param array<string,mixed> $config Query config.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = []): array {
				$out = [];
				foreach ($this->rows[$this->schema] ?? [] as $row) {
					$protocol = $config['filters']['protocol'] ?? null;
					if ($protocol !== null && ($row['protocol'] ?? null) !== $protocol) {
						continue;
					}

					$out[] = $row;
				}

				return $out;
			}//end findAll()
		};

		return new BadoControleprotocolService(
			appConfig: $appConfig,
			calculator: $this->calculator,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($store),
		);

	}//end service()

	/**
	 * The three public delegators forward their arguments to the calculator.
	 *
	 * @return void
	 */
	public function testDelegatorsForwardToCalculator(): void {
		$row = ['topic' => 'rechtmatigheid'];
		$this->calculator->expects($this->once())->method('validateCeilings')->with($row)->willReturn(['ceilingPct']);
		$this->calculator->expects($this->once())->method('classifySeverity')
			->with(['amount' => 5], $row, 100.0)->willReturn('materieel');
		$this->calculator->expects($this->once())->method('deriveOpinion')
			->with([['topic' => 'x']], true)->willReturn('afkeurend');

		$service = $this->service();
		self::assertSame(['ceilingPct'], $service->validateCeilings($row));
		self::assertSame('materieel', $service->classifySeverity(['amount' => 5], $row, 100.0));
		self::assertSame('afkeurend', $service->deriveOpinion([['topic' => 'x']], true));

	}//end testDelegatorsForwardToCalculator()

	/**
	 * Submit-for-review: unknown protocol, missing field and complete header.
	 *
	 * @return void
	 */
	public function testCanSubmitForReview(): void {
		$full = [
			'organisationId' => 'org-1',
			'version' => '1',
			'auditYear' => 2026,
			'organisationType' => 'gemeente',
			'materialityBase' => 'lasten',
			'effectiveFrom' => '2026-01-01',
			'effectiveTo' => '2026-12-31',
		];
		$service = $this->service();

		self::assertFalse($service->canSubmitForReview('missing'));
		self::assertFalse($service->canSubmitForReview('p1', array_merge($full, ['effectiveTo' => ''])));
		self::assertTrue($service->canSubmitForReview('p1', $full));

	}//end testCanSubmitForReview()

	/**
	 * Every guard fails closed and logs when the data layer throws.
	 *
	 * @return void
	 */
	public function testGuardsFailClosedOnException(): void {
		$this->logger->expects($this->exactly(5))->method('error')
			->with($this->stringContains('fail-closed'), $this->arrayHasKey('exception'));

		$service = $this->service(throw: true);

		self::assertFalse($service->canSubmitForReview('p1'));
		self::assertFalse($service->canAdopt('p1'));
		self::assertFalse($service->hasControllerResponse('f1'));
		self::assertFalse($service->isFourEyeComplete('f1'));
		self::assertFalse($service->canSignVerklaring('v1'));

	}//end testGuardsFailClosedOnException()

	/**
	 * REQ-004: an in-review protocol may be adopted only with a decision that has both a number and a date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-bado-controleprotocol/spec.md#scenario-raadsbesluit-linkage-required-for-adoption
	 */
	public function testAProtocolIsAdoptedOnlyWithADecisionNumberAndDate(): void {
		$service = $this->service();
		$base    = ['organisationId' => 'o', 'status' => 'in-review'];

		self::assertFalse($service->canAdopt('p1', $base), 'No decision linked.');
		self::assertFalse($service->canAdopt('p1', array_merge($base, ['adoptionDecision' => 'RB-1'])), 'A bare string is not a decision reference.');
		self::assertFalse($service->canAdopt('p1', array_merge($base, ['adoptionDecision' => ['decisionNumber' => '2026-123']])), 'A decision without a date.');
		self::assertFalse($service->canAdopt('p1', array_merge($base, ['adoptionDecision' => ['decisionNumber' => '2026-123', 'date' => '  ']])), 'A blank date.');
		self::assertFalse($service->canAdopt('p1', array_merge($base, ['adoptionDecision' => ['date' => '2026-02-15']])), 'A decision without a number.');
		self::assertTrue($service->canAdopt('p1', array_merge($base, ['adoptionDecision' => ['decisionNumber' => '2026-123', 'date' => '2026-02-15']])));

	}//end testAProtocolIsAdoptedOnlyWithADecisionNumberAndDate()

	/**
	 * Unknown objects and empty ids are refused without error.
	 *
	 * @return void
	 */
	public function testGuardsRefuseUnknownObjects(): void {
		$this->logger->expects($this->never())->method('error');
		$this->calculator->expects($this->never())->method('isFourEyeComplete');

		$service = $this->service();

		self::assertFalse($service->canAdopt('missing'));
		self::assertFalse($service->hasControllerResponse('missing'));
		self::assertFalse($service->isFourEyeComplete(''));
		self::assertFalse($service->canSignVerklaring('missing'));

	}//end testGuardsRefuseUnknownObjects()

	/**
	 * Supplied objects short-circuit the lookup for every resolver.
	 *
	 * @return void
	 */
	public function testSuppliedObjectsAreUsedDirectly(): void {
		$this->calculator->expects($this->once())->method('isFourEyeComplete')
			->with(['sample' => 's1', 'auditorConclusion' => 'ok'])->willReturn(true);

		$service = $this->service(throw: true);

		self::assertTrue($service->canAdopt('p1', ['organisationId' => 'o', 'adoptionDecision' => ['decisionNumber' => 'RB-1', 'date' => '2026-01-01']]));
		self::assertFalse($service->canAdopt('p1', ['organisationId' => 'o', 'adoptionDecision' => ['decisionNumber' => ' ', 'date' => '2026-01-01']]));
		self::assertTrue($service->hasControllerResponse('f1', ['sample' => 's1', 'controllerResponse' => 'agreed']));
		self::assertTrue($service->isFourEyeComplete('f1', ['sample' => 's1', 'auditorConclusion' => 'ok']));
		// A non-empty object without the discriminating key still resolves via resolveObject().
		self::assertTrue($service->hasControllerResponse('f1', ['controllerResponse' => 'yes']));
		// A declaration without a protocol is refused.
		self::assertFalse($service->canSignVerklaring('v1', ['status' => 'draft']));

	}//end testSuppliedObjectsAreUsedDirectly()

	/**
	 * Signing is refused while a finding is open or a SiSa row lacks a scheme code.
	 *
	 * @return void
	 */
	public function testCanSignVerklaringChecksFindingsAndSisa(): void {
		$this->calculator->method('classifySeverity')->willReturn('acceptabel');
		$rows = [
			'AuditSample' => [['id' => 's1', 'protocol' => 'p1'], ['@self' => ['id' => 's2'], 'protocol' => 'p2']],
			'AuditFinding' => [['sample' => 's1', 'status' => 'open', 'topic' => 'x']],
			'SiSaAssurance' => [['protocol' => 'p2', 'schemeCode' => ' ']],
		];
		$service = $this->service($rows);

		self::assertFalse($service->canSignVerklaring('v1', ['protocol' => 'p1']));
		self::assertFalse($service->canSignVerklaring('v2', ['protocol' => 'p2']));

	}//end testCanSignVerklaringChecksFindingsAndSisa()

	/**
	 * Materialiteit falls back to a non-overall row, then to the protocol.
	 *
	 * @return void
	 */
	public function testMaterialityFallbacks(): void {
		$this->calculator->method('aggregateFindings')->willReturn([]);
		$this->calculator->method('deriveOpinion')->willReturn('goedkeurend');
		$rows = [
			'Materialiteit' => [
				['protocol' => 'p1', 'scope' => 'overall'],
				['protocol' => 'p1', 'scope' => 'topic', 'calculatedAmount' => '1234.5'],
			],
			'Controleprotocol' => [['id' => 'p2', 'materialityAmount' => 99]],
		];
		$service = $this->service($rows);

		self::assertSame(1234.5, $service->computeAggregation('p1')['materialityAmount']);
		self::assertSame(99.0, $service->computeAggregation('p2')['materialityAmount']);

	}//end testMaterialityFallbacks()
}//end class
