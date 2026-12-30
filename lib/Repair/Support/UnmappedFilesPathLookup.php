<?php

/**
 * UnmappedFilesPathLookup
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

use OCA\Shillinq\Kernel\Contracts\SourceDocumentAttachmentLookupInterface;
use Psr\Log\LoggerInterface;

/**
 * Answers that no attachment holds an old files path, and logs the path.
 *
 * Filinq, docudesk's successor, keeps no attachment record keyed on a files
 * path, so no old `docudesk://files/` link can be mapped today. Every such link
 * is therefore kept in `legacySourceDocumentUri` and cleared. The log line names
 * each path, so a later mapping can still rewrite those records from the kept value.
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
 */
class UnmappedFilesPathLookup implements SourceDocumentAttachmentLookupInterface {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs each path that could not be mapped.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * No attachment holds the path; log it and answer null.
	 *
	 * @param string $filesPath The part after `docudesk://files/`.
	 *
	 * @return string|null Always null.
	 *
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
	 */
	public function attachmentFor(string $filesPath): ?string {
		$this->logger->info(
			'Shillinq: old source document link has no attachment and is kept aside',
			['app' => 'shillinq', 'filesPath' => $filesPath]
		);
		return null;
	}//end attachmentFor()
}//end class
