<?php

/**
 * Shillinq MCP argument validator
 *
 * Checks a tool call's arguments against the tool's input schema before any
 * gate or service runs.
 *
 * @category Mcp
 * @package  OCA\Shillinq\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-mcp-tool-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Mcp;

/**
 * Validates arguments against the subset of JSON Schema the catalogue uses:
 * an object with `required` keys, string properties carrying `pattern`,
 * `enum` and `maxLength`, integer or number properties carrying
 * `minimum` and `maximum`, and list properties carrying `minItems`,
 * `maxItems` and object `items`. Unknown keys are refused, so a model cannot slip a
 * field past the tool (the controller ignores body fields it does not read;
 * a tool names every field it reads).
 *
 * @spec openspec/changes/archive/2026-12-07-mcp-action-tool-surface/tasks.md
 */
class McpArgumentValidator {

	/**
	 * The problems with a call's arguments, empty when they are valid.
	 *
	 * @param array<string, mixed> $schema    The tool's input schema.
	 * @param array<string, mixed> $arguments The call's arguments.
	 *
	 * @return list<string> One line per problem, naming the argument.
	 *
	 * @spec openspec/changes/archive/2026-12-07-mcp-action-tool-surface/tasks.md
	 */
	public function problems(array $schema, array $arguments): array {
		$properties = (array)($schema['properties'] ?? []);
		$problems = [];

		foreach ((array)($schema['required'] ?? []) as $name) {
			if (array_key_exists($name, $arguments) === false) {
				$problems[] = $name . ' is required';
			}
		}

		foreach ($arguments as $name => $value) {
			if (isset($properties[$name]) === false) {
				$problems[] = $name . ' is not an argument of this tool';
				continue;
			}

			$problem = $this->propertyProblem(name: (string)$name, property: (array)$properties[$name], value: $value);
			if ($problem !== null) {
				$problems[] = $problem;
			}
		}

		return $problems;
	}//end problems()

	/**
	 * The problem with one argument, or null.
	 *
	 * @param string               $name     The argument name.
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function propertyProblem(string $name, array $property, mixed $value): ?string {
		$types = (array)($property['type'] ?? []);
		if ($this->isAbsentNull(types: $types, value: $value) === true) {
			return null;
		}

		if (in_array('array', $types, true) === true) {
			return $this->arrayProblem(name: $name, property: $property, value: $value);
		}

		if ($this->isNumeric(types: $types) === true) {
			return $this->numberProblem(name: $name, property: $property, value: $value);
		}

		return $this->named(name: $name, problem: $this->stringProblem(property: $property, value: $value));
	}//end propertyProblem()

	/**
	 * Whether the value is a null the schema allows.
	 *
	 * @param array<int, mixed> $types The schema types.
	 * @param mixed             $value The value.
	 *
	 * @return bool
	 */
	private function isAbsentNull(array $types, mixed $value): bool {
		return $value === null && in_array('null', $types, true) === true;
	}//end isAbsentNull()

	/**
	 * Whether the schema types name an integer or a number.
	 *
	 * @param array<int, mixed> $types The schema types.
	 *
	 * @return bool
	 */
	private function isNumeric(array $types): bool {
		return in_array('integer', $types, true) === true || in_array('number', $types, true) === true;
	}//end isNumeric()

	/**
	 * An argument's name in front of the problem found with it, or null.
	 *
	 * @param string      $name    The argument name.
	 * @param string|null $problem What is wrong with it, without the name.
	 *
	 * @return string|null
	 */
	private function named(string $name, ?string $problem): ?string {
		if ($problem === null) {
			return null;
		}

		return $name . ' ' . $problem;
	}//end named()

