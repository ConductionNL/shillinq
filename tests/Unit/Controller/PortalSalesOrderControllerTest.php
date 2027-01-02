<?php

/**
 * The portal order forward is answered only for a verified client, and the service's outcome maps to a status.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PortalSalesOrderController;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Service\Sales\PortalSalesOrderService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Shillinq\Controller\PortalSalesOrderController::class)]
final class PortalSalesOrderControllerTest extends TestCase {

	private const CLIENT = ['audience' => 'client', 'organisation' => 'noorderwaard'];

	/**
	 * The service double.
	 *
	 * @var PortalSalesOrderService&MockObject
	 */
	private PortalSalesOrderService&MockObject $service;

	/**
	 * Creates the service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(type: PortalSalesOrderService::class);
	}//end setUp()

	/**
	 * The controller with the given verified claims and parameters.
	 *
	 * @param array<string, mixed>|null $claims The verified claims, or null for a bad assertion.
	 * @param array<string, mixed>      $params The request parameters.
	 *
	 * @return PortalSalesOrderController
	 */
	private function controller(?array $claims, array $params=[]): PortalSalesOrderController {
		$request = $this->createStub(type: IRequest::class);
		$request->method('getHeader')->willReturn('assertion');
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		$verifier = $this->createStub(type: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);

		return new PortalSalesOrderController(request: $request, verifier: $verifier, orders: $this->service, logger: new NullLogger());
	}//end controller()

	/**
	 * Refusals before the service is asked: no assertion, another audience, no lines.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: array<string, mixed>, 2: int}>
	 */
	public static function refusedBeforeTheService(): array {
		return [
			'bad assertion'    => [null, ['lines' => []], 401],
			'another audience' => [['audience' => 'customer'], ['lines' => []], 403],
			'lines not a list' => [self::CLIENT, ['lines' => 'two TB'], 422],
		];
	}//end refusedBeforeTheService()

	/**
	 * A forward refused before the service is asked never reaches it.
	 *
	 * @param array<string, mixed>|null $claims The verified claims.
	 * @param array<string, mixed>      $params The request parameters.
	 * @param int                       $status The expected status.
	 *
	 * @return void
	 */
	#[DataProvider('refusedBeforeTheService')]
	public function testARefusedForwardNeverReachesTheService(?array $claims, array $params, int $status): void {
		$this->service->expects($this->never())->method('place');

		$this->assertSame(expected: $status, actual: $this->controller(claims: $claims, params: $params)->create()->getStatus());
	}//end testARefusedForwardNeverReachesTheService()

	/**
	 * A placed order answers 201 with the order, and the forward reaches the service unchanged.
	 *
	 * @return void
	 */
	public function testAPlacedOrderIsCreated(): void {
		$lines = [['product' => 'storage', 'quantity' => 2]];
		$order = ['id' => 'order-1', 'orderNumber' => 'SO-P-20270102-ABCDEF', 'monthlyCents' => 8000];
		$this->service->expects($this->once())->method('place')
			->with(self::CLIENT, $lines, 'NW-2026-0133', 'monthly')
			->willReturn(['status' => PortalSalesOrderService::PLACED, 'order' => $order]);

		$response = $this->controller(claims: self::CLIENT, params: ['lines' => $lines, 'purchaseNumber' => 'NW-2026-0133'])->create();

		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(expected: $order, actual: $response->getData());
	}//end testAPlacedOrderIsCreated()

	/**
	 * The service's outcomes and the statuses they answer.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function outcomes(): array {
		return [
			'unknown client'   => [PortalSalesOrderService::FORBIDDEN, 403],
			'unknown product'  => [PortalSalesOrderService::UNPROCESSABLE, 422],
			'downstream error' => [PortalSalesOrderService::DOWNSTREAM_ERROR, 502],
		];
	}//end outcomes()

	/**
	 * Each refusal of the service answers its status.
	 *
	 * @param string $outcome The service's status.
	 * @param int    $status  The expected HTTP status.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testAnOutcomeAnswersItsStatus(string $outcome, int $status): void {
		$this->service->expects($this->once())->method('place')->willReturn(['status' => $outcome]);

		$response = $this->controller(claims: self::CLIENT, params: ['lines' => [], 'term' => 'yearly'])->create();

		$this->assertSame(expected: $status, actual: $response->getStatus());
	}//end testAnOutcomeAnswersItsStatus()

	/**
	 * An exception from the service answers 502.
	 *
	 * @return void
	 */
	public function testAnExceptionIsADownstreamError(): void {
		$this->service->expects($this->once())->method('place')->willThrowException(new RuntimeException('boom'));

		$this->assertSame(expected: 502, actual: $this->controller(claims: self::CLIENT, params: ['lines' => []])->create()->getStatus());
	}//end testAnExceptionIsADownstreamError()
}//end class
