<?php

/**
 * Read grants on the consent, help, invoice layout, self-billing, web shop and withdrawal schemas.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * These seven schemas shipped without a read grant, so any signed-in user could read them.
 * Each now names who may read it; help articles stay readable by every signed-in user.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/schema-authorization/spec.md
 */
final class SalesAndPlatformReadGrantTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * The schemas that hold business records and must be closed to a user without a shillinq role.
	 *
	 * @var string[]
	 */
	private const CLOSED = [
		'CustomerConsent',
		'InvoiceLayout',
		'SelfBilledInvoiceRefusal',
		'WebshopChannel',
		'WebshopOrder',
		'Withdrawal',
	];

	/**
	 * The groups of a signed-in user who holds no shillinq role.
	 *
	 * @var string[]
	 */
	private const NO_ROLE = ['authenticated'];

	/**
	 * Whether a user in the given groups may read a schema under its shipped authorization block.
	 *
	 * @param string   $name   The schema name.
	 * @param string[] $groups The user's groups.
	 *
	 * @return bool True when one of the read rules names one of the groups.
	 */
	private function mayRead(string $name, array $groups): bool {
		$schema = ($this->shippedSchemas()[$name] ?? []);
		if (isset($schema['authorization']) === false || $schema['authorization'] === []) {
			return true;
		}

		foreach (($schema['authorization']['read'] ?? []) as $rule) {
			$group = $rule;
			if (is_array($rule) === true) {
				$group = (string)($rule['group'] ?? '');
			}

			if (in_array($group, $groups, true) === true) {
				return true;
			}
		}

		return false;
	}//end mayRead()

	/**
	 * Every one of the six record schemas carries a well-formed authorization block.
	 *
	 * @return void
	 */
	public function testTheRecordSchemasEnforceAuthorization(): void {
		$this->assertSchemasEnforceAuthorization(self::CLOSED);
		$this->assertSchemasEnforceAuthorization(['HelpArticle']);
	}//end testTheRecordSchemasEnforceAuthorization()

	/**
	 * A signed-in user without a shillinq role reads none of the six record schemas.
	 *
	 * @return void
	 */
	public function testAUserWithoutARoleReadsNoneOfThem(): void {
		foreach (self::CLOSED as $name) {
			self::assertFalse($this->mayRead($name, self::NO_ROLE), "$name is readable by a user without a shillinq role.");
		}
	}//end testAUserWithoutARoleReadsNoneOfThem()

	/**
	 * Help articles are reference text that every signed-in user reads; only admins change them.
	 *
	 * @return void
	 */
	public function testHelpArticlesAreReadableByEverySignedInUser(): void {
		self::assertTrue($this->mayRead('HelpArticle', self::NO_ROLE));
		self::assertSame(['shillinq_admin'], $this->shippedSchemas()['HelpArticle']['authorization']['update']);
	}//end testHelpArticlesAreReadableByEverySignedInUser()

	/**
	 * The roles that work these records read them; the auditor reads but does not write.
	 *
	 * @return void
	 */
	public function testTheWorkingRolesReadThem(): void {
		foreach (['SelfBilledInvoiceRefusal', 'WebshopChannel', 'WebshopOrder', 'Withdrawal'] as $name) {
			foreach (['shillinq_bookkeeper', 'shillinq_controller', 'shillinq_ar_controller', 'shillinq_auditor', 'shillinq_admin'] as $role) {
				self::assertTrue($this->mayRead($name, [$role]), "$role must read $name.");
			}

			self::assertNotContains('shillinq_auditor', $this->shippedSchemas()[$name]['authorization']['create'], "The auditor must not create $name.");
		}

		self::assertTrue($this->mayRead('InvoiceLayout', ['shillinq_viewer']));
		self::assertTrue($this->mayRead('CustomerConsent', ['shillinq_auditor']));
		self::assertFalse($this->mayRead('CustomerConsent', ['shillinq_bookkeeper']), 'Consent records are read by admins, controllers and auditors only.');
	}//end testTheWorkingRolesReadThem()
}//end class
