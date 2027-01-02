<?php

/**
 * What the VpbBalansLink schema accepts when a business activity is tied to its Vpb-liable accounts.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Links are validated against the merged register the way OpenRegister validates a save.
 */
final class BookkeepingVpbLinkScenariosTest extends TestCase {

	/**
	 * A valid link of one cost-center to five Vpb-liable accounts.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function link(array $overrides=[]): array {
		return array_merge(
			[
				'costCenterId' => 'cc-harbour-activity',
				'accountNumbers' => ['8001', '8002', '8003', '8004', '8005'],
				'vpbLiableFrom' => '2026-01-01',
				'administrationId' => 'adm-1',
			],
			$overrides
		);
	}//end link()

	/**
	 * Storing a link of a cost-center and five account numbers succeeds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-an-ondernemingsactiviteit-is-linked-to-vpb-pligtige-accounts
	 */
	public function testALinkOfACostCenterAndFiveAccountNumbersIsAccepted(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'VpbBalansLink', object: self::link()));

	}//end testALinkOfACostCenterAndFiveAccountNumbersIsAccepted()

	/**
	 * A link without a cost-center, without accounts or with an empty account list is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-an-ondernemingsactiviteit-is-linked-to-vpb-pligtige-accounts
	 */
	public function testALinkWithoutACostCenterOrAccountsIsRefused(): void {
		$noCostCenter = self::link();
		unset($noCostCenter['costCenterId']);
		$noAccounts = self::link();
		unset($noAccounts['accountNumbers']);

		self::assertNotSame([], RegisterSchema::errors(slug: 'VpbBalansLink', object: $noCostCenter));
		self::assertNotSame([], RegisterSchema::errors(slug: 'VpbBalansLink', object: $noAccounts));
		self::assertNotSame([], RegisterSchema::errors(slug: 'VpbBalansLink', object: self::link(['accountNumbers' => []])));

	}//end testALinkWithoutACostCenterOrAccountsIsRefused()

	/**
	 * The Vpb-balans reads the accounts of each link and groups them per cost-center.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vpb-corporate-tax/spec.md#scenario-an-ondernemingsactiviteit-is-linked-to-vpb-pligtige-accounts
	 */
	public function testTheVpbBalansGroupsTheLinkedAccountsPerCostCenter(): void {
		$aggregation = RegisterSchema::schema(slug: 'VpbBalansLink')['x-openregister-aggregations']['vpbBalansFiltered'];

		self::assertSame('GLLine', $aggregation['source']);
		self::assertSame(['VpbBalansLink.costCenterId'], $aggregation['groupBy']);
		self::assertSame('VpbBalansLink.accountNumbers', $aggregation['filter']['accountNumber']['in']);

	}//end testTheVpbBalansGroupsTheLinkedAccountsPerCostCenter()
}//end class
