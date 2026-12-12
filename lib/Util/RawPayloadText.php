<?php

/**
 * Raw Payload Text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The source of a bank line as the text BankStatementLine.rawPayload declares
 * (`type: string`). A line from a parser or a bank feed arrives as an array;
 * written as a JSON object string, OpenRegister reads it back decoded (a magic
 * table column holding `{...}` or `[...]` is read as an array), and every later
 * save of the line, the match and suspense transitions included, is refused
 * with "Property 'rawPayload' should be type 'string or null' but is 'object'".
 * So the array is written as `key: value` lines, which no reader decodes.
 *
 * @category Util
 * @package  OCA\Shillinq\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Util;

/**
 * Bank line source as plain text.
 *
 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
 */
final class RawPayloadText {
	/**
	 * The text a line's source is stored as.
	 *
	 * A string that does not read as a JSON array or object (an XML or MT940
	 * snippet, a CSV row) is kept as it is; an array, or a string that does,
	 * becomes one `key: value` line per field, a nested value as compact JSON.
	 *
	 * @param mixed $raw The source: an array, a string or null.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
	 */
	public static function fromSource(mixed $raw): string {
		if (is_string($raw) === true) {
			$decoded = self::decodedStructure(text: $raw);
			if ($decoded === null) {
				return $raw;
			}

			$raw = $decoded;
		}

		if ($raw === null) {
			return '';
		}

		if (is_array($raw) === false) {
			return (string)json_encode($raw);
		}

		$lines = [];
		foreach ($raw as $key => $value) {
			$lines[] = $key . ': ' . self::valueText(value: $value);
		}

		return implode("\n", $lines);

	}//end fromSource()

	/**
	 * Whether a stored payload needs rewriting: OpenRegister handed it back as
	 * an array, which the declared string type refuses on the next save.
	 *
	 * @param array<string,mixed> $line The bank line as read.
	 *
	 * @return bool True when rawPayload is not a string or null.
	 *
	 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
	 */
	public static function needsRewrite(array $line): bool {
		if (array_key_exists('rawPayload', $line) === false) {
			return false;
		}

		$value = $line['rawPayload'];
		return ($value !== null && is_string($value) === false);

	}//end needsRewrite()

	/**
	 * A string's array form when it reads as a JSON array or object, else null.
	 *
	 * @param string $text The string.
	 *
	 * @return array<mixed>|null
	 */
	private static function decodedStructure(string $text): ?array {
		$trimmed = ltrim($text);
		if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
			return null;
		}

		$decoded = json_decode($text, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;

	}//end decodedStructure()

	/**
	 * One field's value as text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function valueText(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if ($value === null) {
			return '';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);

	}//end valueText()
}//end class
