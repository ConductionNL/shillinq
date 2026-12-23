<?php

/**
 * InnovatieboxExportTest — the innovatiebox export keeps its scope and method and logs both.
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

use OCA\Shillinq\Controller\InnovatieboxExport;
use OCA\Shillinq\Controller\InnovatieboxYear;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\InnovatieboxExport.
 */
#[CoversClass(InnovatieboxExport::class)]
#[UsesClass(InnovatieboxYear::class)]
final class InnovatieboxExportTest extends TestCase {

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
	 * The year scope and method passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$scope = new InnovatieboxYear(request: $this->request(params: ['administration_id' => 'adm-1', 'financialYear' => '2026']));
		$export = new InnovatieboxExport(scope: $scope, method: 'pdf');

		self::assertSame(expected: $scope, actual: $export->scope);
		self::assertSame(expected: 'pdf', actual: $export->method);
	}//end testConstructedValuesAreKept()

	/**
	 * The log context names administration, year, method and failure message.
	 *
	 * @return void
	 */
	public function testLogContextNamesScopeMethodAndFailure(): void {
		$scope = new InnovatieboxYear(request: $this->request(params: ['administration_id' => 'adm-1', 'financialYear' => '2026']));
		$export = new InnovatieboxExport(scope: $scope, method: 'csv');

		self::assertSame(
			expected: [
				'administrationId' => 'adm-1',
				'financialYear' => '2026',
				'method' => 'csv',
				'exception' => 'boom',
			],
			actual: $export->logContext(e: new RuntimeException('boom'))
		);
	}//end testLogContextNamesScopeMethodAndFailure()
}//end class
