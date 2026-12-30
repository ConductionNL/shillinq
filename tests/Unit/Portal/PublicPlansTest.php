<?php

/**
 * Catalogue products served to the portal as the public index kind `plans`.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PublicPlans;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\Portal\PublicPlans::class)]
final class PublicPlansTest extends TestCase {
	private const TODAY = '2026-12-26';

	/**
	 * A public product row.
	 *
	 * @param array<string, mixed> $over Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private function product(array $over=[]): array {
		return array_merge(
			[
				'@self'           => ['id' => 'p-gemeente'],
				'name'            => 'Gemeente',
				'kind'            => 'plan',
				'unit'            => 'per-user',
				'monthlyCents'    => 300,
				'yearlyCents'     => 3240,
				'publicCatalogue' => true,
				'features'        => ['2 TB opslag', ''],
				'sortOrder'       => 10,
			],
			$over
		);
	}//end product()

	/**
	 * Scenario: A package and an option are served as plans.
	 *
	 * @return void
	 */
	public function testPackageAndOptionAreServedAsPlans(): void {
		$items = (new PublicPlans())->items(
			rows: [
				$this->product(over: ['@self' => ['id' => 'p-opslag'], 'name' => 'Extra opslag', 'kind' => 'option', 'unit' => 'flat', 'monthlyCents' => 8000, 'yearlyCents' => null, 'sortOrder' => 20, 'features' => null]),
				$this->product(),
			],
			today: self::TODAY
		);

		$this->assertSame(['p-gemeente', 'p-opslag'], array_column($items, 'id'));
		$this->assertSame(
			['id' => 'p-gemeente', 'type' => 'plans', 'kind' => 'plan', 'title' => 'Gemeente', 'label' => 'Gemeente', 'unit' => 'per-user', 'cents' => 300, 'yearlyCents' => 3240, 'currency' => 'EUR', 'features' => ['2 TB opslag']],
			$items[0]
		);
		$this->assertSame('option', $items[1]['kind']);
		$this->assertSame(8000, $items[1]['cents']);
		$this->assertNull($items[1]['yearlyCents']);
		$this->assertSame([], $items[1]['features']);
	}//end testPackageAndOptionAreServedAsPlans()

	/**
	 * Scenario: A product that is not public stays out.
	 *
	 * @return void
	 */
	public function testProductThatIsNotPublicOrNotValidStaysOut(): void {
		$items = (new PublicPlans())->items(
			rows: [
				$this->product(over: ['@self' => ['id' => 'hidden'], 'publicCatalogue' => false]),
				$this->product(over: ['@self' => ['id' => 'ended'], 'validTo' => '2026-12-25']),
				$this->product(over: ['@self' => ['id' => 'later'], 'validFrom' => '2027-01-01']),
				$this->product(over: ['@self' => ['id' => 'last-day'], 'validFrom' => '2026-01-01', 'validTo' => '2026-12-26T00:00:00+00:00']),
			],
			today: self::TODAY
		);

		$this->assertSame(['last-day'], array_column($items, 'id'));
	}//end testProductThatIsNotPublicOrNotValidStaysOut()

	/**
	 * A row without a name, a known kind or a whole price is no item.
	 *
	 * @return void
	 */
	public function testMalformedRowsAreDropped(): void {
		$items = (new PublicPlans())->items(
			rows: [
				'not a row',
				$this->product(over: ['name' => '  ']),
				$this->product(over: ['kind' => 'bundle']),
				$this->product(over: ['monthlyCents' => '300']),
				$this->product(over: ['monthlyCents' => -1]),
				$this->product(over: ['@self' => [], 'id' => null]),
				$this->product(over: ['@self' => [], 'id' => 'by-id', 'unit' => 'per-seat']),
			],
			today: self::TODAY
		);

		$this->assertSame(['by-id'], array_column($items, 'id'));
		$this->assertSame('flat', $items[0]['unit']);
	}//end testMalformedRowsAreDropped()

	/**
	 * Products of equal order are listed by name.
	 *
	 * @return void
	 */
	public function testEqualOrderSortsByName(): void {
		$items = (new PublicPlans())->items(
			rows: [
				$this->product(over: ['@self' => ['id' => 'b'], 'name' => 'Start', 'sortOrder' => 5]),
				$this->product(over: ['@self' => ['id' => 'a'], 'name' => 'Gemeente plus', 'sortOrder' => 5]),
				$this->product(over: ['@self' => ['id' => 'c'], 'name' => 'Basis', 'sortOrder' => 1]),
			],
			today: self::TODAY
		);

		$this->assertSame(['c', 'a', 'b'], array_column($items, 'id'));
	}//end testEqualOrderSortsByName()

	/**
	 * Scenario: The kind is declared.
	 *
	 * @return void
	 */
	public function testKindIsDeclared(): void {
		$kind = (new PublicPlans())->kind();

		$this->assertSame('plans', $kind['type']);
		$this->assertSame('Packages', $kind['label']);
		$this->assertSame(['label', 'cents', 'yearlyCents'], array_column($kind['columns'], 'key'));
		$this->assertSame('Price per year', $kind['columns'][2]['label']);
	}//end testKindIsDeclared()
}//end class
