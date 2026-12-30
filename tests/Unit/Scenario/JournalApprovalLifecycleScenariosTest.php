<?php

/**
 * Scenario tests for the JournalEntry approval lifecycle declared in the register.
 *
 * The lifecycle is configuration, so the scenarios are proven against the real
 * merged register schema: which transition holds the entry back, and which one
 * materialises the GL transaction.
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
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves a journal entry waits in `pending` without a GL transaction until the approving `post`.
 */
class JournalApprovalLifecycleScenariosTest extends TestCase {

	/**
	 * The JournalEntry lifecycle as the register declares it.
	 *
	 * @return array<string,mixed>
	 */
	private function lifecycle(): array {
		return RegisterSchema::schema(slug: 'JournalEntry')['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * Scenario: an above-threshold journal blocks until an approver acts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#scenario-above-threshold-journal-blocks-until-approver-acts
	 */
	public function testAJournalWaitsInPendingWithoutAGlTransactionUntilItIsPosted(): void {
		$transitions = $this->lifecycle()['transitions'];

		$this->assertSame(expected: 'draft', actual: $transitions['submit']['from']);
		$this->assertSame(expected: 'pending', actual: $transitions['submit']['to']);
		$this->assertArrayNotHasKey(key: 'actions', array: $transitions['submit'], message: 'Submitting must not materialise a GL transaction');

		$this->assertSame(expected: 'pending', actual: $transitions['post']['from']);
		$this->assertSame(expected: 'posted', actual: $transitions['post']['to']);
		$this->assertNotEmpty(actual: $transitions['post']['requires']);

		$actions = array_column(array: $transitions['post']['actions'], column_key: 'action');
		$this->assertSame(expected: [MaterialiseGlTransactionAction::class], actual: $actions);

		$this->assertSame(expected: 'draft', actual: $transitions['reject']['to']);
	}//end testAJournalWaitsInPendingWithoutAGlTransactionUntilItIsPosted()
}//end class
