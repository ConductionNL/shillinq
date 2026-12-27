<?php

/**
 * Source scan of every controller for raw exception text in responses.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * Every JSONResponse body under lib/Controller is read whole, whatever its
 * key order, so `['message' => $e->getMessage(), 'error' => '...']` and a
 * named `data:` argument are seen as well as `['error' => $e->getMessage()]`.
 *
 * An exception's message may reach a body only under the key `message`, and
 * only from an exception the app throws as a refusal worded for the caller.
 */
final class ControllersLeakNoExceptionTextTest extends TestCase {

	/**
	 * Sites that still put an exception's text under another key than
	 * `message`. This list may only shrink: fix a site, then remove it here.
	 * A new site fails the test.
	 *
	 * @var array<int, string>
	 */
	private const STILL_TO_FIX = [
		'AdministrationTemplateController:$invalid',
		'CbcrController:$error',
		'CounterSaleController:$e',
		'Ib47Controller:$exception',
		'InvestmentDeductionController:$missing',
		'PaymentRevenueAccountsController:$e',
		'PointOfSalePaymentController:$e',
		'RelationController:$exception',
		'SettingsController:$e',
		'ThreeWayMatchExceptionController:$exception',
		'VatSuppletieFilingController:$e',
	];

	/**
	 * Each JSONResponse body of one source file, with the variables whose
	 * getMessage() it carries and the key each sits under.
	 *
	 * @param string $source The PHP source.
	 *
	 * @return array<int, array{variable: string, key: string}> One entry per getMessage() in a body.
	 */
	public static function messagesInBodies(string $source): array {
		$found  = [];
		$offset = 0;
		while (($at = strpos($source, 'new JSONResponse(', $offset)) !== false) {
			$body = self::firstArgument(source: $source, from: ($at + strlen('new JSONResponse(')));
			preg_match_all('/(?:[\'"](\w+)[\'"]\s*=>\s*)?(?:\$this->l10n->t\(\s*)?(\$\w+)->getMessage\(\)/', $body, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				$found[] = ['variable' => $match[2], 'key' => ($match[1] ?? '')];
			}

			$offset = ($at + 1);
		}

		return $found;

	}//end messagesInBodies()

	/**
	 * The text of a call's first argument, read to the comma or bracket that closes it.
	 *
	 * @param string $source The PHP source.
	 * @param int    $from   The offset just after the opening parenthesis.
	 *
	 * @return string The first argument.
	 */
	private static function firstArgument(string $source, int $from): string {
		$depth = 1;
		$index = $from;
		$end   = strlen($source);
		while ($index < $end) {
			$char = $source[$index];
			if ($char === '(' || $char === '[') {
				$depth++;
			} else if ($char === ')' || $char === ']') {
				$depth--;
			} else if ($char === ',' && $depth === 1) {
				break;
			}

			if ($depth === 0) {
				break;
			}

			$index++;
		}

		return substr($source, $from, ($index - $from));

	}//end firstArgument()

	/**
	 * No controller puts an exception's message under any key but `message`,
	 * apart from the sites still listed to fix.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
	 */
	public function testNoControllerPutsExceptionTextUnderAnotherKey(): void {
		$root      = dirname(__DIR__, 3).'/lib/Controller';
		$offenders = [];
		$files     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			foreach (self::messagesInBodies(source: (string) file_get_contents(filename: $file->getPathname())) as $site) {
				if ($site['key'] !== 'message') {
					$offenders[] = $file->getBasename('.php').':'.$site['variable'];
				}
			}
		}

		$offenders = array_values(array_unique($offenders));
		sort($offenders);

		self::assertSame(expected: [], actual: array_values(array_diff($offenders, self::STILL_TO_FIX)), message: 'A new site puts exception text in a response.');
		self::assertSame(expected: [], actual: array_values(array_diff(self::STILL_TO_FIX, $offenders)), message: 'A fixed site is still listed: remove it.');

	}//end testNoControllerPutsExceptionTextUnderAnotherKey()

	/**
	 * The scan sees the forbidden shapes in any key order and through a
	 * named argument, and lets a refusal's message through.
	 *
	 * @return void
	 */
	public function testTheScanSeesEveryShape(): void {
		$raw      = "return new JSONResponse(['error' => \$e->getMessage()], 500);";
		$second   = "return new JSONResponse(['message' => 'x', 'error' => \$exception->getMessage()], 400);";
		$named    = "return new JSONResponse(data: ['error' => \$e->getMessage()], status: 400);";
		$nested   = "return new JSONResponse(['success' => false, 'detail' => ['why' => \$e->getMessage()]]);";
		$refusal  = "return new JSONResponse(['message' => \$refusal->getMessage(), 'error' => \$refusal->slug], 400);";
		$fixed    = "return new JSONResponse(['error' => 'The batch could not be queued.'], 500);";
		$logged   = "\$this->logger->error('x', ['exception' => \$e->getMessage()]);";

		self::assertSame(expected: [['variable' => '$e', 'key' => 'error']], actual: self::messagesInBodies(source: $raw));
		self::assertSame(expected: [['variable' => '$exception', 'key' => 'error']], actual: self::messagesInBodies(source: $second));
		self::assertSame(expected: [['variable' => '$e', 'key' => 'error']], actual: self::messagesInBodies(source: $named));
		self::assertSame(expected: [['variable' => '$e', 'key' => 'why']], actual: self::messagesInBodies(source: $nested));
		self::assertSame(expected: [['variable' => '$refusal', 'key' => 'message']], actual: self::messagesInBodies(source: $refusal));
		self::assertSame(expected: [], actual: self::messagesInBodies(source: $fixed));
		self::assertSame(expected: [], actual: self::messagesInBodies(source: $logged));

	}//end testTheScanSeesEveryShape()
}//end class
