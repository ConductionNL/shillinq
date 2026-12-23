<?php

/**
 * OssReturnRequestTest — the OSS return request reads its parameters and names the first invalid one.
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

use OCA\Shillinq\Controller\OssReturnRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\OssReturnRequest.
 */
#[CoversClass(OssReturnRequest::class)]
final class OssReturnRequestTest extends TestCase {

	/**
	 * A request whose getParam answers from the given parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * A request with valid ids and the given period.
	 *
	 * @param int $year The period year.
	 * @param string $quarter The period quarter.
	 *
	 * @return OssReturnRequest
	 */
	private function oss(int $year, string $quarter): OssReturnRequest {
		return OssReturnRequest::fromRequest(
			request: $this->request(
				params: ['administration_id' => 'adm-1', 'period_year' => $year, 'period_quarter' => $quarter, 'registration_id' => 'reg-1']
			)
		);
	}//end oss()

	/**
	 * Parameters are read, trimmed and the year cast to int.
	 *
	 * @return void
	 */
	public function testFromRequestReadsAndTrimsParameters(): void {
		$oss = OssReturnRequest::fromRequest(
			request: $this->request(
				params: [
					'administration_id' => ' adm-1 ',
					'period_year' => '2026',
					'period_quarter' => ' Q2 ',
					'registration_id' => ' reg-1 ',
				]
			)
		);

		self::assertSame(expected: 'adm-1', actual: $oss->administrationId());
		self::assertSame(expected: 2026, actual: $oss->periodYear());
		self::assertSame(expected: 'Q2', actual: $oss->periodQuarter());
		self::assertSame(expected: 'reg-1', actual: $oss->registrationId());
		self::assertNull(actual: $oss->firstInvalid());
	}//end testFromRequestReadsAndTrimsParameters()

	/**
	 * An empty request reports the administration first.
	 *
	 * @return void
	 */
	public function testMissingAdministrationIsReportedFirst(): void {
		$oss = OssReturnRequest::fromRequest(request: $this->request(params: []));

		self::assertSame(expected: 0, actual: $oss->periodYear());
		self::assertSame(expected: 'administration_id is required', actual: $oss->firstInvalid());
	}//end testMissingAdministrationIsReportedFirst()

	/**
	 * A year before 2000 or after 2200 is reported; the bounds are accepted.
	 *
	 * @return void
	 */
	public function testPeriodYearOutOfRangeIsReported(): void {
		self::assertSame(expected: 'period_year must be a valid year', actual: $this->oss(year: 1999, quarter: 'Q1')->firstInvalid());
		self::assertSame(expected: 'period_year must be a valid year', actual: $this->oss(year: 2201, quarter: 'Q1')->firstInvalid());
		self::assertNull(actual: $this->oss(year: 2000, quarter: 'Q1')->firstInvalid());
		self::assertNull(actual: $this->oss(year: 2200, quarter: 'Q4')->firstInvalid());
	}//end testPeriodYearOutOfRangeIsReported()

	/**
	 * A quarter other than Q1 to Q4 is reported.
	 *
	 * @return void
	 */
	public function testQuarterOutsideQ1ToQ4IsReported(): void {
		self::assertSame(expected: 'period_quarter must be one of Q1..Q4', actual: $this->oss(year: 2026, quarter: 'Q5')->firstInvalid());
		self::assertSame(expected: 'period_quarter must be one of Q1..Q4', actual: $this->oss(year: 2026, quarter: 'q1')->firstInvalid());
	}//end testQuarterOutsideQ1ToQ4IsReported()

	/**
	 * A valid period with a malformed registration reports the registration.
	 *
	 * @return void
	 */
	public function testMalformedRegistrationIsReportedLast(): void {
		$oss = OssReturnRequest::fromRequest(
			request: $this->request(
				params: ['administration_id' => 'adm-1', 'period_year' => 2026, 'period_quarter' => 'Q1', 'registration_id' => 'reg 1']
			)
		);

		self::assertSame(expected: 'registration_id is required', actual: $oss->firstInvalid());
	}//end testMalformedRegistrationIsReportedLast()
}//end class
