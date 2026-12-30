<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every schema the register ships carries an authorization block OpenRegister enforces.
 *
 * @spec openspec/specs/schema-authorization/spec.md#requirement-every-schema-declares-an-enforced-authorization-block
 * @spec openspec/specs/schema-authorization/spec.md#scenario-a-user-without-the-role-reads-nothing
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class EveryShippedSchemaAuthorizedTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * The schemas every signed-in user may read, because each user picks their administration and the
	 * accounting standard from them. Writes stay with the shillinq roles
	 * (AdministrationAuthorizationTest, testStandardsPolicyIsNotWritableByEveryUser).
	 */
	/**
	 * Schemas that ship without a read grant today. This list may only shrink: a new schema without
	 * an authorization block fails, and a listed one that gets a block must leave the list.
	 */
	private const SHIPPED_WITHOUT_READ_GRANT = [];

	private const READABLE_BY_EVERY_SIGNED_IN_USER = ['Administration', 'AdministrationMembership', 'HelpArticle', 'StandardsPolicy'];

	/**
	 * A schema without a read grant lists nothing to a user outside every shillinq_* group.
	 *
	 * @return void
	 */
	public function testNoSchemaIsOpenToAUserWithoutARole(): void {
		$schemas = $this->shippedSchemas();
		self::assertNotSame([], $schemas);

		$open = [];
		foreach ($schemas as $name => $schema) {
			if (empty($schema['authorization']['read'] ?? []) === true) {
				$open[] = $name;
				continue;
			}

			self::assertArrayNotHasKey('x-openregister-rbac', $schema, "$name carries x-openregister-rbac, which OpenRegister ignores.");
			self::assertArrayNotHasKey('public', $schema['authorization'], "$name must not opt into public access.");

			foreach (($schema['authorization']['read'] ?? []) as $rule) {
				$group = is_array($rule) === true ? (string)($rule['group'] ?? '') : (string)$rule;
				if ($group === 'authenticated' && in_array($name, self::READABLE_BY_EVERY_SIGNED_IN_USER, true) === true) {
					continue;
				}

				self::assertStringStartsWith('shillinq_', $group, "$name grants read to a group outside the shillinq roles, so a user with no role could read it.");
			}
		}

		sort($open);
		self::assertSame(self::SHIPPED_WITHOUT_READ_GRANT, $open, 'Schemas without a read grant changed: add the grant, or shrink the known list.');
	}//end testNoSchemaIsOpenToAUserWithoutARole()

	/**
	 * A transition guarded by an x-rbac-role, which OpenRegister drops on import, would be open to everyone.
	 *
	 * @return void
	 */
	public function testNoTransitionReliesOnADroppedRoleKey(): void {
		foreach ($this->shippedSchemas() as $name => $schema) {
			foreach ((array)($schema['x-openregister-lifecycle']['transitions'] ?? []) as $transition => $spec) {
				self::assertArrayNotHasKey('x-rbac-role', (array)$spec, "$name.$transition declares x-rbac-role, which OpenRegister never reads.");
			}
		}
	}//end testNoTransitionReliesOnADroppedRoleKey()

	/**
	 * A signed-in user with no shillinq role reads none of the schemas that hold business records.
	 *
	 * @return void
	 */
	public function testAUserWithoutARoleReadsNoBusinessSchema(): void {
		$schemas = $this->shippedSchemas();
		foreach (['CustomerConsent', 'InvoiceLayout', 'SelfBilledInvoiceRefusal', 'WebshopChannel', 'WebshopOrder', 'Withdrawal'] as $name) {
			self::assertArrayHasKey($name, $schemas);
			$read = (array)($schemas[$name]['authorization']['read'] ?? []);
			self::assertNotSame([], $read, "$name has no read grant.");
			foreach ($read as $rule) {
				$group = (string)$rule;
				if (is_array($rule) === true) {
					$group = (string)($rule['group'] ?? '');
				}

				self::assertStringStartsWith('shillinq_', $group, "$name is readable by a user with no shillinq role.");
			}
		}
	}//end testAUserWithoutARoleReadsNoBusinessSchema()
}//end class
