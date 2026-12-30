<?php

/**
 * Unit tests for WBSOExportValidationGuard.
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
 * @spec openspec/changes/archive/2026-07-13-missing-lifecycle-guards/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\WBSOExportValidationGuard;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Tests\Support\DelegatesObjectService;
use Psr\Log\LoggerInterface;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class WBSOExportValidationGuardTest extends TestCase {
	use DelegatesObjectService;

	/**
	 * @param array<int,array<string,mixed>> $entries UrenRegistratie rows.
	 *
	 * @return WBSOExportValidationGuard
	 */
	private function buildGuard(array $entries): WBSOExportValidationGuard {
		$stub = new class($entries) {
			/**
			 * @var array<int,array<string,mixed>>
			 */
			private array $entries;

			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<int,array<string,mixed>> $entries UrenRegistratie rows.
			 */
			public function __construct(array $entries) {
				$this->entries = $entries;
			}//end __construct()

			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				if ($this->schema === 'WBSOActivityCode') {
					// Not reachable in tests (shillinq#434) — guard degrades
					// gracefully via its own try/catch around this lookup.
					throw new \RuntimeException('WBSOActivityCode schema not registered (shillinq#434)');
				}

				return $this->entries;
			}//end findAll()
		};

		$objectService = $this->objectServiceOver($stub);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new WBSOExportValidationGuard(
			objectService: $objectService,
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end buildGuard()

	/**
	 * Good path: every entry fully tagged.
	 *
	 * @return void
	 */
	public function testValidateAllowedWhenAllEntriesTagged(): void {
		$guard = $this->buildGuard(
			[
				['id' => 'ur-1', 'wbsoTagId' => 'tag-1', 'activityCodeId' => 'code-1'],
				['id' => 'ur-2', 'wbsoTagId' => 'tag-1', 'activityCodeId' => 'code-2'],
			]
		);

		$allowed = $guard->requireEligibleEntries(
			['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31']
		);
		self::assertTrue($allowed);

	}//end testValidateAllowedWhenAllEntriesTagged()

	/**
	 * Bad path: an entry is missing wbsoTagId — deny validate.
	 *
	 * @return void
	 */
	public function testValidateDeniedWhenEntryMissingWbsoTag(): void {
		$guard = $this->buildGuard(
			[
				['id' => 'ur-1', 'wbsoTagId' => null, 'activityCodeId' => 'code-1'],
			]
		);

		$allowed = $guard->requireEligibleEntries(
			['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31']
		);
		self::assertFalse($allowed);

	}//end testValidateDeniedWhenEntryMissingWbsoTag()

	/**
	 * Bad path: an entry is missing activityCodeId — deny validate.
	 *
	 * @return void
	 */
	public function testValidateDeniedWhenEntryMissingActivityCode(): void {
		$guard = $this->buildGuard(
			[
				['id' => 'ur-1', 'wbsoTagId' => 'tag-1', 'activityCodeId' => null],
			]
		);

		$allowed = $guard->requireEligibleEntries(
			['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31']
		);
		self::assertFalse($allowed);

	}//end testValidateDeniedWhenEntryMissingActivityCode()

	/**
	 * A refused validation names every untagged entry, not only the first.
	 *
	 * @return void
	 */
	public function testRefusalNamesEveryUntaggedEntry(): void {
		$entries = [];
		for ($i = 1; $i <= 50; $i++) {
			$tag = 'tag-1';
			if ($i % 10 === 0) {
				$tag = null;
			}

			$entries[] = ['id' => 'ur-'.$i, 'wbsoTagId' => $tag, 'activityCodeId' => 'code-1'];
		}

		$guard  = $this->buildGuard($entries);
		$export = ['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31'];

		self::assertFalse($guard->requireEligibleEntries($export));

		$refusal = $guard->requireEligibleEntriesRefusal($export);
		self::assertStringStartsWith('5 Urenregistratie entries', $refusal);
		foreach (['ur-10', 'ur-20', 'ur-30', 'ur-40', 'ur-50'] as $id) {
			self::assertStringContainsString($id, $refusal);
		}

		self::assertStringNotContainsString('ur-11', $refusal);

	}//end testRefusalNamesEveryUntaggedEntry()

	/**
	 * An entry missing only its activity code is listed too; a fully tagged export has no refusal.
	 *
	 * @return void
	 */
	public function testRefusalCoversMissingActivityCodeAndIsEmptyWhenTagged(): void {
		$export = ['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31'];

		$guard = $this->buildGuard(
			[
				['id' => 'ur-1', 'wbsoTagId' => 'tag-1', 'activityCodeId' => null],
				['id' => 'ur-2', 'wbsoTagId' => 'tag-1', 'activityCodeId' => 'code-1'],
			]
		);
		self::assertSame(
			'1 Urenregistratie entries lack a wbsoTagId or activityCodeId and must be tagged before this export can be validated: ur-1',
			$guard->requireEligibleEntriesRefusal($export)
		);

		$tagged = $this->buildGuard([['id' => 'ur-2', 'wbsoTagId' => 'tag-1', 'activityCodeId' => 'code-1']]);
		self::assertSame('', $tagged->requireEligibleEntriesRefusal($export));

	}//end testRefusalCoversMissingActivityCodeAndIsEmptyWhenTagged()

	/**
	 * No entries in range — trivially allowed.
	 *
	 * @return void
	 */
	public function testValidateAllowedWithNoEntries(): void {
		$guard = $this->buildGuard([]);

		$allowed = $guard->requireEligibleEntries(
			['administrationId' => 'adm-1', 'periodStart' => '2026-01-01', 'periodEnd' => '2026-03-31']
		);
		self::assertTrue($allowed);

	}//end testValidateAllowedWithNoEntries()

	/**
	 * An ObjectService that vanishes before the activity-code sub-check skips that
	 * advisory check and still allows the fully tagged export.
	 *
	 * @return void
	 */
	public function testActivityCodeCheckSkippedWhenObjectServiceUnavailable(): void {
		$entries = new class {
			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * One fully tagged entry.
			 *
			 * @param array<string,mixed> $params Query parameters.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $params = []): array {
				return [['id' => 'ur-1', 'wbsoTagId' => 'tag-1', 'activityCodeId' => 'code-1']];
			}
		};

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->expects($this->exactly(2))->method('findAll')->willReturnOnConsecutiveCalls(
			$entries->findAll(),
			$this->throwException(new \RuntimeException('object service gone'))
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$logger->expects($this->never())->method('warning');

		$guard = new WBSOExportValidationGuard(objectService: $objectService, appConfig: $appConfig, logger: $logger);

		self::assertTrue($guard->requireEligibleEntries(['administrationId' => 'adm-1']));

	}//end testActivityCodeCheckSkippedWhenObjectServiceUnavailable()
}
