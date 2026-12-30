<?php

/**
 * Unit tests for ArchivableDocument.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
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

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\ArchivableDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A filed Document row is read with its fallbacks, and is identified only
 * when it names both its document and its administration.
 */
#[CoversClass(\OCA\Shillinq\BackgroundJob\ArchivableDocument::class)]
final class ArchivableDocumentTest extends TestCase {
	/**
	 * The primary fields win over their fallbacks.
	 *
	 * @return void
	 */
	public function testThePrimaryFieldsAreRead(): void {
		$doc = new ArchivableDocument(
			[
				'id' => 'doc-1',
				'documentNumber' => 'D-0001',
				'administrationId' => 'adm-1',
				'filedAt' => '2026-03-01',
				'documentDate' => '2026-02-01',
			]
		);

		$this->assertSame('doc-1', $doc->documentId);
		$this->assertSame('adm-1', $doc->administrationId);
		$this->assertSame('2026-03-01', $doc->filedAt);
		$this->assertTrue($doc->isIdentified());
	}//end testThePrimaryFieldsAreRead()

	/**
	 * Without an id or filedAt, the document number and date stand in.
	 *
	 * @return void
	 */
	public function testTheFallbacksAreRead(): void {
		$doc = new ArchivableDocument(['documentNumber' => 'D-0002', 'administrationId' => 'adm-2', 'documentDate' => '2026-02-01']);

		$this->assertSame('D-0002', $doc->documentId);
		$this->assertSame('2026-02-01', $doc->filedAt);
		$this->assertTrue($doc->isIdentified());
	}//end testTheFallbacksAreRead()

	/**
	 * A row missing either identifier is not identified.
	 *
	 * @return void
	 */
	public function testARowMissingAnIdentifierIsNotIdentified(): void {
		$this->assertFalse((new ArchivableDocument(['id' => 'doc-3']))->isIdentified());
		$this->assertFalse((new ArchivableDocument(['administrationId' => 'adm-3']))->isIdentified());
		$this->assertSame('', (new ArchivableDocument([]))->filedAt);
	}//end testARowMissingAnIdentifierIsNotIdentified()
}//end class
