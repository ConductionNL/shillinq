<?php

/**
 * The pain.008 validator never answers "valid" for a file the schema refused.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Receivables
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

namespace OCA\Shillinq\Tests\Unit\Receivables;

use OCA\Shillinq\Receivables\SepaPain008Validator;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCA\Shillinq\Validation\IbanValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

/**
 * When schema validation fails without libxml reporting an error (simulated
 * through the libxml_get_errors() shadow), a generic error stands in, so the
 * file is still refused.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(SepaPain008Validator::class)]
#[UsesClass(IbanValidator::class)]
final class SepaPain008ValidatorSilentFailureTest extends TestCase {

	/**
	 * Drop the overrides and any libxml errors left behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		libxml_clear_errors();
		parent::tearDown();

	}//end tearDown()

	/**
	 * An invalid file with no libxml errors gets the generic error.
	 *
	 * @return void
	 */
	public function testASilentSchemaFailureStillRefusesTheFile(): void {
		FunctionShadow::set('libxml_get_errors', static fn (): array => []);
		$collections = [['endToEndId' => 'E2E-1', 'mandate' => ['mandateReference' => 'MR-1', 'debtorIban' => 'NL20INGB0001234567']]];
		$creditor = ['name' => 'Voorbeeld B.V.', 'iban' => 'NL20INGB0001234567', 'creditorIdentifier' => 'NL98ZZZ999999999999'];

		$errors = (new SepaPain008Validator())->errors(xml: '<Document/>', collections: $collections, creditor: $creditor);

		self::assertSame(['The file is not valid pain.008.001.02.'], $errors);

	}//end testASilentSchemaFailureStillRefusesTheFile()

	/**
	 * An empty file is refused as not valid instead of throwing a ValueError from DOMDocument::loadXML().
	 *
	 * @return void
	 */
	public function testAnEmptyFileIsRefusedNotThrown(): void {
		$collections = [['endToEndId' => 'E2E-1', 'mandate' => ['mandateReference' => 'MR-1', 'debtorIban' => 'NL20INGB0001234567']]];
		$creditor = ['name' => 'Voorbeeld B.V.', 'iban' => 'NL20INGB0001234567', 'creditorIdentifier' => 'NL98ZZZ999999999999'];

		$errors = (new SepaPain008Validator())->errors(xml: '', collections: $collections, creditor: $creditor);

		self::assertSame(['The file is not valid pain.008.001.02.'], $errors);

	}//end testAnEmptyFileIsRefusedNotThrown()
}//end class
