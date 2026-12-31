<?php

/**
 * Lifecycle preconditions written as expressions name only fields their schema declares.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A precondition such as `payableOrRefund === (dueSalesTax - inputVat)` that names a field the
 * schema no longer has reads null for it, so the check can never fail the way it was meant to.
 * Every name in such an expression must be a declared property; function calls and `_meta`
 * values are not fields.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */
final class LifecyclePreconditionsNameDeclaredFieldsTest extends TestCase {
	use ShippedRegisterAuthorization;

	/**
	 * Words of the expression language that are not field names.
	 *
	 * @var string[]
	 */
	private const KEYWORDS = ['true', 'false', 'null', 'and', 'or', 'not'];

	/**
	 * The field names an expression reads: identifiers that are not called, not keywords and not `_meta` paths.
	 *
	 * @param string $expression The precondition expression.
	 *
	 * @return string[] The root field names.
	 */
	private function fieldsOf(string $expression): array {
		preg_match_all('/(?<![A-Za-z0-9_.@\'"])([A-Za-z_][A-Za-z0-9_]*)(?:\.[A-Za-z0-9_]+)*(\s*\()?/', $expression, $matches, PREG_SET_ORDER);

		$fields = [];
		foreach ($matches as $match) {
			$name = $match[1];
			$called = (($match[2] ?? '') !== '');
			if ($called === true || str_starts_with($name, '_') === true || in_array(strtolower($name), self::KEYWORDS, true) === true) {
				continue;
			}

			$fields[] = $name;
		}

		return array_values(array_unique($fields));
	}//end fieldsOf()

	/**
	 * The expression form finds the fields and leaves functions and `_meta` out.
	 *
	 * @return void
	 */
	public function testTheExpressionReaderFindsTheFields(): void {
		self::assertSame(['payableOrRefund', 'dueSalesTax', 'inputVat'], $this->fieldsOf('payableOrRefund === (dueSalesTax - inputVat)'));
		self::assertSame(['correctionAmount'], $this->fieldsOf('abs(correctionAmount) >= _meta.suppletieThreshold'));
	}//end testTheExpressionReaderFindsTheFields()

	/**
	 * Every named expression precondition of every shipped transition reads declared fields only.
	 *
	 * @return void
	 */
	public function testEveryExpressionPreconditionNamesDeclaredFields(): void {
		$checked = 0;
		foreach ($this->shippedSchemas() as $name => $schema) {
			$properties = array_keys((array)($schema['properties'] ?? []));
			foreach ((array)($schema['x-openregister-lifecycle']['transitions'] ?? []) as $transition => $spec) {
				foreach ((array)($spec['preconditions'] ?? []) as $key => $expression) {
					if (is_string($key) === false || is_string($expression) === false) {
						continue;
					}

					foreach ($this->fieldsOf(expression: $expression) as $field) {
						self::assertContains($field, $properties, "$name.$transition precondition $key reads $field, which $name does not declare.");
					}

					$checked++;
				}
			}
		}

		self::assertGreaterThan(0, $checked, 'No expression precondition was found, so this test checks nothing.');
	}//end testEveryExpressionPreconditionNamesDeclaredFields()

	/**
	 * The VAT return's balance check reads the English field names the schema declares.
	 *
	 * @return void
	 */
	public function testTheVatReturnBalanceCheckReadsTheDeclaredNames(): void {
		$check = $this->shippedSchemas()['VatReturn']['x-openregister-lifecycle']['transitions']['submit']['preconditions']['balanceCheck'];

		self::assertSame('payableOrRefund === (dueSalesTax - inputVat)', $check);
	}//end testTheVatReturnBalanceCheckReadsTheDeclaredNames()
}//end class
