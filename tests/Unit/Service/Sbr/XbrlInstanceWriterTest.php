<?php

/**
 * Unit tests for XbrlInstanceWriter: the XBRL document itself.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Sbr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sbr;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use OCA\Shillinq\Service\Sbr\XbrlInstanceWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(XbrlInstanceWriter::class)]
final class XbrlInstanceWriterTest extends TestCase {

	private const ENTITY = ['scheme' => 'http://www.kvk.nl/kvk-id/', 'identifier' => '12345678'];

	public function testItWritesTheContextsUnitAndWholeEuroFacts(): void {
		$xml = XbrlInstanceWriter::write(['entity' => self::ENTITY, 'start' => '2025-01-01', 'end' => '2025-12-31', 'namespaces' => ['j' => 'urn:j'], 'schemaRef' => ' http://example.test/ep.xsd '], [
			['concept' => 'j:Equity', 'value' => 1234.5, 'context' => XbrlInstanceWriter::INSTANT],
			['concept' => 'j:Revenue', 'value' => -10.4, 'context' => XbrlInstanceWriter::DURATION],
		]);
		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($xml));
		$xpath = new DOMXPath($document);
		$xpath->registerNamespace('xbrli', XbrlInstanceWriter::XBRLI);
		$xpath->registerNamespace('j', 'urn:j');
		$xpath->registerNamespace('xlink', 'http://www.w3.org/1999/xlink');

		$this->assertSame('1235', $xpath->evaluate('string(//j:Equity)'));
		$this->assertSame('-10', $xpath->evaluate('string(//j:Revenue)'));
		$this->assertSame('INF', $xpath->evaluate('string(//j:Equity/@decimals)'));
		$this->assertSame('EUR', $xpath->evaluate('string(//j:Revenue/@unitRef)'));
		$this->assertSame('iso4217:EUR', $xpath->evaluate('string(//xbrli:unit[@id="EUR"]/xbrli:measure)'));
		$this->assertSame('2025-12-31', $xpath->evaluate('string(//xbrli:context[@id="i"]//xbrli:instant)'));
		$this->assertSame('2025-01-01', $xpath->evaluate('string(//xbrli:context[@id="d"]//xbrli:startDate)'));
		$this->assertSame(2.0, $xpath->evaluate('count(//xbrli:identifier[@scheme="http://www.kvk.nl/kvk-id/"][.="12345678"])'));
		$this->assertSame('http://example.test/ep.xsd', $xpath->evaluate('string(//*[local-name()="schemaRef"]/@xlink:href)'));
	}

	public function testWithoutASchemaNoReferenceIsWritten(): void {
		$this->assertStringNotContainsString('schemaRef', XbrlInstanceWriter::write(['entity' => self::ENTITY, 'start' => '2025-01-01', 'end' => '2025-12-31', 'namespaces' => [], 'schemaRef' => ' '], []));
	}

	public function testAConceptWithoutANamespaceIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The concept x:Equity has no namespace.');

		XbrlInstanceWriter::write(['entity' => self::ENTITY, 'start' => '2025-01-01', 'end' => '2025-12-31', 'namespaces' => ['j' => 'urn:j']], [['concept' => 'x:Equity', 'value' => 1, 'context' => 'i']]);
	}

	/**
	 * The draft record keeps the identity fields first and hashes the XML.
	 *
	 * @return void
	 */
	public function testTheRecordIsADraftWithTheXmlHash(): void {
		$record = XbrlInstanceWriter::record(['filingId' => 'f-1', 'entryPoint' => 'ep'], '<xbrl/>');

		self::assertSame(
			[
				'filingId'            => 'f-1',
				'entryPoint'          => 'ep',
				'instanceXml'         => '<xbrl/>',
				'instanceHash'        => hash('sha256', '<xbrl/>'),
				'state'               => 'draft',
				'digipoortSourceSlug' => 'digipoort-sbr',
			],
			$record
		);
	}

	/**
	 * The taxonomy's namespaces override the defaults, trimmed; blank or
	 * non-string entries are skipped.
	 *
	 * @return void
	 */
	public function testTheTaxonomyNamespacesOverrideTheDefaults(): void {
		self::assertSame(['j' => 'urn:j'], XbrlInstanceWriter::namespaces(null, ['j' => 'urn:j']));
		self::assertSame(
			['j' => 'urn:taxonomy-j', 'k' => 'urn:k'],
			XbrlInstanceWriter::namespaces(
				['namespaces' => ['j' => ' urn:taxonomy-j ', 'k' => 'urn:k', 'blank' => '  ', 0 => 'urn:numeric', 'arr' => ['x']]],
				['j' => 'urn:j']
			)
		);
	}

	/**
	 * The entry point's schema ref is trimmed; a missing or blank one is null.
	 *
	 * @return void
	 */
	public function testTheSchemaRefIsTrimmedOrNull(): void {
		$taxonomy = ['schemaRefs' => ['ep' => ' https://x/ep.xsd ', 'blank' => ' ', 'arr' => ['x']]];

		self::assertSame('https://x/ep.xsd', XbrlInstanceWriter::schemaRef($taxonomy, 'ep'));
		self::assertNull(XbrlInstanceWriter::schemaRef($taxonomy, 'blank'));
		self::assertNull(XbrlInstanceWriter::schemaRef($taxonomy, 'arr'));
		self::assertNull(XbrlInstanceWriter::schemaRef(null, 'ep'));
	}
}
