<?php

/**
 * AdministrationSchemaTest — the administration and schema are kept as given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\AdministrationSchema.
 */
#[CoversClass(AdministrationSchema::class)]
final class AdministrationSchemaTest extends TestCase {

	/**
	 * The constructed administration id and schema are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheAdministrationAndSchema(): void {
		$pair = new AdministrationSchema(administrationId: 'adm-1', schema: 'GLLine');

		self::assertSame(expected: 'adm-1', actual: $pair->administrationId);
		self::assertSame(expected: 'GLLine', actual: $pair->schema);
	}//end testKeepsTheAdministrationAndSchema()
}//end class
