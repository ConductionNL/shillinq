<?php

/**
 * Unit tests for IntegriqPaymentBatchAdapter.
 *
 * A dispatcher stand-in plays integriq's PaymentBatchRequestedListener on the
 * real event class (the verbatim stub under tests/stubs/Integriq): it answers
 * with a batch, refuses it, throws, or leaves the command unanswered; and
 * integriq absent is a refusal without a dispatch.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Integriq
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
 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\External\Integriq;

use OCA\Integriq\Event\PaymentBatchRequestedEvent;
use OCA\Shillinq\Service\External\Integriq\IntegriqPaymentBatchAdapter;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for the payment batch adapter.
 */
final class IntegriqPaymentBatchAdapterTest extends TestCase {

	/**
	 * The dispatcher integriq would listen on.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
	}//end setUp()

	/**
	 * The subject on the stub event.
	 *
	 * @return IntegriqPaymentBatchAdapter
	 */
	private function adapter(): IntegriqPaymentBatchAdapter {
		return new IntegriqPaymentBatchAdapter(eventDispatcher: $this->dispatcher, logger: new NullLogger());
	}//end adapter()

	/**
	 * A live answer comes back as the result; the batch reaches integriq as sent, from shillinq.
	 *
	 * @return void
	 */
	public function testALiveBatchIsTheResult(): void {
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			function (PaymentBatchRequestedEvent $event): void {
				$this->assertSame(expected: 'shillinq', actual: $event->getRequester());
				$this->assertSame(expected: 'run-1', actual: $event->getBatch()['batchRef']);
				$event->setResult(result: ['providerBatchId' => 'B-1', 'provider' => 'bank', 'dormant' => false, 'lines' => []]);
			}
		);

		$this->assertSame(
			expected: ['result' => ['providerBatchId' => 'B-1', 'provider' => 'bank', 'dormant' => false, 'lines' => []]],
			actual: $this->adapter()->submit(batch: ['batchRef' => 'run-1'])
		);
	}//end testALiveBatchIsTheResult()

	/**
	 * Integriq's refusal is passed on with its code and reason.
	 *
	 * @return void
	 */
	public function testIntegriqsRefusalIsPassedOn(): void {
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (PaymentBatchRequestedEvent $event): void {
				$event->refuse(code: 'no-source', reason: 'No active payment source is configured');
			}
		);

		$this->assertSame(
			expected: ['refusal' => ['code' => 'no-source', 'reason' => 'No active payment source is configured']],
			actual: $this->adapter()->submit(batch: [])
		);
	}//end testIntegriqsRefusalIsPassedOn()

	/**
	 * An unanswered command, a throwing listener and integriq absent are refusals, never a batch.
	 *
	 * @return void
	 */
	public function testNoAnswerIsARefusal(): void {
		$this->assertSame(expected: 'command-not-handled', actual: $this->adapter()->submit(batch: [])['refusal']['code']);

		$this->setUp();
		$this->dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener exploded'));
		$this->assertSame(expected: ['code' => 'command-failed', 'reason' => 'listener exploded'], actual: $this->adapter()->submit(batch: [])['refusal']);

		$this->setUp();
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$absent = new IntegriqPaymentBatchAdapter(
			eventDispatcher: $this->dispatcher,
			logger: new NullLogger(),
			commandEvent: 'OCA\Integriq\Event\NoSuchEvent'
		);
		$this->assertSame(expected: 'integriq-absent', actual: $absent->submit(batch: [])['refusal']['code']);
	}//end testNoAnswerIsARefusal()

	/**
	 * An answer without batch lines is a refusal, never a batch.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutLinesIsARefusal(): void {
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (PaymentBatchRequestedEvent $event): void {
				$event->setResult(result: ['providerBatchId' => 'B-1', 'provider' => 'bank', 'dormant' => false]);
			}
		);

		$this->assertSame(
			expected: ['code' => 'command-not-handled', 'reason' => 'Integriq answered the payment batch command without a result.'],
			actual: $this->adapter()->submit(batch: [])['refusal']
		);
	}//end testAnAnswerWithoutLinesIsARefusal()

	/**
	 * The log provider's batch is refused while Sandbox payments is off (no app config reads as off).
	 *
	 * @return void
	 */
	public function testTheLogProviderIsRefusedWithoutSandboxPayments(): void {
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (PaymentBatchRequestedEvent $event): void {
				$event->setResult(result: ['providerBatchId' => 'MOCK-BATCH-1', 'provider' => 'log', 'dormant' => true, 'lines' => []]);
			}
		);

		$this->assertSame(expected: 'log-provider', actual: $this->adapter()->submit(batch: [])['refusal']['code']);
	}//end testTheLogProviderIsRefusedWithoutSandboxPayments()
}//end class
