<?php

/**
 * Auditfile sections whose XPath query does not answer a list.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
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

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses

namespace OCA\Shillinq\Tests\Unit\Service\Import;

require_once __DIR__ . '/../Support/ServiceFunctionShadow.php';

use OCA\Shillinq\Service\Import\AuditfileParser;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A SimpleXMLElement whose section queries answer false (ledger accounts,
 * opening balances) or null (relations, journals), as libxml may on failure.
 */
class SectionQueryFailingElement extends \SimpleXMLElement {

	/**
	 * Run the query, failing for the four section lists.
	 *
	 * @param string $expression The XPath.
	 *
	 * @return array<int,\SimpleXMLElement>|false|null
	 */
	public function xpath(string $expression): array|false|null {
		if (str_contains($expression, '"ledgerAccount"') === true || str_contains($expression, '"obLine"') === true) {
			return false;
		}

		if (str_contains($expression, '"customerSupplier"') === true || str_contains($expression, '"journal"') === true) {
			return null;
		}

		return parent::xpath($expression);

	}//end xpath()
}//end class

/**
 * A section whose query fails parses as empty; the rest of the file still parses.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(AuditfileParser::class)]
final class AuditfileParserXpathFailureTest extends TestCase {

	/**
	 * Drop every override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * The four section lists come back empty without findings; the company still parses.
	 *
	 * @return void
	 */
	public function testFailedSectionQueriesGiveEmptySections(): void {
		$xml  = (string)file_get_contents(__DIR__ . '/../../../fixtures/import/sample-xaf-3.2.xml');
		$real = (new AuditfileParser())->parse($xml);
		self::assertNotSame([], $real['ledgerAccounts']);
		self::assertNotSame([], $real['relations']);
		self::assertNotSame([], $real['openingBalances']);
		self::assertNotSame([], $real['journals']);

		ServiceFunctionShadow::set(
			ServiceFunctionShadow::IMPORT,
			'simplexml_load_string',
			static fn (string $data, ?string $class = null, int $options = 0): \SimpleXMLElement|false => \simplexml_load_string($data, SectionQueryFailingElement::class, $options)
		);

		$result = (new AuditfileParser())->parse($xml);

		self::assertSame($real['company'], $result['company']);
		self::assertSame([], $result['ledgerAccounts']);
		self::assertSame([], $result['relations']);
		self::assertSame([], $result['openingBalances']);
		self::assertSame([], $result['journals']);
		self::assertSame([], $result['findings']);

	}//end testFailedSectionQueriesGiveEmptySections()
}//end class
