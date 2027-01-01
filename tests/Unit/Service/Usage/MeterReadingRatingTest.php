<?php

/**
 * Unit tests for MeterReadingRating.
 *
 * MeterReadingRating rates a meter reading against the rate plan of its own
 * administration. These tests pin the rated amount, the refusal of a reading
 * without a plan, and that a plan of another administration is never used.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Usage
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

namespace OCA\Shillinq\Tests\Unit\Service\Usage;

use DomainException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Usage\MeterReadingRating;
use OCA\Shillinq\Service\UsageRatingCalculator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * rate() and planFor() over a plan store.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(MeterReadingRating::class)]
#[UsesClass(\OCA\Shillinq\Service\RegisterLocation::class)]
#[UsesClass(\OCA\Shillinq\Service\UsageRatingCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class MeterReadingRatingTest extends TestCase {

	/**
	 * A reading is rated in euros from its plan's unit price.
	 *
	 * @return void
	 */
	public function testAReadingIsRatedAtItsPlansUnitPrice(): void {
		$rating = $this->rating(plan: ['id' => 'plan-1', 'administrationId' => 'adm-1', 'ratingMethod' => 'flat', 'unitPriceCents' => 125]);

		$rated = $rating->rate(reading: ['ratePlanId' => 'plan-1', 'administrationId' => 'adm-1', 'quantity' => 10.0, 'meter' => 'm-1']);

		self::assertSame(12.5, $rated['ratedAmount']);
		self::assertSame('m-1', $rated['meter']);
	}//end testAReadingIsRatedAtItsPlansUnitPrice()

	/**
	 * A reading with no plan id is refused, not rated at zero.
	 *
	 * @return void
	 */
	public function testAReadingWithoutAPlanIsRefused(): void {
		$rating = $this->rating(plan: ['id' => 'plan-1', 'administrationId' => 'adm-1', 'unitPriceCents' => 100]);

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('no rate plan');

		$rating->rate(reading: ['administrationId' => 'adm-1', 'quantity' => 5.0]);
	}//end testAReadingWithoutAPlanIsRefused()

	/**
	 * A plan that belongs to another administration is not the reading's plan.
	 *
	 * @return void
	 */
	public function testAPlanOfAnotherAdministrationIsNotUsed(): void {
		$rating = $this->rating(plan: ['id' => 'plan-1', 'administrationId' => 'adm-2', 'unitPriceCents' => 100]);
		$reading = ['ratePlanId' => 'plan-1', 'administrationId' => 'adm-1', 'quantity' => 3.0];

		self::assertNull($rating->planFor(reading: $reading));

		$this->expectException(DomainException::class);
		$rating->rate(reading: $reading);
	}//end testAPlanOfAnotherAdministrationIsNotUsed()

	/**
	 * A plan id the store does not hold is no plan.
	 *
	 * @return void
	 */
	public function testAnUnknownPlanIdIsNoPlan(): void {
		$rating = $this->rating(plan: null);

		self::assertNull($rating->planFor(reading: ['ratePlanId' => 'missing', 'administrationId' => 'adm-1']));
	}//end testAnUnknownPlanIdIsNoPlan()

	/**
	 * The rating over an object service that holds at most one plan.
	 *
	 * @param array<string,mixed>|null $plan The stored plan, or null for none.
	 *
	 * @return MeterReadingRating
	 */
	private function rating(?array $plan): MeterReadingRating {
		$service = $this->createStub(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('find')->willReturnCallback(
			function (mixed $id) use ($plan): ?ObjectEntityInterface {
				if ($plan === null || $plan['id'] !== $id) {
					return null;
				}

				$entity = $this->createStub(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn($plan);

				return $entity;
			}
		);
		$service->method('findAll')->willReturn([]);

		$location = new RegisterLocation(appConfig: $this->createStub(IAppConfig::class), appManager: $this->createStub(IAppManager::class));

		return new MeterReadingRating(objectService: $service, registerLocation: $location, calculator: new UsageRatingCalculator());
	}//end rating()
}//end class
