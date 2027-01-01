<?php

/**
 * Unit tests for EntityResidence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\EntityResidence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two-letter tax residence of a group entity: tax residency first, else jurisdiction.
 */
final class EntityResidenceTest extends TestCase {

	/**
	 * What the residence of an entity is, for each way its two fields can be filled.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function entities(): array {
		return [
			'tax residency wins over jurisdiction'            => [['taxResidency' => 'NL', 'jurisdiction' => 'DE'], 'NL'],
			'jurisdiction is the fallback'                    => [['jurisdiction' => 'DE'], 'DE'],
			'lower case is upper-cased'                       => [['taxResidency' => 'nl'], 'NL'],
			'surrounding space is trimmed'                    => [['taxResidency' => '  be '], 'BE'],
			'an invalid residency falls back to jurisdiction' => [['taxResidency' => 'NLD', 'jurisdiction' => 'FR'], 'FR'],
			'an empty residency falls back to jurisdiction'   => [['taxResidency' => '', 'jurisdiction' => 'FR'], 'FR'],
			'a one-letter code is refused'                    => [['taxResidency' => 'N'], ''],
			'digits are refused'                              => [['taxResidency' => '12', 'jurisdiction' => '3A'], ''],
			'both invalid gives an empty string'              => [['taxResidency' => 'NLD', 'jurisdiction' => 'Germany'], ''],
			'no fields gives an empty string'                 => [[], ''],
			'null fields give an empty string'                => [['taxResidency' => null, 'jurisdiction' => null], ''],
		];
	}//end entities()

	/**
	 * The residence of an entity is its valid two-letter code, upper case, or an empty string.
	 *
	 * @param array<string, mixed> $entity   The entity.
	 * @param string               $expected The residence code.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testTheResidenceIsTheFirstValidTwoLetterCode(array $entity, string $expected): void {
		self::assertSame($expected, EntityResidence::codeOf($entity));
	}//end testTheResidenceIsTheFirstValidTwoLetterCode()
}//end class
