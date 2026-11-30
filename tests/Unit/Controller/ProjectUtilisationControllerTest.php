<?php

/**
 * Unit tests for the utilisation endpoint.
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
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\Shillinq\Controller\ProjectUtilisationController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\ProjectUtilisation;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Authentication, the period, administration resolution and the ADR-005
 * membership mask of GET /api/v1/projects/utilisation.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ProjectUtilisationControllerTest extends TestCase {

	/**
	 * The utilisation service.
	 *
	 * @var ProjectUtilisation&MockObject
	 */
	private ProjectUtilisation&MockObject $utilisation;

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
		// Only the read is stubbed; the period rules are the real ones.
		$this->utilisation = $this->getMockBuilder(ProjectUtilisation::class)
			->disableOriginalConstructor()
			->onlyMethods(['between'])
			->getMock();
		$this->context     = $this->createMock(AdministrationContextServiceInterface::class);

	}//end setUp()

	/**
	 * The controller over the given query parameters, today 2026-05-20.
	 *
	 * @param array<string,string> $params The query parameters.
	 *
	 * @return ProjectUtilisationController The controller.
	 */
	private function controller(array $params): ProjectUtilisationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-05-20 10:00:00'));

		return new ProjectUtilisationController($request, $this->utilisation, $this->context, $time);

	}//end controller()

	/**
	 * Without parameters the active administration's current quarter is served.
	 *
	 * @return void
	 */
	public function testServesTheCurrentQuarterOfTheActiveAdministration(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => 'ADM-001']);
		$this->context->method('canAccess')->with('ADM-001')->willReturn(true);
		$this->utilisation->expects(self::once())->method('between')
			->with('ADM-001', '2026-04-01', '2026-06-30')
			->willReturn(['people' => ['Anna']]);

		$response = $this->controller([])->perPerson();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['people' => ['Anna']], $response->getData());

	}//end testServesTheCurrentQuarterOfTheActiveAdministration()

	/**
	 * A named administration and period are used as asked.
	 *
	 * @return void
	 */
	public function testUsesTheNamedAdministrationAndPeriod(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->with('ADM-002')->willReturn(true);
		$this->utilisation->expects(self::once())->method('between')->with('ADM-002', '2026-01-01', '2026-12-31')->willReturn([]);

		$response = $this->controller(['administrationId' => 'ADM-002', 'from' => '2026-01-01', 'to' => '2026-12-31'])->perPerson();

		self::assertSame(Http::STATUS_OK, $response->getStatus());

	}//end testUsesTheNamedAdministrationAndPeriod()

	/**
	 * An anonymous caller is refused.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->context->method('currentUserId')->willReturn(null);
		$this->utilisation->expects(self::never())->method('between');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller([])->perPerson()->getStatus());

	}//end testAnAnonymousCallerIsRefused()

	/**
	 * A malformed, reversed, half or too long period is a 400.
	 *
	 * @return void
	 */
	public function testAMalformedPeriodIsRefused(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		// A valid administration, so only the period can refuse.
		$this->context->method('buildContext')->willReturn(['activeAdministrationId' => 'ADM-001']);
		$this->context->method('canAccess')->willReturn(true);
		$this->utilisation->expects(self::never())->method('between');

		$cases = [
			['from' => '2026-02-30', 'to' => '2026-03-31'],
			['from' => '2026-03-31', 'to' => '2026-01-01'],
			['from' => '2026-01-01'],
			['from' => '2026-01-01', 'to' => '2027-01-02'],
			['from' => '01-01-2026', 'to' => '2026-03-31'],
		];
		foreach ($cases as $params) {
			self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller($params)->perPerson()->getStatus(), json_encode($params));
		}

	}//end testAMalformedPeriodIsRefused()

	/**
	 * No administration named and none active is a 400.
	 *
	 * @return void
	 */
	public function testNoAdministrationIsRefused(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('buildContext')->willReturn([]);
		$this->utilisation->expects(self::never())->method('between');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller([])->perPerson()->getStatus());

	}//end testNoAdministrationIsRefused()

	/**
	 * Another administration is masked as absent (ADR-005).
	 *
	 * @return void
	 */
	public function testAnotherAdministrationIsMaskedAsNotFound(): void {
		$this->context->method('currentUserId')->willReturn('alice');
		$this->context->method('canAccess')->with('ADM-999')->willReturn(false);
		$this->utilisation->expects(self::never())->method('between');

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(['administrationId' => 'ADM-999'])->perPerson()->getStatus());

	}//end testAnotherAdministrationIsMaskedAsNotFound()
}//end class
