<?php

/**
 * Unit tests for StampGlLineResults.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\GlLineResultStampsInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Repair\StampGlLineResults;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The repair step stamps every posted and reversed transaction once per upgrade,
 * so lines stamped before they carried a posting date get it, and a failure never blocks.
 *
 * @spec openspec/changes/balance-sheet-on-the-engine/specs/bookkeeping-financial-statements/spec.md#scenario-a-line-stamped-before-it-carried-a-date-is-dated-on-its-next-stamp
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(StampGlLineResults::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class StampGlLineResultsTest extends TestCase {

	/**
	 * An object service that answers the transactions of each state in one page.
	 *
	 * @param array<string, list<array<string, mixed>>> $perState State => transactions.
	 *
	 * @return ObjectServiceInterface The service.
	 */
	private function objects(array $perState): ObjectServiceInterface {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willReturnCallback(
			static fn (array $config): array => $perState[$config['filters']['state'] ?? ''] ?? []
		);

		return $service;
	}//end objects()

	/**
	 * A register location named shillinq.
	 *
	 * @return RegisterLocationInterface The location.
	 */
	private function location(): RegisterLocationInterface {
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return $location;
	}//end location()

	/**
	 * The step's name says what it stamps, the posting date included.
	 *
	 * @return void
	 */
	public function testTheStepNamesItself(): void {
		$step = new StampGlLineResults(
			$this->createMock(GlLineResultStampsInterface::class),
			$this->objects([]),
			$this->location(),
			$this->createMock(LoggerInterface::class)
		);

		self::assertSame('Shillinq: stamp the account class, result inclusion and posting date on posted ledger lines', $step->getName());
	}//end testTheStepNamesItself()

	/**
	 * Every posted and reversed transaction is stamped once, and the output counts the lines that changed.
	 *
	 * @return void
	 */
	public function testEveryPostedAndReversedTransactionIsStamped(): void {
		$stamped = [];
		$stamps = $this->createMock(GlLineResultStampsInterface::class);
		$stamps->method('stampTransaction')->willReturnCallback(
			static function (string $transactionId) use (&$stamped): int {
				$stamped[] = $transactionId;
				return 2;
			}
		);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with('Shillinq: 6 ledger line(s) stamped over 3 posted or reversed transaction(s).');
		$output->expects(self::never())->method('warning');

		$step = new StampGlLineResults(
			$stamps,
			$this->objects(['posted' => [['id' => 't1'], ['id' => 't2']], 'reversed' => [['id' => 't3']]]),
			$this->location(),
			$this->createMock(LoggerInterface::class)
		);
		$step->run($output);

		self::assertSame(['t1', 't2', 't3'], $stamped);
	}//end testEveryPostedAndReversedTransactionIsStamped()

	/**
	 * A failing stamp warns the output and the log, and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingStampWarnsAndDoesNotThrow(): void {
		$stamps = $this->createMock(GlLineResultStampsInterface::class);
		$stamps->method('stampTransaction')->willThrowException(new \RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Shillinq: stamping the ledger lines failed', ['exception' => 'register down']);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::never())->method('info');
		$output->expects(self::once())->method('warning')->with('Shillinq: stamping the ledger lines failed: register down');

		(new StampGlLineResults($stamps, $this->objects(['posted' => [['id' => 't1']]]), $this->location(), $logger))->run($output);
	}//end testAFailingStampWarnsAndDoesNotThrow()
}//end class
