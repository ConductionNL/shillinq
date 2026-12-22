<?php

/**
 * Scenario tests for the retention lifecycle of bookkeeping-archiefwet-retention.
 *
 * Each test reads the declaration the register ships (calculation, lifecycle,
 * aggregation) and drives the guard it names.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use DateTimeImmutable;
use OCA\Shillinq\Guard\RetentionGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The retention dates, review gate, disposal gate and counts follow the declared register.
 */
final class ArchiefwetRetentionScenariosTest extends TestCase {

	/**
	 * Evaluate the dateAdd / prop subset of the calculation JSON-AST to a Y-m-d date.
	 *
	 * @param mixed                $node   The expression node.
	 * @param array<string, mixed> $object The object the props read.
	 *
	 * @return mixed
	 */
	private static function evaluate(mixed $node, array $object): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		$op   = (string)array_key_first($node);
		$args = $node[$op];
		if ($op === 'prop') {
			return ($object[$args] ?? null);
		}

		if ($op !== 'dateAdd') {
			throw new \LogicException('Unsupported operator ' . $op);
		}

		$date   = new DateTimeImmutable((string)self::evaluate($args['date'], $object));
		$amount = (int)self::evaluate($args['amount'], $object);

		return $date->modify(sprintf('%+d %s', $amount, $args['unit']))->format('Y-m-d');
	}//end evaluate()

	/**
	 * The DocumentRetention lifecycle as declared.
	 *
	 * @return array<string, mixed>
	 */
	private static function lifecycle(): array {
		return RegisterSchema::schema(slug: 'DocumentRetention')['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * The guard under test.
	 *
	 * @return RetentionGuard
	 */
	private function guard(): RetentionGuard {
		return new RetentionGuard(logger: new NullLogger());
	}//end guard()

	/**
	 * Scenario: The schedule dates follow from the start date.
	 *
	 * @return void
	 */
	public function testTheScheduleDatesFollowFromTheStartDate(): void {
		$calculations = RegisterSchema::schema(slug: 'RetentionSchedule')['x-openregister-calculations'];
		$schedule     = ['startDate' => '2026-03-15', 'retentionYears' => 7];

		$this->assertSame(expected: '2033-03-15', actual: self::evaluate($calculations['retentionEndDate']['expression'], $schedule));
		$this->assertSame(expected: '2033-02-13', actual: self::evaluate($calculations['reviewDueDate']['expression'], $schedule));
	}//end testTheScheduleDatesFollowFromTheStartDate()

	/**
	 * Scenario: A new retention record starts active.
	 *
	 * @return void
	 */
	public function testANewRetentionRecordStartsActive(): void {
		$lifecycle = self::lifecycle();
		$schema    = RegisterSchema::schema(slug: 'DocumentRetention');

		$this->assertSame(expected: 'active', actual: $lifecycle['initialState']);
		$this->assertSame(expected: 'active', actual: $schema['properties']['status']['default']);

		$fromActive = array_keys(array_filter($lifecycle['transitions'], static fn (array $t): bool => $t['from'] === 'active'));
		$this->assertSame(expected: ['initiateReview'], actual: $fromActive);
	}//end testANewRetentionRecordStartsActive()

	/**
	 * Scenario: A review cannot start before its due date.
	 *
	 * @return void
	 */
	public function testAReviewCannotStartBeforeItsDueDate(): void {
		$this->assertSame(
			expected: 'OCA\Shillinq\Guard\RetentionGuard::requiresReview',
			actual: self::lifecycle()['transitions']['initiateReview']['requires']
		);

		$nextMonth = (new DateTimeImmutable('today'))->modify('+1 month')->format('Y-m-d');
		$this->assertFalse($this->guard()->requiresReview(['documentId' => 'd1', 'reviewDueDate' => $nextMonth, 'legalHold' => false]));

		$yesterday = (new DateTimeImmutable('today'))->modify('-1 day')->format('Y-m-d');
		$this->assertTrue($this->guard()->requiresReview(['documentId' => 'd1', 'reviewDueDate' => $yesterday, 'legalHold' => false]));
	}//end testAReviewCannotStartBeforeItsDueDate()

	/**
	 * Scenario: A held document past its end date is not disposed.
	 *
	 * @return void
	 */
	public function testAHeldDocumentPastItsEndDateIsNotDisposed(): void {
		$this->assertSame(
			expected: 'OCA\Shillinq\Guard\RetentionGuard::allowsDisposal',
			actual: self::lifecycle()['transitions']['scheduleDisposal']['requires']
		);

		$past = (new DateTimeImmutable('today'))->modify('-1 year')->format('Y-m-d');
		$this->assertFalse($this->guard()->allowsDisposal(['documentId' => 'd1', 'retentionEndDate' => $past, 'legalHold' => true]));
		$this->assertTrue($this->guard()->allowsDisposal(['documentId' => 'd1', 'retentionEndDate' => $past, 'legalHold' => false]));
	}//end testAHeldDocumentPastItsEndDateIsNotDisposed()

	/**
	 * Scenario: An active document cannot be scheduled for disposal.
	 *
	 * @return void
	 */
	public function testAnActiveDocumentCannotBeScheduledForDisposal(): void {
		$transition = self::lifecycle()['transitions']['scheduleDisposal'];

		$this->assertSame(expected: 'retained', actual: $transition['from']);
		$this->assertSame(expected: 'scheduled-for-deletion', actual: $transition['to']);
		foreach (self::lifecycle()['transitions'] as $name => $other) {
			$this->assertFalse($other['from'] === 'active' && $other['to'] === 'scheduled-for-deletion', $name);
		}
	}//end testAnActiveDocumentCannotBeScheduledForDisposal()

	/**
	 * Scenario: Pending disposals are counted.
	 *
	 * @return void
	 */
	public function testPendingDisposalsAreCounted(): void {
		$aggregation = RegisterSchema::schema(slug: 'DocumentRetention')['x-openregister-aggregations']['pendingDisposalCount'];
		$this->assertSame(expected: 'count', actual: $aggregation['metric']);

		$records = [];
		foreach (['scheduled-for-deletion', 'scheduled-for-deletion', 'scheduled-for-deletion', 'active', 'active'] as $status) {
			$records[] = ['status' => $status];
		}

		$matching = array_filter(
			$records,
			static fn (array $record): bool => array_diff_assoc($aggregation['filter'], $record) === []
		);
		$this->assertCount(3, $matching);
	}//end testPendingDisposalsAreCounted()

	/**
	 * Scenario: A policy without a document type is refused.
	 *
	 * @return void
	 */
	public function testAPolicyWithoutADocumentTypeIsRefused(): void {
		$policy = ['name' => 'Financial records', 'documentType' => 'financial-record', 'retentionYears' => 7];
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RetentionPolicy', object: $policy));

		unset($policy['documentType']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'RetentionPolicy', object: $policy));
	}//end testAPolicyWithoutADocumentTypeIsRefused()

	/**
	 * Scenario: An administration keeps its own longer policy.
	 *
	 * @return void
	 */
	public function testAnAdministrationKeepsItsOwnLongerPolicy(): void {
		$schema = RegisterSchema::schema(slug: 'RetentionPolicy');
		$this->assertNotContains(needle: 'administrationId', haystack: $schema['required']);

		$organisationWide = ['name' => 'Financial 5 years', 'documentType' => 'financial-record', 'retentionYears' => 5];
		$scoped           = ['name' => 'Financial 10 years', 'documentType' => 'financial-record', 'retentionYears' => 10, 'administrationId' => 'admin-a'];
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RetentionPolicy', object: $organisationWide));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RetentionPolicy', object: $scoped));
	}//end testAnAdministrationKeepsItsOwnLongerPolicy()

	/**
	 * Scenario: The lifecycle names the OpenRegister workflow.
	 *
	 * @return void
	 */
	public function testTheLifecycleNamesTheOpenRegisterWorkflow(): void {
		$this->assertSame(expected: 'openregister:archival-destruction', actual: self::lifecycle()['consumes']);
	}//end testTheLifecycleNamesTheOpenRegisterWorkflow()

	/**
	 * Scenario: A disposal is in the audit trail.
	 *
	 * @return void
	 */
	public function testADisposalIsInTheAuditTrail(): void {
		$schema     = RegisterSchema::schema(slug: 'DocumentRetention');
		$transition = self::lifecycle()['transitions']['executeDisposal'];

		$this->assertSame(expected: 'deleted', actual: $transition['to']);
		$this->assertTrue($schema['x-openregister-audit-trail']['enabled']);
	}//end testADisposalIsInTheAuditTrail()
}//end class
