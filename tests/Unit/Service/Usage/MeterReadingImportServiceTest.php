<?php

/**
 * Unit tests for MeterReadingImportService.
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
 * @spec openspec/changes/archive/2026-11-24-sales-usage-billing/specs/usage-metered-billing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Usage;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Usage\MeterReadingImportService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests the row validation, the rate plan lookup and the refusal reporting of the meter reading import.
 */
#[CoversClass(MeterReadingImportService::class)]
#[UsesClass(\OCA\Shillinq\Service\Usage\MeterReadingImportRun::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
class MeterReadingImportServiceTest extends TestCase {

	/**
	 * Readings handed to the register, in order.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * Rate plan lookups made, as [schema filters] lists.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $lookups = [];

	/**
	 * Build the service over a register double.
	 *
	 * @param array<int,array<string,mixed>> $plans   The rate plans the lookup returns.
	 * @param boolean                        $failSave Whether saving throws.
	 *
	 * @return MeterReadingImportService
	 */
	private function service(array $plans=[], bool $failSave=false): MeterReadingImportService {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('saveObject')->willReturnCallback(
			function (array $reading) use ($failSave): ObjectEntityInterface {
				if ($failSave === true) {
					throw new RuntimeException('no space');
				}

				$this->saved[] = $reading;
				$entity = $this->createStub(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn(['id' => 'reading-'.count($this->saved)] + $reading);
				return $entity;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($plans): array {
				$this->lookups[] = $config['filters'];
				return $plans;
			}
		);

		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $params=[]): string {
				return vsprintf($text, $params);
			}
		);

		return new MeterReadingImportService($objects, $location, $l10n);
	}//end service()

	/**
	 * A valid row in the import format.
	 *
	 * @param array<string,mixed> $override Columns to replace.
	 *
	 * @return array<string,mixed>
	 */
	private static function row(array $override=[]): array {
		return array_merge(
			[
				'customerId' => ' c-1 ',
				'resourceType' => 'storage',
				'quantity' => '12,5',
				'periodStart' => '2027-01-01',
				'periodEnd' => '2027-01-31',
			],
			$override
		);
	}//end row()

	/**
	 * A valid row becomes an unrated reading with a trimmed customer and a decimal comma read as a point.
	 *
	 * @return void
	 */
	public function testAValidRowCreatesAnUnratedReading(): void {
		$result = $this->service()->import(administrationId: 'adm-1', rows: [self::row()]);

		self::assertSame(expected: ['created' => ['reading-1'], 'refused' => []], actual: $result);
		self::assertSame(expected: 'unrated', actual: $this->saved[0]['status']);
		self::assertSame(expected: 'adm-1', actual: $this->saved[0]['administrationId']);
		self::assertSame(expected: 'c-1', actual: $this->saved[0]['customerId']);
		self::assertSame(expected: 12.5, actual: $this->saved[0]['quantity']);
		self::assertSame(expected: '2027-01-31', actual: $this->saved[0]['periodEnd']);
	}//end testAValidRowCreatesAnUnratedReading()

	/**
	 * Every way a row can be wrong is refused with its own reason, by row number.
	 *
	 * @return void
	 */
	public function testInvalidRowsAreRefusedByRowNumberWithTheirReason(): void {
		$rows = [
			self::row(['customerId' => '']),
			self::row(['resourceType' => ' ']),
			self::row(['quantity' => 'lots']),
			self::row(['quantity' => '-1']),
			self::row(['periodStart' => '2027-02-30']),
			self::row(['periodEnd' => '31-01-2027']),
			self::row(['periodStart' => '2027-02-01', 'periodEnd' => '2027-01-31']),
			self::row(),
		];

		$result = $this->service()->import(administrationId: 'adm-1', rows: $rows);

		self::assertSame(
			expected: [
				['row' => 1, 'reason' => 'The customer is missing.'],
				['row' => 2, 'reason' => 'The resource type is missing.'],
				['row' => 3, 'reason' => 'The quantity is not a number.'],
				['row' => 4, 'reason' => 'The quantity is negative.'],
				['row' => 5, 'reason' => 'The period start is not a date (YYYY-MM-DD).'],
				['row' => 6, 'reason' => 'The period end is not a date (YYYY-MM-DD).'],
				['row' => 7, 'reason' => 'The period ends before it starts.'],
			],
			actual: $result['refused']
		);
		self::assertCount(expectedCount: 1, haystack: $result['created']);
	}//end testInvalidRowsAreRefusedByRowNumberWithTheirReason()

	/**
	 * The single rate plan of a resource type is attached, and looked up once per type.
	 *
	 * @return void
	 */
	public function testTheOnlyRatePlanOfAResourceTypeIsAttachedAndLookedUpOnce(): void {
		$service = $this->service(plans: [['id' => 'plan-9']]);

		$service->import(administrationId: 'adm-1', rows: [self::row(), self::row(['quantity' => '3'])]);

		self::assertSame(expected: 'plan-9', actual: $this->saved[0]['ratePlanId']);
		self::assertSame(expected: 'plan-9', actual: $this->saved[1]['ratePlanId']);
		self::assertSame(expected: [['administrationId' => 'adm-1', 'resourceType' => 'storage']], actual: $this->lookups);
	}//end testTheOnlyRatePlanOfAResourceTypeIsAttachedAndLookedUpOnce()

	/**
	 * Without exactly one plan no plan is attached, and a named plan is kept without a lookup.
	 *
	 * @return void
	 */
	public function testNoPlanIsGuessedWhenThereAreSeveralOrNone(): void {
		$several = $this->service(plans: [['id' => 'plan-1'], ['id' => 'plan-2']]);
		$several->import(administrationId: 'adm-1', rows: [self::row()]);
		self::assertArrayNotHasKey(key: 'ratePlanId', array: $this->saved[0]);

		$this->saved   = [];
		$this->lookups = [];
		$named         = $this->service(plans: [['id' => 'plan-1']]);
		$named->import(administrationId: 'adm-1', rows: [self::row(['ratePlanId' => 'plan-7'])]);
		self::assertSame(expected: 'plan-7', actual: $this->saved[0]['ratePlanId']);
		self::assertSame(expected: [], actual: $this->lookups);
	}//end testNoPlanIsGuessedWhenThereAreSeveralOrNone()

	/**
	 * A register that refuses the reading refuses the row, with its message.
	 *
	 * @return void
	 */
	public function testARefusalByTheRegisterRefusesTheRow(): void {
		$result = $this->service(failSave: true)->import(administrationId: 'adm-1', rows: [self::row()]);

		self::assertSame(expected: [], actual: $result['created']);
		self::assertSame(
			expected: [['row' => 1, 'reason' => 'The register refused the row: no space']],
			actual: $result['refused']
		);
	}//end testARefusalByTheRegisterRefusesTheRow()
}//end class
