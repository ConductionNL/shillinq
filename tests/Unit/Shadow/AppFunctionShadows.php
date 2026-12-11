<?php

/**
 * Pass-through shadows of the global functions some app classes use to read
 * uploads, the request body and statement XML (the OCA\Shillinq\Service ones
 * are in tests/Unit/Service/Support/ServiceFunctionShadow.php).
 *
 * Declared in the namespaces of the classes under test, so an unqualified
 * call there resolves here first. Each delegates to the global function
 * unless a test set an override with FunctionShadow::set() (and reset it in
 * tearDown()), so every other test in the suite sees the real behaviour.
 *
 * ⚠️ PHP caches how an unqualified call resolved the first time it runs, so
 * every test that uses this file `require_once`s it at file level, which
 * PHPUnit executes while it collects the suite — before the first test.
 * Declare a function here only if no other test file declares it in the same
 * namespace (redeclaring is a fatal error).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Shadow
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

namespace {
	require_once __DIR__ . '/../Repair/Support/FunctionShadow.php';
}

namespace OCA\Shillinq\Controller {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents() (uploads and php://input) for the controllers.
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
	 * Shadow of is_uploaded_file() for the controllers.
	 *
	 * @param string $filename The path.
	 *
	 * @return bool
	 */
	function is_uploaded_file(string $filename): bool {
		return FunctionShadow::call('is_uploaded_file', $filename);

	}//end is_uploaded_file()

	/**
	 * Shadow of is_array() for the controllers (request params).
	 *
	 * @return bool
	 */
	function is_array(mixed $value): bool {
		return FunctionShadow::call('is_array', $value);

	}//end is_array()

	/**
	 * Shadow of class_exists() for the controllers (the ZIP extension probe).
	 *
	 * @return bool
	 */
	function class_exists(string $class, bool $autoload = true): bool {
		return FunctionShadow::call('class_exists', $class, $autoload);

	}//end class_exists()

	/**
	 * Shadow of tempnam() for the controllers (ZIP temp files).
	 *
	 * @return string|false
	 */
	function tempnam(string $directory, string $prefix): string|false {
		return FunctionShadow::call('tempnam', $directory, $prefix);

	}//end tempnam()

	/**
	 * Shadow of unlink() for the controllers (ZIP temp-file clean-up).
	 *
	 * @return bool
	 */
	function unlink(string $filename, mixed ...$rest): bool {
		return FunctionShadow::call('unlink', $filename, ...$rest);

	}//end unlink()
}

namespace OCA\Shillinq\Lifecycle {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of simplexml_load_string() for the lifecycle statement parser.
	 *
	 * @param string $data      The XML.
	 * @param mixed  ...$rest   The remaining arguments.
	 *
	 * @return \SimpleXMLElement|false
	 */
	function simplexml_load_string(string $data, mixed ...$rest): \SimpleXMLElement|false {
		return FunctionShadow::call('simplexml_load_string', $data, ...$rest);

	}//end simplexml_load_string()

	/**
	 * Shadow of is_array() for the lifecycle guards (OR rows).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	function is_array(mixed $value): bool {
		return FunctionShadow::call('is_array', $value);

	}//end is_array()
}

namespace OCA\Shillinq\PaymentRun {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of is_array() for the payment-run classes.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	function is_array(mixed $value): bool {
		return FunctionShadow::call('is_array', $value);

	}//end is_array()

	/**
	 * Shadow of glob() for the payment-run export (generator discovery).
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

namespace OCA\Shillinq\PaymentRun\Generator {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of stream_get_contents() for the payment-run generators.
	 *
	 * @param resource $stream The stream.
	 * @param mixed    ...$rest The remaining arguments.
	 *
	 * @return string|false
	 */
	function stream_get_contents($stream, mixed ...$rest): string|false {
		return FunctionShadow::call('stream_get_contents', $stream, ...$rest);

	}//end stream_get_contents()
}

namespace OCA\Shillinq\Listener {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of is_array() for the listeners (entity payloads).
	 *
	 * @return bool
	 */
	function is_array(mixed $value): bool {
		return FunctionShadow::call('is_array', $value);

	}//end is_array()
}

namespace OCA\Shillinq\Standards {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents() for the rule catalogue (rules/*.json).
	 *
	 * @return string|false
	 */
	function file_get_contents(string $filename, mixed ...$rest): string|false {
		return FunctionShadow::call('file_get_contents', $filename, ...$rest);

	}//end file_get_contents()
}

namespace OCA\Shillinq\Receivables {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of libxml_get_errors() for the SEPA pain.008 validator.
	 *
	 * @return array<int,\LibXMLError>
	 */
	function libxml_get_errors(): array {
		return FunctionShadow::call('libxml_get_errors');

	}//end libxml_get_errors()
}

namespace OCA\Shillinq\Reporting\CostSource {

	use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents() for the cost-source configuration.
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