	/**
	 * What is wrong with a string argument, without its name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function stringProblem(array $property, mixed $value): ?string {
		if (is_string($value) === false) {
			return 'must be a string';
		}

		return ($this->enumProblem(property: $property, value: $value)
			?? $this->patternProblem(property: $property, value: $value)
			?? $this->lengthProblem(property: $property, value: $value));
	}//end stringProblem()

	/**
	 * Whether the string is outside the schema's `enum`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param string               $value    Its value.
	 *
	 * @return string|null
	 */
	private function enumProblem(array $property, string $value): ?string {
		if (isset($property['enum']) === true && in_array($value, (array)$property['enum'], true) === false) {
			return 'must be one of ' . implode(', ', (array)$property['enum']);
		}

		return null;
	}//end enumProblem()

	/**
	 * Whether the string does not match the schema's `pattern`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param string               $value    Its value.
	 *
	 * @return string|null
	 */
	private function patternProblem(array $property, string $value): ?string {
		if (isset($property['pattern']) === true && preg_match('/' . $property['pattern'] . '/', $value) !== 1) {
			return 'is not well-formed';
		}

		return null;
	}//end patternProblem()

	/**
	 * Whether the string is longer than the schema's `maxLength`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param string               $value    Its value.
	 *
	 * @return string|null
	 */
	private function lengthProblem(array $property, string $value): ?string {
		if (isset($property['maxLength']) === true && mb_strlen($value) > (int)$property['maxLength']) {
			return 'is longer than ' . (int)$property['maxLength'] . ' characters';
		}

		return null;
	}//end lengthProblem()

	/**
	 * The problem with a list argument, or null: a list within `minItems` and
	 * `maxItems` whose object items are validated as arguments are, each
	 * problem named by its position.
	 *
	 * @param string               $name     The argument name.
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function arrayProblem(string $name, array $property, mixed $value): ?string {
		$shape = $this->shapeProblem(property: $property, value: $value);
		if ($shape !== null) {
			return $this->named(name: $name, problem: $shape);
		}

		$items = (array)($property['items'] ?? []);
		if ($items === []) {
			return null;
		}

		if (($items['type'] ?? null) !== 'object') {
			return $this->itemProblems(name: $name, items: $items, value: $value);
		}

		return $this->objectItemProblems(items: $items, labelled: $this->labelled(name: $name, list: $value));
	}//end arrayProblem()

	/**
	 * What is wrong with a list's shape, without the argument name: not a list,
	 * or outside `minItems` / `maxItems`. Null when it is a list in bounds.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function shapeProblem(array $property, mixed $value): ?string {
		if (is_array($value) === false || array_is_list($value) === false) {
			return 'must be a list';
		}

		return ($this->minItemsProblem(property: $property, count: count($value))
			?? $this->maxItemsProblem(property: $property, count: count($value)));
	}//end shapeProblem()

	/**
	 * Whether a list is shorter than the schema's `minItems`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param int                  $count    The number of items.
	 *
	 * @return string|null
	 */
	private function minItemsProblem(array $property, int $count): ?string {
		if (isset($property['minItems']) === true && $count < (int)$property['minItems']) {
			return 'must have at least ' . (int)$property['minItems'] . ' items';
		}

		return null;
	}//end minItemsProblem()

	/**
	 * Whether a list is longer than the schema's `maxItems`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param int                  $count    The number of items.
	 *
	 * @return string|null
	 */
	private function maxItemsProblem(array $property, int $count): ?string {
		if (isset($property['maxItems']) === true && $count > (int)$property['maxItems']) {
			return 'must have at most ' . (int)$property['maxItems'] . ' items';
		}

		return null;
	}//end maxItemsProblem()

	/**
	 * The items of a list keyed by their position label, such as `rows[2]`.
	 *
	 * @param string      $name The argument name.
	 * @param list<mixed> $list The list.
	 *
	 * @return array<string, mixed>
	 */
	private function labelled(string $name, array $list): array {
		$labelled = [];
		foreach ($list as $index => $item) {
			$labelled[$name . '[' . $index . ']'] = $item;
		}

		return $labelled;
	}//end labelled()

