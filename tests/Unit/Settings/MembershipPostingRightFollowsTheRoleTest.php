<?php

/**
 * A membership's posting right follows its role unless it is set.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-multi-administratie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * REQ-MA-003: a controller posts journal entries in the administration where
 * that is the role, an inkijker does not. AdministrationContextService reads
 * an explicit `mayPostJournalEntries` and otherwise derives the right from the
 * role. OpenRegister writes a schema's `default` onto every new object, so a
 * default of false made every membership created without the flag an explicit
 * "may not post": an owner added through the API could not save a template
 * into a new administration (live 30 Nov 2026, ledger-multi-administration).
 *
 * @spec openspec/specs/bookkeeping-multi-administratie/spec.md
 */
final class MembershipPostingRightFollowsTheRoleTest extends TestCase {

	/**
	 * The merged schema leaves the posting flag unset unless someone sets it.
	 *
	 * @return void
	 */
	public function testThePostingFlagHasNoDefault(): void {
		$property = RegisterSchema::schema(slug: 'AdministrationMembership')['properties']['mayPostJournalEntries'] ?? null;

		self::assertIsArray(actual: $property, message: 'AdministrationMembership has no mayPostJournalEntries');
		self::assertSame(expected: 'boolean', actual: $property['type'] ?? null);
		self::assertArrayNotHasKey(
			key: 'default',
			array: $property,
			message: 'A default here is written onto every new membership and overrides the role (REQ-MA-003).'
		);
	}//end testThePostingFlagHasNoDefault()
}//end class
