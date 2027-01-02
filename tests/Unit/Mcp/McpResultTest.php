<?php

/**
 * Unit tests for the structured answers a tool gives.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Mcp;

use OCA\Shillinq\Mcp\McpResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A tool answers with a result or a structured error; the error is recognised as one.
 */
#[CoversClass(McpResult::class)]
final class McpResultTest extends TestCase {
	/**
	 * An error carries the flag, its code and its message.
	 *
	 * @return void
	 */
	public function testErrorCarriesCodeAndMessage(): void {
		$error = McpResult::error(code: 'not_found', message: 'No such invoice.');

		$this->assertSame(
			expected: ['isError' => true, 'error' => 'not_found', 'message' => 'No such invoice.'],
			actual: $error
		);
	}//end testErrorCarriesCodeAndMessage()

	/**
	 * A built error is recognised as an error.
	 *
	 * @return void
	 */
	public function testAnErrorIsAnError(): void {
		$this->assertTrue(condition: McpResult::isError(result: McpResult::error(code: 'failed', message: 'x')));
	}//end testAnErrorIsAnError()

	/**
	 * Plain results, and a flag that is not strictly true, are not errors.
	 *
	 * @return void
	 */
	public function testOtherAnswersAreNotErrors(): void {
		$this->assertFalse(condition: McpResult::isError(result: []));
		$this->assertFalse(condition: McpResult::isError(result: ['id' => 'inv-1']));
		$this->assertFalse(condition: McpResult::isError(result: ['isError' => false]));
		$this->assertFalse(condition: McpResult::isError(result: ['isError' => 'true']));
	}//end testOtherAnswersAreNotErrors()
}//end class
