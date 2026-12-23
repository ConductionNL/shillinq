<?php

/**
 * KlantbeeldPageQueryTest — the klantbeeld page query builds its path and paged results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Pipelinq
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Pipelinq;

use OCA\Shillinq\Kernel\Model\KlantbeeldResult;
use OCA\Shillinq\Service\Pipelinq\KlantbeeldPageQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Pipelinq\KlantbeeldPageQuery.
 */
#[CoversClass(KlantbeeldPageQuery::class)]
#[UsesClass(KlantbeeldResult::class)]
final class KlantbeeldPageQueryTest extends TestCase {

	/**
	 * The default page is five from zero and the contact id is URL-encoded.
	 *
	 * @return void
	 */
	public function testDefaultsAndPath(): void {
		$query = new KlantbeeldPageQuery(externalId: 'a b/c');

		self::assertSame(expected: 'a b/c', actual: $query->externalId);
		self::assertSame(expected: 5, actual: $query->limit);
		self::assertSame(expected: 0, actual: $query->offset);
		self::assertSame(expected: '/api/v1/contacts/a%20b%2Fc/klantbeeld?limit=5&offset=0', actual: $query->path());
	}//end testDefaultsAndPath()

	/**
	 * A changed page is reflected in the path.
	 *
	 * @return void
	 */
	public function testPathFollowsThePage(): void {
		$query = new KlantbeeldPageQuery(externalId: 'c-1');
		$query->limit = 20;
		$query->offset = 40;

		self::assertSame(expected: '/api/v1/contacts/c-1/klantbeeld?limit=20&offset=40', actual: $query->path());
	}//end testPathFollowsThePage()

	/**
	 * Available and unavailable results carry the page; only the latter is unavailable.
	 *
	 * @return void
	 */
	public function testAvailableAndUnavailableCarryThePage(): void {
		$query = new KlantbeeldPageQuery(externalId: 'c-1');
		$query->limit = 10;
		$query->offset = 30;

		$available = $query->available(transactions: []);
		$unavailable = $query->unavailable();

		self::assertFalse(condition: $available->isUnavailable());
		self::assertSame(expected: 10, actual: $available->limit);
		self::assertSame(expected: 30, actual: $available->offset);
		self::assertTrue(condition: $unavailable->isUnavailable());
		self::assertSame(expected: 10, actual: $unavailable->limit);
		self::assertSame(expected: 30, actual: $unavailable->offset);
	}//end testAvailableAndUnavailableCarryThePage()
}//end class
