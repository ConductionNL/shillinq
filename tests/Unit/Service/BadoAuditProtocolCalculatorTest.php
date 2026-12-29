<?php

/**
 * Unit tests for BadoAuditProtocolCalculator.
 *
 * Covers the BADO tolerance-ceiling validation (REQ-002), the dual-axis
 * severity classification against materialiteit ceilings (REQ-006), the
 * per-topic finding aggregation (REQ-006), the four-point opinion decision tree
 * (REQ-007) and the four-eye completeness rule (REQ-006).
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-bado-controleprotocol/tasks.md#task-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AuditBasis;
use OCA\Shillinq\Service\BadoAuditProtocolCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Tests the pure-logic BADO tolerance, severity and opinion helper.
 *
 * PHPUnit assertions take positional arguments; the custom named-parameter sniff
 * does not apply to them.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @covers \OCA\Shillinq\Service\BadoAuditProtocolCalculator
 * @uses   \OCA\Shillinq\Support\Cents
 * @uses   \OCA\Shillinq\Service\AuditBasis
 */
final class BadoAuditProtocolCalculatorTest extends TestCase {

	/**
	 * The helper under test.
	 *
	 * @var BadoAuditProtocolCalculator
	 */
	private BadoAuditProtocolCalculator $calc;

	/**
	 * A statutory-default ToleranceMatrix row (1% approval, 3% qualification).
	 *
	 * @var array<string,mixed>
	 */
	private array $defaultRow = [
		'topic' => 'Sociaal Domein',
		'faithfulnessApprovalCeiling' => 1,
		'faithfulnessQualificationCeiling' => 3,
		'lawfulnessApprovalCeiling' => 1,
		'lawfulnessQualificationCeiling' => 3,
		'uncertaintyCeiling' => 3,
	];

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->calc = new BadoAuditProtocolCalculator();

	}//end setUp()

	/**
	 * REQ-002: statutory-default row passes ceiling validation.
	 *
	 * @return void
	 */
	public function testValidateCeilingsAcceptsStatutoryDefaults(): void {
		self::assertSame([], $this->calc->validateCeilings($this->defaultRow));

	}//end testValidateCeilingsAcceptsStatutoryDefaults()

	/**
	 * REQ-002: tightened ceilings (below statutory max) pass.
	 *
	 * @return void
	 */
	public function testValidateCeilingsAcceptsTightenedCeilings(): void {
		$row = $this->defaultRow;
		$row['lawfulnessApprovalCeiling'] = 0.5;
		$row['lawfulnessQualificationCeiling'] = 1.5;
		self::assertSame([], $this->calc->validateCeilings($row));

	}//end testValidateCeilingsAcceptsTightenedCeilings()

	/**
	 * REQ-002: an approval ceiling above 1% is a violation.
	 *
	 * @return void
	 */
	public function testValidateCeilingsRejectsApprovalAboveOne(): void {
		$row = $this->defaultRow;
		$row['faithfulnessApprovalCeiling'] = 2;
		self::assertContains('faithfulnessApprovalCeiling', $this->calc->validateCeilings($row));

	}//end testValidateCeilingsRejectsApprovalAboveOne()

	/**
	 * REQ-002: a qualification ceiling above 3% is a violation (the 5% scenario).
	 *
	 * @return void
	 */
	public function testValidateCeilingsRejectsQualificationAboveThree(): void {
		$row = $this->defaultRow;
		$row['lawfulnessQualificationCeiling'] = 5;
		self::assertContains('lawfulnessQualificationCeiling', $this->calc->validateCeilings($row));

	}//end testValidateCeilingsRejectsQualificationAboveThree()

	/**
	 * REQ-002: a negative ceiling fails closed.
	 *
	 * @return void
	 */
	public function testValidateCeilingsRejectsNegative(): void {
		$row = $this->defaultRow;
		$row['uncertaintyCeiling'] = -1;
		self::assertContains('uncertaintyCeiling', $this->calc->validateCeilings($row));

	}//end testValidateCeilingsRejectsNegative()

	/**
	 * REQ-006: ceiling EUR amounts derive from materialiteit × percentage.
	 *
	 * 1% approval of €1.2M = €12k; 3% qualification = €36k (in cents).
	 *
	 * @return void
	 */
	public function testCeilingCentsForAxis(): void {
		$ceilings = $this->calc->ceilingCentsForAxis(1200000.0, $this->defaultRow, 'lawfulness');
		self::assertSame(1200000, $ceilings['approvalCents']);
		self::assertSame(3600000, $ceilings['qualificationCents']);

	}//end testCeilingCentsForAxis()

	/**
	 * REQ-006: a compliant/faithful finding is acceptabel regardless of amount.
	 *
	 * @return void
	 */
	public function testClassifySeverityCompliantIsAcceptabel(): void {
		$finding = [
			'amount' => 5000000.0,
			'lawfulness' => 'compliant',
			'faithfulness' => 'faithful',
		];
		self::assertSame('acceptabel', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));

	}//end testClassifySeverityCompliantIsAcceptabel()

	/**
	 * REQ-006: an exception below the approval ceiling is acceptabel.
	 *
	 * Approval ceiling = 1% × €1.2M = €12k; €8k exception is below it.
	 *
	 * @return void
	 */
	public function testClassifySeverityBelowApprovalIsAcceptabel(): void {
		$finding = [
			'amount' => 8000.0,
			'lawfulness' => 'exception',
			'faithfulness' => 'faithful',
		];
		self::assertSame('acceptabel', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));

	}//end testClassifySeverityBelowApprovalIsAcceptabel()

	/**
	 * REQ-006: an exception at/above approval but below qualification is te-corrigeren.
	 *
	 * Approval €12k, qualification €36k; €20k exception falls between.
	 *
	 * @return void
	 */
	public function testClassifySeverityBetweenCeilingsIsTeCorrigeren(): void {
		$finding = [
			'amount' => 20000.0,
			'lawfulness' => 'exception',
			'faithfulness' => 'faithful',
		];
		self::assertSame('te-corrigeren', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));

	}//end testClassifySeverityBetweenCeilingsIsTeCorrigeren()

	/**
	 * REQ-006: an exception at/above the qualification ceiling is materieel.
	 *
	 * Qualification €36k; a €40k getrouwheid misstatement exceeds it.
	 *
	 * @return void
	 */
	public function testClassifySeverityAboveQualificationIsMaterieel(): void {
		$finding = [
			'amount' => 40000.0,
			'lawfulness' => 'compliant',
			'faithfulness' => 'misstated',
		];
		self::assertSame('materieel', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));

	}//end testClassifySeverityAboveQualificationIsMaterieel()

	/**
	 * REQ-006: findingType drives the axis when explicit outcomes are absent.
	 *
	 * @return void
	 */
	public function testClassifySeverityFallsBackToFindingType(): void {
		$finding = [
			'amount' => 40000.0,
			'findingType' => 'uncertainty',
		];
		self::assertSame('materieel', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));

	}//end testClassifySeverityFallsBackToFindingType()

	/**
	 * REQ-006: only agreed/resolved findings aggregate; open findings are ignored.
	 *
	 * @return void
	 */
	public function testAggregateFindingsIgnoresOpenFindings(): void {
		$findings = [
			['topic' => 'Sociaal Domein', 'severity' => 'materieel', 'status' => 'open', 'amount' => 40000.0, 'faithfulness' => 'misstated'],
			['topic' => 'Sociaal Domein', 'severity' => 'acceptabel', 'status' => 'resolved', 'amount' => 5000.0, 'lawfulness' => 'exception'],
		];
		$rows = $this->calc->aggregateFindings($findings);
		self::assertCount(1, $rows);
		self::assertSame(0, $rows[0]['materieelCount']);
		self::assertSame('acceptable', $rows[0]['verdict']);

	}//end testAggregateFindingsIgnoresOpenFindings()

	/**
	 * REQ-006: a materieel finding makes the topic verdict adverse.
	 *
	 * @return void
	 */
	public function testAggregateFindingsMaterieelIsAdverseVerdict(): void {
		$findings = [
			['topic' => 'Sociaal Domein', 'severity' => 'materieel', 'status' => 'resolved', 'amount' => 40000.0, 'faithfulness' => 'misstated'],
		];
		$rows = $this->calc->aggregateFindings($findings);
		self::assertSame('adverse', $rows[0]['verdict']);
		self::assertSame(1, $rows[0]['materieelCount']);

	}//end testAggregateFindingsMaterieelIsAdverseVerdict()

	/**
	 * REQ-006 scenario "Finding classification and aggregation": EUR 120M base, 1% and 3% ceilings of EUR 1.2M and EUR 3.6M.
	 *
	 * @return void
	 */
	public function testFindingClassificationAndAggregationScenarioNumbers(): void {
		$first = ['topic' => 'Sociaal Domein', 'status' => 'agreed', 'amount' => 1400000.0, 'lawfulness' => 'exception', 'faithfulness' => 'faithful'];
		$second = ['topic' => 'Sociaal Domein', 'status' => 'agreed', 'amount' => 3900000.0, 'lawfulness' => 'compliant', 'faithfulness' => 'misstated'];

		self::assertSame('te-corrigeren', $this->calc->classifySeverity($first, $this->defaultRow, 120000000.0));
		self::assertSame('materieel', $this->calc->classifySeverity($second, $this->defaultRow, 120000000.0));
	}//end testFindingClassificationAndAggregationScenarioNumbers()

	/**
	 * REQ-007: the opinion follows the size of the errors and uncertainties against the base, at the edges of each tolerance.
	 *
	 * @param int    $errorCents       Errors of one topic, in cents (EUR 100M base, so 1% is 100,000,000 cents).
	 * @param int    $uncertaintyCents Uncertainties of the topic, in cents.
	 * @param string $expected         The opinion.
	 *
	 * @return void
	 *
	 * @dataProvider opinionCases
	 */
	public function testDeriveOpinionFollowsTheTolerances(int $errorCents, int $uncertaintyCents, string $expected): void {
		$verdicts = [
			['topic' => 'A', 'rechtmatigheidCents' => $errorCents, 'getrouwheidCents' => 0, 'uncertaintyCents' => $uncertaintyCents, 'materieelCount' => 9],
		];
		self::assertSame($expected, $this->calc->deriveOpinion($verdicts, new AuditBasis(100000000.0)));

	}//end testDeriveOpinionFollowsTheTolerances()

	/**
	 * The cases: errors 1% and 3%, uncertainties 3% and 10% of EUR 100M.
	 *
	 * @return array<string,array{int,int,string}>
	 */
	public static function opinionCases(): array {
		$percent = 100000000;

		return [
			'errors at 1% still approve' => [$percent, 0, 'goedkeurend'],
			'errors just above 1% qualify' => [($percent + 1), 0, 'met-beperking'],
			'errors at 3% still qualify' => [(3 * $percent), 0, 'met-beperking'],
			'errors just above 3% are adverse' => [((3 * $percent) + 1), 0, 'afkeurend'],
			'uncertainties at 3% still approve' => [0, (3 * $percent), 'goedkeurend'],
			'uncertainties just above 3% qualify' => [0, ((3 * $percent) + 1), 'met-beperking'],
			'uncertainties at 10% still qualify' => [0, (10 * $percent), 'met-beperking'],
			'uncertainties just above 10% disclaim' => [0, ((10 * $percent) + 1), 'oordeelonthouding'],
		];
	}//end opinionCases()

	/**
	 * REQ-007: several topics add up, many materieel findings alone do not decide the opinion.
	 *
	 * @return void
	 */
	public function testDeriveOpinionAddsTheTopicsUp(): void {
		$verdicts = [
			['topic' => 'A', 'rechtmatigheidCents' => 60000000, 'getrouwheidCents' => 0, 'materieelCount' => 1],
			['topic' => 'B', 'rechtmatigheidCents' => 0, 'getrouwheidCents' => 60000000, 'materieelCount' => 1],
			['topic' => 'C', 'rechtmatigheidCents' => 0, 'getrouwheidCents' => 0, 'materieelCount' => 0],
		];
		self::assertSame('met-beperking', $this->calc->deriveOpinion($verdicts, new AuditBasis(100000000.0)));
		self::assertSame('goedkeurend', $this->calc->deriveOpinion([['topic' => 'A', 'materieelCount' => 5]], new AuditBasis(100000000.0)));

	}//end testDeriveOpinionAddsTheTopicsUp()

	/**
	 * REQ-007 scenario "Opinion mechanically derived from findings": EUR 120M base.
	 *
	 * @return void
	 */
	public function testOpinionScenarioNumbers(): void {
		$base = 120000000.0;
		$errors = static fn (int $cents): array => [['topic' => 'A', 'rechtmatigheidCents' => $cents, 'getrouwheidCents' => 0, 'uncertaintyCents' => 0]];

		self::assertSame('met-beperking', $this->calc->deriveOpinion($errors(180000000), new AuditBasis($base)));
		self::assertSame('afkeurend', $this->calc->deriveOpinion($errors(370000000), new AuditBasis($base)));
		self::assertSame(
			'oordeelonthouding',
			$this->calc->deriveOpinion([['topic' => 'A', 'uncertaintyCents' => 1200000001]], new AuditBasis($base))
		);
		self::assertSame('oordeelonthouding', $this->calc->deriveOpinion($errors(0), new AuditBasis($base, true)));
	}//end testOpinionScenarioNumbers()

	/**
	 * REQ-007: a pervasive scope limitation → oordeelonthouding (overrides all).
	 *
	 * @return void
	 */
	public function testDeriveOpinionOordeelonthoudingOnScopeLimitation(): void {
		$verdicts = [
			['topic' => 'A', 'verdict' => 'adverse', 'materieelCount' => 5],
		];
		self::assertSame('oordeelonthouding', $this->calc->deriveOpinion($verdicts, new AuditBasis(100000000.0, true)));

	}//end testDeriveOpinionOordeelonthoudingOnScopeLimitation()

	/**
	 * REQ-007: an empty finding set yields goedkeurend, and a base that is not positive cannot be compared.
	 *
	 * @return void
	 */
	public function testDeriveOpinionEmptyIsGoedkeurend(): void {
		self::assertSame('goedkeurend', $this->calc->deriveOpinion([], new AuditBasis(100000000.0)));
		self::assertSame('oordeelonthouding', $this->calc->deriveOpinion([], new AuditBasis(0)));

	}//end testDeriveOpinionEmptyIsGoedkeurend()

	/**
	 * REQ-006: four-eye is complete only with both responses and both axes.
	 *
	 * @return void
	 */
	public function testIsFourEyeCompleteRequiresAllFour(): void {
		$complete = [
			'controllerResponse' => 'response',
			'auditorConclusion' => 'conclusion',
			'lawfulness' => 'exception',
			'faithfulness' => 'faithful',
		];
		self::assertTrue($this->calc->isFourEyeComplete($complete));

	}//end testIsFourEyeCompleteRequiresAllFour()

	/**
	 * REQ-006: missing auditor conclusion fails the four-eye check.
	 *
	 * @return void
	 */
	public function testIsFourEyeCompleteDeniesWithoutAuditorConclusion(): void {
		$incomplete = [
			'controllerResponse' => 'response',
			'auditorConclusion' => '',
			'lawfulness' => 'exception',
			'faithfulness' => 'faithful',
		];
		self::assertFalse($this->calc->isFourEyeComplete($incomplete));

	}//end testIsFourEyeCompleteDeniesWithoutAuditorConclusion()

	/**
	 * REQ-006: missing an axis classification fails the four-eye check.
	 *
	 * @return void
	 */
	public function testIsFourEyeCompleteDeniesWithoutBothAxes(): void {
		$incomplete = [
			'controllerResponse' => 'response',
			'auditorConclusion' => 'conclusion',
			'lawfulness' => 'exception',
			'faithfulness' => '',
		];
		self::assertFalse($this->calc->isFourEyeComplete($incomplete));

	}//end testIsFourEyeCompleteDeniesWithoutBothAxes()

	/**
	 * REQ-006: without explicit axis outcomes a lawfulness-type finding is
	 * classified on the rechtmatigheid axis (€20k sits between €12k and €36k).
	 *
	 * @return void
	 */
	public function testClassifySeverityFallsBackToLawfulnessFindingType(): void {
		$finding = ['amount' => 20000.0, 'findingType' => 'lawfulness'];
		self::assertSame('te-corrigeren', $this->calc->classifySeverity($finding, $this->defaultRow, 1200000.0));
		self::assertSame('acceptabel', $this->calc->classifySeverity(['amount' => 20000.0, 'findingType' => 'other'], $this->defaultRow, 1200000.0));

	}//end testClassifySeverityFallsBackToLawfulnessFindingType()
}
