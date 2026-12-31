<?php

/**
 * XbrlMappingRegisterSchemaTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * An account is mapped to an XBRL concept of a taxonomy version.
 *
 * The register is the whole implementation: OpenRegister stores what the merged
 * `XBRLMapping` schema accepts.
 *
 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
 */
#[CoversNothing]
final class XbrlMappingRegisterSchemaTest extends TestCase {

	/**
	 * The account 1000 to CurrentAssets mapping for taxonomy 2026-01 passes the merged schema.
	 *
	 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
	 *
	 * @return void
	 */
	public function testAccount1000MapsToCurrentAssets(): void {
		self::assertSame(expected: [], actual: RegisterSchema::errors(slug: 'XBRLMapping', object: $this->mapping()));
	}//end testAccount1000MapsToCurrentAssets()

	/**
	 * A mapping without its taxonomy version is refused, so it cannot be checked against one.
	 *
	 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
	 *
	 * @return void
	 */
	public function testAMappingWithoutItsTaxonomyVersionIsRefused(): void {
		$mapping = $this->mapping();
		unset($mapping['taxonomyVersion']);

		self::assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'XBRLMapping', object: $mapping));
	}//end testAMappingWithoutItsTaxonomyVersionIsRefused()

	/**
	 * The mapping of account 1000 (by its object id) to CurrentAssets.
	 *
	 * @return array<string, mixed>
	 */
	private function mapping(): array {
		return [
			'sourceAccountId'   => '7c0f4b8e-1000-4a1b-9c2d-3e4f5a6b7c8d',
			'targetXBRLConcept' => 'http://xbrl.gl/concept/CurrentAssets',
			'taxonomyVersion'   => '2026-01',
			'mappingDate'       => '2026-01-01',
			'status'            => 'active',
			'administrationId'  => 'adm-1',
		];
	}//end mapping()
}//end class
