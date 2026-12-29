<?php

/**
 * Every bookkeeping record that links a source document validates the docudesk URI.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * APInvoice, APTransaction, ARInvoice and BankStatement validate `sourceDocumentUri`
 * through the merged register as OpenRegister would on save: a well-formed
 * `docudesk://attachments/<uuid>/<name>` passes, a malformed docudesk URI is refused,
 * and a URI of another scheme (an external source) skips the docudesk pattern. Each
 * also carries `sourceDocumentApp` (docudesk or external).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md
 */
final class SourceDocumentUriPatternTest extends TestCase {

	/**
	 * The schemas REQ-DA-002 names besides SupplierInvoice and Receipt.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function schemas(): array {
		return [
			'APInvoice'     => ['APInvoice'],
			'APTransaction' => ['APTransaction'],
			'ARInvoice'     => ['ARInvoice'],
			'BankStatement' => ['BankStatement'],
		];
	}//end schemas()

	/**
	 * Whether a property's declaration in the merged register refuses a value,
	 * validated as OpenRegister validates it on save.
	 *
	 * @param string              $slug     The schema slug.
	 * @param array<string,mixed> $object   The object.
	 * @param string              $property The property name.
	 *
	 * @return bool
	 */
	private static function refuses(string $slug, array $object, string $property): bool {
		$declaration = RegisterSchema::schema($slug)['properties'][$property] ?? null;
		self::assertIsArray($declaration, $slug . ' declares no ' . $property);
		unset($declaration['nullable']);

		return (new Validator())->validate(
			json_decode(json_encode($object[$property] ?? null, JSON_THROW_ON_ERROR)),
			json_encode($declaration, JSON_THROW_ON_ERROR)
		)->isValid() === false;
	}//end refuses()

	/**
	 * A valid docudesk URI is accepted.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 */
	#[DataProvider('schemas')]
	public function testAValidDocudeskUriIsAccepted(string $slug): void {
		$object = [
			'sourceDocumentUri' => 'docudesk://attachments/0d4e9c7f-1234-4567-89ab-cdef01234567/invoice.pdf',
			'sourceDocumentApp' => 'docudesk',
		];

		$this->assertFalse(self::refuses($slug, $object, 'sourceDocumentUri'));
		$this->assertFalse(self::refuses($slug, $object, 'sourceDocumentApp'));
	}//end testAValidDocudeskUriIsAccepted()

	/**
	 * A malformed docudesk URI is refused.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 */
	#[DataProvider('schemas')]
	public function testAMalformedDocudeskUriIsRefused(string $slug): void {
		foreach (['docudesk://not-a-uuid', 'docudesk://files/shillinq/ap/eneco-2026-04-0001.pdf'] as $uri) {
			$this->assertTrue(
				self::refuses($slug, ['sourceDocumentUri' => $uri, 'sourceDocumentApp' => 'docudesk'], 'sourceDocumentUri'),
				$slug . ' accepts ' . $uri
			);
		}
	}//end testAMalformedDocudeskUriIsRefused()

	/**
	 * An external URI skips the docudesk pattern; an unknown app is refused.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 */
	#[DataProvider('schemas')]
	public function testAnExternalUriSkipsTheDocudeskPattern(string $slug): void {
		$external = ['sourceDocumentUri' => 'https://archive.example.org/statements/2026-04.xml', 'sourceDocumentApp' => 'external'];

		$this->assertFalse(self::refuses($slug, $external, 'sourceDocumentUri'));
		$this->assertTrue(self::refuses($slug, ['sourceDocumentApp' => 'dropbox'], 'sourceDocumentApp'));
	}//end testAnExternalUriSkipsTheDocudeskPattern()

	/**
	 * Every shipped seed and mock object of these schemas carries a URI the pattern accepts.
	 *
	 * @return void
	 */
	public function testTheShippedObjectsCarryAValidUri(): void {
		$slugs   = array_keys(self::schemas());
		$pattern = RegisterSchema::schema('APInvoice')['properties']['sourceDocumentUri']['pattern'];
		$checked = 0;

		$files = [
			dirname(__DIR__, 3) . '/lib/Settings/shillinq_mock_register.json',
			dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-accounts-payable-core.json',
		];
		foreach ($files as $file) {
			$config = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($config['components']['objects'] ?? []) as $object) {
				$schema = ($object['@self']['schema'] ?? '');
				if (in_array($schema, $slugs, true) === false || isset($object['sourceDocumentUri']) === false) {
					continue;
				}

				$this->assertMatchesRegularExpression('#' . $pattern . '#', $object['sourceDocumentUri'], $schema . ' in ' . basename($file));
				$checked++;
			}
		}

		$this->assertGreaterThan(0, $checked);
	}//end testTheShippedObjectsCarryAValidUri()
}//end class
