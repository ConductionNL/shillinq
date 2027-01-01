<?php

/**
 * Scenario tests for the bookkeeping-btw-oss-eu spec.
 *
 * Each test drives the shipped OssRateResolver and OssThresholdGuard with the
 * GIVEN of one spec scenario and asserts its THEN. These scenarios have no
 * screen of their own, so this suite is their proof instead of a Playwright
 * test.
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
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Guard\OssThresholdGuard;
use OCA\Shillinq\Service\OssInvoiceRouter;
use OCA\Shillinq\Service\OssRateResolver;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Psr\Log\LoggerInterface;

/**
 * One test per bookkeeping-btw-oss-eu scenario that the resolver and guard decide.
 */
final class BookkeepingBtwOssEuScenariosTest extends TestCase {

	/**
	 * Build the resolver over an in-memory EuVatRate table.
	 *
	 * @param array<int,array<string,mixed>> $rates EuVatRate rows.
	 *
	 * @return OssRateResolver
	 */
	private function resolver(array $rates): OssRateResolver {
		$stub = new class($rates) {

			/**
			 * Constructor.
			 *
			 * @param array<int,array<string,mixed>> $rates EuVatRate rows.
			 */
			public function __construct(private array $rates) {
			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Return the rows that satisfy the equality filters.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params=[]): array {
				$filters = ($params['filters'] ?? []);
				return array_values(
					array_filter(
						$this->rates,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}//end findAll()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new OssRateResolver(appConfig: $appConfig, objectService: new DuckObjectServiceAdapter($stub));
	}//end resolver()

	/**
	 * One EuVatRate row.
	 *
	 * @param string $id       Row id.
	 * @param string $country  Country code.
	 * @param string $category Rate category.
	 * @param float  $rate     Rate percentage.
	 * @param string $from     Valid from.
	 *
	 * @return array<string,mixed>
	 */
	private function rate(string $id, string $country, string $category, float $rate, string $from): array {
		return [
			'id'             => $id,
			'countryCode'    => $country,
			'rateCategory'   => $category,
			'ratePercentage' => $rate,
			'validFrom'      => $from,
		];
	}//end rate()

	/**
	 * The threshold guard with a silent logger.
	 *
	 * @return OssThresholdGuard
	 */
	private function guard(): OssThresholdGuard {
		return new OssThresholdGuard(logger: $this->createMock(LoggerInterface::class));
	}//end guard()

	/**
	 * Scenario: Standard rate resolved for German B2C line.
	 *
	 * @return void
	 */
	public function testStandardRateResolvedForGermanB2cLine(): void {
		$resolver = $this->resolver(
			[
				$this->rate('rate-de-std', 'DE', 'standard', 19.0, '2021-01-01'),
				$this->rate('rate-nl-std', 'NL', 'standard', 21.0, '2012-10-01'),
			]
		);

		$resolved = $resolver->resolve(countryCode: 'DE', rateCategory: 'standard', invoiceDate: '2026-06-15');

		self::assertSame(
			['appliedVatRate' => 19.0, 'appliedRateCategory' => 'standard', 'tedbRateVersion' => 'rate-de-std'],
			$resolved
		);
	}//end testStandardRateResolvedForGermanB2cLine()

	/**
	 * Scenario: Irish reduced rate resolved instead of Dutch rate.
	 *
	 * @return void
	 */
	public function testIrishReducedRateResolvedInsteadOfDutchRate(): void {
		$resolver = $this->resolver(
			[
				$this->rate('rate-ie-red', 'IE', 'reduced1', 9.0, '2020-09-01'),
				$this->rate('rate-nl-red', 'NL', 'reduced1', 9.0, '2019-01-01'),
				$this->rate('rate-ie-std', 'IE', 'standard', 23.0, '2012-01-01'),
			]
		);

		$resolved = $resolver->resolve(countryCode: 'IE', rateCategory: 'reduced1', invoiceDate: '2026-06-15');

		self::assertNotNull($resolved);
		self::assertSame(9.0, $resolved['appliedVatRate']);
		self::assertSame('rate-ie-red', $resolved['tedbRateVersion']);
		self::assertNotSame('rate-nl-red', $resolved['tedbRateVersion']);
	}//end testIrishReducedRateResolvedInsteadOfDutchRate()

	/**
	 * Scenario: No warning when OSS already active.
	 *
	 * @return void
	 */
	public function testNoWarningWhenOssAlreadyActive(): void {
		self::assertSame('registered', $this->guard()->evaluate(currentTurnover: 9800.0, incrementAmount: 500.0, hasRegistration: true));
		self::assertSame('registered', $this->guard()->evaluate(currentTurnover: 50000.0, incrementAmount: 900.0, hasRegistration: true));
	}//end testNoWarningWhenOssAlreadyActive()

	/**
	 * Scenario: Voluntary opt-in routes sales through OSS. Below the threshold and without a registration nothing
	 * forces OSS; the opt-in needs an OSS-identifier and an effective date, and a B2C sale to another member state
	 * then goes to OSS at the destination country's rate.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md#scenario-voluntary-opt-in-routes-sales-through-oss
	 *
	 * @return void
	 */
	public function testAVoluntaryOptInRoutesAB2cSaleToAnotherMemberStateThroughOss(): void {
		$guard = $this->guard();
		self::assertSame('ok', $guard->evaluate(currentTurnover: 2000.0, incrementAmount: 150.0, hasRegistration: false));

		self::assertTrue($guard->canEnableVoluntary(['ossIdentifier' => 'NL123456789B01', 'effectiveDate' => '2026-07-01']));
		self::assertFalse($guard->canEnableVoluntary(['ossIdentifier' => 'NL123456789B01']), 'an opt-in needs its effective date');
		self::assertFalse($guard->canEnableVoluntary(['effectiveDate' => '2026-07-01']), 'an opt-in needs its OSS-identifier');

		$resolver = $this->resolver(
			[
				$this->rate('rate-de-std', 'DE', 'standard', 19.0, '2021-01-01'),
				$this->rate('rate-nl-std', 'NL', 'standard', 21.0, '2012-10-01'),
			]
		);
		$router   = new OssInvoiceRouter(rateResolver: $resolver);

		self::assertSame('oss', $router->route(customerType: 'b2c', destinationCountry: 'DE')['route']);
		self::assertSame('domestic', $router->route(customerType: 'b2c', destinationCountry: 'NL')['route']);
		self::assertSame(19.0, $resolver->resolve(countryCode: 'DE', rateCategory: 'standard', invoiceDate: '2026-07-01')['appliedVatRate']);
	}//end testAVoluntaryOptInRoutesAB2cSaleToAnotherMemberStateThroughOss()

	/**
	 * Scenario: Voluntary registration cannot be disabled mid-binding.
	 *
	 * @return void
	 */
	public function testVoluntaryRegistrationCannotBeDisabledMidBinding(): void {
		$voluntary = [
			'voluntaryBelowThreshold' => true,
			'lockInPeriodEndDate'     => '2028-12-31',
		];
		$guard     = $this->guard();

		self::assertFalse($guard->canDeregister(registration: $voluntary, onDate: '2026-08-15'));
		self::assertTrue($guard->canDeregister(registration: $voluntary, onDate: '2029-01-01'));
		self::assertTrue($guard->canDeregister(registration: ['voluntaryBelowThreshold' => false], onDate: '2026-08-15'));
	}//end testVoluntaryRegistrationCannotBeDisabledMidBinding()

	/**
	 * Scenario: Payloads retained for ten years. A return submitted on 2026-06-30 keeps its XML and CSV on the record
	 * until 2036-06-30: the schema holds both payloads and its lifecycle declares the ten year retention.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md#scenario-payloads-retained-for-ten-years
	 *
	 * @return void
	 */
	public function testPayloadsAreKeptOnTheReturnForTenYears(): void {
		RegisterSchema::schema(slug: 'OssReturn');
		$schema = (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas']['OssReturn'];

		self::assertSame('string', $schema['properties']['xmlPayload']['type']);
		self::assertSame('string', $schema['properties']['csvPayload']['type']);

		$retention = $schema['x-openregister-lifecycle']['retention'];
		self::assertSame('bewaarplicht', $retention['rule']);
		self::assertSame('P10Y', $retention['period']);

		$until = (new \DateTimeImmutable('2026-06-30'))->add(new \DateInterval($retention['period']));
		self::assertSame('2036-06-30', $until->format('Y-m-d'));
	}//end testPayloadsAreKeptOnTheReturnForTenYears()
}//end class
