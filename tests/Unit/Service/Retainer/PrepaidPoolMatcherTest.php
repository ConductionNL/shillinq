<?php

/**
 * Prepaid Pool Matcher Test
 *
 * Unit tests for the matching of an entry to a prepaid pool.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

use OCA\Shillinq\Service\Retainer\EntryChange;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRules;
use OCA\Shillinq\Service\Retainer\PrepaidPoolMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An entry draws down one active prepaid pool, matched by the first rule that finds pools, and never by a guess.
 *
 * @spec openspec/specs/retainer-billing-management/spec.md
 */
#[CoversClass(PrepaidPoolMatcher::class)]
#[UsesClass(EntryChange::class)]
#[UsesClass(PrepaidDrawdownRules::class)]
class PrepaidPoolMatcherTest extends TestCase {

	/**
	 * The change of an entry under the given match rules.
	 *
	 * @param array<string, mixed>             $entry The time entry.
	 * @param array<int, array<string, mixed>> $match The match rules, in order.
	 *
	 * @return EntryChange
	 */
	private function change(array $entry, array $match): EntryChange {
		$rules = new PrepaidDrawdownRules(schema: 'TimeEntry', app: 'shillinq', when: [], hoursField: 'hours', dateField: 'date', match: $match);

		return new EntryChange(rules: $rules, entryId: 'e-1', entry: $entry);
	}//end change()

	/**
	 * A pool of the given kind, status and field values.
	 *
	 * @param string               $id     The pool id.
	 * @param array<string, mixed> $fields The pool fields.
	 * @param string               $kind   The pool kind.
	 * @param string               $status The pool status.
	 *
	 * @return array<string, mixed>
	 */
	private function pool(string $id, array $fields, string $kind='prepaid', string $status='active'): array {
		return ['id' => $id, 'poolKind' => $kind, 'status' => $status] + $fields;
	}//end pool()

	/**
	 * One active prepaid pool with the entry's key is the match.
	 *
	 * @return void
	 */
	public function testSingleActivePrepaidPoolMatches(): void {
		$change = $this->change(entry: ['contractId' => 'c-1'], match: [['entryField' => 'contractId', 'poolField' => 'contractId']]);
		$pools  = [$this->pool(id: 'p-1', fields: ['contractId' => 'c-1']), $this->pool(id: 'p-2', fields: ['contractId' => 'c-2'])];

		$result = (new PrepaidPoolMatcher())->match(change: $change, pools: $pools);

		self::assertSame(expected: 'p-1', actual: $result['pool']['id']);
		self::assertSame(expected: 'matched on contractId c-1', actual: $result['reason']);
	}//end testSingleActivePrepaidPoolMatches()

	/**
	 * Pools of another kind or that are not active are never candidates.
	 *
	 * @return void
	 */
	public function testOnlyActivePrepaidPoolsAreCandidates(): void {
		$change = $this->change(entry: ['contractId' => 'c-1'], match: [['entryField' => 'contractId', 'poolField' => 'contractId']]);
		$pools  = [
			$this->pool(id: 'retainer', fields: ['contractId' => 'c-1'], kind: 'retainer'),
			$this->pool(id: 'closed', fields: ['contractId' => 'c-1'], status: 'closed'),
		];

		$result = (new PrepaidPoolMatcher())->match(change: $change, pools: $pools);

		self::assertNull(actual: $result['pool']);
		self::assertSame(expected: 'no active prepaid pool matches', actual: $result['reason']);
	}//end testOnlyActivePrepaidPoolsAreCandidates()

	/**
	 * Two pools that share the key are not guessed between, and the reason counts them.
	 *
	 * @return void
	 */
	public function testSeveralPoolsOnTheSameKeyAreNotGuessed(): void {
		$change = $this->change(entry: ['contractId' => 'c-1'], match: [['entryField' => 'contractId', 'poolField' => 'contractId']]);
		$pools  = [$this->pool(id: 'p-1', fields: ['contractId' => 'c-1']), $this->pool(id: 'p-2', fields: ['contractId' => 'c-1'])];

		$result = (new PrepaidPoolMatcher())->match(change: $change, pools: $pools);

		self::assertNull(actual: $result['pool']);
		self::assertSame(expected: '2 active prepaid pools share contractId c-1', actual: $result['reason']);
	}//end testSeveralPoolsOnTheSameKeyAreNotGuessed()

	/**
	 * The first rule that finds pools decides, even when a later rule would find another.
	 *
	 * @return void
	 */
	public function testFirstRuleThatFindsPoolsDecides(): void {
		$change = $this->change(
			entry: ['contractId' => 'c-1', 'clientId' => 'k-1'],
			match: [
				['entryField' => 'contractId', 'poolField' => 'contractId'],
				['entryField' => 'clientId', 'poolField' => 'clientId'],
			]
		);
		$pools  = [$this->pool(id: 'by-client', fields: ['clientId' => 'k-1']), $this->pool(id: 'by-contract', fields: ['contractId' => 'c-1'])];

		self::assertSame(expected: 'by-contract', actual: (new PrepaidPoolMatcher())->match(change: $change, pools: $pools)['pool']['id']);

		$onlyClient = [$this->pool(id: 'by-client', fields: ['clientId' => 'k-1'])];
		self::assertSame(expected: 'matched on clientId k-1', actual: (new PrepaidPoolMatcher())->match(change: $change, pools: $onlyClient)['reason']);
	}//end testFirstRuleThatFindsPoolsDecides()

	/**
	 * An entry without the rule's field gives no key, so the rule is skipped.
	 *
	 * @return void
	 */
	public function testRuleWithoutTheEntryFieldGivesNoKey(): void {
		$change = $this->change(
			entry: ['clientId' => ' k-1 '],
			match: [['entryField' => 'contractId', 'poolField' => 'contractId'], ['entryField' => 'clientId', 'poolField' => 'clientId']]
		);

		self::assertSame(expected: [['clientId', 'k-1']], actual: (new PrepaidPoolMatcher())->keys(change: $change));
	}//end testRuleWithoutTheEntryFieldGivesNoKey()

	/**
	 * A rule with a type field applies only to the record types it names.
	 *
	 * @return void
	 */
	public function testRuleWithATypeFieldAppliesOnlyToItsTypes(): void {
		$rule   = ['entryField' => 'contractId', 'poolField' => 'contractId', 'typeField' => 'kind', 'types' => ['support', 'project']];
		$fits   = $this->change(entry: ['contractId' => 'c-1', 'kind' => 'support'], match: [$rule]);
		$misses = $this->change(entry: ['contractId' => 'c-1', 'kind' => 'travel'], match: [$rule]);

		self::assertSame(expected: [['contractId', 'c-1']], actual: (new PrepaidPoolMatcher())->keys(change: $fits));
		self::assertSame(expected: [], actual: (new PrepaidPoolMatcher())->keys(change: $misses));
	}//end testRuleWithATypeFieldAppliesOnlyToItsTypes()
}//end class
