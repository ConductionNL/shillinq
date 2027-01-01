<?php

/**
 * Unit tests for DebtorCheck.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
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

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\DebtorCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The errors and warnings of one debtor validation.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(DebtorCheck::class)]
final class DebtorCheckTest extends TestCase {

	/**
	 * A new check has no scope and no findings.
	 *
	 * @return void
	 */
	public function testANewCheckIsEmpty(): void {
		$check = new DebtorCheck();

		self::assertSame('', $check->administrationId);
		self::assertSame([], $check->errors);
		self::assertSame([], $check->warnings);
	}//end testANewCheckIsEmpty()

	/**
	 * Errors and warnings are kept apart.
	 *
	 * @return void
	 */
	public function testErrorsAndWarningsAreKeptApart(): void {
		$check = new DebtorCheck();
		$check->administrationId = 'adm-1';
		$check->errors[] = ['field' => 'vat', 'code' => 'missing', 'message' => 'VAT number is required'];
		$check->warnings[] = ['field' => 'iban', 'code' => 'unverified', 'message' => 'IBAN was not verified'];

		self::assertSame('adm-1', $check->administrationId);
		self::assertCount(1, $check->errors);
		self::assertSame('missing', $check->errors[0]['code']);
		self::assertCount(1, $check->warnings);
		self::assertSame('unverified', $check->warnings[0]['code']);
	}//end testErrorsAndWarningsAreKeptApart()
}//end class
