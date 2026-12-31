<?php

/**
 * Tail coverage for AdministrationJurisdiction::hasPostings().
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Jurisdiction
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Jurisdiction;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A GL transaction returned as an entity is read through jsonSerialize():
 * a posted one counts as a posting, a draft one does not.
 */
#[CoversClass(\OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction::class)]
#[UsesClass(RegisterSlug::class)]
final class AdministrationJurisdictionCoverageTailTest extends TestCase {

	/**
	 * An entity of the given state.
	 *
	 * @param string $state The lifecycle state.
	 *
	 * @return JsonSerializable
	 */
	private static function entity(string $state): JsonSerializable {
		return new class($state) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param string $state The state.
			 */
			public function __construct(private readonly string $state) {
			}

			/**
			 * The record.
			 *
			 * @return array<string,string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'tx', 'state' => $this->state];
			}
		};
	}//end entity()

	/**
	 * The jurisdiction over rows.
	 *
	 * @param array<int,mixed> $rows The GLTransaction rows.
	 *
	 * @return AdministrationJurisdiction
	 */
	private function jurisdiction(array $rows): AdministrationJurisdiction {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->with('books')->willReturnSelf();
		$objects->method('setSchema')->with('GLTransaction')->willReturnSelf();
		$objects->method('findAll')->with(['filters' => ['administrationId' => 'adm-1']])->willReturn($rows);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('books');

		return new AdministrationJurisdiction($objects, $config);
	}//end jurisdiction()

	/**
	 * A posted entity counts; a draft entity does not.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadThroughJsonSerialize(): void {
		self::assertTrue($this->jurisdiction([self::entity('draft'), self::entity('posted')])->hasPostings('adm-1'));
		self::assertFalse($this->jurisdiction([self::entity('draft')])->hasPostings('adm-1'));
	}//end testEntityRowsAreReadThroughJsonSerialize()
}//end class
