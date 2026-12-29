<?php

/**
 * Unit test that every `@spec openspec/...` anchor names a file that exists.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Spec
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

namespace OCA\Shillinq\Tests\Unit\Spec;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Walks lib/, src/ and tests/ and fails on a `@spec` tag whose file is gone,
 * so an archived change cannot leave a dangling anchor behind again.
 */
final class SpecAnchorsResolveTest extends TestCase {
	/**
	 * File extensions that can carry a `@spec` docblock tag.
	 *
	 * @var array<int, string>
	 */
	private const EXTENSIONS = ['php', 'js', 'ts', 'vue', 'mjs'];

	/**
	 * Every anchor names an existing spec or change file.
	 *
	 * @return void
	 */
	public function testEverySpecAnchorNamesAnExistingFile(): void {
		$root     = dirname(__DIR__, 3);
		$dangling = [];

		foreach (['lib', 'src', 'tests'] as $folder) {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($iterator as $file) {
				$path = $file->getPathname();
				if ($file->isFile() === false || in_array($file->getExtension(), self::EXTENSIONS, true) === false) {
					continue;
				}

				if (str_contains($path, '/node_modules/') === true || str_contains($path, '/vendor/') === true || $path === __FILE__) {
					continue;
				}

				$contents = (string) file_get_contents($path);
				if (preg_match_all('~@spec\s+(openspec/[^\s#*`]+)~', $contents, $matches) === 0) {
					continue;
				}

				foreach ($matches[1] as $anchor) {
					if (file_exists($root . '/' . $anchor) === false) {
						$dangling[] = substr($path, (strlen($root) + 1)) . ' -> ' . $anchor;
					}
				}
			}//end foreach
		}//end foreach

		$this->assertSame(
			expected: [],
			actual: array_slice(array_unique($dangling), 0, 20),
			message: 'Dangling @spec anchors (first 20 shown).'
		);
	}//end testEverySpecAnchorNamesAnExistingFile()

	/**
	 * Every `#fragment` of an anchor matches a requirement id, heading or numbered task of its file.
	 *
	 * @return void
	 */
	public function testEverySpecAnchorFragmentMatchesAHeadingOrTask(): void {
		$root = dirname(__DIR__, 3);
		$bad  = [];
		$ids  = [];

		foreach (['lib', 'src', 'tests'] as $folder) {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($iterator as $file) {
				$path = $file->getPathname();
				if ($file->isFile() === false || in_array($file->getExtension(), self::EXTENSIONS, true) === false) {
					continue;
				}

				if (str_contains($path, '/node_modules/') === true || str_contains($path, '/vendor/') === true || $path === __FILE__) {
					continue;
				}

				$contents = (string) file_get_contents($path);
				if (preg_match_all('~@spec\s+(openspec/[^\s#*`)]+\.md)#([^\s*`)]+)~', $contents, $matches, PREG_SET_ORDER) === 0) {
					continue;
				}

				foreach ($matches as $match) {
					if (file_exists($root . '/' . $match[1]) === false) {
						continue;
					}

					$ids[$match[1]] ??= $this->fragmentIds(file: $root . '/' . $match[1]);
					if (in_array(strtolower($match[2]), $ids[$match[1]], true) === false) {
						$bad[] = substr($path, (strlen($root) + 1)) . ' -> ' . $match[1] . '#' . $match[2];
					}
				}
			}//end foreach
		}//end foreach

		$this->assertSame(
			expected: [],
			actual: array_slice(array_unique($bad), 0, 20),
			message: 'Anchor fragments that match nothing (first 20 shown).'
		);
	}//end testEverySpecAnchorFragmentMatchesAHeadingOrTask()

	/**
	 * The fragment ids a spec or tasks file offers: heading slugs, requirement ids and numbered tasks.
	 *
	 * @param string $file Absolute path of the spec or tasks file.
	 *
	 * @return array<int, string> Lower-case fragment ids.
	 */
	private function fragmentIds(string $file): array {
		$ids = [];
		foreach ((array) file($file, FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('~^#+\s+(.*)~', (string) $line, $heading) === 1) {
				$text  = (string) preg_replace('~^Requirement:\s*~', '', $heading[1]);
				$plain = static fn (string $value): string => trim((string) preg_replace('~[^\w\s-]~u', '', strtolower($value)));
				$slug  = static fn (string $value): string => (string) preg_replace('~\s+~', '-', $plain($value));
				$ids[] = $slug($heading[1]);
				$ids[] = $slug($text);
				$ids[] = 'requirement-' . $slug($text);
				// GitHub turns every space into a hyphen, so "REQ-1 — Title" also slugs to "req-1--title".
				$github = static fn (string $value): string => str_replace(' ', '-', $plain($value));
				$ids[]  = $github($heading[1]);
				$ids[]  = 'requirement-' . $github($text);
				if (preg_match('~^([A-Za-z][\w.-]*\d[\w.-]*)\s*(?::|—|-|–|\s)~u', $text, $id) === 1) {
					$ids[] = strtolower($id[1]);
				}
			}

			if (preg_match('~^\s*(?:[-*] (?:\[[ x\~]\]\s+)?)?(?:Task\s+)?(\d+(?:\.\d+)*)[.:)\s]~', (string) $line, $task) === 1) {
				$ids[] = 'task-' . $task[1];
			}
		}

		return array_values(array_unique($ids));
	}//end fragmentIds()
}//end class
