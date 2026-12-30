<?php

/**
 * The ledenraadpleging export of the rekenkamer audit pack over HTTP (REQ-REK-003).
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\CouncilExportController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\CouncilExportServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 */
final class CouncilExportControllerTest extends TestCase {

	private AdministrationContextServiceInterface&MockObject $context;

	private CouncilExportServiceInterface&MockObject $exports;

	private LoggerInterface&MockObject $logger;

	/**
	 * The query parameters of the request.
	 *
	 * @var array<string, string>
	 */
	private array $params = ['administrationId' => 'adm-1', 'periodId' => 'p-2025-q1'];

	protected function setUp(): void {
		parent::setUp();
		$this->context = $this->createMock(AdministrationContextServiceInterface::class);
		$this->exports = $this->createMock(CouncilExportServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	private function controller(): CouncilExportController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null) => ($this->params[$key] ?? $default)
		);

		return new CouncilExportController($request, $this->context, $this->exports, $this->logger);
	}

	public function testAnonymousIsRefused(): void {
		$this->context->method('currentUserId')->willReturn(null);
		$this->exports->expects($this->never())->method('export');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->index()->getStatus());
	}

	public function testTheExportIsBuiltForAReadableAdministration(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->with('adm-1')->willReturn(true);
		$this->exports->expects($this->once())->method('export')
			->with('adm-1', 'p-2025-q1')
			->willReturn(['transactions' => [], 'accountTotals' => []]);

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $response->getData()['transactions']);
	}

	public function testTheActiveAdministrationIsUsedWhenNoneIsNamed(): void {
		unset($this->params['administrationId']);
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => 'adm-2']);
		$this->context->method('canAccess')->with('adm-2')->willReturn(true);
		$this->exports->expects($this->once())->method('export')->with('adm-2')->willReturn([]);

		$this->assertSame(Http::STATUS_OK, $this->controller()->index()->getStatus());
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function badParameters(): array {
		return [
			'no period'      => ['periodId', ''],
			'bad period'     => ['periodId', '../p'],
		];
	}

	#[DataProvider('badParameters')]
	public function testAMissingOrMalformedParameterIsA400(string $key, string $value): void {
		$this->params[$key] = $value;
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->willReturn(true);
		$this->exports->expects($this->never())->method('export');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->index()->getStatus());
	}

	public function testAnAdministrationTheCallerMayNotReadIsA404(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->with('adm-1')->willReturn(false);
		$this->exports->expects($this->never())->method('export');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->index()->getStatus());
	}

	public function testAFailedExportIsA500WithoutDetail(): void {
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->willReturn(true);
		$this->exports->method('export')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller()->index();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Could not build the council export'], $response->getData());
	}
}
