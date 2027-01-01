<?php

/**
 * Unit tests for the published state of the BalanceSheet schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-financial-statements/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The merged BalanceSheet schema keeps every state its lifecycle names and declares that a published sheet refuses edits.
 */
final class BalanceSheetPublishedStateTest extends TestCase {

	/**
	 * A balance sheet that satisfies the schema, with the given status.
	 *
	 * @param string $status The status value.
	 *
	 * @return array<string, mixed>
	 */
	private static function sheet(string $status): array {
		return [
			'reportId'    => 'report-1',
			'balanceDate' => '2026-12-31',
			'currency'    => 'EUR',
			'status'      => $status,
			'rubrieken'   => [['rubrieckCode' => 'B.II', 'rubrieckLabel' => 'Materiele vaste activa', 'currentYear' => 100]],
		];
	}//end sheet()

	/**
	 * Scenario: A balance sheet can be published.
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md#req-fs-003-balancesheet--trialbalance--consolidatedreport-shall-declare-a-lifecycle-draft--final--published
	 *
	 * @return void
	 */
	public function testEveryLifecycleStateIsAStatusTheSchemaAccepts(): void {
		$schema = RegisterSchema::schema('BalanceSheet');

		$states = array_keys($schema['x-openregister-lifecycle']['states']);
		self::assertSame(['draft', 'final', 'published', 'archived'], $states);
		foreach ($states as $state) {
			self::assertSame([], RegisterSchema::errors('BalanceSheet', self::sheet($state)), 'status ' . $state);
		}

		self::assertNotSame([], RegisterSchema::errors('BalanceSheet', self::sheet('unknown')));
	}//end testEveryLifecycleStateIsAStatusTheSchemaAccepts()

	/**
	 * Scenario: A balance sheet can be published.
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md#req-fs-003-balancesheet--trialbalance--consolidatedreport-shall-declare-a-lifecycle-draft--final--published
	 *
	 * @return void
	 */
	public function testAFinalSheetIsPublishedByTheControllerTransition(): void {
		$schema = RegisterSchema::schema('BalanceSheet');

		$publish = $schema['x-openregister-lifecycle']['transitions']['publish'];
		self::assertSame('final', $publish['from']);
		self::assertSame('published', $publish['to']);
		self::assertSame('published', $schema['x-openregister-lifecycle']['transitions']['archive']['from']);
		self::assertContains('shillinq_controller', $schema['authorization']['update']);
	}//end testAFinalSheetIsPublishedByTheControllerTransition()

	/**
	 * Scenario: Published balance sheet is immutable.
	 *
	 * Every field of the sheet is named in the refusal, so a field added later cannot escape it unnoticed.
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md#req-fs-003-balancesheet--trialbalance--consolidatedreport-shall-declare-a-lifecycle-draft--final--published
	 *
	 * @return void
	 */
	public function testAPublishedSheetRefusesAnyFieldChange(): void {
		$schema = RegisterSchema::schema('BalanceSheet');

		$rule = $schema['x-openregister-lifecycle']['validations']['onUpdate']['publishedIsImmutable'];
		self::assertSame('immutable published statement', $rule['message']);
		self::assertStringStartsWith("@current.status == 'published' AND", $rule['condition']);

		foreach (array_keys($schema['properties']) as $field) {
			self::assertStringContainsString('CHANGED(' . $field . ')', $rule['condition'], 'field ' . $field);
		}

		self::assertStringContainsString("@proposed.status != 'archived'", $rule['condition']);
	}//end testAPublishedSheetRefusesAnyFieldChange()

	/**
	 * The refusal is declared where OpenRegister enforces it: an update-time x-openregister-validations
	 * rule that reads the prior status and compares every field before and after the write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/balance-sheet-published-state/specs/bookkeeping-financial-statements/spec.md#scenario-published-balance-sheet-is-immutable
	 */
	public function testThePublishedRefusalIsAnEnforcedUpdateValidation(): void {
		$schema = RegisterSchema::schema('BalanceSheet');
		$rule   = $schema['x-openregister-validations']['publishedIsImmutable'];

		self::assertSame('update', $rule['on']);
		self::assertTrue($rule['requiresPrior']);
		self::assertSame('refuse', $rule['severity']);
		self::assertSame('immutable published statement', $rule['message']['en']);
		self::assertSame(['==' => [['var' => '$before.status'], 'published']], $rule['condition']['and'][0]);

		$compared = json_encode($rule['condition']['and'][1]);
		foreach (array_keys($schema['properties']) as $field) {
			self::assertStringContainsString('"$before.' . $field . '"', $compared, 'field ' . $field);
			self::assertStringContainsString('"$after.' . $field . '"', $compared, 'field ' . $field);
		}

		self::assertStringContainsString('"archived"', $compared);
	}//end testThePublishedRefusalIsAnEnforcedUpdateValidation()
}//end class
