<?php

/**
 * Unit tests for DraftRunCriteria: request parsing and completeness.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\DraftRunCriteria;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

final class DraftRunCriteriaTest extends TestCase {
	/**
	 * Build a request returning the given params.
	 *
	 * @param array<string, string> $params Request params.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		return $request;

	}//end request()

	/**
	 * A full valid request is complete and the IBAN is normalised.
	 *
	 * @return void
	 */
	public function testCompleteRequestNormalisesIban(): void {
		$criteria = new DraftRunCriteria(
			request: $this->request(
				[
					'dueOnOrBefore'     => '2026-12-31',
					'executionDate'     => '2027-01-05',
					'debtorAccountIban' => 'nl91 abna 0417 1643 00',
				]
			),
			administrationId: 'adm-1',
		);

		self::assertSame('adm-1', $criteria->administrationId);
		self::assertSame('NL91ABNA0417164300', $criteria->debtorIban);
		self::assertTrue($criteria->isComplete());

	}//end testCompleteRequestNormalisesIban()

	/**
	 * Each missing part makes the criteria incomplete.
	 *
	 * @return void
	 */
	public function testMissingPartsAreIncomplete(): void {
		$full = [
			'dueOnOrBefore'     => '2026-12-31',
			'executionDate'     => '2027-01-05',
			'debtorAccountIban' => 'NL91ABNA0417164300',
		];
		foreach (array_keys($full) as $missing) {
			$params = $full;
			unset($params[$missing]);
			$criteria = new DraftRunCriteria(request: $this->request($params), administrationId: 'a');
			self::assertFalse($criteria->isComplete(), $missing);
		}

	}//end testMissingPartsAreIncomplete()

	/**
	 * Impossible or loosely formatted dates are rejected.
	 *
	 * @return void
	 */
	public function testInvalidDatesAreIncomplete(): void {
		foreach (['2026-02-30', '2026-1-5', '31-12-2026', 'tomorrow'] as $bad) {
			$criteria = new DraftRunCriteria(
				request: $this->request(
					[
						'dueOnOrBefore'     => $bad,
						'executionDate'     => '2027-01-05',
						'debtorAccountIban' => 'NL91ABNA0417164300',
					]
				),
				administrationId: 'a',
			);
			self::assertFalse($criteria->isComplete(), $bad);
		}

	}//end testInvalidDatesAreIncomplete()
}//end class
