<?php

/**
 * Unit tests for the alerts LotExpiryAlertJob raises for a lot.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-lot-batch-expiry/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\LotExpiryAlertJob;
use OCA\Shillinq\Service\RegisterLocation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Drives the per-lot check of the expiry sweep against a recording store.
 */
final class LotExpiryAlertRaisingTest extends TestCase {

	/**
	 * Run the per-lot check for a lot and return the alerts it saved.
	 *
	 * @param array<string,mixed>            $lot      The lot record.
	 * @param array<int,array<string,mixed>> $existing Alerts already in the store.
	 *
	 * @return array{raised: int, saved: array<int,array<string,mixed>>}
	 */
	private function check(array $lot, array $existing = []): array {
		$time = $this->createMock(ITimeFactory::class);
		$job  = new LotExpiryAlertJob(
			time: $time,
			registerLocation: $this->createMock(RegisterLocation::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$store = new class($existing) {

			/**
			 * Alerts the store has saved.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * Hold the alerts already in the store.
			 *
			 * @param array<int,array<string,mixed>> $existing The alerts.
			 */
			public function __construct(private array $existing) {
			}//end __construct()

			/**
			 * Accept the register.
			 *
			 * @param string $register The slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * Accept the schema.
			 *
			 * @param string $schema The slug.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}//end setSchema()

			/**
			 * Answer the stored alerts that match the filters.
			 *
			 * @param array<string,mixed> $config The query.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config): array {
				$filters = $config['filters'];
				return array_values(
					array_filter(
						$this->existing,
						static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
					)
				);
			}//end findAll()

			/**
			 * Record a save.
			 *
			 * @param array<string,mixed> $object  The alert.
			 * @param mixed               $options The save options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options = null): void {
				$this->saved[] = $object;
			}//end saveObject()
		};

		$method = (new ReflectionClass($job))->getMethod('checkLotForAlerts');
		$method->setAccessible(true);
		$raised = $method->invoke($job, $lot, ['objectService' => $store, 'registerSlug' => 'shillinq', 'today' => '2026-05-16']);

		return ['raised' => $raised, 'saved' => $store->saved];

	}//end check()

	/**
	 * A lot 30 days from expiry raises one 30-day alert for its administration.
	 *
	 * @return void
	 */
	public function testALotThirtyDaysFromExpiryRaisesTheThirtyDayAlert(): void {
		$result = $this->check(['id' => 'LOT-2025-099', 'expiryDate' => '2026-06-15', 'administrationId' => 'adm-1']);

		$this->assertSame(1, $result['raised']);
		$this->assertSame(
			[
				'lotId' => 'LOT-2025-099',
				'alertType' => 'approaching_expiry',
				'alertDate' => '2026-05-16',
				'status' => 'pending',
				'administrationId' => 'adm-1',
				'daysBeforeExpiry' => 30,
			],
			$result['saved'][0]
		);

	}//end testALotThirtyDaysFromExpiryRaisesTheThirtyDayAlert()

	/**
	 * A lot a week from expiry raises the 30-day and the 7-day alert.
	 *
	 * @return void
	 */
	public function testALotAWeekFromExpiryRaisesBothThresholds(): void {
		$result = $this->check(['id' => 'LOT-7', 'expiryDate' => '2026-05-23']);

		$this->assertSame([30, 7], array_column($result['saved'], 'daysBeforeExpiry'));

	}//end testALotAWeekFromExpiryRaisesBothThresholds()

	/**
	 * A lot far from expiry raises nothing, and one past expiry raises an expired alert.
	 *
	 * @return void
	 */
	public function testAFarLotRaisesNothingAndAPastLotIsExpired(): void {
		$this->assertSame([], $this->check(['id' => 'LOT-FAR', 'expiryDate' => '2026-09-01'])['saved']);

		$expired = $this->check(['id' => 'LOT-OLD', 'expiryDate' => '2026-05-01'])['saved'];
		$this->assertSame(['expired'], array_column($expired, 'alertType'));

	}//end testAFarLotRaisesNothingAndAPastLotIsExpired()

	/**
	 * Running the sweep twice does not raise the same alert twice.
	 *
	 * @return void
	 */
	public function testAnAlertThatAlreadyExistsIsNotRaisedAgain(): void {
		$existing = [['lotId' => 'LOT-2025-099', 'alertType' => 'approaching_expiry', 'daysBeforeExpiry' => 30]];

		$result = $this->check(['id' => 'LOT-2025-099', 'expiryDate' => '2026-06-15'], $existing);

		$this->assertSame(0, $result['raised']);
		$this->assertSame([], $result['saved']);

	}//end testAnAlertThatAlreadyExistsIsNotRaisedAgain()

}//end class
