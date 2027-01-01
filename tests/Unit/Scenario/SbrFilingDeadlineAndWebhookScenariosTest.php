<?php

/**
 * The SBR document type's deadline alert and its webhook outcomes, read from the register fragment.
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
 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * OpenRegister runs the declared calculation and notification; this test evaluates the
 * declared deadline expression on dates and pins the transitions the webhook drives.
 */
final class SbrFilingDeadlineAndWebhookScenariosTest extends TestCase {

	/**
	 * The SBRDocumentType schema from the SBR fragment.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$file     = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-sbr-xbrl-reporting.json';
		$fragment = json_decode((string) file_get_contents($file), true);
		self::assertIsArray($fragment);

		return $fragment['components']['schemas']['SBRDocumentType'];
	}//end schema()

	/**
	 * Evaluate a declared calculation expression against an object's values.
	 *
	 * @param array<string, mixed> $expression The expression node.
	 * @param array<string, mixed> $values     The object's values.
	 *
	 * @return mixed The result.
	 */
	private function evaluate(array $expression, array $values): mixed {
		if (array_key_exists('prop', $expression) === true) {
			return ($values[$expression['prop']] ?? null);
		}

		if (array_key_exists('lit', $expression) === true) {
			return $expression['lit'];
		}

		$operator = array_key_first($expression);
		$operands = array_map(fn (array $operand): mixed => $this->evaluate(expression: $operand, values: $values), $expression[$operator]);

		return match ($operator) {
			'and' => !in_array(false, $operands, true),
			'ne'  => $operands[0] !== $operands[1],
			'gte' => $operands[0] !== null && $operands[0] >= $operands[1],
			'lte' => $operands[0] !== null && $operands[0] <= $operands[1],
			default => self::fail(message: 'Unknown operator ' . $operator),
		};
	}//end evaluate()

	/**
	 * Whether the declared `deadlineApproaching` calculation is true for a filing today.
	 *
	 * @param string $today    The date today.
	 * @param string $deadline The filing deadline.
	 * @param string $status   The document type's status.
	 *
	 * @return bool Whether the alert window applies.
	 */
	private function approaching(string $today, string $deadline, string $status): bool {
		$days   = (int) ((strtotime($deadline) - strtotime($today)) / 86400);
		$values = ['status' => $status, 'daysUntilFilingDeadline' => $days];

		return $this->evaluate(expression: $this->schema()['x-openregister-calculations']['deadlineApproaching']['expression'], values: $values) === true;
	}//end approaching()

	/**
	 * The alert applies from 30 days before the deadline, up to and including the deadline day.
	 *
	 * @return void
	 */
	public function testTheDeadlineAlertFiresThirtyDaysBeforeTheDeadline(): void {
		self::assertTrue($this->approaching(today: '2026-05-01', deadline: '2026-05-31', status: 'draft'));
		self::assertTrue($this->approaching(today: '2026-05-31', deadline: '2026-05-31', status: 'draft'));
		self::assertFalse($this->approaching(today: '2026-04-30', deadline: '2026-05-31', status: 'draft'));
	}//end testTheDeadlineAlertFiresThirtyDaysBeforeTheDeadline()

	/**
	 * Once the deadline has passed, or the filing is already submitted or approved, no alert applies.
	 *
	 * @return void
	 */
	public function testNoAlertAfterTheDeadlineOrOnceTheFilingIsHandedIn(): void {
		self::assertFalse($this->approaching(today: '2026-06-01', deadline: '2026-05-31', status: 'draft'));
		self::assertFalse($this->approaching(today: '2026-05-10', deadline: '2026-05-31', status: 'submitted'));
		self::assertFalse($this->approaching(today: '2026-05-10', deadline: '2026-05-31', status: 'approved'));
	}//end testNoAlertAfterTheDeadlineOrOnceTheFilingIsHandedIn()

	/**
	 * The scheduled notification reads that calculation daily and names the type, the deadline and its managers.
	 *
	 * @return void
	 */
	public function testTheDeadlineNotificationIsScheduledOnTheCalculationAndNamesTheDeadline(): void {
		$schema       = $this->schema();
		$notification = $schema['x-openregister-notifications']['filingDeadlineApproaching'];

		self::assertSame('scheduled', $notification['trigger']['type']);
		self::assertSame(86400, $notification['trigger']['intervalSec']);
		self::assertSame(['deadlineApproaching' => true], $notification['trigger']['filter']);
		self::assertArrayHasKey('deadlineApproaching', $schema['x-openregister-calculations']);
		self::assertStringContainsString('{{name}}', $notification['subject']['en']);
		self::assertStringContainsString('{{filingDeadline}}', $notification['subject']['en']);
		self::assertStringContainsString('{{filingDeadline}}', $notification['subject']['nl']);
	}//end testTheDeadlineNotificationIsScheduledOnTheCalculationAndNamesTheDeadline()

	/**
	 * The webhook's outcomes are the approve and reject transitions out of submitted, and the type is audited.
	 *
	 * @return void
	 */
	public function testTheWebhookOutcomesMoveASubmittedDocumentAndAreAudited(): void {
		$schema      = $this->schema();
		$transitions = $schema['x-openregister-lifecycle']['transitions'];

		self::assertSame(['submitted', 'approved'], [$transitions['approve']['from'], $transitions['approve']['to']]);
		self::assertSame(['submitted', 'rejected'], [$transitions['reject']['from'], $transitions['reject']['to']]);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);
	}//end testTheWebhookOutcomesMoveASubmittedDocumentAndAreAudited()
}//end class
