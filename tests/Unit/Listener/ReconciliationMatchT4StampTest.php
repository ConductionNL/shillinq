<?php

/**
 * The T4 stamp a confirmed match receives, asserted per scenario of the
 * bookkeeping-reconciliation-reports spec (REQ-REC-005, REQ-REC-010).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\ReconciliationMatchToReportListener;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A confirmed T2 match leaves the stored match carrying its T4 session,
 * algorithm and score.
 */
#[CoversClass(ReconciliationMatchToReportListener::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class ReconciliationMatchT4StampTest extends TestCase {

	/**
	 * Hand a match to the listener and return what it saved.
	 *
	 * @param array<string,mixed> $match The T2 match.
	 *
	 * @return array<int,array<string,mixed>> The saved objects.
	 */
	private function handle(array $match): array {
		$saved = [];
		$store = new InMemoryObjectServiceStub(
			data: [
				'BankStatementLine'  => [['id' => 'line-042', 'statementId' => 'st-1']],
				'BankStatement'      => [['id' => 'st-1', 'bankAccountIban' => 'NL01BANK0123456789', 'periodEnd' => '2026-05-31']],
				'BankReconciliation' => [
					[
						'id'                 => 'rec-1',
						'bankAccountId'      => 'NL01BANK0123456789',
						'statementPeriodEnd' => '2026-05-31',
						'reconciliationStatus' => 'in-progress',
					],
				],
			],
			saveSink: $saved
		);
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$event = new MatchConfirmedEvent(match: $match);

		(new ReconciliationMatchToReportListener(appConfig: $appConfig, logger: new NullLogger(), objectService: $store))->handle(event: $event);

		return $saved;
	}//end handle()

	/**
	 * An automatic T2 match is stamped as an exact match with its score and its open session.
	 *
	 * Scenarios: Automatic match records exact-match algorithm; T2 match event creates T4 reconciliation match.
	 *
	 * @return void
	 */
	public function testAnAutomaticMatchIsStampedExactWithItsScoreAndSession(): void {
		$saved = $this->handle(
			match: [
				'id'                  => 'm-1',
				'status'              => 'confirmed',
				'matchType'           => 'gl-transaction',
				'matchedObjectId'     => 'tx-001',
				'bankStatementLineId' => 'line-042',
				'confidence'          => 'auto',
				'confidenceScore'     => 1.0,
			]
		);

		self::assertCount(expectedCount: 1, haystack: $saved);
		$stored = $saved[0]['object'];
		self::assertSame(expected: 'exact', actual: $stored['matchAlgorithm']);
		self::assertSame(expected: 1.0, actual: $stored['confidenceScoreT4']);
		self::assertSame(expected: 'rec-1', actual: $stored['reconId']);
		self::assertSame(expected: 'tx-001', actual: $stored['glTransactionId']);
		self::assertSame(expected: 'line-042', actual: $stored['bankLineId']);
	}//end testAnAutomaticMatchIsStampedExactWithItsScoreAndSession()

	/**
	 * A manual T2 match is stamped manual, never exact.
	 *
	 * Scenario: Operator manually matches GL transaction to bank line (algorithm half).
	 *
	 * @return void
	 */
	public function testAManualMatchIsStampedManual(): void {
		$saved = $this->handle(
			match: [
				'id'                  => 'm-2',
				'status'              => 'confirmed',
				'matchType'           => 'gl-transaction',
				'matchedObjectId'     => 'tx-001',
				'bankStatementLineId' => 'line-042',
				'confidence'          => 'manual',
			]
		);

		self::assertCount(expectedCount: 1, haystack: $saved);
		self::assertSame(expected: 'manual', actual: $saved[0]['object']['matchAlgorithm']);
	}//end testAManualMatchIsStampedManual()

	/**
	 * A match that is not yet confirmed is left unstamped.
	 *
	 * @return void
	 */
	public function testAProposedMatchIsNotStamped(): void {
		$saved = $this->handle(
			match: ['id' => 'm-3', 'status' => 'proposed', 'matchType' => 'gl-transaction', 'matchedObjectId' => 'tx-001']
		);

		self::assertSame(expected: [], actual: $saved);
	}//end testAProposedMatchIsNotStamped()
}//end class

/**
 * An OpenRegister object event for a ReconciliationMatch.
 */
final class MatchConfirmedEvent extends Event {

	/**
	 * Build the event.
	 *
	 * @param array<string,mixed> $match The match the event carries.
	 */
	public function __construct(private readonly array $match) {
		parent::__construct();
	}//end __construct()

	/**
	 * The match.
	 *
	 * @return array<string,mixed>
	 */
	public function getObject(): array {
		return $this->match;
	}//end getObject()

	/**
	 * The schema slug of the match.
	 *
	 * @return string
	 */
	public function getSchema(): string {
		return 'ReconciliationMatch';
	}//end getSchema()
}//end class
