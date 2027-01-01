<?php

/**
 * Scenario tests for the declarative calculation layer.
 *
 * Reads the real merged register (base file plus register.d fragments) and
 * asserts that a converted calculation is declared the way the spec says.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/declarative-calc-layer/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Repair\RematerialiseConvertedCalculations;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionProperty;

/**
 * Proves a converted calculation is a JSON-AST tree over the evaluator vocabulary.
 */
class DeclarativeCalcLayerScenariosTest extends TestCase
{
    /**
     * Operators of the per-object evaluator that the converted calc may use.
     *
     * @var array<int,string>
     */
    private const EVALUATOR_VOCABULARY = ['and', 'or', 'eq', 'ne', 'lt', 'gt', 'prop', 'lit', 'now'];

    /**
     * Collect every operator key used anywhere in an expression tree.
     *
     * @param mixed $node A node of the expression tree.
     *
     * @return array<int,string>
     */
    private function operatorsIn(mixed $node): array
    {
        if (is_array($node) === false) {
            return [];
        }

        $operators = [];
        foreach ($node as $key => $child) {
            if (is_string($key) === true) {
                $operators[] = $key;
            }

            $operators = array_merge($operators, $this->operatorsIn(node: $child));
        }

        return $operators;
    }

    /**
     * Scenario: A string-ternary calc is rewritten to JSON-AST.
     *
     * @return void
     *
     * @spec openspec/specs/declarative-calc-layer/spec.md#scenario-a-string-ternary-calc-is-rewritten-to-json-ast
     */
    public function testRepaymentInstallmentIsOverdueIsAJsonAstOverTheEvaluatorVocabulary(): void
    {
        RegisterSchema::schema(slug: 'RepaymentInstallment');
        $register = (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue();
        $calc = $register['components']['schemas']['RepaymentInstallment']['x-openregister-calculations']['isOverdue'];

        $expression = $calc['expression'];
        $this->assertIsArray(actual: $expression);
        $this->assertArrayHasKey(key: 'and', array: $expression);
        $this->assertCount(expectedCount: 2, haystack: $expression['and']);
        $this->assertArrayHasKey(key: 'or', array: $expression['and'][0]);
        $this->assertSame(
            expected: ['lt' => [['prop' => 'dueDate'], ['now' => []]]],
            actual: $expression['and'][1]
        );

        $outside = array_diff($this->operatorsIn(node: $expression), self::EVALUATOR_VOCABULARY);
        $this->assertSame(expected: [], actual: array_values($outside));
    }

    /**
     * Scenario: A converted calc is materialised on save.
     *
     * Every JSON-AST calculation the change converted in the base register
     * carries materialise true, the flag CalculationOnSaveListener reads before
     * it persists a result. Calcs that later register.d fragments add to the same
     * schemas are outside this change and not asserted here.
     *
     * @return void
     *
     * @spec openspec/specs/declarative-calc-layer/spec.md#scenario-a-converted-calc-is-materialised-on-save
     */
    public function testEveryConvertedJsonAstCalcDeclaresMaterialiseTrue(): void
    {
        $register = json_decode(
            json: (string) file_get_contents(dirname(__DIR__, 3).'/lib/Settings/shillinq_register.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );
        $converted = (new ReflectionClassConstant(RematerialiseConvertedCalculations::class, 'SCHEMAS'))->getValue();

        $jsonAstCalcs = 0;
        $withoutMaterialise = [];
        foreach ($converted as $slug) {
            $calcs = $register['components']['schemas'][$slug]['x-openregister-calculations'] ?? [];
            foreach ($calcs as $field => $calc) {
                $expression = $calc['expression'] ?? ($calc['formula'] ?? null);
                if (is_array($expression) === false) {
                    continue;
                }

                $jsonAstCalcs++;
                if (($calc['materialise'] ?? false) !== true) {
                    $withoutMaterialise[] = $slug.'.'.$field;
                }
            }
        }

        $this->assertGreaterThan(minimum: 10, actual: $jsonAstCalcs);
        $this->assertSame(expected: [], actual: $withoutMaterialise);
    }
}
