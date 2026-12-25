<?php

/**
 * InboundDocumentTest — an inbound e-invoice keeps its sender, payload and receipt time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\InboundDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\EInvoice\InboundDocument.
 */
#[CoversClass(InboundDocument::class)]
final class InboundDocumentTest extends TestCase {

	/**
	 * The constructed values are kept.
	 *
	 * @return void
	 */
	public function testKeepsSenderPayloadAndReceivedAt(): void {
		$doc = new InboundDocument(senderPeppolId: '0106:123', payloadReference: '/in/a.xml', receivedAt: '2026-01-02T03:04:05Z');

		self::assertSame(expected: '0106:123', actual: $doc->senderPeppolId);
		self::assertSame(expected: '/in/a.xml', actual: $doc->payloadReference);
		self::assertSame(expected: '2026-01-02T03:04:05Z', actual: $doc->receivedAt);
	}//end testKeepsSenderPayloadAndReceivedAt()
}//end class
