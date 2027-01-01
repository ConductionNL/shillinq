<?php

/**
 * The steekproef of the rekenkamer audit pack over HTTP (REQ-REK-002).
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\TransactionSampleController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\TransactionSampleServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 */
final class TransactionSampleControllerTest extends TestCase {

	private AdministrationContextServiceInterface&MockObject $context;

	private TransactionSampleServiceInterface&MockObject $samples;

	private LoggerInterface&MockObject $logger;

	/**
	 * The query parameters of the request.
	 *
	 * @var array<string, string>
	 */
	private array $params = ['administrationId' => 'adm-1', 'periodId' => 'p-2025-q1', 'sampleSize' => '25', 'seed' => 'audit-2025-q1'];

	protected function setUp(): void {
		parent::setUp();
		$this->context = $this->createMock(AdministrationContextServiceInterface::class);
		$this->samples = $this->createMock(TransactionSampleServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	private function controller(): TransactionSampleController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null) => ($this->params[$key] ?? $default)
		);

		return new TransactionSampleController($request, $this->context, $this->samples, $this->logger);
	}

	public function testAnonymousIsRefused(): void {
		$this->context->method('currentUserId')->willReturn(null);
		$this->samples->expects($this->never())->method('sample');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->index()->getStatus());
	}

	public function testTheSampleIsDrawnForAReadableAdministration(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->with('adm-1')->willReturn(true);
		$this->samples->expects($this->once())->method('sample')
			->with('adm-1', 'p-2025-q1', 25, 'audit-2025-q1')
			->willReturn(['population' => 1500, 'results' => []]);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1500, $response->getData()['population']);
	}

	public function testTheActiveAdministrationIsUsedWhenNoneIsNamed(): void {
		unset($this->params['administrationId']);
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => 'adm-2']);
		$this->context->method('canAccess')->with('adm-2')->willReturn(true);
		$this->samples->expects($this->once())->method('sample')->with('adm-2')->willReturn([]);

		$this->assertSame(Http::STATUS_OK, $this->controller()->index()->getStatus());
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function badParameters(): array {
		return [
			'size zero'      => ['sampleSize', '0'],
			'size too large' => ['sampleSize', (string) (TransactionSampleController::MAX_SAMPLE_SIZE + 1)],
			'size not whole' => ['sampleSize', '2.5'],
			'no seed'        => ['seed', ''],
			'seed too long'  => ['seed', str_repeat('s', 129)],
			'no period'      => ['periodId', ''],
			'bad period'     => ['periodId', '../p'],
		];
	}

	#[DataProvider('badParameters')]
	public function testAMissingOrMalformedParameterIsA400(string $key, string $value): void {
		$this->params[$key] = $value;
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->willReturn(true);
		$this->samples->expects($this->never())->method('sample');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->index()->getStatus());
	}

	public function testAnAdministrationTheCallerMayNotReadIsA404(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->with('adm-1')->willReturn(false);
		$this->samples->expects($this->never())->method('sample');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->index()->getStatus());
	}

	public function testAFailedDrawIsA500WithoutDetail(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->willReturn(true);
		$this->samples->method('sample')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Could not draw the sample'], $response->getData());
	}
}
