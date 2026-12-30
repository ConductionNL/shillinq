<?php

/**
 * Unit tests for AppointmentRefundPayer.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Booking;

use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Model\DepositPaymentResult;
use OCA\Shillinq\Service\Booking\AppointmentRefundPayer;
use OCA\Shillinq\Service\CancellationService;
use OCA\Shillinq\Service\External\DepositPayment\DepositPaymentAdapterInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The refund of a cancelled appointment is paid from its deposit and its status moves on.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md#scenario-refund-status-transitions
 */
final class AppointmentRefundPayerTest extends TestCase {

	/**
	 * The deposit adapter.
	 *
	 * @var DepositPaymentAdapterInterface&MockObject
	 */
	private DepositPaymentAdapterInterface&MockObject $deposits;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->deposits = $this->createMock(DepositPaymentAdapterInterface::class);
	}//end setUp()

	/**
	 * The payer under test.
	 *
	 * @return AppointmentRefundPayer
	 */
	private function payer(): AppointmentRefundPayer {
		$settings = $this->createMock(RegisterLocationInterface::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);

		return new AppointmentRefundPayer(
			cancellation: new CancellationService($logger),
			deposits: $this->deposits,
			settings: $settings,
			logger: $logger,
		);
	}//end payer()

	/**
	 * An object service whose find() answers the given deposit.
	 *
	 * @param array<string, mixed>|null $deposit The stored deposit, or null.
	 *
	 * @return object
	 */
	private function objects(?array $deposit): object {
		return new class($deposit) {
			/**
			 * @var array<int, string>
			 */
			public array $schemas = [];

			/**
			 * @param array<string, mixed>|null $deposit The stored deposit.
			 */
			public function __construct(private readonly ?array $deposit) {
			}//end __construct()

			/**
			 * @param string $_r Ignored.
			 *
			 * @return self
			 */
			public function setRegister(string $_r): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schemas[] = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param string $id    The id.
			 * @param mixed  ...$_o Ignored.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed ...$_o): ?array {
				if ($this->deposit === null || ($this->deposit['id'] ?? '') !== $id) {
					return null;
				}

				return $this->deposit;
			}//end find()
		};
	}//end objects()

	/**
	 * A cancelled appointment with a pending refund of 7500 cents and a deposit.
	 *
	 * @return array<string, mixed>
	 */
	private function cancelled(): array {
		return [
			'appointmentId' => 'a1',
			'depositPaymentId' => 'dep-1',
			'refundAmount' => 7500,
			'refundStatus' => 'pending',
		];
	}//end cancelled()

	/**
	 * A captured deposit.
	 *
	 * @return array<string, mixed>
	 */
	private function deposit(): array {
		return ['id' => 'dep-1', 'state' => 'captured', 'paymentIntentId' => 'pi-9', 'currencyCode' => 'EUR', 'amount' => 10000];
	}//end deposit()

	/**
	 * The adapter's answer.
	 *
	 * @param string $state The lifecycle state.
	 *
	 * @return DepositPaymentResult
	 */
	private function adapterAnswer(string $state): DepositPaymentResult {
		return new DepositPaymentResult(
			lifecycleState: $state,
			gatewayStatus: 'refunded',
			paymentIntentId: 'pi-9',
			paymentLink: '',
			gateway: 'mollie',
			dormant: false,
		);
	}//end result()

	/**
	 * A paid refund becomes processed with refundedAt; the adapter is asked for the refund amount, not the deposit.
	 *
	 * @return void
	 */
	public function testAPaidRefundIsProcessed(): void {
		$this->deposits->method('isDormant')->willReturn(false);
		$this->deposits->expects($this->once())
			->method('initiateRefund')
			->with(
				'pi-9',
				$this->callback(
					static fn (array $payload): bool => $payload['amount'] === ['value' => 7500, 'currency' => 'EUR']
						&& $payload['reason'] === 'bookingCancelled'
						&& $payload['metadata']['depositPaymentId'] === 'dep-1'
						&& $payload['metadata']['correlationId'] === 'cancellation-a1'
				)
			)
			->willReturn($this->adapterAnswer('voided'));
		$objects = $this->objects($this->deposit());

		$paid = $this->payer()->pay($objects, $this->cancelled());

		self::assertSame('processed', $paid['refundStatus']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $paid['refundedAt']);
		self::assertSame(['DepositPayment'], $objects->schemas);
	}//end testAPaidRefundIsProcessed()

	/**
	 * A refund the gateway refuses becomes failed, without refundedAt.
	 *
	 * @return void
	 */
	public function testARefusedRefundFails(): void {
		$this->deposits->method('isDormant')->willReturn(false);
		$this->deposits->method('initiateRefund')->willReturn($this->adapterAnswer('failed'));

		$paid = $this->payer()->pay($this->objects($this->deposit()), $this->cancelled());

		self::assertSame('failed', $paid['refundStatus']);
		self::assertArrayNotHasKey('refundedAt', $paid);
	}//end testARefusedRefundFails()

	/**
	 * A gateway error fails the refund instead of the cancellation.
	 *
	 * @return void
	 */
	public function testAGatewayErrorFailsTheRefund(): void {
		$this->deposits->method('isDormant')->willReturn(false);
		$this->deposits->method('initiateRefund')->willThrowException(new RuntimeException('timeout'));

		$paid = $this->payer()->pay($this->objects($this->deposit()), $this->cancelled());

		self::assertSame('failed', $paid['refundStatus']);
	}//end testAGatewayErrorFailsTheRefund()

	/**
	 * Without a live adapter, a paid deposit or a refund, the refund stays pending and the adapter is not asked.
	 *
	 * @return void
	 */
	public function testTheRefundStaysPendingWhenThereIsNothingToPay(): void {
		$this->deposits->expects($this->never())->method('initiateRefund');

		$dormant = $this->createMock(DepositPaymentAdapterInterface::class);
		$dormant->method('isDormant')->willReturn(true);
		$dormant->expects($this->never())->method('initiateRefund');
		$settings = $this->createMock(RegisterLocationInterface::class);
		$logger   = $this->createMock(LoggerInterface::class);
		$dormantPayer = new AppointmentRefundPayer(new CancellationService($logger), $dormant, $settings, $logger);
		self::assertSame('pending', $dormantPayer->pay($this->objects($this->deposit()), $this->cancelled())['refundStatus']);

		$this->deposits->method('isDormant')->willReturn(false);
		$payer = $this->payer();

		$noRefund = array_merge($this->cancelled(), ['refundAmount' => 0]);
		self::assertSame($noRefund, $payer->pay($this->objects($this->deposit()), $noRefund));

		$noDeposit = $this->cancelled();
		unset($noDeposit['depositPaymentId']);
		self::assertSame($noDeposit, $payer->pay($this->objects(null), $noDeposit));

		$unpaid = array_merge($this->deposit(), ['state' => 'pending']);
		self::assertSame($this->cancelled(), $payer->pay($this->objects($unpaid), $this->cancelled()));
	}//end testTheRefundStaysPendingWhenThereIsNothingToPay()
}//end class
