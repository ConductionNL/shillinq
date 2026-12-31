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
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A confirmed T2 match leaves the stored match carrying its T4 session,
 * algorithm and score.
 */
#[CoversClass(ReconciliationMatchToReportListener::class)]
final class ReconciliationMatchT4StampTest extends TestCase {

	/**
	 * Confirm a match through the listener and return the one object it saved.
	 *
	 * @param array<string,mixed> $match The confirmed T2 match.
	 *
	 * @return array<string,mixed> The saved match.
	 */
	private function confirm(array $match): array {
		$saved = [];
		$store = new InMemoryObjectServiceStub(
			[
				'BankStatementLine' => [['id' => 'line-042', 'statementId' => 'st-1']],
				'BankStatement' => [['id' => 'st-1', 'bankAccountIban' => 'NL01BANK0123456789', 'periodEnd' => '2026-05-31']],
				'BankReconciliation' => [['id' => 'rec-1', 'bankAccountId' => 'NL01BANK0123456789', 'statementPeriodEnd' => '2026-05-31', 'reconciliationStatus' => 'in-progress']],
			],
			$saved
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$event = new class($match) extends Event {
			public function __construct(private array $match) {
				parent::__construct();
			}

			public function getObject(): mixed {
				return $this->match;
			}

			public function getSchema(): mixed {
				return 'ReconciliationMatch';
			}
		};

		(new ReconciliationMatchToReportListener($appConfig, new NullLogger(), $store))->handle($event);

		self::assertCount(1, $saved);
		return $saved[0]['object'];
	}//end confirm()

	/**
	 * An automatic T2 match is stamped as an exact match with its score and its open session.
	 *
	 * Scenarios: Automatic match records exact-match algorithm; T2 match event creates T4 reconciliation match.
	 *
	 * @return void
	 */
	public function testAnAutomaticMatchIsStampedExactWithItsScoreAndSession(): void {
		$stored = $this->confirm(
			[
				'id'                  => 'm-1',
				'status'              => 'confirmed',
				'matchType'           => 'gl-transaction',
				'matchedObjectId'     => 'tx-001',
				'bankStatementLineId' => 'line-042',
				'confidence'          => 'auto',
				'confidenceScore'     => 1.0,
			]
		);

		self::assertSame('exact', $stored['matchAlgorithm']);
		self::assertSame(1.0, $stored['confidenceScoreT4']);
		self::assertSame('rec-1', $stored['reconId']);
		self::assertSame('tx-001', $stored['glTransactionId']);
		self::assertSame('line-042', $stored['bankLineId']);
	}//end testAnAutomaticMatchIsStampedExactWithItsScoreAndSession()

	/**
	 * A manual T2 match is stamped manual, never exact.
	 *
	 * Scenario: Operator manually matches GL transaction to bank line (algorithm half).
	 *
	 * @return void
	 */
	public function testAManualMatchIsStampedManual(): void {
		$stored = $this->confirm(
			[
				'id'                  => 'm-2',
				'status'              => 'confirmed',
				'matchType'           => 'gl-transaction',
				'matchedObjectId'     => 'tx-001',
				'bankStatementLineId' => 'line-042',
				'confidence'          => 'manual',
			]
		);

		self::assertSame('manual', $stored['matchAlgorithm']);
	}//end testAManualMatchIsStampedManual()

	/**
	 * A match that is not yet confirmed is left unstamped.
	 *
	 * @return void
	 */
	public function testAProposedMatchIsNotStamped(): void {
		$saved = [];
		$store = new InMemoryObjectServiceStub([], $saved);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$event = new class extends Event {
			public function getObject(): mixed {
				return ['id' => 'm-3', 'status' => 'proposed', 'matchType' => 'gl-transaction', 'matchedObjectId' => 'tx-001'];
			}

			public function getSchema(): mixed {
				return 'ReconciliationMatch';
			}
		};

		(new ReconciliationMatchToReportListener($appConfig, new NullLogger(), $store))->handle($event);

		self::assertSame([], $saved);
	}//end testAProposedMatchIsNotStamped()
}//end class
