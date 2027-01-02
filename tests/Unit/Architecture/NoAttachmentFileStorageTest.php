<?php

/**
 * Shillinq stores no attachment files: schemas declare no binary fields, no code reads an upload
 * outside the data imports, and there is no attachment mapper.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-001-source-document-attachment-for-every-bookkeeping-object-shall-consume-docudesk-via-a-foreign-key-uri-no-file-storage-in-shillinq
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class NoAttachmentFileStorageTest extends TestCase {

	/**
	 * The classes that read an uploaded file: data imports of a bank statement or a supplier invoice, not storage.
	 *
	 * @var list<string>
	 */
	private const ALLOWED_UPLOAD_READERS = ['lib/Controller/StatementBodyReader.php', 'lib/Controller/SupplierInvoiceImportController.php'];

	/**
	 * Property names that would hold a file's content or a list of attached files.
	 *
	 * @var string
	 */
	private const ATTACHMENT_PROPERTY = '/^(attachments?|fileContents?|fileData|blob|binaryContent)$/i';

	/**
	 * No schema declares a binary or base64 encoded property, or one named for attached file content.
	 *
	 * @return void
	 */
	public function testNoSchemaDeclaresAnAttachmentField(): void {
		$found = [];
		foreach ($this->files(directory: 'lib/Settings', extension: 'json') as $file) {
			$decoded = json_decode((string)file_get_contents($this->root().'/'.$file), true);
			if (is_array($decoded) === true) {
				$this->collect(node: $decoded, path: $file, found: $found);
			}
		}

		$this->assertSame(expected: [], actual: $found, message: 'Attachment storage fields in a schema: '.implode(', ', $found));
	}//end testNoSchemaDeclaresAnAttachmentField()

	/**
	 * Only the two data-import readers read an uploaded file.
	 *
	 * @return void
	 */
	public function testOnlyTheDataImportsReadAnUpload(): void {
		$readers = [];
		foreach ($this->files(directory: 'lib', extension: 'php') as $file) {
			$source = (string)file_get_contents($this->root().'/'.$file);
			if (preg_match('/getUploadedFile\s*\(|\$_FILES\b/', $source) === 1) {
				$readers[] = $file;
			}
		}

		sort($readers);
		$this->assertSame(expected: self::ALLOWED_UPLOAD_READERS, actual: $readers);
	}//end testOnlyTheDataImportsReadAnUpload()

	/**
	 * There is no attachment mapper or entity in the database layer.
	 *
	 * @return void
	 */
	public function testThereIsNoAttachmentMapper(): void {
		$attachments = array_values(array_filter($this->files(directory: 'lib/Db', extension: 'php'), static fn (string $file): bool => stripos(basename($file), 'Attachment') === 0));

		$this->assertSame(expected: [], actual: $attachments);
	}//end testThereIsNoAttachmentMapper()

	/**
	 * Walk a decoded schema for fields that store file content.
	 *
	 * @param array<mixed>  $node  The decoded JSON node.
	 * @param string        $path  The file the node came from.
	 * @param array<string> $found The findings, extended in place.
	 *
	 * @return void
	 */
	private function collect(array $node, string $path, array &$found): void {
		foreach ($node as $key => $value) {
			if (in_array($key, ['format'], true) === true && in_array($value, ['byte', 'binary'], true) === true) {
				$found[] = $path.' format '.$value;
			}

			if (in_array($key, ['contentEncoding', 'contentMediaType'], true) === true) {
				$found[] = $path.' '.$key;
			}

			if ($key === 'properties' && is_array($value) === true) {
				foreach (array_keys($value) as $property) {
					if (preg_match(self::ATTACHMENT_PROPERTY, (string)$property) === 1) {
						$found[] = $path.' property '.$property;
					}
				}
			}

			if (is_array($value) === true) {
				$this->collect(node: $value, path: $path, found: $found);
			}
		}
	}//end collect()

	/**
	 * The repository's files under a directory with an extension, relative to the root.
	 *
	 * @param string $directory The directory below the repository root.
	 * @param string $extension The file extension without a dot.
	 *
	 * @return list<string> The relative paths.
	 */
	private function files(string $directory, string $extension): array {
		$files    = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root().'/'.$directory, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() === $extension) {
				$files[] = ltrim(substr($file->getPathname(), strlen($this->root())), '/');
			}
		}

		return $files;
	}//end files()

	/**
	 * The repository root.
	 *
	 * @return string The absolute path.
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()
}//end class
