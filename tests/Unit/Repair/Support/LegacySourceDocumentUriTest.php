<?php

/**
 * LegacySourceDocumentUriTest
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
use PHPUnit\Framework\TestCase;

/**
 * An old docudesk files link is rewritten when its file maps to an attachment, else moved aside.
 */
class LegacySourceDocumentUriTest extends TestCase {
	private const UUID = '0b7f5147-d098-4dbb-817e-2b8f13f2fdd5';

	public function testALinkWhoseFileMapsToAnAttachmentIsRewritten(): void {
		[$record, $outcome] = (new LegacySourceDocumentUri())->repaired(
			['id' => 'i1', 'sourceDocumentUri' => 'docudesk://files/inbox/factuur-17.pdf'],
			static fn (string $path): ?string => ($path === 'inbox/factuur-17.pdf' ? self::UUID : null)
		);

		$this->assertSame(LegacySourceDocumentUri::REWRITTEN, $outcome);
		$this->assertSame(['id' => 'i1', 'sourceDocumentUri' => 'docudesk://attachments/'.self::UUID.'/factuur-17.pdf'], $record);
	}

	public function testALinkThatCannotBeResolvedIsKeptAsideAndCleared(): void {
		[$record, $outcome] = (new LegacySourceDocumentUri())->repaired(
			['sourceDocumentUri' => 'docudesk://files/gone.pdf'],
			static fn (string $path): ?string => null
		);

		$this->assertSame(LegacySourceDocumentUri::MOVED_ASIDE, $outcome);
		$this->assertNull($record['sourceDocumentUri']);
		$this->assertSame('docudesk://files/gone.pdf', $record['legacySourceDocumentUri']);
	}

	public function testAResolverAnswerThatIsNoUuidCountsAsUnresolved(): void {
		[, $outcome] = (new LegacySourceDocumentUri())->repaired(
			['sourceDocumentUri' => 'docudesk://files/a.pdf'],
			static fn (string $path): ?string => 'not-a-uuid'
		);

		$this->assertSame(LegacySourceDocumentUri::MOVED_ASIDE, $outcome);
	}

	public function testOtherLinksAndASecondRunChangeNothing(): void {
		$repair = new LegacySourceDocumentUri();
		$never  = function (string $path): ?string {
			$this->fail('the resolver must not be asked for '.$path);
		};

		foreach ([
			['sourceDocumentUri' => 'docudesk://attachments/'.self::UUID.'/a.pdf'],
			['sourceDocumentUri' => 'https://example.nl/a.pdf'],
			['sourceDocumentUri' => null, 'legacySourceDocumentUri' => 'docudesk://files/gone.pdf'],
			[],
		] as $record) {
			$this->assertSame([$record, null], $repair->repaired($record, $never));
		}
	}
}
