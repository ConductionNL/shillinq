<?php

/**
 * The usage-metered-billing register fragment declares the contract the
 * spec names: the rate plan's fields with a seeded graduated plan, and the
 * meter reading's unrated, rated, invoiced lifecycle.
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
 * @spec openspec/specs/usage-metered-billing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads `lib/Settings/register.d/usage-metered-billing.json` as shipped.
 *
 * @covers \OCA\Shillinq\Service\UsageRatingCalculator
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class UsageMeteredBillingRegisterTest extends TestCase {

	/**
	 * The fragment, decoded.
	 *
	 * @return array<string, mixed> The register fragment.
	 */
	private static function fragment(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/register.d/usage-metered-billing.json';
		$json = file_get_contents($path);
		self::assertIsString($json, 'The usage-metered-billing fragment is not readable.');
		$decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($decoded);

		return $decoded;
	}//end fragment()

	/**
	 * The rate plan declares the pricing contract and the seed holds a graduated api_calls plan.
	 *
	 * @spec openspec/specs/usage-metered-billing/spec.md#scenario-usagerateplan-declares-the-pricing-contract
	 *
	 * @return void
	 */
	public function testUsageRatePlanDeclaresThePricingContract(): void {
		$schema = self::fragment()['components']['schemas']['UsageRatePlan'];

		foreach (['administrationId', 'name', 'resourceType', 'unit', 'ratingMethod', 'unitPriceCents', 'tiers', 'vatRate', 'glRevenueAccount'] as $field) {
			self::assertArrayHasKey($field, $schema['properties'], 'UsageRatePlan lacks '.$field);
		}

		$plans = array_values(array_filter(
			self::fragment()['objects'],
			static fn (array $object): bool => (($object['@self']['schema'] ?? '') === 'UsageRatePlan')
		));
		$graduated = array_values(array_filter(
			$plans,
			static fn (array $plan): bool => ($plan['resourceType'] === 'api_calls' && $plan['ratingMethod'] === 'graduated')
		));
		self::assertCount(1, $graduated, 'The seed holds one graduated api_calls plan.');
		$tiers = $graduated[0]['tiers'];
		self::assertNull($tiers[array_key_last($tiers)]['upTo'], 'The final tier is unbounded.');
	}//end testUsageRatePlanDeclaresThePricingContract()

	/**
	 * The meter reading's status runs unrated, rated, invoiced, and the invoiced step is the one that sets the invoice.
	 *
	 * @spec openspec/specs/usage-metered-billing/spec.md#scenario-meterreading-lifecycle-is-declared
	 *
	 * @return void
	 */
	public function testMeterReadingLifecycleIsDeclared(): void {
		$schema    = self::fragment()['components']['schemas']['MeterReading'];
		$lifecycle = $schema['x-openregister-lifecycle'];

		self::assertSame('status', $lifecycle['field']);
		self::assertSame('unrated', $lifecycle['initialState']);
		self::assertSame(['unrated', 'rated', 'invoiced'], array_keys($lifecycle['states']));
		self::assertSame('unrated', $lifecycle['transitions']['rate']['from']);
		self::assertSame('rated', $lifecycle['transitions']['rate']['to']);
		self::assertSame('rated', $lifecycle['transitions']['invoice']['from']);
		self::assertSame('invoiced', $lifecycle['transitions']['invoice']['to']);
		self::assertArrayHasKey('invoiceId', $schema['properties'], 'A reading carries the invoice it was billed on.');
	}//end testMeterReadingLifecycleIsDeclared()
}//end class
