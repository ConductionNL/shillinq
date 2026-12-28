<?php

/**
 * UnmappedFilesPathLookupTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Repair\Support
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

namespace OCA\Shillinq\Tests\Unit\Repair\Support;

use OCA\Shillinq\Repair\Support\LegacySourceDocumentUri;
use OCA\Shillinq\Repair\Support\UnmappedFilesPathLookup;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * No old files path maps to an attachment today, so every old link is kept aside, and its path is logged.
 */
class UnmappedFilesPathLookupTest extends TestCase {
	/**
	 * A path maps to no attachment, and the path is logged.
	 *
	 * @return void
	 */
	public function testAPathMapsToNoAttachmentAndIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->with($this->anything(), $this->callback(callback: static fn (array $context): bool => $context['filesPath'] === 'inbox/factuur-17.pdf'));

		$this->assertNull(actual: (new UnmappedFilesPathLookup(logger: $logger))->attachmentFor(filesPath: 'inbox/factuur-17.pdf'));
	}//end testAPathMapsToNoAttachmentAndIsLogged()

	/**
	 * With this lookup, an old link is kept in legacySourceDocumentUri and cleared.
	 *
	 * @return void
	 */
	public function testWithThisLookupAnOldLinkIsKeptAsideAndCleared(): void {
		$lookup = new UnmappedFilesPathLookup(logger: $this->createMock(originalClassName: LoggerInterface::class));

		[$record, $outcome] = (new LegacySourceDocumentUri())->repaired(
			record: ['id' => 'i1', 'sourceDocumentUri' => 'docudesk://files/inbox/factuur-17.pdf'],
			resolve: static fn (string $path): ?string => $lookup->attachmentFor(filesPath: $path)
		);

		$this->assertSame(expected: LegacySourceDocumentUri::MOVED_ASIDE, actual: $outcome);
		$this->assertSame(expected: 'docudesk://files/inbox/factuur-17.pdf', actual: $record['legacySourceDocumentUri']);
		$this->assertNull(actual: $record['sourceDocumentUri']);
	}//end testWithThisLookupAnOldLinkIsKeptAsideAndCleared()
}//end class
