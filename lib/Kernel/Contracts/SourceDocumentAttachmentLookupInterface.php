<?php

/**
 * SourceDocumentAttachmentLookupInterface
 *
 * @category Contracts
 * @package  OCA\Shillinq\Kernel\Contracts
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

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Finds the attachment that a file named by an old `docudesk://files/<path>` link became.
 */
interface SourceDocumentAttachmentLookupInterface {
	/**
	 * The attachment uuid for a files path, or null when no attachment holds that file.
	 *
	 * @param string $filesPath The part after `docudesk://files/`.
	 *
	 * @return string|null The attachment uuid.
	 *
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
	 */
	public function attachmentFor(string $filesPath): ?string;
}//end interface
