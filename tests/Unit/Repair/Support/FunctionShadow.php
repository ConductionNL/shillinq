<?php

/**
 * Per-test overrides for the filesystem functions the repair steps call.
 *
 * The repair steps read their seed files with unqualified `file_exists()`,
 * `file_get_contents()`, `is_dir()` and `glob()` against paths fixed by
 * `__DIR__`. PHP resolves an unqualified call to a namespaced function first,
 * so the functions below (declared in the repair namespaces) let a test
 * answer "missing", "unreadable" or "invalid" for one path without touching
 * the real seed files. With no override set they delegate to the global
 * function, so every other test sees the real filesystem.
 *
 * ⚠️ PHP caches how an unqualified call resolved the first time it runs, so
 * this file must be loaded before any repair code runs: every test that uses
 * it `require_once`s it at file level, which PHPUnit executes while it
 * collects the suite — before the first test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses,Squiz.Functions.GlobalFunction,CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Repair\Support {

	/**
	 * Registry of per-function overrides.
	 */
	final class FunctionShadow {

		/**
		 * Overrides by function name; each receives the call's arguments.
		 *
		 * @var array<string,callable>
		 */
		private static array $overrides = [];

		/**
		 * Override a function until reset().
		 *
		 * @param string   $function The global function name.
		 * @param callable $override Receives the call's arguments; return what the function should.
		 *
		 * @return void
		 */
		public static function set(string $function, callable $override): void {
			self::$overrides[$function] = $override;

		}//end set()

		/**
		 * Drop every override.
		 *
		 * @return void
		 */
		public static function reset(): void {
			self::$overrides = [];

		}//end reset()

		/**
		 * Answer one call: the override when set, else the global function.
		 *
		 * @param string $function The global function name.
		 * @param mixed  ...$args  The call's arguments.
		 *
		 * @return mixed
		 */
		public static function call(string $function, mixed ...$args): mixed {
			if (isset(self::$overrides[$function]) === true) {
				return (self::$overrides[$function])(...$args);
			}

			return ('\\' . $function)(...$args);

		}//end call()
	}//end class
}

namespace OCA\Shillinq\Repair {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of file_exists() for the repair steps.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function file_exists(string $filename): bool {
		return FunctionShadow::call('file_exists', $filename);

	}//end file_exists()

	/**
	 * Shadow of file_get_contents() for the repair steps.
	 *
	 * @param string $filename The path.
	 * @param mixed  ...$rest  The remaining arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(string $filename, mixed ...$rest): string|false {
		return FunctionShadow::call('file_get_contents', $filename, ...$rest);

	}//end file_get_contents()

	/**
	 * Shadow of is_dir() for the repair steps.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function is_dir(string $filename): bool {
		return FunctionShadow::call('is_dir', $filename);

	}//end is_dir()

	/**
	 * Shadow of glob() for the repair steps.
	 *
	 * @param string $pattern The pattern.
	 * @param int    $flags   The flags.
	 *
	 * @return array<int,string>|false
	 */
	function glob(string $pattern, int $flags = 0): array|false {
		return FunctionShadow::call('glob', $pattern, $flags);

	}//end glob()
}

namespace OCA\Shillinq\Repair\Support {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents() for the repair support classes.
	 *
	 * @param string $filename The path.
	 * @param mixed  ...$rest  The remaining arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(string $filename, mixed ...$rest): string|false {
		return FunctionShadow::call('file_get_contents', $filename, ...$rest);

	}//end file_get_contents()
}
