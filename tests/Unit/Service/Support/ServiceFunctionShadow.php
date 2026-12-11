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
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Treasury.
		 */
		public const TREASURY = 'Treasury';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Cbcr.
		 */
		public const CBCR = 'Cbcr';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Platform.
		 */
		public const PLATFORM = 'Platform';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Import.
		 */
		public const IMPORT = 'Import';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\EInvoice.
		 */
		public const EINVOICE = 'EInvoice';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\Booking.
		 */
		public const BOOKING = 'Booking';

		/**
		 * Namespace key for functions shadowed in OCA\Shillinq\Service\PurchaseOrder.
		 */
		public const PURCHASE_ORDER = 'PurchaseOrder';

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
		 * The override set for one function, or null when it runs for real.
		 *
		 * For shadows whose real function takes a by-reference argument, which
		 * call() cannot forward.
		 *
		 * @param string $namespace One of the namespace keys.
		 * @param string $function  The global function name.
		 *
		 * @return callable|null
		 */
		public static function override(string $namespace, string $function): ?callable {
			return (self::$overrides[$namespace . '\\' . $function] ?? null);

		}//end override()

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

	/**
	 * Shadow of tempnam() for the services.
	 *
	 * @param string $directory The directory.
	 * @param string $prefix    The prefix.
	 *
	 * @return string|false
	 */
	function tempnam(string $directory, string $prefix): string|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'tempnam', $directory, $prefix);

	}//end tempnam()

	/**
	 * Shadow of strtotime() for the services.
	 *
	 * @param string   $datetime      The date/time string.
	 * @param int|null $baseTimestamp The base timestamp.
	 *
	 * @return int|false
	 */
	function strtotime(string $datetime, ?int $baseTimestamp = null): int|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'strtotime', $datetime, $baseTimestamp);

	}//end strtotime()

	/**
	 * Shadow of is_readable() for the services.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function is_readable(string $filename): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'is_readable', $filename);

	}//end is_readable()

	/**
	 * Shadow of fopen() for the services.
	 *
	 * @param string $filename The path.
	 * @param string $mode     The mode.
	 * @param mixed  ...$rest  The remaining arguments.
	 *
	 * @return mixed
	 */
	function fopen(string $filename, string $mode, mixed ...$rest): mixed {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'fopen', $filename, $mode, ...$rest);

	}//end fopen()

	/**
	 * Shadow of preg_split() for the services.
	 *
	 * @param string $pattern The pattern.
	 * @param string $subject The subject.
	 * @param int    $limit   The limit.
	 * @param int    $flags   The flags.
	 *
	 * @return array<int,mixed>|false
	 */
	function preg_split(string $pattern, string $subject, int $limit = -1, int $flags = 0): array|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'preg_split', $pattern, $subject, $limit, $flags);

	}//end preg_split()

	/**
	 * Shadow of preg_replace() for the services.
	 *
	 * Forwards `$count` by reference itself, which call() cannot.
	 *
	 * @param string|array<int,string> $pattern     The pattern(s).
	 * @param string|array<int,string> $replacement The replacement(s).
	 * @param string|array<int,string> $subject     The subject(s).
	 * @param int                      $limit       The limit.
	 * @param int|null                 $count       Receives the replacement count.
	 *
	 * @return string|array<int,string>|null
	 */
	function preg_replace(string|array $pattern, string|array $replacement, string|array $subject, int $limit = -1, ?int &$count = null): string|array|null {
		$override = ServiceFunctionShadow::override(ServiceFunctionShadow::SERVICE, 'preg_replace');
		if ($override !== null) {
			return $override($pattern, $replacement, $subject, $limit);
		}

		return \preg_replace($pattern, $replacement, $subject, $limit, $count);

	}//end preg_replace()

	/**
	 * Shadow of function_exists() for the services.
	 *
	 * @param string $function The function name.
	 *
	 * @return bool
	 */
	function function_exists(string $function): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'function_exists', $function);

	}//end function_exists()

	/**
	 * Shadow of gethostname() for the services.
	 *
	 * @return string|false
	 */
	function gethostname(): string|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'gethostname');

	}//end gethostname()

	/**
	 * Shadow of number_format() for the services.
	 *
	 * @param float  $num       The number.
	 * @param int    $decimals  The decimals.
	 * @param string $decPoint  The decimal point.
	 * @param string $thousands The thousands separator.
	 *
	 * @return string
	 */
	function number_format(float $num, int $decimals = 0, ?string $decPoint = '.', ?string $thousands = ','): string {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::SERVICE, 'number_format', $num, $decimals, $decPoint, $thousands);

	}//end number_format()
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

