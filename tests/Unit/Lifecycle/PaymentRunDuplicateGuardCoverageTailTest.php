<?php

/**
 * Tail coverage for PaymentRunDuplicateGuard's record lookup.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use ArrayIterator;
use OCA\Shillinq\Kernel\Contracts\PaymentBlockCheckerInterface;
use OCA\Shillinq\Lifecycle\PaymentRunDuplicateGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An object service whose findAll() answers something other than an array is
 * read as "no records": the run is checked for blocked lines only and allowed.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\PaymentRunDuplicateGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\PaymentRunExportCheck::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class PaymentRunDuplicateGuardCoverageTailTest extends TestCase {

	/**
	 * A non-array findAll() result counts as no duplicates.
	 *
	 * @return void
	 */
	public function testANonArrayLookupResultIsNoRecords(): void {
		$service = new class {
			/**
			 * Schemas asked for.
			 *
			 * @var list<string>
			 */
			public array $schemas = [];

			/**
			 * Set the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Set the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schemas[] = $schema;
				return $this;
			}

			/**
			 * An iterator, not an array.
			 *
			 * @param array<string,mixed> $config The query.
			 *
			 * @return ArrayIterator<int,array<string,string>>
			 */
			public function findAll(array $config): ArrayIterator {
				return new ArrayIterator([['id' => 'tx-1', 'state' => 'paid']]);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$blocks = $this->createMock(PaymentBlockCheckerInterface::class);
		$blocks->expects(self::once())->method('blockedLines')->willReturn([]);

		$guard = new PaymentRunDuplicateGuard($container, $config, $this->createMock(LoggerInterface::class), $blocks);
		$result = $guard->check(
			['id' => 'run-1', 'administrationId' => 'adm-1', 'paymentLines' => [['apTransactionRef' => 'tx-1']]],
			'export',
			'u'
		);

		self::assertTrue($result->isAllowed());
		self::assertSame('APTransaction', $service->schemas[0]);
		self::assertCount(2, $service->schemas);
	}//end testANonArrayLookupResultIsNoRecords()
}//end class
