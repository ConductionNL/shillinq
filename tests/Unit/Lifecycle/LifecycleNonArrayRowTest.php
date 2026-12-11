<?php

/**
 * Lifecycle guards skip a row that is not an array.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\EuExpenditureGuard;
use OCA\Shillinq\Lifecycle\PayrollGuard;
use OCA\Shillinq\Lifecycle\VpbAangifteGuard;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';
require_once __DIR__ . '/GuardObjectServiceStub.php';

/**
 * ObjectRows::all() only hands arrays on, so the guards' own is_array() skip
 * is reached through the is_array() shadow, which reports one sentinel row as
 * not an array. The sentinel is skipped and the next row decides.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(EuExpenditureGuard::class)]
#[CoversClass(PayrollGuard::class)]
#[CoversClass(VpbAangifteGuard::class)]
#[UsesClass(ObjectRows::class)]
#[UsesClass(RegisterSlug::class)]
final class LifecycleNonArrayRowTest extends TestCase {

	/**
	 * The row the is_array() shadow reports as not an array.
	 */
	private const SENTINEL = ['__not_an_array' => true];

	/**
	 * Report the sentinel row as not an array.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		FunctionShadow::set('is_array', static fn (mixed $value): bool => $value === self::SENTINEL ? false : \is_array($value));

	}//end setUp()

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * An app config answering the given register slug.
	 *
	 * @return IAppConfig
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return $config;
	}//end config()

	/**
	 * A logger that must not be written to.
	 *
	 * @return LoggerInterface
	 */
	private function silentLogger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');

		return $logger;
	}//end silentLogger()

	/**
	 * A non-array eligibility rule is skipped on declare and on submit; the
	 * next rule decides.
	 *
	 * @return void
	 */
	public function testEuExpenditureSkipsANonArrayRule(): void {
		$declare = new EuExpenditureGuard(
			appConfig: $this->config(),
			logger: $this->silentLogger(),
			objectService: new DuckObjectServiceAdapter(GuardObjectServiceStub::make([
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [self::SENTINEL, ['fonds' => 'ERDF', 'state' => 'active', 'applicableCostCategories' => ['externe_dienstverlening']]],
			])),
		);
		self::assertTrue($declare->canDeclare('exp-1', ['id' => 'exp-1', 'euProjectId' => 'eu-1', 'costCategory' => 'externe_dienstverlening', 'eligibilityConfirmed' => true]));

		$submit = new EuExpenditureGuard(
			appConfig: $this->config(),
			logger: $this->silentLogger(),
			objectService: new DuckObjectServiceAdapter(GuardObjectServiceStub::make([
				'EuProject' => [['id' => 'eu-1', 'fonds' => 'ERDF']],
				'EligibilityRule' => [self::SENTINEL, ['fonds' => 'ERDF', 'state' => 'active', 'evidenceRequired' => ['personeel' => ['contract', 'urenstaat']]]],
				'SupportingDocument' => [['documentType' => 'contract']],
			])),
		);
		// The rule after the sentinel requires an urenstaat that is missing.
		self::assertFalse($submit->canSubmit('exp-4', ['id' => 'exp-4', 'euProjectId' => 'eu-1', 'costCategory' => 'personeel']));

	}//end testEuExpenditureSkipsANonArrayRule()

	/**
	 * A non-array employee row is skipped: the inactive employee after it
	 * refuses the calculation.
	 *
	 * @return void
	 */
	public function testPayrollSkipsANonArrayEmployee(): void {
		$records = [
			'payrollEmployee' => [self::SENTINEL, ['id' => 'emp-1', 'state' => 'inactive']],
			'Deduction' => [['id' => 'ded-1', 'payrollId' => 'pay-1']],
		];
		$object = ['id' => 'pay-1', 'grossAmount' => 1000, 'employeeId' => 'emp-1', 'periodStartDate' => '2026-01-01'];

		$guard = new PayrollGuard($this->config(), $this->silentLogger(), new DuckObjectServiceAdapter(GuardObjectServiceStub::make($records)));
		self::assertFalse($guard->canCalculate('pay-1', $object));

		$records['payrollEmployee'][1]['state'] = 'active';
		$guard = new PayrollGuard($this->config(), $this->silentLogger(), new DuckObjectServiceAdapter(GuardObjectServiceStub::make($records)));
		self::assertTrue($guard->canCalculate('pay-1', $object));

	}//end testPayrollSkipsANonArrayEmployee()

	/**
	 * A non-array innovatiebox claim is skipped rather than read as a claim
	 * without an S&O reference.
	 *
	 * @return void
	 */
	public function testVpbSkipsANonArrayClaim(): void {
		$records = [
			'AnnualReport'       => [['status' => 'gedeponeerd']],
			'Belastingplichtige' => [['eRecognitionLevel' => 'EH4', 'digipoortCertificate' => 'cert']],
			'Innovatiebox'       => [self::SENTINEL],
		];
		$return = ['id' => 'ret-1', 'taxpayer' => 'tp-1', 'commercialProfit' => 'ar-1'];

		$guard = new VpbAangifteGuard($this->config(), $this->silentLogger(), new DuckObjectServiceAdapter(GuardObjectServiceStub::make($records)));
		self::assertTrue($guard->canIndienen('ret-1', $return));

		$records['Innovatiebox'][] = ['soDeclarationReference' => ''];
		$guard = new VpbAangifteGuard($this->config(), $this->silentLogger(), new DuckObjectServiceAdapter(GuardObjectServiceStub::make($records)));
		self::assertFalse($guard->canIndienen('ret-1', $return));

	}//end testVpbSkipsANonArrayClaim()
}//end class
