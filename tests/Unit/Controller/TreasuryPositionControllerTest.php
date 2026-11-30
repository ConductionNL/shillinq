<?php

/**
 * Unit tests for the treasury position endpoint.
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
 * @spec openspec/specs/bookkeeping-wet-fido-treasury/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\TreasuryPositionController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\TreasuryPositionSeries;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Authentication, window validation, administration resolution and the
 * ADR-005 membership mask of GET /api/v1/public-sector/treasury-position.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class TreasuryPositionControllerTest extends TestCase {

	/**
	 * The series reader.
	 *
	 * @var TreasuryPositionSeries&MockObject
	 */
	private TreasuryPositionSeries&MockObject $series;

	/**
	 * The caller's administration context.
	 *
	 * @var AdministrationContextServiceInterface&MockObject
	 */
	private AdministrationContextServiceInterface&MockObject $context;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->series  = $this->createMock(TreasuryPositionSeries::class);
		$this->context = $this->createMock(AdministrationContextServiceInterface::class);

	}//end setUp()

	/**
	 * The controller over the given query parameters.
	 *
	 * @param array<string,string> $params The query parameters.
	 *
	 * @return TreasuryPositionController The controller.
	 */
	private function controller(array $params): TreasuryPositionController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TreasuryPositionController($request, $l10n, $this->createMock(LoggerInterface::class), $this->series, $this->context);

	}//end controller()

	/**
	 * Without a parameter the active administration's last 90 days are served.
	 *
	 * @return void
	 */
	public function testServesTheActiveAdministrationsQuarter(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => 'ADM-001']);
		$this->context->method('canAccess')->with('ADM-001')->willReturn(true);
		$payload = ['dates' => ['2026-06-10'], 'position' => [1.0], 'threshold' => 2.0, 'currency' => 'EUR', 'daysAboveThreshold' => 0];
		$this->series->expects(self::once())->method('series')->with('ADM-001', 90)->willReturn($payload);

		$response = $this->controller([])->series();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($payload, $response->getData());

	}//end testServesTheActiveAdministrationsQuarter()

	/**
	 * A named administration and window are used as asked.
	 *
	 * @return void
	 */
	public function testUsesTheNamedAdministrationAndWindow(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->expects(self::never())->method('buildContext');
		$this->context->method('canAccess')->with('ADM-002')->willReturn(true);
		$this->series->expects(self::once())->method('series')->with('ADM-002', 366)->willReturn([]);

		$response = $this->controller(['administrationId' => 'ADM-002', 'days' => '366'])->series();

		self::assertSame(Http::STATUS_OK, $response->getStatus());

	}//end testUsesTheNamedAdministrationAndWindow()

	/**
	 * An anonymous caller is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->context->method('currentUserId')->willReturn(null);
		$this->series->expects(self::never())->method('series');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller([])->series()->getStatus());

	}//end testAnAnonymousCallerIsRefused()

	/**
	 * A window outside 1..366 or not a whole number is a 400.
	 *
	 * @return void
	 */
	public function testAMalformedWindowIsRefused(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->series->expects(self::never())->method('series');

		foreach (['0', '367', '-5', '7.5', 'abc'] as $days) {
			self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller(['days' => $days])->series()->getStatus(), $days);
		}

	}//end testAMalformedWindowIsRefused()

	/**
	 * No administration named and none active is a 400.
	 *
	 * @return void
	 */
	public function testNoAdministrationIsRefused(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => null]);
		$this->series->expects(self::never())->method('series');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller([])->series()->getStatus());

	}//end testNoAdministrationIsRefused()

	/**
	 * Another administration's position is masked as absent (ADR-005).
	 *
	 * @return void
	 */
	public function testAnotherAdministrationIsMaskedAsNotFound(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->with('ADM-999')->willReturn(false);
		$this->series->expects(self::never())->method('series');

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(['administrationId' => 'ADM-999'])->series()->getStatus());

	}//end testAnotherAdministrationIsMaskedAsNotFound()

	/**
	 * A failing read is a 500 without the failure's text.
	 *
	 * @return void
	 */
	public function testAFailureIsAPlain500(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->willReturn(true);
		$this->series->method('series')->willThrowException(new RuntimeException('secret detail'));

		$response = $this->controller(['administrationId' => 'ADM-001'])->series();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertStringNotContainsString('secret', json_encode($response->getData()));

	}//end testAFailureIsAPlain500()
}//end class
