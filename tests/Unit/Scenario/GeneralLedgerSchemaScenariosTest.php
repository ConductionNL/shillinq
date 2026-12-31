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

	/**
	 * Scenario: AP sub-ledger reference is accepted in T1.
	 *
	 * @return void
	 */
	public function testASubLedgerReferenceThatResolvesToNothingIsAccepted(): void {
		$this->assertSame(
			expected: [],
			actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line(['subLedgerType' => 'ap', 'subLedgerRef' => 'INV-2026-0001']))
		);

		$reference = RegisterSchema::schema(slug: 'GLLine')['properties']['subLedgerRef'];
		$this->assertSame(expected: 'string', actual: $reference['type']);
		$this->assertArrayNotHasKey(key: '$ref', array: $reference);
	}//end testASubLedgerReferenceThatResolvesToNothingIsAccepted()

	/**
	 * Scenario: Asset repair GL link is recorded.
	 *
	 * @return void
	 */
	public function testAnAssetRepairPostsOnItsCompletionDateWithAReceivableLink(): void {
		$this->assertSame(
			expected: [],
			actual: RegisterSchema::errors(slug: 'GLLine', object: $this->line(['subLedgerType' => 'ar', 'subLedgerRef' => 'repair-2026-0042']))
		);

		$transaction = [
			'transactionNumber' => 'GL-2026-0042',
			'postingDate'       => '2026-02-15',
			'periodId'          => '2026-02',
			'currency'          => 'EUR',
			'description'       => 'Asset repair completed',
			'state'             => 'draft',
			'administrationId'  => '11111111-1111-4111-8111-111111111111',
		];
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLTransaction', object: $transaction));
	}//end testAnAssetRepairPostsOnItsCompletionDateWithAReceivableLink()

	/**
	 * A draft GLTransaction with the required fields and no lines.
	 *
	 * @return array<string,mixed>
	 */
	private function draftTransaction(): array {
		return [
			'transactionNumber' => 'TX-2026-0001',
			'postingDate'       => '2026-02-01',
			'periodId'          => '2026-02',
			'currency'          => 'EUR',
			'description'       => 'Draft without lines',
			'state'             => 'draft',
			'administrationId'  => '11111111-1111-4111-8111-111111111111',
		];
	}//end draftTransaction()

	/**
	 * Scenario: A draft posting can be created without lines.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-a-draft-posting-can-be-created-without-lines
	 *
	 * @return void
	 */
	public function testADraftPostingCanBeCreatedWithoutLines(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'GLTransaction', object: $this->draftTransaction()));

		$schema = RegisterSchema::schema(slug: 'GLTransaction');
		$this->assertNotContains(needle: 'lines', haystack: $schema['required']);

		$withoutPeriod = $this->draftTransaction();
		unset($withoutPeriod['periodId']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'GLTransaction', object: $withoutPeriod));
	}//end testADraftPostingCanBeCreatedWithoutLines()

	/**
	 * Scenario: Reversing requires a compensating posting (drift pinned).
	 *
	 * The reverse transition is the only way to reversed and declares no guard
	 * that looks for the compensating posting; its description says one must exist.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-reversing-requires-a-compensating-posting
	 *
	 * @return void
	 */
	public function testTheReverseTransitionDeclaresNoGuardForTheCompensatingPosting(): void {
		$transitions = RegisterSchema::schema(slug: 'GLTransaction')['x-openregister-lifecycle']['transitions'];
		$intoReversed = array_keys(array_filter($transitions, static fn (array $transition): bool => $transition['to'] === 'reversed'));

		$this->assertSame(expected: ['reverse'], actual: $intoReversed);
		$this->assertSame(expected: 'posted', actual: $transitions['reverse']['from']);
		$this->assertArrayNotHasKey(key: 'requires', array: $transitions['reverse']);
		$this->assertArrayNotHasKey(key: 'preconditions', array: $transitions['reverse']);
		$this->assertStringContainsString(needle: 'compensating GLTransaction', haystack: $transitions['reverse']['description']);
	}//end testTheReverseTransitionDeclaresNoGuardForTheCompensatingPosting()
}//end class
