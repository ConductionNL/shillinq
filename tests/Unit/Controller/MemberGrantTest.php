<?php

/**
 * MemberGrantTest — a member grant keeps the administration, user and granting user.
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

use OCA\Shillinq\Controller\MemberGrant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\MemberGrant.
 */
#[CoversClass(MemberGrant::class)]
final class MemberGrantTest extends TestCase {

	/**
	 * Administration, user and granter passed in are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$grant = new MemberGrant(administrationId: 'adm-1', userId: 'alice', grantedBy: 'admin');

		self::assertSame(expected: 'adm-1', actual: $grant->administrationId);
		self::assertSame(expected: 'alice', actual: $grant->userId);
		self::assertSame(expected: 'admin', actual: $grant->grantedBy);
	}//end testConstructedValuesAreKept()
}//end class
