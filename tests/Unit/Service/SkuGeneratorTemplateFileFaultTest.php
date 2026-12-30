<?php

/**
 * SKU template file that is missing, unreadable or not a JSON object.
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

use InvalidArgumentException;
use OCA\Shillinq\Service\SkuGenerator;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each way the shipped template file can fail is refused with its own message.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\SkuGenerator::class)]
final class SkuGeneratorTemplateFileFaultTest extends TestCase {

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
	 * Whether a path is the SKU template file.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function isTemplateFile(string $path): bool {
		return basename($path) === 'sku-templates.json';

	}//end isTemplateFile()

	/**
	 * A missing template file is refused.
	 *
	 * @return void
	 */
	public function testMissingTemplateFileIsRefused(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_exists',
			static fn (string $path): bool => self::isTemplateFile($path) === false && \file_exists($path)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SKU template file not found.');
		(new SkuGenerator())->generate([], 'apparel');

	}//end testMissingTemplateFileIsRefused()

	/**
	 * An unreadable template file is refused.
	 *
	 * @return void
	 */
	public function testUnreadableTemplateFileIsRefused(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => self::isTemplateFile($path) === true ? false : \file_get_contents($path, ...$rest)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Failed to read SKU template file.');
		(new SkuGenerator())->generate([], 'apparel');

	}//end testUnreadableTemplateFileIsRefused()

	/**
	 * Valid JSON that is not an object (a bare number) is refused as unparseable.
	 *
	 * @return void
	 */
	public function testTemplateFileThatIsNotAnObjectIsRefused(): void {
		ServiceFunctionShadow::set(ServiceFunctionShadow::SERVICE, 'file_get_contents',
			static fn (string $path, mixed ...$rest): string|false => self::isTemplateFile($path) === true ? '42' : \file_get_contents($path, ...$rest)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Failed to parse SKU template file: No error');
		(new SkuGenerator())->generate([], 'apparel');

	}//end testTemplateFileThatIsNotAnObjectIsRefused()
}//end class
