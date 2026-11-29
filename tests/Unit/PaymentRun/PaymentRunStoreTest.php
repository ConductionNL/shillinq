<?php

/**
 * Unit tests for PaymentRunStore.
 *
 * A blank id finds nothing without asking OpenRegister; a save hands the run
 * to OpenRegister's object service in the shillinq register and PaymentRun
 * schema, and a refused save answers why instead of throwing.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\PaymentRun\PaymentRunStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for the payment run store.
 */
final class PaymentRunStoreTest extends TestCase {

	/**
	 * A blank id finds nothing, and OpenRegister is not asked.
	 *
	 * @return void
	 */
	public function testABlankIdFindsNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('setRegister');

		$this->assertNull(actual: (new PaymentRunStore(objectService: $objects, logger: new NullLogger()))->find(id: ' '));
	}//end testABlankIdFindsNothing()

	/**
	 * A save goes to the shillinq register and PaymentRun schema and answers the stored run.
	 *
	 * @return void
	 */
	public function testASaveAnswersTheStoredRun(): void {
		$stored = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$stored->method('jsonSerialize')->willReturn(['id' => 'r1', 'lifecycleState' => 'exported']);
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('shillinq')->willReturnSelf();
		$objects->expects($this->once())->method('setSchema')->with('PaymentRun')->willReturnSelf();
		$objects->expects($this->once())->method('saveObject')->willReturn($stored);

		$this->assertSame(
			expected: ['run' => ['id' => 'r1', 'lifecycleState' => 'exported']],
			actual: (new PaymentRunStore(objectService: $objects, logger: new NullLogger()))->save(run: ['id' => 'r1'])
		);
	}//end testASaveAnswersTheStoredRun()

	/**
	 * A refused save answers why instead of throwing.
	 *
	 * @return void
	 */
	public function testARefusedSaveAnswersWhy(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('saveObject')->willThrowException(new RuntimeException('guard said no'));

		$this->assertSame(
			expected: ['error' => 'save-failed', 'reason' => 'guard said no'],
			actual: (new PaymentRunStore(objectService: $objects, logger: new NullLogger()))->save(run: ['id' => 'r1'])
		);
	}//end testARefusedSaveAnswersWhy()
}//end class
