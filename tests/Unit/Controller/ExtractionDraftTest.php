<?php

/**
 * ExtractionDraftTest — an extraction draft keeps its schema and id.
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

use OCA\Shillinq\Controller\ExtractionDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ExtractionDraft.
 */
#[CoversClass(ExtractionDraft::class)]
final class ExtractionDraftTest extends TestCase {

	/**
	 * The constructed schema and id are kept.
	 *
	 * @return void
	 */
	public function testKeepsSchemaAndId(): void {
		$draft = new ExtractionDraft(schema: 'SupplierInvoice', id: 'd-1');

		self::assertSame(expected: 'SupplierInvoice', actual: $draft->schema);
		self::assertSame(expected: 'd-1', actual: $draft->id);
	}//end testKeepsSchemaAndId()
}//end class
