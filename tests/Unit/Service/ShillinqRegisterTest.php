<?php

/**
 * Unit tests for ShillinqRegister.
 *
 * ShillinqRegister is the one place that scopes the object service to
 * Shillinq's register, whose slug comes from app config and falls back to
 * `shillinq`. These tests pin the slug it reads and the register and schema
 * it sets on the object service.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\ShillinqRegister;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * slug() and schema() on a configured and an unconfigured register.
 */
#[CoversClass(ShillinqRegister::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class ShillinqRegisterTest extends TestCase {

	/**
	 * The slug is the configured register.
	 *
	 * @return void
	 */
	public function testTheSlugIsTheConfiguredRegister(): void {
		$register = new ShillinqRegister(appConfig: $this->config('acme-books'), objectService: $this->createStub(ObjectServiceInterface::class));

		self::assertSame('acme-books', $register->slug());
	}//end testTheSlugIsTheConfiguredRegister()

	/**
	 * An empty configured register falls back to `shillinq`.
	 *
	 * @return void
	 */
	public function testAnEmptyConfiguredRegisterFallsBackToShillinq(): void {
		$register = new ShillinqRegister(appConfig: $this->config(''), objectService: $this->createStub(ObjectServiceInterface::class));

		self::assertSame('shillinq', $register->slug());
	}//end testAnEmptyConfiguredRegisterFallsBackToShillinq()

	/**
	 * schema() sets the configured register and the asked schema, in that
	 * order, and hands back the scoped object service.
	 *
	 * @return void
	 */
	public function testSchemaScopesTheObjectServiceToTheRegisterAndSchema(): void {
		$calls   = [];
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects(self::once())->method('setRegister')->with('acme-books')->willReturnCallback(
			static function (string|int $register) use (&$calls, $service) {
				$calls[] = 'register:'.$register;
				return $service;
			}
		);
		$service->expects(self::once())->method('setSchema')->with('Invoice')->willReturnCallback(
			static function (string|int $schema) use (&$calls, $service) {
				$calls[] = 'schema:'.$schema;
				return $service;
			}
		);

		$scoped = (new ShillinqRegister(appConfig: $this->config('acme-books'), objectService: $service))->schema('Invoice');

		self::assertSame($service, $scoped);
		self::assertSame(['register:acme-books', 'schema:Invoice'], $calls);
	}//end testSchemaScopesTheObjectServiceToTheRegisterAndSchema()

	/**
	 * App config that answers `register` with the given value.
	 *
	 * @param string $register The configured register slug.
	 *
	 * @return IAppConfig
	 */
	private function config(string $register): IAppConfig {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($app === 'shillinq' && $key === 'register') ? $register : $default
		);

		return $config;
	}//end config()
}//end class
