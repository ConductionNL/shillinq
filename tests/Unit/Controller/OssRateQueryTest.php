<?php

/**
 * OssRateQueryTest — the trimmed OSS rate lookup parameters.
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

use OCA\Shillinq\Controller\OssRateQuery;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\OssRateQuery.
 */
#[CoversClass(OssRateQuery::class)]
final class OssRateQueryTest extends TestCase {

	/**
	 * The country is upper-cased and every value trimmed.
	 *
	 * @return void
	 */
	public function testReadsTrimmedAndUpperCasedValues(): void {
		$params = ['country' => ' de ', 'category' => ' reduced ', 'date' => ' 2026-01-15 '];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$query = OssRateQuery::fromRequest(request: $request);

		self::assertSame(expected: 'DE', actual: $query->country());
		self::assertSame(expected: 'reduced', actual: $query->category());
		self::assertSame(expected: '2026-01-15', actual: $query->date());
		self::assertNull(actual: $query->formatError());
	}//end testReadsTrimmedAndUpperCasedValues()

	/**
	 * An absent category defaults to standard.
	 *
	 * @return void
	 */
	public function testCategoryDefaultsToStandard(): void {
		$params = ['country' => 'NL', 'date' => '2026-01-15'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		self::assertSame(expected: 'standard', actual: OssRateQuery::fromRequest(request: $request)->category());
	}//end testCategoryDefaultsToStandard()

	/**
	 * A malformed country is reported before a malformed date.
	 *
	 * @return void
	 */
	public function testMalformedCountryIsReportedFirst(): void {
		$params = ['country' => 'NLD', 'date' => 'bad'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		self::assertSame(expected: 'country must be an ISO 3166-1 alpha-2 code', actual: OssRateQuery::fromRequest(request: $request)->formatError());
	}//end testMalformedCountryIsReportedFirst()

	/**
	 * A malformed date with a valid country is reported.
	 *
	 * @return void
	 */
	public function testMalformedDateIsReported(): void {
		$params = ['country' => 'NL', 'date' => '15-01-2026'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		self::assertSame(expected: 'date must be YYYY-MM-DD', actual: OssRateQuery::fromRequest(request: $request)->formatError());
	}//end testMalformedDateIsReported()
}//end class
