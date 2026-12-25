<?php

/**
 * ReceiptFailureAnswerTest — a receipt failure is answered with the status its message implies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use LogicException;
use OCA\Shillinq\Controller\ReceiptFailureAnswer;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\ReceiptFailureAnswer.
 */
#[CoversClass(ReceiptFailureAnswer::class)]
final class ReceiptFailureAnswerTest extends TestCase {

	/**
	 * A refusal saying not found answers 404 with its message, even when a conflict marker matches too.
	 *
	 * @return void
	 */
	public function testNotFoundRefusalIsA404(): void {
		$answer = new ReceiptFailureAnswer(logger: $this->createMock(originalClassName: LoggerInterface::class), conflictMarkers: ['already']);

		$response = $answer->answer(
			messages: ['log', 'error'],
			context: ['exception' => new RuntimeException('Receipt already not found')]
		);

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Receipt already not found'], actual: $response->getData());
	}//end testNotFoundRefusalIsA404()

	/**
	 * A refusal carrying a conflict marker answers 409.
	 *
	 * @return void
	 */
	public function testConflictMarkerRefusalIsA409(): void {
		$answer = new ReceiptFailureAnswer(
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			conflictMarkers: ['locked', 'already booked']
		);

		$response = $answer->answer(messages: ['log', 'error'], context: ['exception' => new RuntimeException('Receipt already booked')]);

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Receipt already booked'], actual: $response->getData());
	}//end testConflictMarkerRefusalIsA409()

	/**
	 * Any other refusal answers 400 with its message.
	 *
	 * @return void
	 */
	public function testOtherRefusalIsA400(): void {
		$answer = new ReceiptFailureAnswer(logger: $this->createMock(originalClassName: LoggerInterface::class), conflictMarkers: ['locked']);

		$response = $answer->answer(messages: ['log', 'error'], context: ['exception' => new RuntimeException('Amount is invalid')]);

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Amount is invalid'], actual: $response->getData());
	}//end testOtherRefusalIsA400()

	/**
	 * An unexpected failure is logged with its message and answered 500 with the generic error.
	 *
	 * @return void
	 */
	public function testUnexpectedFailureIsLoggedAndAnswered500(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('Receipt failed', ['receiptId' => 'r-1', 'exception' => 'db down']);
		$answer = new ReceiptFailureAnswer(logger: $logger, conflictMarkers: []);

		$response = $answer->answer(
			messages: ['Receipt failed', 'Could not save receipt'],
			context: ['receiptId' => 'r-1', 'exception' => new LogicException('db down')]
		);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Could not save receipt'], actual: $response->getData());
	}//end testUnexpectedFailureIsLoggedAndAnswered500()
}//end class
