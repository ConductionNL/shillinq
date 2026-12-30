<?php

/**
 * Statement manifests that cannot be loaded.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

require_once __DIR__ . '/Support/ServiceFunctionShadow.php';

use OCA\Shillinq\Service\StatementManifestService;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A manifest that is missing, unreadable, not JSON or lacks _meta /
 * statement.sections stops the import at that file, logged, with the counts
 * so far and nothing stored for it.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\StatementManifestService::class)]
final class StatementManifestLoadFailureTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Failure modes of the P&L manifest (the second file).
	 *
	 * @return array<string,array{0:bool,1:string|false|null,2:string,3:array<string,mixed>}>
	 */
	public static function failures(): array {
		return [
			'missing' => [false, null, 'Shillinq: statement manifest not found at ', []],
			'unreadable' => [true, false, 'Shillinq: failed to read statement manifest rj270-pl.json', []],
			'not json' => [true, '{oops', 'Shillinq: failed to parse statement manifest rj270-pl.json', ['error' => 'Syntax error']],
			'no _meta' => [true, '{"statement":{"sections":[{"id":"a"}]}}', 'Shillinq: statement manifest rj270-pl.json missing _meta or statement.sections', []],
			'no sections' => [true, '{"_meta":{},"statement":{"sections":[]}}', 'Shillinq: statement manifest rj270-pl.json missing _meta or statement.sections', []],
		];
	}//end failures()

	/**
	 * The import stops at the failing manifest with an error result.
	 *
	 * @param bool                $exists  What file_exists() answers for it.
	 * @param string|false|null   $body    What file_get_contents() answers (null: not read).
	 * @param string              $logged  The logged error (a prefix for 'missing').
	 * @param array<string,mixed> $context The logged context.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('failures')]
	public function testAFailingManifestStopsTheImport(bool $exists, string|false|null $body, string $logged, array $context): void {
		$isPl = static fn (string $path): bool => basename($path) === 'rj270-pl.json';
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists', static fn (string $path): bool => $isPl($path) === true ? $exists : \file_exists($path));
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static function (string $path, mixed ...$rest) use ($isPl, $body): string|false {
				if ($isPl($path) === true) {
					self::assertNotNull($body, 'a missing manifest is not read');
					return $body;
				}

				return \file_get_contents($path, ...$rest);
			}
		);

		$stored = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[] = $key;
				return true;
			}
		);

		$errors = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string $message, array $ctx = []) use (&$errors): void {
				$errors[] = [$message, $ctx];
			}
		);
		$logger->expects(self::never())->method('info');

		$service = new StatementManifestService(appConfig: $appConfig, logger: $logger);

		self::assertSame(
			['success' => false, 'imported' => 1, 'skipped' => 0, 'message' => 'Failed to load statement manifest: rj270-pl.json'],
			$service->import()
		);
		self::assertSame(['statement_manifest_balance_sheet'], $stored);
		self::assertCount(1, $errors);
		self::assertStringStartsWith($logged, $errors[0][0]);
		self::assertSame($context, $errors[0][1]);
		if ($exists === false) {
			self::assertStringEndsWith('/Settings/statements/rj270-pl.json', $errors[0][0]);
		}

	}//end testAFailingManifestStopsTheImport()
}//end class
