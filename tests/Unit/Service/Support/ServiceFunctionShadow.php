<?php

/**
 * Per-test overrides for the filesystem functions SettingsService and SeedImporter call.
 *
 * SettingsService and SeedImporter read their seed and register files with
 * unqualified `file_exists()`, `file_get_contents()`, `is_dir()` and `glob()`
 * against paths fixed by `__DIR__`. PHP resolves an unqualified call to a
 * namespaced function first, so the functions below (declared in
 * `OCA\Shillinq\Service` and `OCA\Shillinq\Service\Seed`) let a test answer
 * "missing", "unreadable" or "invalid" for one path without touching the real
 * files. Overrides are keyed per namespace, so a test can fail the
 * SettingsService read of a file while SeedImporter still reads it for real.
 * With no override set every function delegates to the global one, so every
 * other class in those namespaces sees the real filesystem.
 *
 * ⚠️ PHP caches how an unqualified call resolved the first time it runs, so
 * this file must be loaded before any service code runs: every test that uses
 * it `require_once`s it at file level, which PHPUnit executes while it
 * collects the suite — before the first test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Support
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

namespace OCA\Shillinq\Tests\Unit\Service\Support {

	/**
	 * Registry of per-namespace, per-function overrides.
	 */
	final class ServiceFunctionShadow {

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service.
		 */
		public const SERVICE = 'Service';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Seed.
		 */
		public const SEED = 'Seed';

		/**
		 * Overrides by "namespace\function"; each receives the call's arguments.
		 *
		 * @var array<string,callable>
		 */
		private static array $overrides = [];

		/**
		 * Override a function in one namespace until reset().
		 *
		 * @param string   $namespace One of the SERVICE / SEED keys.
		 * @param string   $function  The global function name.
		 * @param callable $override  Receives the call's arguments; return what the function should.
		 *
		 * @return void
		 */
		public static function set(string $namespace, string $function, callable $override): void {
			self::$overrides[$namespace . '\\' . $function] = $override;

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
		 * @param string $namespace One of the SERVICE / SEED keys.
		 * @param string $function  The global function name.
		 * @param mixed  ...$args   The call's arguments.
		 *
		 * @return mixed
		 */
		public static function call(string $namespace, string $function, mixed ...$args): mixed {
			$key = $namespace . '\\' . $function;
			if (isset(self::$overrides[$key]) === true) {
				return (self::$overrides[$key])(...$args);
			}

			return ('\\' . $function)(...$args);

		}//end call()
	}//end class
}

namespace OCA\Shillinq\Service {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of file_exists() for the services.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function file_exists(string $filename): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'file_exists', $filename);

	}//end file_exists()

	/**
	 * Shadow of file_get_contents() for the services.
	 *
	 * @param string $filename The path.
	 * @param mixed  ...$rest  The remaining arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(string $filename, mixed ...$rest): string|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'file_get_contents', $filename, ...$rest);

	}//end file_get_contents()

	/**
	 * Shadow of is_dir() for the services.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function is_dir(string $filename): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'is_dir', $filename);

	}//end is_dir()

	/**
	 * Shadow of glob() for the services.
	 *
	 * @param string $pattern The pattern.
	 * @param int    $flags   The flags.
	 *
	 * @return array<int,string>|false
	 */
	function glob(string $pattern, int $flags = 0): array|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'glob', $pattern, $flags);

	}//end glob()
}

namespace OCA\Shillinq\Service\Seed {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of file_exists() for the seed importer.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function file_exists(string $filename): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SEED, 'file_exists', $filename);

	}//end file_exists()

	/**
	 * Shadow of file_get_contents() for the seed importer.
	 *
	 * @param string $filename The path.
	 * @param mixed  ...$rest  The remaining arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(string $filename, mixed ...$rest): string|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SEED, 'file_get_contents', $filename, ...$rest);

	}//end file_get_contents()
}
