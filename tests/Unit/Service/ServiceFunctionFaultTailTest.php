<?php

/**
 * Service branches behind a failing date, regex, stream or host function.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

require_once __DIR__ . '/Support/ServiceFunctionShadow.php';

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\BudgetGridCalculator;
use OCA\Shillinq\Service\BudgetVsActualsCalculator;
use OCA\Shillinq\Service\Booking\TimezoneResolver;
use OCA\Shillinq\Service\ComplianceExportService;
use OCA\Shillinq\Service\FinancialDashboardService;
use OCA\Shillinq\Service\FinancialSeriesCalculator;
use OCA\Shillinq\Service\IcsService;
use OCA\Shillinq\Service\InnovatieboxSbrExportService;
use OCA\Shillinq\Service\KorThresholdCalculator;
use OCA\Shillinq\Service\VATReturnService;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\Shillinq\Tests\Support\LegacySeriesRender;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * Each guard answers its documented fallback when the function it guards fails.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\VATReturnService::class)]
#[CoversClass(\OCA\Shillinq\Service\IcsService::class)]
#[CoversClass(\OCA\Shillinq\Service\ComplianceExportService::class)]
#[CoversClass(\OCA\Shillinq\Service\BudgetGridCalculator::class)]
#[CoversClass(\OCA\Shillinq\Service\InnovatieboxSbrExportService::class)]
#[CoversClass(\OCA\Shillinq\Service\KorThresholdCalculator::class)]
#[CoversClass(\OCA\Shillinq\Service\FinancialDashboardService::class)]
#[UsesClass(\OCA\Shillinq\Service\Booking\TimezoneResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\FinancialSeriesCalculator::class)]
#[UsesClass(\OCA\Shillinq\Service\SupplierInvoicePayables::class)]
final class ServiceFunctionFaultTailTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * A VAT return service whose collaborators are never reached.
	 *
	 * @return VATReturnService
	 */
	private function vatService(): VATReturnService {
		return new VATReturnService(
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);

	}//end vatService()

	/**
	 * Unresolvable month and quarter ends are refused, naming the period start.
	 *
	 * @return void
	 */
	public function testUnresolvablePeriodEndsAreRefused(): void {
		$bounds = new ReflectionMethod(VATReturnService::class, 'resolvePeriodBounds');
		$service = $this->vatService();
		$this->assertSame(['2026-02-01', '2026-02-28'], $bounds->invoke($service, ['period' => 'month', 'year' => 2026, 'number' => 2]), 'resolves for real');
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'strtotime', static fn (string $datetime, ?int $base = null): int|false => false);

		$messages = [];
		foreach ([['month', 2], ['quarter', 3]] as [$period, $number]) {
			try {
				$bounds->invoke($service, ['period' => $period, 'year' => 2026, 'number' => $number]);
			} catch (RuntimeException $e) {
				$messages[] = $e->getMessage();
			}
		}

		$this->assertSame(['Cannot resolve month-end for 2026-02-01', 'Cannot resolve quarter-end for 2026-07-01'], $messages);

	}//end testUnresolvablePeriodEndsAreRefused()

	/**
	 * A row that is neither an array nor an entity trips the type-boundary guard.
	 *
	 * @return void
	 */
	public function testUnsupportedRowTypeTripsTheGuard(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('VATReturnService: unsupported row type from ObjectService::find');
		(new ReflectionMethod(VATReturnService::class, 'normaliseRow'))->invoke($this->vatService(), 42, 'find');

	}//end testUnsupportedRowTypeTripsTheGuard()

	/**
	 * Without gethostname(), or with an empty host name, the UID uses shillinq.local.
	 *
	 * @return void
	 */
	public function testUidHostFallsBackToShillinqLocal(): void {
		$service = new IcsService(timezoneResolver: new TimezoneResolver(config: $this->createStub(IConfig::class), logger: new NullLogger()), logger: $this->createMock(LoggerInterface::class));
		$uid = new ReflectionMethod(IcsService::class, 'buildUid');

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'gethostname', static fn (): string => 'host.example');
		$this->assertSame('a-1@host.example', $uid->invoke($service, 'a-1'));

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'gethostname', static fn (): string => '');
		$this->assertSame('a-1@shillinq.local', $uid->invoke($service, 'a-1'));

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'gethostname', static fn (): string => 'host.example');
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'function_exists',
			static fn (string $function): bool => $function !== 'gethostname' && \function_exists($function)
		);
		$this->assertSame('a-1@shillinq.local', $uid->invoke($service, 'a-1'));

	}//end testUidHostFallsBackToShillinqLocal()

	/**
	 * A CSV export whose temp stream cannot be opened renders empty.
	 *
	 * @return void
	 */
	public function testCsvWithoutATempStreamRendersEmpty(): void {
		$service = new ComplianceExportService(
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
		);
		$envelope = ['headers' => ['a'], 'rows' => [['a' => '1']]];
		$this->assertSame("a\n1\n", $service->renderCsv($envelope), 'renders for real');

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'fopen', static fn (mixed ...$args): mixed => false);

		$this->assertSame('', $service->renderCsv($envelope));

	}//end testCsvWithoutATempStreamRendersEmpty()

	/**
	 * A formula the splitter cannot split evaluates to null.
	 *
	 * @return void
	 */
	public function testUnsplittableFormulaEvaluatesToNull(): void {
		$calculator = new BudgetGridCalculator(new BudgetVsActualsCalculator());
		$rows = [['code' => 'r', 'formula' => 'a + b']];
		$this->assertSame(['r' => 3], $calculator->evaluateComputedRows($rows, ['a' => 1, 'b' => 2]), 'sums for real');

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'preg_split', static fn (mixed ...$args): array|false => false);

		$this->assertSame(['r' => null], $calculator->evaluateComputedRows($rows, ['a' => 1, 'b' => 2]));

	}//end testUnsplittableFormulaEvaluatesToNull()

	/**
	 * When the administration id cannot be sanitised it is left out of the reference.
	 *
	 * @return void
	 */
	public function testUnsanitisableAdministrationIsLeftOutOfTheInstanceRef(): void {
		$export = new InnovatieboxSbrExportService();
		$real = $export->deriveInstanceRef('adm/1', 2026);
		$this->assertStringContainsString('-adm1-2026', $real, 'sanitises for real');

		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'preg_replace', static fn (mixed ...$args): ?string => null);

		$this->assertSame(str_replace('-adm1-', '--', $real), $export->deriveInstanceRef('adm/1', 2026));

	}//end testUnsanitisableAdministrationIsLeftOutOfTheInstanceRef()

	/**
	 * A lock-in that ends past year 9999 has no readable termination date.
	 *
	 * @return void
	 */
	public function testLockInPastYear9999HasNoWindow(): void {
		$calculator = new KorThresholdCalculator();
		$this->assertNotNull($calculator->lockInWindow('9996-06-15'), 'a four-digit lock-in end has a window');

		$this->assertNull($calculator->lockInWindow('9997-06-15'));

	}//end testLockInPastYear9999HasNoWindow()

	/**
	 * An empty month window has no previous window and no hour entries.
	 *
	 * @return void
	 */
	public function testEmptyMonthWindowSummarisesWithoutHoursOrPreviousMonths(): void {
		$calculator = new class extends FinancialSeriesCalculator {

			/**
			 * No fallback months at all.
			 *
			 * @param int               $count The month count.
			 * @param DateTimeImmutable $now   The reference date.
			 *
			 * @return array<int,string>
			 */
			public function lastMonths(int $count, DateTimeImmutable $now): array {
				return [];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$service = new FinancialDashboardService(
			container: $container,
			appConfig: $this->createMock(IAppConfig::class),
			calculator: $calculator,
			logger: $this->createMock(LoggerInterface::class),
			templateRender: new LegacySeriesRender(),
		);

		$summary = $service->summary(null, null, new DateTimeImmutable('2026-06-15'));

		$this->assertSame([], $summary['months']);
		$this->assertSame([], $summary['previousMonths']);

	}//end testEmptyMonthWindowSummarisesWithoutHoursOrPreviousMonths()
}//end class
