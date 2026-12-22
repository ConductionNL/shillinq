<?php

/**
 * DuplicateCandidateTest — whether a record duplicates a supplier invoice.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Purchasing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Purchasing;

use OCA\Shillinq\Service\Purchasing\DuplicateCandidate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Purchasing\DuplicateCandidate.
 */
#[CoversClass(DuplicateCandidate::class)]
final class DuplicateCandidateTest extends TestCase {

	/**
	 * A record of the same payee that is not ignored is a duplicate.
	 *
	 * @return void
	 */
	public function testSamePayeeNotIgnoredMatches(): void {
		$candidate = new DuplicateCandidate(supplierId: 's-1', ignoreIds: ['inv-1']);

		self::assertTrue(condition: $candidate->matches(record: ['id' => 'inv-2', 'payee' => 's-1'], supplierField: 'payee'));
	}//end testSamePayeeNotIgnoredMatches()

	/**
	 * An ignored record is never a duplicate.
	 *
	 * @return void
	 */
	public function testIgnoredRecordDoesNotMatch(): void {
		$candidate = new DuplicateCandidate(supplierId: 's-1', ignoreIds: ['inv-1', 'ap-1']);

		self::assertFalse(condition: $candidate->matches(record: ['id' => 'ap-1', 'payee' => 's-1'], supplierField: 'payee'));
	}//end testIgnoredRecordDoesNotMatch()

	/**
	 * Another payee or a missing supplier field is not a duplicate.
	 *
	 * @return void
	 */
	public function testOtherPayeeOrMissingFieldDoesNotMatch(): void {
		$candidate = new DuplicateCandidate(supplierId: 's-1', ignoreIds: []);

		self::assertFalse(condition: $candidate->matches(record: ['id' => 'x', 'payee' => 's-2'], supplierField: 'payee'));
		self::assertFalse(condition: $candidate->matches(record: ['id' => 'x', 'supplier' => 's-1'], supplierField: 'payee'));
	}//end testOtherPayeeOrMissingFieldDoesNotMatch()
}//end class
