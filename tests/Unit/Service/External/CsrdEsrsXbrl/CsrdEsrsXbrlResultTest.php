<?php

/**
 * Unit tests for CsrdEsrsXbrlResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\CsrdEsrsXbrl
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

namespace OCA\Shillinq\Tests\Unit\Service\External\CsrdEsrsXbrl;

use OCA\Shillinq\Service\External\CsrdEsrsXbrl\CsrdEsrsXbrlResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The result value object keeps every field it is given and defaults extras to [].
 */
#[CoversClass(\OCA\Shillinq\Service\External\CsrdEsrsXbrl\CsrdEsrsXbrlResult::class)]
final class CsrdEsrsXbrlResultTest extends TestCase {

	/**
	 * Every constructor argument is exposed unchanged; extras defaults to an empty array.
	 *
	 * @return void
	 */
	public function testItKeepsItsFields(): void {
		$result = new CsrdEsrsXbrlResult(
			status: 'generated',
			documentId: 'doc-1',
			taxonomyVersion: 'esrs-2024',
			contentType: 'application/xhtml+xml',
			payloadRef: 'files/doc-1.xhtml',
			missingMandatory: ['E1-6'],
			dormant: false
		);

		self::assertSame('generated', $result->status);
		self::assertSame('doc-1', $result->documentId);
		self::assertSame('esrs-2024', $result->taxonomyVersion);
		self::assertSame('application/xhtml+xml', $result->contentType);
		self::assertSame('files/doc-1.xhtml', $result->payloadRef);
		self::assertSame(['E1-6'], $result->missingMandatory);
		self::assertFalse($result->dormant);
		self::assertSame([], $result->extras);

	}//end testItKeepsItsFields()
}//end class
