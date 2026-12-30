<?php

/**
 * Unit tests for how the register declares the `sourceDocumentUri` field that links a bookkeeping record to a
 * docudesk attachment: the schemas that validate the docudesk URI shape and which URIs that shape accepts (REQ-DA-002).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads the merged register schemas the way the app imports them.
 */
class SourceDocumentUriSchemaTest extends TestCase {

	/**
	 * The schemas that declare the docudesk URI pattern.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function patternedSchemas(): array {
		return [
			'supplier invoice' => ['SupplierInvoice'],
			'receipt'          => ['Receipt'],
		];

	}//end patternedSchemas()

	/**
	 * A docudesk attachment URI with a uuid and a file name matches the declared pattern, and a URI without them does not.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#scenario-valid-docudesk-uri-is-accepted
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#scenario-malformed-docudesk-uri-is-rejected
	 */
	#[DataProvider('patternedSchemas')]
	public function testTheDocudeskPatternAcceptsAnAttachmentUriAndRefusesAMalformedOne(string $slug): void {
		$field   = RegisterSchema::schema($slug)['properties']['sourceDocumentUri'];
		$pattern = '~' . $field['pattern'] . '~';

		$this->assertSame('uri', $field['format']);
		$this->assertSame(1, preg_match($pattern, 'docudesk://attachments/0d4e9c7f-1234-4567-89ab-cdef01234567/invoice.pdf'));
		$this->assertSame(0, preg_match($pattern, 'docudesk://not-a-uuid'));
		$this->assertSame(0, preg_match($pattern, 'docudesk://attachments/0d4e9c7f-1234-4567-89ab-cdef01234567/'), 'A file name is required.');
		$this->assertSame(0, preg_match($pattern, 'https://example.nl/invoice.pdf'));

	}//end testTheDocudeskPatternAcceptsAnAttachmentUriAndRefusesAMalformedOne()
}//end class
