<?php

/**
 * ReceiptNamesTest — receipt names keep their two refusal messages.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ReceiptNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ReceiptNames.
 */
#[CoversClass(ReceiptNames::class)]
final class ReceiptNamesTest extends TestCase {

	/**
	 * The constructed messages are kept.
	 *
	 * @return void
	 */
	public function testKeepsBothMessages(): void {
		$names = new ReceiptNames(invalidId: 'bad id', notFound: 'not found');

		self::assertSame(expected: 'bad id', actual: $names->invalidId);
		self::assertSame(expected: 'not found', actual: $names->notFound);
	}//end testKeepsBothMessages()
}//end class
