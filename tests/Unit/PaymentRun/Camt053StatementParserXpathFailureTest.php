<?php

/**
 * A CAMT.053 entry lookup that does not answer a node list.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

use OCA\Shillinq\PaymentRun\Camt053StatementParser;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * When the Ntry lookup is not a node list the statement has no entries.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\PaymentRun\Camt053StatementParser::class)]
final class Camt053StatementParserXpathFailureTest extends TestCase {

	private const STATEMENT = '<Document><BkToCstmrStmt><Stmt><Ntry>'
		. '<Amt Ccy="EUR">12.50</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts>BOOK</Sts>'
		. '<NtryDtls><TxDtls><Refs><EndToEndId>E2E-1</EndToEndId></Refs></TxDtls></NtryDtls>'
		. '</Ntry></Stmt></BkToCstmrStmt></Document>';

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * The same statement yields entries normally, none when the lookup fails.
	 *
	 * @return void
	 */
	public function testANonListLookupYieldsNoEntries(): void {
		self::assertNotSame([], (new Camt053StatementParser())->parse(self::STATEMENT));

		FunctionShadow::set(
			'is_array',
			static function (mixed $value): bool {
				$first = (\is_array($value) === true ? ($value[0] ?? null) : null);
				if ($first instanceof \SimpleXMLElement && $first->getName() === 'Ntry') {
					return false;
				}

				return \is_array($value);
			}
		);

		self::assertSame([], (new Camt053StatementParser())->parse(self::STATEMENT));

	}//end testANonListLookupYieldsNoEntries()
}//end class
