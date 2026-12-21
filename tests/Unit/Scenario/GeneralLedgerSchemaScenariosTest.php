<?php

/**
 * Scenario tests for the GLLine schema scenarios of bookkeeping-general-ledger.
 *
 * Each test validates a line the way OpenRegister does on save, against the
 * merged register schema.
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
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * A GLLine is a non-negative amount; a draft line may carry any periodId.
 */
final class GeneralLedgerSchemaScenariosTest extends TestCase {

	/**
	 * A valid draft GLLine payload.
	 *
	 * @param array<string,mixed> $override Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private function line(array $override=[]): array {
		return array_merge(
			[
				'transactionId' => '11111111-1111-4111-8111-111111111111',
				'lineNumber'    => 1,
				'accountNumber' => '4100',
				'side'          => 'debit',
				'amount'        => 100,
				'currency'      => 'EUR',
			],
			$override
		);
	}//end line()

	/**
	 * Scenario: Negative amounts are rejected.
	 *
	 * @return void
	 */
	public function testNegativeAmountsAreRejected(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line()));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line(['amount' => 0])));

		$errors = RegisterSchema::errors(slug: 'GLLine', object: $this->line(['amount' => -100]));
		$this->assertNotSame(expected: [], actual: $errors);
		$this->assertArrayHasKey(key: '/amount', array: $errors);
	}//end testNegativeAmountsAreRejected()

	/**
	 * Scenario: Draft line with mismatched periodId is accepted.
	 *
	 * @return void
	 */
	public function testDraftLineWithMismatchedPeriodIdIsAccepted(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line(['periodId' => '2026-Q2'])));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line()));
	}//end testDraftLineWithMismatchedPeriodIdIsAccepted()

	/**
	 * Scenario: Draft lines accept any periodId (or none).
	 *
	 * @return void
	 */
	public function testDraftLinesAcceptAnyPeriodIdOrNone(): void {
		foreach (['2026-Q1', '2026-Q2', '2025-Q4', null] as $periodId) {
			$this->assertSame(
				expected: [],
				actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line(['periodId' => $periodId])),
				message: 'periodId ' . var_export($periodId, true)
			);
		}

		$this->assertNotContains(needle: 'periodId', haystack: RegisterSchema::schema(slug: 'GLLine')['required']);
	}//end testDraftLinesAcceptAnyPeriodIdOrNone()
}//end class