namespace OCA\Shillinq\Service\Treasury {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of sprintf() for the treasury services.
	 *
	 * @param string $format  The format.
	 * @param mixed  ...$args The values.
	 *
	 * @return string
	 */
	function sprintf(string $format, mixed ...$args): string {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::TREASURY, 'sprintf', $format, ...$args);

	}//end sprintf()
}

namespace OCA\Shillinq\Service\Cbcr {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of glob() for the CbC services.
	 *
	 * @param string $pattern The pattern.
	 * @param int    $flags   The flags.
	 *
	 * @return array<int,string>|false
	 */
	function glob(string $pattern, int $flags = 0): array|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::CBCR, 'glob', $pattern, $flags);

	}//end glob()

	/**
	 * Shadow of libxml_get_errors() for the CbC services.
	 *
	 * @return array<int,\LibXMLError>
	 */
	function libxml_get_errors(): array {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::CBCR, 'libxml_get_errors');

	}//end libxml_get_errors()
}

namespace OCA\Shillinq\Service\Platform {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of glob() for the platform services.
	 *
	 * @param string $pattern The pattern.
	 * @param int    $flags   The flags.
	 *
	 * @return array<int,string>|false
	 */
	function glob(string $pattern, int $flags = 0): array|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::PLATFORM, 'glob', $pattern, $flags);

	}//end glob()
}

namespace OCA\Shillinq\Service\Import {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of simplexml_load_string() for the import services.
	 *
	 * @param string $data    The XML.
	 * @param mixed  ...$rest The remaining arguments.
	 *
	 * @return \SimpleXMLElement|false
	 */
	function simplexml_load_string(string $data, mixed ...$rest): \SimpleXMLElement|false {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::IMPORT, 'simplexml_load_string', $data, ...$rest);

	}//end simplexml_load_string()
}

namespace OCA\Shillinq\Service\EInvoice {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of is_array() for the e-invoice services.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	function is_array(mixed $value): bool {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::EINVOICE, 'is_array', $value);

	}//end is_array()

	/**
	 * Shadow of number_format() for the e-invoice services.
	 *
	 * @param float  $num       The number.
	 * @param int    $decimals  The decimals.
	 * @param string $decPoint  The decimal point.
	 * @param string $thousands The thousands separator.
	 *
	 * @return string
	 */
	function number_format(float $num, int $decimals = 0, ?string $decPoint = '.', ?string $thousands = ','): string {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::EINVOICE, 'number_format', $num, $decimals, $decPoint, $thousands);

	}//end number_format()
}

namespace OCA\Shillinq\Service\Booking {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of date_default_timezone_get() for the booking services.
	 *
	 * @return string
	 */
	function date_default_timezone_get(): string {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::BOOKING, 'date_default_timezone_get');

	}//end date_default_timezone_get()
}

namespace OCA\Shillinq\Service\PurchaseOrder {

	use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;

	/**
	 * Shadow of number_format() for the purchase-order services.
	 *
	 * @param float  $num       The number.
	 * @param int    $decimals  The decimals.
	 * @param string $decPoint  The decimal point.
	 * @param string $thousands The thousands separator.
	 *
	 * @return string
	 */
	function number_format(float $num, int $decimals = 0, ?string $decPoint = '.', ?string $thousands = ','): string {
		return ServiceFunctionShadow::call(ServiceFunctionShadow::PURCHASE_ORDER, 'number_format', $num, $decimals, $decPoint, $thousands);

	}//end number_format()
}
