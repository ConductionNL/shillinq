<?php

/**
 * SubjectCostQuery Unit Tests
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * @spec openspec/specs/subject-cost-aggregation/spec.md#requirement-a-subject-cost-is-reachable-over-http
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\SubjectCostQuery;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject-cost query reads its parameters trimmed and judges them.
 */
#[CoversClass(\OCA\Shillinq\Controller\SubjectCostQuery::class)]
final class SubjectCostQueryTest extends TestCase {

	/**
	 * The query over the given request parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return SubjectCostQuery
	 */
	private function query(array $params): SubjectCostQuery {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new SubjectCostQuery(request: $request);

	}//end query()

	/**
	 * Every parameter is read trimmed; a subject and a month are well formed.
	 *
	 * @return void
	 */
	public function testTheParametersAreReadTrimmed(): void {
		$query = $this->query(['subjectApp' => ' dossiq ', 'subjectId' => ' case-7 ', 'period' => ' 2026-09 ', 'administrationId' => ' adm-1 ']);

		self::assertSame(['dossiq', 'case-7', '2026-09', 'adm-1'], [$query->subjectApp, $query->subjectId, $query->period, $query->administrationId]);
		self::assertTrue($query->hasSubject());
		self::assertTrue($query->periodWellFormed());

	}//end testTheParametersAreReadTrimmed()

	/**
	 * A missing subject half is no subject; no period is well formed, a
	 * period that is not YYYY-MM is not.
	 *
	 * @return void
	 */
	public function testMissingOrMalformedParameters(): void {
		$bare = $this->query([]);
		self::assertSame('', $bare->administrationId);
		self::assertFalse($bare->hasSubject());
		self::assertTrue($bare->periodWellFormed());

		$half = $this->query(['subjectApp' => 'dossiq', 'subjectId' => '  ', 'period' => '2026-9']);
		self::assertFalse($half->hasSubject());
		self::assertFalse($half->periodWellFormed());

	}//end testMissingOrMalformedParameters()
}//end class
