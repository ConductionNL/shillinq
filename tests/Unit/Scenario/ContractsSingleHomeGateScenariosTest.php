<?php

/**
 * Scenarios of contracts-single-home that run the register gate over fragments.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contracts-single-home/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * The real tests/validate-registers.js is copied into a throw-away repository
 * skeleton that holds only the fragments a scenario names, and run with node.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ContractsSingleHomeGateScenariosTest extends TestCase {

	/**
	 * The throw-away repository root.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Build the skeleton with the gate script and a register that lists SameSlug.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (trim((string)shell_exec('command -v node')) === '') {
			$this->markTestSkipped('node is not installed');
		}

		$this->root = sys_get_temp_dir() . '/shq-register-gate-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/tests', 0777, true);
		mkdir($this->root . '/lib/Settings/register.d', 0777, true);
		copy(dirname(__DIR__, 3) . '/tests/validate-registers.js', $this->root . '/tests/validate-registers.js');
		file_put_contents($this->root . '/lib/Settings/shillinq_register.json', '{"components":{"registers":{"demo":{"schemas":["SameSlug"]}}}}');
	}

	/**
	 * Remove the skeleton.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->root === '') {
			return;
		}

		foreach (glob($this->root . '/{tests,lib/Settings,lib/Settings/register.d}/*', GLOB_BRACE) as $path) {
			if (is_file($path) === true) {
				unlink($path);
			}
		}

		foreach ([$this->root . '/lib/Settings/register.d', $this->root . '/lib/Settings', $this->root . '/lib', $this->root . '/tests', $this->root] as $dir) {
			if (is_dir($dir) === true) {
				rmdir($dir);
			}
		}
	}

	/**
	 * Write a register.d fragment declaring SameSlug.
	 *
	 * @param string              $name   The fragment file name.
	 * @param array<string,mixed> $schema The SameSlug definition.
	 *
	 * @return void
	 */
	private function fragment(string $name, array $schema): void {
		file_put_contents(
			$this->root . '/lib/Settings/register.d/' . $name,
			json_encode(['components' => ['schemas' => ['SameSlug' => $schema]]], JSON_THROW_ON_ERROR)
		);
	}

	/**
	 * Run the gate in the skeleton.
	 *
	 * @return array{0:int,1:string} The exit code and the combined output.
	 */
	private function runGate(): array {
		$output = [];
		$code   = 0;
		exec('cd ' . escapeshellarg($this->root) . ' && node tests/validate-registers.js 2>&1', $output, $code);

		return [$code, implode("\n", $output)];
	}

	/**
	 * Two full definitions of one slug fail the gate and both files are named.
	 *
	 * @return void
	 */
	public function testTwoFullDefinitionsForTheSameSlugFailValidation(): void {
		$full = ['type' => 'object', 'required' => ['title'], 'x-openregister-audit-trail' => ['enabled' => true]];
		$this->fragment('a-first.json', $full);
		$this->fragment('b-second.json', $full);

		[$code, $output] = $this->runGate();

		$this->assertNotSame(0, $code);
		$this->assertStringContainsString('FULL definition', $output);
		$this->assertStringContainsString('lib/Settings/register.d/a-first.json', $output);
		$this->assertStringContainsString('lib/Settings/register.d/b-second.json', $output);
	}

	/**
	 * A partial augmentation fragment beside one full definition passes.
	 *
	 * @return void
	 */
	public function testAPartialAugmentationFragmentDoesNotTriggerTheCheck(): void {
		$this->fragment('a-first.json', ['type' => 'object', 'required' => ['title'], 'x-openregister-audit-trail' => ['enabled' => true]]);
		$this->fragment('b-overlay.json', ['configuration' => ['implements' => 'contract'], 'properties' => ['handoff' => ['type' => 'string']]]);

		[, $output] = $this->runGate();

		// The skeleton has no aggregations, so the gate's other checks refuse an
		// empty subject and the exit code is not 0; the same-slug check is
		// judged on its own output line.
		$this->assertStringNotContainsString('FULL definition', $output);
		$this->assertStringContainsString('PASS — no NEW components.schemas key is declared as a full definition', $output);
	}
}
