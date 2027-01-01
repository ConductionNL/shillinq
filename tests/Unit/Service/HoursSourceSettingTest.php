<?php

/**
 * The per-administration hours source: UrenRegistratie unless the setting says humaniq.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\HoursSourceSetting;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HoursSourceSetting::class)]
class HoursSourceSettingTest extends TestCase {

	/**
	 * Build the setting over an app config holding the given values.
	 *
	 * @param array<string, string> $values The stored values by key.
	 *
	 * @return HoursSourceSetting
	 */
	private function settingWith(array $values): HoursSourceSetting {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default) use ($values): string {
				if ($app !== 'shillinq') {
					return $default;
				}

				return ($values[$key] ?? $default);
			}
		);

		return new HoursSourceSetting(appConfig: $config);
	}

	/**
	 * Without the setting an administration reads UrenRegistratie.
	 *
	 * @return void
	 */
	public function testAnAdministrationWithoutTheSettingReadsUrenRegistratie(): void {
		self::assertSame(expected: 'UrenRegistratie', actual: $this->settingWith(values: [])->sourceFor(administrationId: 'adm-1'));
	}

	/**
	 * Only the administration that set it moves to humaniq.
	 *
	 * @return void
	 */
	public function testOnlyTheAdministrationThatSetItMovesToHumaniq(): void {
		$setting = $this->settingWith(values: ['hours_source_adm-1' => 'humaniq']);

		self::assertSame(expected: 'humaniq', actual: $setting->sourceFor(administrationId: 'adm-1'));
		self::assertSame(expected: 'UrenRegistratie', actual: $setting->sourceFor(administrationId: 'adm-2'));
	}

	/**
	 * A value that is not exactly humaniq keeps UrenRegistratie.
	 *
	 * @return void
	 */
	public function testAValueThatIsNotHumaniqKeepsUrenRegistratie(): void {
		$setting = $this->settingWith(values: ['hours_source_adm-1' => 'Humaniq ', 'hours_source_adm-2' => '']);

		self::assertSame(expected: 'UrenRegistratie', actual: $setting->sourceFor(administrationId: 'adm-1'));
		self::assertSame(expected: 'UrenRegistratie', actual: $setting->sourceFor(administrationId: 'adm-2'));
	}

	/**
	 * Without an administration the source is UrenRegistratie.
	 *
	 * @return void
	 */
	public function testNoAdministrationReadsUrenRegistratie(): void {
		self::assertSame(expected: 'UrenRegistratie', actual: $this->settingWith(values: ['hours_source_' => 'humaniq'])->sourceFor(administrationId: ' '));
	}
}
