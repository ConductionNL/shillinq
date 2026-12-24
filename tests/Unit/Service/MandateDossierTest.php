<?php

/**
 * MandateDossierTest — every field starts empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\MandateDossier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\MandateDossier.
 */
#[CoversClass(MandateDossier::class)]
final class MandateDossierTest extends TestCase {

	/**
	 * A new dossier has no mandate and empty related lists.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$dossier = new MandateDossier();

		self::assertSame(expected: '', actual: $dossier->mandateId);
		self::assertSame(expected: [], actual: $dossier->mandate);
		self::assertSame(expected: [], actual: $dossier->collections);
		self::assertSame(expected: [], actual: $dossier->rTransactions);
		self::assertSame(expected: [], actual: $dossier->preNotifications);
	}//end testStartsEmpty()
}//end class
