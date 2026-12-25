<?php

/**
 * NrvWriteDownRequestTest — the request is read, validated and its NRV map parsed.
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

use OCA\Shillinq\Controller\NrvWriteDownRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\NrvWriteDownRequest.
 */
#[CoversClass(NrvWriteDownRequest::class)]
final class NrvWriteDownRequestTest extends TestCase {

	/**
	 * Build a request from parameters, with the request's own defaults for missing ones.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return NrvWriteDownRequest
	 */
	private function request(array $params): NrvWriteDownRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default=null) use ($params): mixed {
				if (array_key_exists($key, $params) === true) {
					return $params[$key];
				}

				return $default;
			}
		);

		return new NrvWriteDownRequest(request: $request);
	}//end request()

	/**
	 * Ids are read and trimmed, and a filled request is complete and well-formed.
	 *
	 * @return void
	 */
	public function testReadsACompleteRequest(): void {
		$nrv = $this->request(params: ['administration_id' => ' adm-1 ', 'period_id' => '2026-12', 'nrv_by_sku' => ['SKU-1' => '12.5']]);

		self::assertSame(expected: 'adm-1', actual: $nrv->administrationId);
		self::assertSame(expected: '2026-12', actual: $nrv->periodId);
		self::assertTrue(condition: $nrv->isComplete());
		self::assertTrue(condition: $nrv->isWellFormed());
		self::assertSame(expected: ['SKU-1' => 12.5], actual: $nrv->nrvBySku());
	}//end testReadsACompleteRequest()

	/**
	 * A missing id, a non-array or empty NRV map makes the request incomplete.
	 *
	 * @return void
	 */
	public function testIncompleteRequests(): void {
		self::assertFalse(condition: $this->request(params: ['period_id' => 'p', 'nrv_by_sku' => ['a' => 1]])->isComplete());
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'a', 'nrv_by_sku' => ['a' => 1]])->isComplete());
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'a', 'period_id' => 'p'])->isComplete());
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'a', 'period_id' => 'p', 'nrv_by_sku' => 'x'])->isComplete());
	}//end testIncompleteRequests()

	/**
	 * Ids with characters outside the allowed set, or a too-long period, are not well-formed.
	 *
	 * @return void
	 */
	public function testMalformedIds(): void {
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'adm<1>', 'period_id' => 'p'])->isWellFormed());
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'adm-1', 'period_id' => '2026/12'])->isWellFormed());
		self::assertFalse(condition: $this->request(params: ['administration_id' => 'adm-1', 'period_id' => str_repeat('9', 33)])->isWellFormed());
		self::assertTrue(condition: $this->request(params: ['administration_id' => 'org/adm 1:x', 'period_id' => str_repeat('9', 32)])->isWellFormed());
	}//end testMalformedIds()

	/**
	 * A blank SKU, a malformed SKU or a non-numeric value rejects the whole map.
	 *
	 * @return void
	 */
	public function testRejectsAnInvalidEntry(): void {
		self::assertNull(actual: $this->request(params: ['nrv_by_sku' => ['SKU-1' => 1, ' ' => 2]])->nrvBySku());
		self::assertNull(actual: $this->request(params: ['nrv_by_sku' => ['SKU<1>' => 1]])->nrvBySku());
		self::assertNull(actual: $this->request(params: ['nrv_by_sku' => ['SKU-1' => 'lots']])->nrvBySku());
		self::assertSame(
			expected: ['SKU-1' => 3.0, '42' => 0.5],
			actual: $this->request(params: ['nrv_by_sku' => [' SKU-1 ' => 3, 42 => '0.5']])->nrvBySku()
		);
	}//end testRejectsAnInvalidEntry()
}//end class
