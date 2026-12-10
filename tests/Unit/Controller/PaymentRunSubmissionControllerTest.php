<?php

/**
 * Unit tests for PaymentRunSubmissionController.
 *
 * The submit endpoint is guarded like the export: signed out is 401, a run
 * outside the caller's administrations or not found is 404; a run in the
 * wrong state or submitted before is 409; any other refusal 422; a
 * submission 200, with the caller as actor and the named payment source.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PaymentRunSubmissionController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\PaymentRunSubmissionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for the payment run submission endpoint.
 */
final class PaymentRunSubmissionControllerTest extends TestCase {

	/**
	 * The submission service.
	 *
	 * @var PaymentRunSubmissionServiceInterface&MockObject
	 */
	private PaymentRunSubmissionServiceInterface&MockObject $submissions;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->submissions = $this->createMock(originalClassName: PaymentRunSubmissionServiceInterface::class);
	}//end setUp()

	/**
	 * The controller for a caller.
	 *
	 * @param string|null $uid    The signed-in user, null when signed out.
	 * @param bool        $access Whether the caller may act for the run's administration.
	 * @param string      $source The sourceSlug parameter the caller sends.
	 *
	 * @return PaymentRunSubmissionController
	 */
	private function controller(?string $uid='dave', bool $access=true, string $source='bank-live'): PaymentRunSubmissionController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap([['sourceSlug', '', $source]]);
		$context = $this->createMock(originalClassName: AdministrationContextServiceInterface::class);
		$context->method('currentUserId')->willReturn($uid);
		$context->method('canAccess')->willReturn($access);

		return new PaymentRunSubmissionController(
			request: $request,
			submissions: $this->submissions,
			administrationContext: $context,
			logger: new NullLogger()
		);
	}//end controller()

	/**
	 * A submission answers 200, submitted by the caller through the named source.
	 *
	 * @return void
	 */
	public function testASubmissionAnswers200(): void {
		$run = ['id' => 'r1', 'administrationId' => 'adm-1'];
		$this->submissions->method('find')->willReturn($run);
		$this->submissions->expects($this->once())->method('submit')->with($run, 'dave', 'bank-live')
			->willReturn(['providerSubmission' => ['providerBatchId' => 'B-1'], 'lifecycleState' => 'exported']);

		$response = $this->controller()->submit(id: 'r1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'B-1', actual: $response->getData()['providerSubmission']['providerBatchId']);
	}//end testASubmissionAnswers200()

	/**
	 * Signed out is 401; a run not found or outside the caller's administrations is 404, and nothing is submitted.
	 *
	 * @return void
	 */
	public function testTheGuards(): void {
		$this->submissions->expects($this->never())->method('submit');
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(uid: null)->submit(id: 'r1')->getStatus());

		$this->submissions->method('find')->willReturnOnConsecutiveCalls(null, ['id' => 'r1', 'administrationId' => 'adm-2']);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->submit(id: 'r1')->getStatus());
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller(access: false)->submit(id: 'r1')->getStatus());
	}//end testTheGuards()

	/**
	 * A second submission or a run not approved is 409; a provider refusal 422.
	 *
	 * @return void
	 */
	public function testRefusalsMapToTheirStatus(): void {
		$this->submissions->method('find')->willReturn(['id' => 'r1', 'administrationId' => 'adm-1']);
		$this->submissions->method('submit')->willReturnOnConsecutiveCalls(
			['error' => 'already-submitted', 'providerBatchId' => 'B-1'],
			['error' => 'not-approved'],
			['error' => 'provider-refused', 'code' => 'unsupported']
		);

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $this->controller()->submit(id: 'r1')->getStatus());
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $this->controller()->submit(id: 'r1')->getStatus());
		$this->assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $this->controller()->submit(id: 'r1')->getStatus());
	}//end testRefusalsMapToTheirStatus()

	/**
	 * An unexpected failure is a logged 500, never a stack trace.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsA500(): void {
		$this->submissions->method('find')->willThrowException(new RuntimeException('store down'));

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $this->controller()->submit(id: 'r1')->getStatus());
	}//end testAnUnexpectedFailureIsA500()
	/**
	 * Without a named source (or only whitespace) the run goes to integriq's enabled source.
	 *
	 * @return void
	 */
	public function testWithoutANamedSourceTheEnabledOneIsUsed(): void {
		$run = ['id' => 'r1', 'administrationId' => 'adm-1'];
		$this->submissions->method('find')->willReturn($run);
		$this->submissions->expects($this->once())->method('submit')->with($run, 'dave', null)
			->willReturn(['providerSubmission' => ['providerBatchId' => 'B-2'], 'lifecycleState' => 'exported']);

		$response = $this->controller(source: '  ')->submit(id: 'r1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testWithoutANamedSourceTheEnabledOneIsUsed()
}//end class
