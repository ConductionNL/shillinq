<?php

/**
 * Unit tests for the LinkSeededVatCodes repair step.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Repair\LinkSeededVatCodes;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Lifecycle\Action\InMemoryObjectStore;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each administration gets its own linked copy of the seeded sales and purchase codes once; codes it
 * cannot link are listed, and a second run adds nothing.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LinkSeededVatCodesTest extends TestCase {

	/**
	 * Link on the seed chart, list on a foreign chart, leave a bookkeeper's link, run twice.
	 *
	 * @return void
	 */
	public function testEachAdministrationIsLinkedOnceAndTheRestIsListed(): void {
		$store = new InMemoryObjectStore();
		$store->rows['Administration'] = [
			['id' => 'adm-1', 'name' => 'Seed chart'],
			['id' => 'adm-2', 'name' => 'Imported chart'],
			['id' => 'adm-3', 'name' => 'Linked by hand'],
		];
		$store->rows['VatCode'] = [
			self::code(['id' => 'seed-high', 'code' => 'high-sales']),
			self::code(['id' => 'seed-low', 'code' => 'low-sales', 'rate' => 9]),
			self::code(['id' => 'seed-purchase', 'code' => 'high-purchase', 'direction' => 'input', 'ledgerHint' => '1230']),
			self::code(['id' => 'own-3', 'code' => 'high-sales', 'administrationId' => 'adm-3', 'ledgerId' => 'acc-3-own']),
		];
		$store->rows['Account'] = [
			['id' => 'acc-1-2110', 'administrationId' => 'adm-1', 'accountNumber' => '2110', 'controlAccountFor' => 'vat'],
			['id' => 'acc-1-1230', 'administrationId' => 'adm-1', 'accountNumber' => '1230', 'controlAccountFor' => 'vat'],
			['id' => 'acc-2-1512', 'administrationId' => 'adm-2', 'accountNumber' => '1512'],
			['id' => 'acc-3-2110', 'administrationId' => 'adm-3', 'accountNumber' => '2110', 'controlAccountFor' => 'vat'],
		];
		[$info, $warnings] = [[], []];
		$output = $this->collectingOutput($info, $warnings);

		$step = new LinkSeededVatCodes($store->mock($this), $this->settings(), $this->createMock(LoggerInterface::class));
		$step->run($output);
		$step->run($output);

		$label = static fn (array $code): string => $code['administrationId'].':'.$code['code'].'@'.$code['ledgerId'];
		$saved = array_map($label, $store->savedOf('VatCode'));
		self::assertSame(
			['adm-1:high-sales@acc-1-2110', 'adm-1:low-sales@acc-1-2110', 'adm-1:high-purchase@acc-1-1230', 'adm-3:low-sales@acc-3-2110'],
			$saved
		);
		self::assertSame(['Shillinq: 4 VAT code(s) linked to a VAT ledger.', 'Shillinq: 0 VAT code(s) linked to a VAT ledger.'], $info);
		self::assertContains(
			'Shillinq: VAT code high-sales of administration adm-2 is not linked: no VAT ledger carries account number 2110. Link its VAT ledger by hand.',
			$warnings
		);
		self::assertContains(
			'Shillinq: VAT code high-purchase of administration adm-3 is not linked: no VAT ledger carries account number 1230. Link its VAT ledger by hand.',
			$warnings
		);
		self::assertCount(8, $warnings, 'adm-2 lists its three codes and adm-3 its purchase code on each run');
	}//end testEachAdministrationIsLinkedOnceAndTheRestIsListed()

	/**
	 * The step names itself for the upgrade output.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		$step = new LinkSeededVatCodes((new InMemoryObjectStore())->mock($this), $this->settings(), $this->createMock(LoggerInterface::class));

		self::assertSame('Shillinq: link the sales and purchase VAT codes to each administration\'s VAT ledgers', $step->getName());
	}//end testTheStepIsNamed()

	/**
	 * A failure is reported on the output and logged, never thrown out of the upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsReportedAndLogged(): void {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willThrowException(new \RuntimeException('no register'));
		$output = $this->createMock(IOutput::class);
		$output->expects(self::never())->method('info');
		$output->expects(self::once())->method('warning')->with('Shillinq: linking the VAT codes failed: no register');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Shillinq: linking the VAT codes failed', ['exception' => 'no register']);

		(new LinkSeededVatCodes((new InMemoryObjectStore())->mock($this), $settings, $logger))->run($output);
	}//end testAFailureIsReportedAndLogged()

	/**
	 * A seeded VAT code (sales unless overridden) with overrides.
	 *
	 * @param array<string,mixed> $override Fields to change.
	 *
	 * @return array<string,mixed>
	 */
	private static function code(array $override): array {
		$seed = ['name' => 'Code', 'rate' => 21, 'direction' => 'output', 'ledgerId' => null, 'tariffCode' => 'high', 'ledgerHint' => '2110'];
		return array_merge($seed, ['administrationId' => null, 'active' => true], $override);
	}//end code()

	/**
	 * Register location answering the shillinq slug.
	 *
	 * @return RegisterLocation
	 */
	private function settings(): RegisterLocation {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		return $settings;
	}//end settings()

	/**
	 * An output collecting info and warning messages.
	 *
	 * @param list<string> $info     Collected info messages.
	 * @param list<string> $warnings Collected warnings.
	 *
	 * @return IOutput
	 */
	private function collectingOutput(array &$info, array &$warnings): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$info): void {
			$info[] = $message;
		});
		$output->method('warning')->willReturnCallback(static function (string $message) use (&$warnings): void {
			$warnings[] = $message;
		});
		return $output;
	}//end collectingOutput()
}//end class
