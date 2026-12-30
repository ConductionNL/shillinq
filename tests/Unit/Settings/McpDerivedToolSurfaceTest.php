<?php

/**
 * The derived MCP read surface declared on the shipped register's schemas.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-mcp-tool-surface/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * OpenRegister derives `shillinq.{Schema}.search|get` from each schema's
 * `x-openregister-mcp` block, so what the merged register declares is the
 * tool surface: nothing else is exposed, and a search filter that is not a
 * property of its schema fails the import.
 */
class McpDerivedToolSurfaceTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * The schemas of the merged register that declare an enabled MCP block.
	 *
	 * @return array<string,array<string,mixed>> Schema name to its MCP block.
	 */
	private function exposedSchemas(): array {
		$exposed = [];
		foreach ($this->shippedSchemas() as $name => $schema) {
			$block = ($schema['configuration']['x-openregister-mcp'] ?? $schema['x-openregister-mcp'] ?? null);
			if (is_array($block) === true && ($block['enabled'] ?? false) === true) {
				$exposed[$name] = $block;
			}
		}

		return $exposed;
	}//end exposedSchemas()

	/**
	 * The derived surface is search and get on each exposed schema, all read-only.
	 *
	 * @return void
	 */
	public function testDerivedSurfaceIsReadOnlySearchAndGetPerSchema(): void {
		$exposed = $this->exposedSchemas();
		// The 12 curated schemas plus the HelpArticle the helper agent reads: 13 schemas, 26 tools.
		self::assertCount(13, $exposed);

		$tools = 0;
		foreach ($exposed as $name => $block) {
			$verbs = array_keys($block['tools'] ?? []);
			sort($verbs);
			self::assertSame(expected: ['get', 'search'], actual: $verbs, message: $name);
			foreach ($block['tools'] as $verb => $tool) {
				$tools++;
				self::assertSame(expected: 'read', actual: $tool['scope'] ?? null, message: "$name.$verb scope");
				self::assertTrue(condition: $tool['readOnlyHint'] ?? false, message: "$name.$verb readOnlyHint");
			}
		}

		self::assertSame(expected: 26, actual: $tools);
	}//end testDerivedSurfaceIsReadOnlySearchAndGetPerSchema()

	/**
	 * Asking which invoices are overdue is answered by the derived ARInvoice
	 * search alone: it is exposed, read-only and scoped `read`, so no write
	 * grant or approval is involved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shillinq-mcp-tool-surface/spec.md
	 */
	public function testTheOverdueInvoiceQuestionIsAnsweredByAReadOnlyDerivedSearch(): void {
		$exposed = $this->exposedSchemas();
		self::assertArrayHasKey(key: 'ARInvoice', array: $exposed);

		$search = $exposed['ARInvoice']['tools']['search'];
		self::assertSame(expected: 'read', actual: $search['scope']);
		self::assertTrue(condition: $search['readOnlyHint']);
	}//end testTheOverdueInvoiceQuestionIsAnsweredByAReadOnlyDerivedSearch()

	/**
	 * Every declared search filter is a property of its own schema.
	 *
	 * @return void
	 */
	public function testEverySearchFilterIsADeclaredProperty(): void {
		$schemas = $this->shippedSchemas();
		$checked = 0;
		$unknown = [];
		foreach ($this->exposedSchemas() as $name => $block) {
			$properties = ($schemas[$name]['properties'] ?? []);
			foreach (($block['tools']['search']['filters'] ?? []) as $filter) {
				$checked++;
				if (array_key_exists($filter, $properties) === false) {
					$unknown[] = "$name.$filter";
				}
			}
		}

		self::assertGreaterThan(expected: 0, actual: $checked, message: 'No search filters were found, so nothing was checked.');
		self::assertSame(expected: [], actual: $unknown);
	}//end testEverySearchFilterIsADeclaredProperty()

	/**
	 * Schemas outside the curated list, and the BSN- or credential-bearing ones, expose no tool.
	 *
	 * @return void
	 */
	public function testNonCuratedSchemasExposeNoTool(): void {
		$schemas = $this->shippedSchemas();
		$exposed = $this->exposedSchemas();
		foreach (['GLLine', 'XBRLMapping', 'MatchingRule'] as $name) {
			self::assertArrayHasKey(key: $name, array: $schemas, message: "$name is expected in the register.");
		}

		// Employee is named in the spec but is no schema of this register; it must not appear either way.
		foreach (['GLLine', 'Employee', 'XBRLMapping', 'MatchingRule'] as $name) {
			self::assertArrayNotHasKey(key: $name, array: $exposed, message: $name);
		}
	}//end testNonCuratedSchemasExposeNoTool()

	/**
	 * No exposed schema has a write or delete verb, so the ledger cannot be deleted from.
	 *
	 * @return void
	 */
	public function testLedgerHasNoWriteOrDeleteTool(): void {
		$exposed = $this->exposedSchemas();
		self::assertArrayHasKey(key: 'GLTransaction', array: $exposed);
		foreach ($exposed as $name => $block) {
			foreach (array_keys($block['tools'] ?? []) as $verb) {
				self::assertNotContains(needle: $verb, haystack: ['create', 'update', 'delete'], message: "$name.$verb");
			}
		}
	}//end testLedgerHasNoWriteOrDeleteTool()
}//end class
