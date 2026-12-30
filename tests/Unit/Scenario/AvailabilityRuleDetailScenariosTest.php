<?php

/**
 * Scenarios of bookings-availability-rules about the rule detail page.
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
 * @spec openspec/specs/bookings-availability-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Reads the manifest fragment and the merged register.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class AvailabilityRuleDetailScenariosTest extends TestCase {

	/**
	 * The related sections of the rule detail page, by child schema.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function sections(): array {
		$fragment = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/bookings-availability-rules.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);
		$detail   = array_values(array_filter($fragment['pages'], static fn (array $page): bool => $page['type'] === 'detail'));
		$this->assertCount(1, $detail);

		$bySchema = [];
		foreach ($detail[0]['config']['sections'] as $section) {
			$bySchema[$section['config']['schema']] = $section;
		}

		return $bySchema;
	}

	/**
	 * The children point at their rule through a declared property, so the page
	 * asks OpenRegister for them and no join code is needed.
	 *
	 * @return void
	 */
	public function testTheRuleDetailResolvesItsChildrenThroughDeclaredRelations(): void {
		$sections = $this->sections();

		foreach (['ResourceBreak', 'BookingConstraint'] as $child) {
			$this->assertArrayHasKey($child, $sections);
			$this->assertSame('related', $sections[$child]['type']);
			$foreignKey = $sections[$child]['config']['foreignKey'];
			$this->assertSame('availabilityRule', $foreignKey);
			$this->assertArrayHasKey($foreignKey, RegisterSchema::schema($child)['properties'], $child . ' must declare the property the page joins on');
		}
	}

	/**
	 * The detail page shows the rule header, then the breaks, then the booking rules.
	 *
	 * @return void
	 */
	public function testTheRuleDetailListsTheBreaksThenTheBookingRules(): void {
		$order = array_keys($this->sections());

		$this->assertSame(['ResourceBreak', 'BookingConstraint'], $order);
		$this->assertContains('bookingConstraintId', array_column($this->sections()['BookingConstraint']['config']['columns'], 'key'));
		$this->assertContains('startTime', array_column($this->sections()['ResourceBreak']['config']['columns'], 'key'));
	}
}
