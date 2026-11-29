<?php

/**
 * Unit tests for OecdXsdFolders.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcXmlDocument;
use OCA\Shillinq\Service\Cbcr\CbcXsdSet;
use OCA\Shillinq\Service\Cbcr\OecdXsdFolders;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema set is read from the bundled folder, else from the folder an
 * admin set, and refused while neither holds it.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */
#[CoversClass(OecdXsdFolders::class)]
#[UsesClass(CbcXsdSet::class)]
#[UsesClass(CbcXmlDocument::class)]
final class OecdXsdFoldersTest extends TestCase {

	/**
	 * The temporary root: `bundled/` and `admin/` below it.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Two empty folders, one standing in for lib/Standards/Xsd.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/oecd-xsd-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/bundled', 0777, true);
		mkdir($this->root . '/admin', 0777, true);
	}//end setUp()

	/**
	 * Remove the temporary root.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		self::remove(path: $this->root);
	}//end tearDown()

	/**
	 * Remove a path and what is below it.
	 *
	 * @param string $path The path.
	 *
	 * @return void
	 */
	private static function remove(string $path): void {
		if (is_dir($path) === false) {
			@unlink($path);
			return;
		}

		foreach ((array)glob($path . '/*') as $child) {
			self::remove(path: (string)$child);
		}

		rmdir($path);
	}//end remove()

	/**
	 * Put a main schema in a folder.
	 *
	 * @param string $folder  The folder, created when missing.
	 * @param string $mainXsd The schema's file name.
	 *
	 * @return void
	 */
	private static function place(string $folder, string $mainXsd): void {
		if (is_dir($folder) === false) {
			mkdir($folder, 0777, true);
		}

		file_put_contents(
			$folder . '/' . $mainXsd,
			'<?xml version="1.0"?><xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:oecd:ties:cbc:v2"/>'
		);
	}//end place()

	/**
	 * The folders over an app config answering the given folder.
	 *
	 * @param string $configured The admin-set folder.
	 *
	 * @return OecdXsdFolders
	 */
	private function folders(string $configured): OecdXsdFolders {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($configured): string {
				if ($key === OecdXsdFolders::CONFIG_KEY) {
					return $configured;
				}

				return $default;
			}
		);

		return new OecdXsdFolders(appConfig: $config, bundledFolder: $this->root . '/bundled');
	}//end folders()

	/**
	 * With nothing bundled and no folder set, the bundled path is answered and every file is refused.
	 *
	 * @return void
	 */
	public function testNoFolderMeansEveryFileIsRefused(): void {
		$folders = $this->folders(configured: '');

		self::assertSame($this->root . '/bundled/oecd-cbc-v2.0', $folders->folderFor(OecdXsdFolders::CBC_FOLDER, CbcXsdSet::MAIN_XSD));
		$outcome = $folders->cbc()->validate('<CBC_OECD/>');
		self::assertFalse($outcome['valid']);
		self::assertStringContainsString('admin settings', $outcome['errors'][0]['message']);
	}//end testNoFolderMeansEveryFileIsRefused()

	/**
	 * The admin folder may hold the set's own folder, as bundled.
	 *
	 * @return void
	 */
	public function testTheAdminFolderHoldingTheSetsFolders(): void {
		self::place(folder: $this->root . '/admin/oecd-cbc-v2.0', mainXsd: CbcXsdSet::MAIN_XSD);
		self::place(folder: $this->root . '/admin/' . CbcXsdSet::GIR_FOLDER, mainXsd: CbcXsdSet::GIR_MAIN_XSD);
		$folders = $this->folders(configured: $this->root . '/admin/');

		self::assertTrue($folders->cbc()->isBundled());
		self::assertSame('urn:oecd:ties:cbc:v2', $folders->cbc()->targetNamespace());
		self::assertSame($this->root . '/admin/' . CbcXsdSet::GIR_FOLDER, $folders->girFolder());
	}//end testTheAdminFolderHoldingTheSetsFolders()

	/**
	 * The admin folder may hold the set's files directly.
	 *
	 * @return void
	 */
	public function testTheAdminFolderHoldingTheFilesDirectly(): void {
		self::place(folder: $this->root . '/admin', mainXsd: CbcXsdSet::GIR_MAIN_XSD);

		self::assertSame($this->root . '/admin', $this->folders(configured: $this->root . '/admin')->girFolder());
	}//end testTheAdminFolderHoldingTheFilesDirectly()

	/**
	 * A bundled set wins over the admin folder.
	 *
	 * @return void
	 */
	public function testABundledSetWins(): void {
		self::place(folder: $this->root . '/bundled/oecd-cbc-v2.0', mainXsd: CbcXsdSet::MAIN_XSD);
		self::place(folder: $this->root . '/admin/oecd-cbc-v2.0', mainXsd: CbcXsdSet::MAIN_XSD);

		self::assertSame(
			$this->root . '/bundled/oecd-cbc-v2.0',
			$this->folders(configured: $this->root . '/admin')->folderFor(OecdXsdFolders::CBC_FOLDER, CbcXsdSet::MAIN_XSD)
		);
	}//end testABundledSetWins()

	/**
	 * An admin folder without the set, or a stored value that is not acceptable, falls back and refuses.
	 *
	 * @return void
	 */
	public function testAFolderWithoutTheSetIsNotUsed(): void {
		self::place(folder: $this->root . '/admin/oecd-cbc-v2.0', mainXsd: CbcXsdSet::MAIN_XSD);

		self::assertFalse($this->folders(configured: $this->root . '/elsewhere')->cbc()->isBundled());
		self::assertFalse($this->folders(configured: $this->root . '/bundled/../admin')->cbc()->isBundled());
		self::assertFalse($this->folders(configured: 'admin')->cbc()->isBundled());
	}//end testAFolderWithoutTheSetIsNotUsed()

	/**
	 * Only empty or absolute paths without ".." are acceptable.
	 *
	 * @return void
	 */
	public function testWhichFoldersAreAcceptable(): void {
		self::assertTrue(OecdXsdFolders::isAcceptable(''));
		self::assertTrue(OecdXsdFolders::isAcceptable('/srv/oecd-xsd'));
		self::assertTrue(OecdXsdFolders::isAcceptable(' /srv/oecd..xsd/ '));
		self::assertFalse(OecdXsdFolders::isAcceptable('srv/oecd'));
		self::assertFalse(OecdXsdFolders::isAcceptable('/srv/../etc'));
		self::assertFalse(OecdXsdFolders::isAcceptable("/srv/oe\0cd"));
	}//end testWhichFoldersAreAcceptable()
}//end class
