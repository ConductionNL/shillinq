<?php

/**
 * InnovatieboxYearTest — the administration and financial year of an innovatiebox request.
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

use OCA\Shillinq\Controller\InnovatieboxYear;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\InnovatieboxYear.
 */
#[CoversClass(InnovatieboxYear::class)]
final class InnovatieboxYearTest extends TestCase {

	/**
	 * Both parameters are read trimmed and the year converted.
	 *
	 * @return void
	 */
	public function testReadsTrimmedParameters(): void {
		$params = ['administration_id' => ' adm-1 ', 'financialYear' => ' 2025 '];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$year = new InnovatieboxYear(request: $request);

		self::assertSame(expected: 'adm-1', actual: $year->administrationId);
		self::assertSame(expected: '2025', actual: $year->financialYear);
		self::assertSame(expected: 2025, actual: $year->year());
	}//end testReadsTrimmedParameters()

	/**
	 * Missing parameters read empty and year 0.
	 *
	 * @return void
	 */
	public function testMissingParametersAreEmpty(): void {
		$params = [];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$year = new InnovatieboxYear(request: $request);

		self::assertSame(expected: '', actual: $year->administrationId);
		self::assertSame(expected: 0, actual: $year->year());
	}//end testMissingParametersAreEmpty()

	/**
	 * The log context names the administration, year and failure.
	 *
	 * @return void
	 */
	public function testLogContextCarriesScopeAndFailure(): void {
		$params = ['administration_id' => 'adm-1', 'financialYear' => '2025'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$context = (new InnovatieboxYear(request: $request))->logContext(e: new RuntimeException('boom'));

		self::assertSame(expected: ['administrationId' => 'adm-1', 'financialYear' => '2025', 'exception' => 'boom'], actual: $context);
	}//end testLogContextCarriesScopeAndFailure()
}//end class
