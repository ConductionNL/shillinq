<?php

/**
 * The 16 controllers the security-endpoint-guards change fixed return no raw
 * exception text in a response body.
 *
 * Reads each controller's source and fails on the shape REQ-003 forbids: a
 * JSONResponse whose `error` is the caught exception's message.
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
 * @spec openspec/specs/security-endpoint-guards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * Source scan of the fixed controllers for raw exception text in responses.
 */
final class FixedControllersLeakNoExceptionTextTest extends TestCase {

	/**
	 * The controllers the security-endpoint-guards change modified.
	 *
	 * @var array<int, string>
	 */
	private const FIXED = [
		'BankStatementImportController',
		'BillingIntakeController',
		'BookingDepthController',
		'CalendarController',
		'ComplianceExportController',
		'DunningController',
		'GRIRReconciliationController',
		'InvoiceApiController',
		'PayrollController',
		'PurchaseOrderController',
		'ReconciliationResolutionController',
		'RequisitionController',
		'VATReturnController',
		'WbsoAccountApiController',
		'WbsoDocumentApiController',
		'WbsoTransactionApiController',
	];

	/**
	 * A response array whose `error` key is any variable's getMessage().
	 */
	private const RAW_ERROR = '/JSONResponse\(\s*\[\s*[\'"]error[\'"]\s*=>\s*\$\w+->getMessage\(\)/';

	/**
	 * None of the 16 fixed controllers puts an exception's message in a
	 * response's `error` field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#scenario-no-response-body-across-the-fixed-16-controllers-contains-raw-exception-text
	 */
	public function testNoFixedControllerReturnsRawExceptionText(): void {
		$offenders = [];
		foreach (self::FIXED as $controller) {
			$path = dirname(__DIR__, 3).'/lib/Controller/'.$controller.'.php';
			self::assertFileExists(filename: $path);
			if (preg_match(pattern: self::RAW_ERROR, subject: (string) file_get_contents(filename: $path)) === 1) {
				$offenders[] = $controller;
			}
		}

		self::assertSame(expected: [], actual: $offenders);

	}//end testNoFixedControllerReturnsRawExceptionText()

	/**
	 * The scan recognises the forbidden shape, so a clean result above means
	 * the shape is absent rather than the pattern being wrong.
	 *
	 * @return void
	 */
	public function testThePatternRecognisesTheForbiddenShape(): void {
		$raw      = "return new JSONResponse(['error' => \$e->getMessage()], 500);";
		$rawOther = 'return new JSONResponse(["error" => $exception->getMessage()], 403);';
		$clean    = "return new JSONResponse(['message' => \$this->l10n->t('Failed'), 'error' => 'x-failed'], 500);";

		self::assertSame(expected: 1, actual: preg_match(pattern: self::RAW_ERROR, subject: $raw));
		self::assertSame(expected: 1, actual: preg_match(pattern: self::RAW_ERROR, subject: $rawOther));
		self::assertSame(expected: 0, actual: preg_match(pattern: self::RAW_ERROR, subject: $clean));

	}//end testThePatternRecognisesTheForbiddenShape()
}//end class