	/**
	 * The problems with the object items of a list, each named by its position, or null.
	 *
	 * @param array<string, mixed> $items    The items' schema.
	 * @param array<string, mixed> $labelled The items keyed by position label.
	 *
	 * @return string|null
	 */
	private function objectItemProblems(array $items, array $labelled): ?string {
		$problems = [];
		foreach ($labelled as $label => $item) {
			if ($this->isObject(value: $item) === false) {
				$problems[] = $label . ' must be an object';
				continue;
			}

			foreach ($this->problems(schema: $items, arguments: $item) as $problem) {
				$problems[] = $label . '.' . $problem;
			}
		}

		return $this->joined(problems: $problems);
	}//end objectItemProblems()

	/**
	 * The problems joined into one message, or null when there are none.
	 *
	 * @param list<string> $problems The problems.
	 *
	 * @return string|null
	 */
	private function joined(array $problems): ?string {
		if ($problems === []) {
			return null;
		}

		return implode('; ', $problems);
	}//end joined()

	/**
	 * Whether a value is an object (an associative array, or an empty one).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isObject(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isObject()

	/**
	 * The problems with the scalar items of a list, each named by its position, or null.
	 *
	 * @param string               $name  The argument name.
	 * @param array<string, mixed> $items The items' schema.
	 * @param list<mixed>          $value The list.
	 *
	 * @return string|null
	 */
	private function itemProblems(string $name, array $items, array $value): ?string {
		$problems = [];
		foreach ($value as $index => $item) {
			$problem = $this->propertyProblem(name: $name . '[' . $index . ']', property: $items, value: $item);
			if ($problem !== null) {
				$problems[] = $problem;
			}
		}

		if ($problems === []) {
			return null;
		}

		return implode('; ', $problems);
	}//end itemProblems()

	/**
	 * The problem with an integer or number argument, or null. A number
	 * accepts an int or a float; an integer only an int; neither a numeric string.
	 *
	 * @param string               $name     The argument name.
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function numberProblem(string $name, array $property, mixed $value): ?string {
		$kind = ($this->integerProblem(property: $property, value: $value) ?? $this->numericProblem(value: $value));
		if ($kind !== null) {
			return $name . ' ' . $kind;
		}

		return $this->named(name: $name, problem: $this->boundsProblem(property: $property, value: $value));
	}//end numberProblem()

	/**
	 * Whether an `integer` argument is not an int, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function integerProblem(array $property, mixed $value): ?string {
		if (in_array('integer', (array)$property['type'], true) === true && is_int($value) === false) {
			return 'must be an integer';
		}

		return null;
	}//end integerProblem()

	/**
	 * Whether a value is neither an int nor a float, worded without the name, or null.
	 *
	 * @param mixed $value Its value.
	 *
	 * @return string|null
	 */
	private function numericProblem(mixed $value): ?string {
		if (is_int($value) === false && is_float($value) === false) {
			return 'must be a number';
		}

		return null;
	}//end numericProblem()

	/**
	 * Whether a number is outside the schema's `minimum` / `maximum`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value, already known to be a number.
	 *
	 * @return string|null
	 */
	private function boundsProblem(array $property, mixed $value): ?string {
		return ($this->minimumProblem(property: $property, value: $value)
			?? $this->maximumProblem(property: $property, value: $value));
	}//end boundsProblem()

	/**
	 * Whether a number is below the schema's `minimum`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function minimumProblem(array $property, mixed $value): ?string {
		if (isset($property['minimum']) === true && $value < (int)$property['minimum']) {
			return 'must be at least ' . (int)$property['minimum'];
		}

		return null;
	}//end minimumProblem()

	/**
	 * Whether a number is above the schema's `maximum`, worded without the name, or null.
	 *
	 * @param array<string, mixed> $property Its schema.
	 * @param mixed                $value    Its value.
	 *
	 * @return string|null
	 */
	private function maximumProblem(array $property, mixed $value): ?string {
		if (isset($property['maximum']) === true && $value > (int)$property['maximum']) {
			return 'must be at most ' . (int)$property['maximum'];
		}

		return null;
	}//end maximumProblem()
}//end class
