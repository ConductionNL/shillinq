<?php

/**
 * Scenario tests for the source document foreign key of bookkeeping-document-attachment-integration.
 *
 * The test reads the merged register the way OpenRegister loads it.
 *
 * @category Test
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A bookkeeping register that references a source document holds a URI and the app it comes from.
 */
final class SourceDocumentForeignKeyScenariosTest extends TestCase {

	/**
	 * The registers of the spec's contract table.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function registers(): array {
		return [
			'JournalEntry'  => ['JournalEntry'],
			'APInvoice'     => ['APInvoice'],
			'ARInvoice'     => ['ARInvoice'],
			'BankStatement' => ['BankStatement'],
			'PaymentRun'    => ['PaymentRun'],
		];
	}//end registers()

	/**
	 * Scenario: Each bookkeeping register declares the FK field.
	 *
	 * @param string $slug The register's schema slug.
	 *
	 * @return void
	 */
	#[DataProvider('registers')]
	public function testTheRegisterDeclaresTheSourceDocumentUriAndItsApp(string $slug): void {
		$properties = RegisterSchema::schema(slug: $slug)['properties'];

		$this->assertArrayHasKey(key: 'sourceDocumentUri', array: $properties);
		$this->assertSame(expected: 'string', actual: $properties['sourceDocumentUri']['type']);
		$this->assertSame(expected: 'uri', actual: $properties['sourceDocumentUri']['format']);
		$this->assertTrue(condition: $properties['sourceDocumentUri']['nullable'], message: 'a record without a document stays valid');

		$this->assertArrayHasKey(key: 'sourceDocumentApp', array: $properties);
		$this->assertSame(expected: ['docudesk', 'external'], actual: $properties['sourceDocumentApp']['enum']);
	}//end testTheRegisterDeclaresTheSourceDocumentUriAndItsApp()
}//end class
