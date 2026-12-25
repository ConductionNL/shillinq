<?php

/**
 * BikCalculationRequestTest — the BIK parameters are read with defaults and the dates parsed.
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

use DateTimeImmutable;
use OCA\Shillinq\Controller\BikCalculationRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\BikCalculationRequest.
 */
#[CoversClass(BikCalculationRequest::class)]
final class BikCalculationRequestTest extends TestCase {

	/**
	 * Build a request from parameters, with the request's own defaults for missing ones.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return BikCalculationRequest
	 */
	private function request(array $params): BikCalculationRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default=null) use ($params): mixed {
				if (array_key_exists($key, $params) === true) {
					return $params[$key];
				}

				return $default;
			}
		);

		return new BikCalculationRequest(request: $request, administrationId: 'adm-1');
	}//end request()

	/**
	 * Given parameters are cast to their types, rates included.
	 *
	 * @return void
	 */
	public function testReadsAndCastsParameters(): void {
		$bik = $this->request(
			params: [
				'principal' => '1500.50',
				'partyType' => 'B2C',
				'dagenVerzuim' => '45',
				'invoiceId' => 'inv-1',
				'effectiveDate' => '2026-07-01',
				'calculatedOn' => '2026-08-15',
				'tariefB2B' => '15',
				'tariefB2C' => 0,
			]
		);

		self::assertSame(expected: 'adm-1', actual: $bik->administrationId);
		self::assertSame(expected: 1500.5, actual: $bik->principal);
		self::assertSame(expected: 'B2C', actual: $bik->partyType);
		self::assertSame(expected: 45, actual: $bik->daysInArrears);
		self::assertSame(expected: 'inv-1', actual: $bik->invoiceId);
		self::assertSame(expected: 15.0, actual: $bik->rateB2B);
		self::assertSame(expected: 0.0, actual: $bik->rateB2C);
	}//end testReadsAndCastsParameters()

	/**
	 * Missing parameters take their defaults, and missing rates stay null.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$bik = $this->request(params: []);

		self::assertSame(expected: 0.0, actual: $bik->principal);
		self::assertSame(expected: 'B2B', actual: $bik->partyType);
		self::assertSame(expected: 0, actual: $bik->daysInArrears);
		self::assertSame(expected: '', actual: $bik->invoiceId);
		self::assertSame(expected: '', actual: $bik->effectiveDate);
		self::assertSame(expected: '', actual: $bik->calculatedOn);
		self::assertNull(actual: $bik->rateB2B);
		self::assertNull(actual: $bik->rateB2C);
	}//end testDefaults()

	/**
	 * Given dates are parsed in order; empty dates mean now.
	 *
	 * @return void
	 */
	public function testDates(): void {
		[$effective, $calculated] = $this->request(params: ['effectiveDate' => '2026-07-01', 'calculatedOn' => '2026-08-15'])->dates();

		self::assertSame(expected: '2026-07-01', actual: $effective->format('Y-m-d'));
		self::assertSame(expected: '2026-08-15', actual: $calculated->format('Y-m-d'));

		$before = new DateTimeImmutable();
		[$nowEffective, $nowCalculated] = $this->request(params: [])->dates();
		$after = new DateTimeImmutable();

		self::assertGreaterThanOrEqual(expected: $before, actual: $nowEffective);
		self::assertLessThanOrEqual(expected: $after, actual: $nowCalculated);
	}//end testDates()
}//end class
