<?php

/**
 * Tests for the default payment term.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\PaymentTerm;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The default term is the app setting, 30 days when unset, and a customer's own term wins.
 */
#[CoversClass(\OCA\Shillinq\Service\PaymentTerm::class)]
final class PaymentTermTest extends TestCase {

	/**
	 * A PaymentTerm over an app config holding the given setting.
	 *
	 * @param string $stored The stored setting, empty when unset.
	 *
	 * @return PaymentTerm
	 */
	private function terms(string $stored): PaymentTerm {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($key === PaymentTerm::CONFIG_KEY ? $stored : $default)
		);

		return new PaymentTerm(appConfig: $appConfig);
	}//end terms()

	/**
	 * Unset, the default term is 30 days.
	 *
	 * @return void
	 */
	public function testTheDefaultTermIsThirtyDaysWhenUnset(): void {
		$this->assertSame(30, $this->terms(stored: '')->defaultDays());
	}//end testTheDefaultTermIsThirtyDaysWhenUnset()

	/**
	 * Set, the default term is the setting.
	 *
	 * @return void
	 */
	public function testTheSettingIsTheDefaultTerm(): void {
		$this->assertSame(14, $this->terms(stored: '14')->defaultDays());
		$this->assertSame(0, $this->terms(stored: '0')->defaultDays());
	}//end testTheSettingIsTheDefaultTerm()

	/**
	 * A setting that is no whole number of days from 0 to 365 counts as unset.
	 *
	 * @return void
	 */
	public function testAnUnusableSettingCountsAsUnset(): void {
		foreach (['abc', '-1', '366', '7.5', ' '] as $stored) {
			$this->assertSame(30, $this->terms(stored: $stored)->defaultDays(), $stored);
		}
	}//end testAnUnusableSettingCountsAsUnset()

	/**
	 * A customer's own term wins over the setting and the product default.
	 *
	 * @return void
	 */
	public function testACustomersOwnTermWins(): void {
		$this->assertSame(7, $this->terms(stored: '14')->daysFor(own: 7));
		$this->assertSame(7, $this->terms(stored: '')->daysFor(own: '7'));
		$this->assertSame(0, $this->terms(stored: '14')->daysFor(own: 0));
	}//end testACustomersOwnTermWins()

	/**
	 * Without a usable own term the default term applies.
	 *
	 * @return void
	 */
	public function testWithoutAnOwnTermTheDefaultTermApplies(): void {
		foreach ([null, '', 400, -1, 7.5, 'net14'] as $own) {
			$this->assertSame(14, $this->terms(stored: '14')->daysFor(own: $own), var_export($own, true));
			$this->assertSame(30, $this->terms(stored: '')->daysFor(own: $own), var_export($own, true));
		}
	}//end testWithoutAnOwnTermTheDefaultTermApplies()
}//end class
