<?php

/**
 * LegacySourceDocumentUri
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair\Support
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
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair\Support;

/**
 * Brings a record's `docudesk://files/...` source-document link to the attachment form, or moves it aside.
 *
 * The stricter pattern on `sourceDocumentUri` refuses the old files form, so a record that still holds one
 * cannot be saved again. A link whose file maps to an attachment is rewritten to
 * `docudesk://attachments/<uuid>/<filename>`; any other is kept in `legacySourceDocumentUri` and cleared.
 */
class LegacySourceDocumentUri {
	public const REWRITTEN    = 'rewritten';
	public const MOVED_ASIDE  = 'movedAside';
	public const FIELD        = 'sourceDocumentUri';
	public const ASIDE_FIELD  = 'legacySourceDocumentUri';
	private const FILES_PREFIX = 'docudesk://files/';

	/**
	 * The record with its old link rewritten or moved aside, and which of the two happened.
	 *
	 * @param array<string, mixed> $record  The stored record.
	 * @param callable             $resolve `fn(string $filesPath): ?string`, the attachment uuid for a files path, or null.
	 *
	 * @return array{0: array<string, mixed>, 1: string|null} The record and the outcome; null when nothing changed.
	 *
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
	 */
	public function repaired(array $record, callable $resolve): array {
		$uri = $record[self::FIELD] ?? null;
		if (is_string($uri) === false || str_starts_with($uri, self::FILES_PREFIX) === false) {
			return [$record, null];
		}

		$rewritten = $this->attachmentUri(path: substr($uri, strlen(self::FILES_PREFIX)), resolve: $resolve);
		if ($rewritten !== null) {
			$record[self::FIELD] = $rewritten;
			return [$record, self::REWRITTEN];
		}

		$record[self::ASIDE_FIELD] = $uri;
		$record[self::FIELD]       = null;
		return [$record, self::MOVED_ASIDE];
	}//end repaired()

	/**
	 * The attachment form of a files path, or null when no attachment is known for it.
	 *
	 * @param string   $path    The path after the files prefix.
	 * @param callable $resolve `fn(string $filesPath): ?string`.
	 *
	 * @return string|null The attachment uri, or null.
	 */
	private function attachmentUri(string $path, callable $resolve): ?string {
		$fileName = basename($path);
		if ($path === '' || $fileName === '') {
			return null;
		}

		$uuid = $resolve($path);
		if (is_string($uuid) === false || preg_match('/^[a-f0-9-]{36}$/', $uuid) !== 1) {
			return null;
		}

		return 'docudesk://attachments/'.$uuid.'/'.$fileName;
	}//end attachmentUri()
}//end class
