<?php

/**
 * Portal Purchase Order Acknowledge Controller Test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PortalPurchaseOrderAcknowledgeController;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderAcknowledgementServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The receiver answers 401, 403, 409 and 502 as the spec says.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
final class PortalPurchaseOrderAcknowledgeControllerTest extends TestCase {

	private PurchaseOrderAcknowledgementServiceInterface $service;

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(PurchaseOrderAcknowledgementServiceInterface::class);
	}//end setUp()

	private function controller(?array $claims, array $params = []): PortalPurchaseOrderAcknowledgeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('assertion');
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);

		return new PortalPurchaseOrderAcknowledgeController(request: $request, verifier: $verifier, acknowledgement: $this->service, logger: new NullLogger());
	}//end controller()

	public function testABadAssertionIsUnauthorized(): void {
		$this->service->expects($this->never())->method('acknowledge');

		$this->assertSame(401, $this->controller(claims: null)->acknowledge()->getStatus());
	}//end testABadAssertionIsUnauthorized()

	public function testAnAcknowledgementIsPassedOnAndAnswered(): void {
		$claims = ['audience' => 'supplier'];
		$this->service->expects($this->once())->method('acknowledge')->with($claims, 'o-1')
			->willReturn(PurchaseOrderAcknowledgementServiceInterface::ACKNOWLEDGED);

		$response = $this->controller(claims: $claims, params: ['orderId' => 'o-1'])->acknowledge();

		$this->assertSame([200, ['status' => 'acknowledged']], [$response->getStatus(), $response->getData()]);
	}//end testAnAcknowledgementIsPassedOnAndAnswered()

	public function testANonStringOrderIdIsPassedOnAsEmpty(): void {
		$this->service->expects($this->once())->method('acknowledge')->with(['audience' => 'supplier'], '')
			->willReturn(PurchaseOrderAcknowledgementServiceInterface::FORBIDDEN);

		$this->assertSame(403, $this->controller(claims: ['audience' => 'supplier'], params: ['orderId' => ['x']])->acknowledge()->getStatus());
	}//end testANonStringOrderIdIsPassedOnAsEmpty()

	public function testARefusedOrderIsAConflictWithAMessage(): void {
		$this->service->method('acknowledge')->willReturn(PurchaseOrderAcknowledgementServiceInterface::NOT_ACKNOWLEDGEABLE);

		$response = $this->controller(claims: ['audience' => 'supplier'])->acknowledge();

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('not_acknowledgeable', $response->getData()['error']);
		$this->assertNotSame('', $response->getData()['message']);
	}//end testARefusedOrderIsAConflictWithAMessage()

	public function testOutagesAndUnexpectedFailuresAreBadGateway(): void {
		$this->service->method('acknowledge')->willReturnOnConsecutiveCalls(
			PurchaseOrderAcknowledgementServiceInterface::DOWNSTREAM_ERROR
		);
		$this->assertSame(502, $this->controller(claims: ['audience' => 'supplier'])->acknowledge()->getStatus());

		$broken = $this->createMock(PurchaseOrderAcknowledgementServiceInterface::class);
		$broken->method('acknowledge')->willThrowException(new \RuntimeException('boom'));
		$this->service = $broken;
		$this->assertSame([502, ['error' => 'downstream_error']], (static function (object $r): array {
			return [$r->getStatus(), $r->getData()];
		})($this->controller(claims: ['audience' => 'supplier'])->acknowledge()));
	}//end testOutagesAndUnexpectedFailuresAreBadGateway()
}//end class
