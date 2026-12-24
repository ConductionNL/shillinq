<?php

/**
 * Prepaid drawdown from approved time entries (REQ-RETN-015).
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

use OCA\Shillinq\Service\Retainer\EntryChange;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRules;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRuleSource;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownWriter;
use OCA\Shillinq\Service\Retainer\PrepaidPoolMatcher;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Rules from the fragment, the match order and the writer's idempotence.
 */
final class PrepaidDrawdownTest extends TestCase {

	/**
	 * The shipped fragment's rules.
	 *
	 * @return PrepaidDrawdownRules The rules.
	 */
	private static function rules(): PrepaidDrawdownRules {
		$rules = (new PrepaidDrawdownRuleSource())->forSchema(schema: 'TimeEntry');
		self::assertNotNull($rules);
		return $rules;
	}//end rules()

	/**
	 * An active prepaid pool.
	 *
	 * @param string               $id    The pool id.
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed> The pool.
	 */
	private static function pool(string $id, array $extra=[]): array {
		return $extra + ['id' => $id, 'poolKind' => 'prepaid', 'status' => 'active', 'clientId' => 'client-1', 'administrationId' => 'adm-1'];
	}//end pool()

	/**
	 * An approved entry.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private static function entry(array $extra=[]): array {
		return $extra + ['approvalState' => 'approved', 'hours' => 2.5, 'date' => '2026-12-21', 'projectId' => 'proj-1', 'description' => 'Support'];
	}//end entry()

	public function testTheFragmentDeclaresTheTimeEntrySource(): void {
		$rules = self::rules();
		self::assertSame('humaniq', $rules->app);
		self::assertSame(['approvalState' => 'approved'], $rules->when);
		self::assertSame(['projectId', 'clientId'], array_column($rules->match, 'poolField'));
		self::assertNull((new PrepaidDrawdownRuleSource())->forSchema(schema: 'Expense'));
		self::assertNull((new PrepaidDrawdownRuleSource())->forSchema(schema: 'TimeEntry', path: '/nonexistent.json'));
	}//end testTheFragmentDeclaresTheTimeEntrySource()

	public function testOnlyAnApprovedEntryWithHoursCounts(): void {
		$rules = self::rules();
		self::assertTrue($rules->counts(entry: self::entry()));
		self::assertFalse($rules->counts(entry: self::entry(['approvalState' => 'submitted'])));
		self::assertFalse($rules->counts(entry: self::entry(['hours' => 0])));
	}//end testOnlyAnApprovedEntryWithHoursCounts()

	public function testTheProjectPoolWinsOverTheClientPool(): void {
		$pools = [self::pool('client-pool'), self::pool('project-pool', ['projectId' => 'proj-1'])];
		$entry = self::entry(['domainObjectType' => 'pipelinq:client', 'domainObjectRef' => 'client-1']);

		self::assertSame('project-pool', (new PrepaidPoolMatcher())->match(change: new EntryChange(rules: self::rules(), entryId: 'te', entry: $entry), pools: $pools)['pool']['id']);
	}//end testTheProjectPoolWinsOverTheClientPool()

	public function testAClientEntryDrawsFromTheClientsSinglePool(): void {
		$pools = [self::pool('client-pool'), self::pool('closed', ['status' => 'closed']), self::pool('periodic', ['poolKind' => 'periodic'])];
		$entry = self::entry(['projectId' => '', 'domainObjectType' => 'pipelinq:client', 'domainObjectRef' => 'client-1']);

		self::assertSame('client-pool', (new PrepaidPoolMatcher())->match(change: new EntryChange(rules: self::rules(), entryId: 'te', entry: $entry), pools: $pools)['pool']['id']);

		$otherType = ['domainObjectType' => 'dossiq:case'] + $entry;
		self::assertNull((new PrepaidPoolMatcher())->match(change: new EntryChange(rules: self::rules(), entryId: 'te', entry: $otherType), pools: $pools)['pool']);
	}//end testAClientEntryDrawsFromTheClientsSinglePool()

	public function testTwoCandidatesDrawNothing(): void {
		$pools   = [self::pool('a', ['projectId' => 'proj-1']), self::pool('b', ['projectId' => 'proj-1']), self::pool('c')];
		$entry   = self::entry(['domainObjectType' => 'pipelinq:client', 'domainObjectRef' => 'client-1']);
		$outcome = (new PrepaidPoolMatcher())->match(change: new EntryChange(rules: self::rules(), entryId: 'te', entry: $entry), pools: $pools);

		self::assertNull($outcome['pool']);
		self::assertStringContainsString('2 active prepaid pools share projectId', $outcome['reason']);
	}//end testTwoCandidatesDrawNothing()

	public function testNoPoolDrawsNothing(): void {
		$outcome = (new PrepaidPoolMatcher())->match(change: new EntryChange(rules: self::rules(), entryId: 'te', entry: self::entry()), pools: []);
		self::assertNull($outcome['pool']);
		self::assertSame('no active prepaid pool matches', $outcome['reason']);
	}//end testNoPoolDrawsNothing()

	public function testAnApprovedEntryDrawsDownOnceAndUnapprovingGivesItBack(): void {
		$store  = new InMemoryRetainerStore(pools: [self::pool('pool-1', ['projectId' => 'proj-1'])]);
		$writer = $this->writer(store: $store);

		self::assertSame('drawn', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: self::entry())));
		$drawdowns = $store->rows('RetainerDrawdown');
		self::assertCount(1, $drawdowns);
		self::assertSame(
			['poolId' => 'pool-1', 'timeEntryId' => 'te-1', 'drawdownDate' => '2026-12-21', 'hoursOrAmount' => 2.5, 'administrationId' => 'adm-1', 'status' => 'materialized'],
			array_intersect_key($drawdowns[0], array_flip(['poolId', 'timeEntryId', 'drawdownDate', 'hoursOrAmount', 'administrationId', 'status']))
		);
		self::assertSame(['pool-1'], $store->savedPools, 'the pool is saved again so its balance moves');

		self::assertSame('kept', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: self::entry())));
		self::assertCount(1, $store->rows('RetainerDrawdown'));

		self::assertSame('reversed', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: self::entry(['approvalState' => 'submitted']))));
		$reversed = $store->rows('RetainerDrawdown')[0];
		self::assertSame('reversed', $reversed['status']);
		self::assertSame('time entry no longer approved', $reversed['reversalReason']);

		self::assertSame('none', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: null)));
		self::assertSame('drawn', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: self::entry())));
		self::assertSame('reversed', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: null)));
		self::assertSame('time entry deleted', $store->rows('RetainerDrawdown')[1]['reversalReason']);
	}//end testAnApprovedEntryDrawsDownOnceAndUnapprovingGivesItBack()

	public function testAnUnmatchedOrIdlessEntryWritesNothing(): void {
		$store  = new InMemoryRetainerStore(pools: []);
		$writer = $this->writer(store: $store);

		self::assertSame('unmatched', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-1', entry: self::entry())));
		self::assertSame('none', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: '', entry: self::entry())));
		self::assertSame('none', $writer->sync(change: new EntryChange(rules: self::rules(), entryId: 'te-2', entry: self::entry(['approvalState' => 'draft']))));
		self::assertSame([], $store->rows('RetainerDrawdown'));
	}//end testAnUnmatchedOrIdlessEntryWritesNothing()

	/**
	 * A writer over an in-memory store.
	 *
	 * @param InMemoryRetainerStore $store The store.
	 *
	 * @return PrepaidDrawdownWriter The writer.
	 */
	private function writer(InMemoryRetainerStore $store): PrepaidDrawdownWriter {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);
		return new PrepaidDrawdownWriter(objectService: new DuckObjectServiceAdapter($store), appConfig: $config, logger: new NullLogger(), matcher: new PrepaidPoolMatcher());
	}//end writer()
}//end class
