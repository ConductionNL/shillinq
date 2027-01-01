<?php

/**
 * What ReconciliationMatchToReportListener stamps on a confirmed T2 match.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Listener\ReconciliationMatchToReportListener;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The stamped match names the GL transaction and the bank line, and the algorithm follows the confidence.
 */
final class ReconciliationMatchOutcomeTest extends TestCase {

	/**
	 * Handle a confirmed match and return what the listener wrote back to it.
	 *
	 * @param array<string,mixed> $match The confirmed ReconciliationMatch as T2 stores it.
	 *
	 * @return array<string,mixed> The fields written to the match.
	 */
	private function stamped(array $match): array {
		$written = [];
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('find')->willReturn(null);
		$objects->method('updateObject')->willReturnCallback(
			function (string $id, array $updates) use (&$written): ObjectEntityInterface {
				$written = $updates;
				return $this->createStub(ObjectEntityInterface::class);
			}
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$event = new class($match) extends Event {
			/**
			 * @param array<string,mixed> $match The match.
			 */
			public function __construct(private array $match) {
				parent::__construct();
			}

			/**
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return $this->match;
			}

			/**
			 * @return string
			 */
			public function getSchema(): string {
				return 'ReconciliationMatch';
			}
		};

		(new ReconciliationMatchToReportListener($appConfig, new NullLogger(), $objects))->handle($event);

		return $written;
	}//end stamped()

	/**
	 * An automatic match of a GL transaction to a bank line is recorded as exact, with both ids.
	 *
	 * @return void
	 */
	public function testAnAutomaticMatchIsRecordedAsExactWithBothIds(): void {
		$written = $this->stamped(
			[
				'id' => 'm1',
				'status' => 'confirmed',
				'confidence' => 'auto',
				'matchType' => 'gl-transaction',
				'matchedObjectId' => 'tx-gl-001',
				'bankStatementLineId' => 'line-bank-0042',
			]
		);

		self::assertSame(expected: 'exact', actual: $written['matchAlgorithm']);
		self::assertSame(expected: 1.0, actual: $written['confidenceScoreT4']);
		self::assertFalse(condition: $written['manualOverride']);
		self::assertSame(expected: 'tx-gl-001', actual: $written['glTransactionId']);
		self::assertSame(expected: 'line-bank-0042', actual: $written['bankLineId']);
	}//end testAnAutomaticMatchIsRecordedAsExactWithBothIds()

	/**
	 * A manual confirmation is recorded as a manual override and keeps T2's score.
	 *
	 * @return void
	 */
	public function testAManualConfirmationIsRecordedAsAManualOverride(): void {
		$written = $this->stamped(
			[
				'id' => 'm2',
				'status' => 'confirmed',
				'confidence' => 'manual',
				'confidenceScore' => 0.8,
				'matchType' => 'gl-transaction',
				'matchedObjectId' => 'tx-gl-002',
			]
		);

		self::assertSame(expected: 'manual', actual: $written['matchAlgorithm']);
		self::assertTrue(condition: $written['manualOverride']);
		self::assertSame(expected: 0.8, actual: $written['confidenceScoreT4']);
	}//end testAManualConfirmationIsRecordedAsAManualOverride()
}//end class
