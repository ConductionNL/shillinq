<?php

/**
 * PayrollScopeTest — format-checked payroll scope parameters.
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

use OCA\Shillinq\Controller\PayrollScope;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\PayrollScope.
 */
#[CoversClass(PayrollScope::class)]
final class PayrollScopeTest extends TestCase {

	/**
	 * Valid administration and period ids are read, with no employee.
	 *
	 * @return void
	 */
	public function testForPeriodReadsValidValues(): void {
		$params = ['administration_id' => ' adm-1 ', 'periode_id' => '2026.01', 'werknemer_id' => 'w-1'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$scope = PayrollScope::forPeriod(request: $request);

		self::assertSame(expected: 'adm-1', actual: $scope->administrationId());
		self::assertSame(expected: '2026.01', actual: $scope->periodId());
		self::assertSame(expected: '', actual: $scope->employeeId());
		self::assertNull(actual: $scope->firstBlank());
	}//end testForPeriodReadsValidValues()

	/**
	 * The employee id is read for an employee period.
	 *
	 * @return void
	 */
	public function testForEmployeePeriodReadsEmployee(): void {
		$params = ['administration_id' => 'adm-1', 'periode_id' => 'p-1', 'werknemer_id' => 'w_1'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$scope = PayrollScope::forEmployeePeriod(request: $request);

		self::assertSame(expected: 'w_1', actual: $scope->employeeId());
		self::assertNull(actual: $scope->firstBlank());
	}//end testForEmployeePeriodReadsEmployee()

	/**
	 * Blank or malformed values read empty and the first is reported in read order.
	 *
	 * @return void
	 */
	public function testFirstBlankNamesTheFirstInvalidValue(): void {
		$params = ['administration_id' => 'adm-1', 'werknemer_id' => 'bad id!', 'periode_id' => ''];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$scope = PayrollScope::forEmployeePeriod(request: $request);

		self::assertSame(expected: '', actual: $scope->employeeId());
		self::assertSame(expected: '', actual: $scope->periodId());
		self::assertSame(expected: 'werknemer_id is verplicht en moet een geldige identifier zijn', actual: $scope->firstBlank());
	}//end testFirstBlankNamesTheFirstInvalidValue()

	/**
	 * An id longer than 64 characters is refused.
	 *
	 * @return void
	 */
	public function testOverlongIdIsRefused(): void {
		$params = ['administration_id' => str_repeat('a', 65), 'periode_id' => 'p'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$scope = PayrollScope::forPeriod(request: $request);

		self::assertSame(expected: '', actual: $scope->administrationId());
		self::assertSame(expected: 'administration_id is verplicht en moet een geldige identifier zijn', actual: $scope->firstBlank());
	}//end testOverlongIdIsRefused()

	/**
	 * The log context names administration, period and failure.
	 *
	 * @return void
	 */
	public function testLogContext(): void {
		$params = ['administration_id' => 'adm-1', 'periode_id' => 'p-1'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$context = PayrollScope::forPeriod(request: $request)->logContext(e: new RuntimeException('boom'));

		self::assertSame(expected: ['administrationId' => 'adm-1', 'periodId' => 'p-1', 'exception' => 'boom'], actual: $context);
	}//end testLogContext()
}//end class
