<?php

/**
 * Tests for the repair that writes stored per-diem countries as ISO codes.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Repair\NormalisePerDiemCountry;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * An in-memory per-diem store the repair reads and writes through.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PerDiemCountryStore {

	/**
	 * Stored per-diems by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * What the repair saved, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Whether reading fails, as when the schema is not imported yet.
	 *
	 * @var bool
	 */
	public bool $down = false;

	/**
	 * Select the register.
	 *
	 * @param string|int $register The register.
	 *
	 * @return static
	 */
	public function setRegister(string|int $register): static {
		return $this;
	}//end setRegister()

	/**
	 * Select the schema.
	 *
	 * @param string|int $schema The schema.
	 *
	 * @return static
	 */
	public function setSchema(string|int $schema): static {
		return $this;
	}//end setSchema()

	/**
	 * One page of the stored per-diems.
	 *
	 * @param array<string, mixed> $config The find config.
	 *
	 * @return array<int, array<string, mixed>> The rows, each with its id.
	 */
	public function findAll(array $config=[]): array {
		if ($this->down === true) {
			throw new RuntimeException('PerDiem schema is not imported yet');
		}

		$rows = [];
		foreach ($this->rows as $uuid => $row) {
			$rows[] = $row + ['id' => $uuid];
		}

		return array_slice($rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? count($rows)));
	}//end findAll()

	/**
	 * Store a per-diem.
	 *
	 * @param array<string, mixed> $object        The object.
	 * @param array|null           $extend        Unused.
	 * @param mixed                $register      Unused.
	 * @param mixed                $schema        Unused.
	 * @param string|null          $uuid          The uuid.
	 * @param bool                 $_rbac         Whether RBAC applies.
	 * @param bool                 $_multitenancy Whether multitenancy applies.
	 *
	 * @return array<string, mixed> The saved object.
	 */
	public function saveObject(
		array $object,
		?array $extend=[],
		mixed $register=null,
		mixed $schema=null,
		?string $uuid=null,
		bool $_rbac=true,
		bool $_multitenancy=true
	): array {
		$this->saved[] = ['object' => $object, 'uuid' => $uuid, 'rbac' => $_rbac];
		$this->rows[(string)$uuid] = $object;

		return $object + ['id' => $uuid];
	}//end saveObject()
}//end class

/**
 * A lower-case code is written in upper case; a value that is no code is left and named.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */
final class NormalisePerDiemCountryTest extends TestCase {

	/**
	 * The repair over the given store.
	 *
	 * @param PerDiemCountryStore $store The store.
	 *
	 * @return NormalisePerDiemCountry The repair step.
	 */
	private function step(PerDiemCountryStore $store): NormalisePerDiemCountry {
		$settings = $this->createStub(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');

		return new NormalisePerDiemCountry(
			objectService: new DuckObjectServiceAdapter($store),
			registerLocation: $settings,
			logger: new NullLogger(),
		);
	}//end step()

	/**
	 * An output that collects its info and warning lines.
	 *
	 * @param array<int, string> $lines Receives the lines.
	 *
	 * @return IOutput The output.
	 */
	private function collectingOutput(array &$lines): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = $message;
			}
		);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = 'WARNING ' . $message;
			}
		);

		return $output;
	}//end collectingOutput()

	/**
	 * A stored lower-case code reads upper case after the upgrade, and a rerun writes nothing.
	 *
	 * @return void
	 */
	public function testALowerCaseCodeIsRepaired(): void {
		$store = new PerDiemCountryStore();
		$store->rows = [
			'pd-1' => ['perDiemNumber' => 'PDM-2026-0001', 'country' => 'nl', 'nightCount' => 2],
			'pd-2' => ['perDiemNumber' => 'PDM-2026-0002', 'country' => 'DE', 'nightCount' => 1],
		];
		$lines = [];

		$this->step(store: $store)->run(output: $this->collectingOutput(lines: $lines));

		self::assertCount(1, $store->saved);
		self::assertSame('pd-1', $store->saved[0]['uuid']);
		self::assertFalse($store->saved[0]['rbac']);
		self::assertSame('NL', $store->rows['pd-1']['country']);
		self::assertSame(2, $store->rows['pd-1']['nightCount']);
		self::assertArrayNotHasKey('id', $store->saved[0]['object']);
		self::assertSame(['Shillinq: 1 per-diem country code(s) written in upper case.'], $lines);

		$this->step(store: $store)->run(output: $this->collectingOutput(lines: $lines));
		self::assertCount(1, $store->saved, 'a second run wrote again');
	}//end testALowerCaseCodeIsRepaired()

	/**
	 * A value that is not a code in any case is left unchanged and named in the output.
	 *
	 * @return void
	 */
	public function testAnUnknownCodeIsLeftAndReported(): void {
		$store = new PerDiemCountryStore();
		$store->rows = ['pd-3' => ['perDiemNumber' => 'PDM-2026-0003', 'country' => 'Vo']];
		$lines = [];

		$this->step(store: $store)->run(output: $this->collectingOutput(lines: $lines));

		self::assertSame([], $store->saved);
		self::assertSame('Vo', $store->rows['pd-3']['country']);
		self::assertCount(2, $lines);
		self::assertStringContainsString('PDM-2026-0003', $lines[0]);
		self::assertStringContainsString('"Vo"', $lines[0]);
		self::assertSame('Shillinq: 0 per-diem country code(s) written in upper case.', $lines[1]);
	}//end testAnUnknownCodeIsLeftAndReported()

	/**
	 * A failing read warns instead of blocking the upgrade.
	 *
	 * @return void
	 */
	public function testAFailingReadWarnsInsteadOfBlockingTheUpgrade(): void {
		$store = new PerDiemCountryStore();
		$store->down = true;
		$lines = [];

		$this->step(store: $store)->run(output: $this->collectingOutput(lines: $lines));

		self::assertSame([], $store->saved);
		self::assertCount(1, $lines);
		self::assertStringStartsWith('WARNING ', $lines[0]);
		self::assertStringContainsString('not imported yet', $lines[0]);
		self::assertStringContainsString('per-diem', $this->step(store: $store)->getName());
	}//end testAFailingReadWarnsInsteadOfBlockingTheUpgrade()
}//end class
