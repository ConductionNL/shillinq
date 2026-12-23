<?php

/**
 * Shillinq XBRL instance check
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Sbr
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

namespace OCA\Shillinq\Service\Sbr;

use DOMDocument;
use DOMElement;
use OCA\Shillinq\Kernel\Contracts\XbrlInstanceCheckInterface;
use OCP\IL10N;

/**
 * What stands between an XBRL instance and validation, item by item.
 *
 * The instance is checked against the taxonomy record effective for its
 * period that lists its entry point: every concept that record requires for
 * the entry point has a fact, the period and the entity identifier are
 * there, and every summation the record declares adds up. What is required
 * and what adds up is data on the taxonomy record, not code, so a new
 * taxonomy version is a new record.
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/specs/bookkeeping-sbr-xbrl-reporting/spec.md#requirement-an-instance-is-validated-against-its-entry-point-before-submission-req-tdf-003
 */
class XbrlInstanceCheck implements XbrlInstanceCheckInterface {

	/**
	 * How far a total may differ from the sum of its parts (rounding).
	 */
	private const TOLERANCE = 0.005;

	/**
	 * The XBRL instance namespace.
	 */
	private const XBRLI = 'http://www.xbrl.org/2003/instance';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Words each failing item.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The failing items of an instance; none when it may be validated.
	 *
	 * @param array<string, mixed>      $instance The XbrlInstance.
	 * @param array<string, mixed>|null $taxonomy The taxonomy effective for its period and entry point, or null.
	 *
	 * @return list<string> One sentence per failing item.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public function problems(array $instance, ?array $taxonomy): array {
		$problems = $this->headerProblems(instance: $instance, taxonomy: $taxonomy);
		$document = self::document(xml: (string) ($instance['instanceXml'] ?? ''));
		if ($document === null) {
			$problems[] = $this->l10n->t('The instance has no valid XBRL document.');
			return $problems;
		}

		$problems = array_merge($problems, $this->documentProblems(document: $document));
		if ($taxonomy === null) {
			return $problems;
		}

		$requirement = ['taxonomy' => $taxonomy, 'entryPoint' => trim((string) ($instance['entryPoint'] ?? ''))];
		$facts       = self::facts(document: $document);
		$problems    = array_merge($problems, $this->conceptProblems(facts: $facts, requirement: $requirement));

		return array_merge($problems, $this->summationProblems(facts: $facts, requirement: $requirement));
	}//end problems()

	/**
	 * What is missing before the document is read: the period and the taxonomy.
	 *
	 * @param array<string, mixed>      $instance The XbrlInstance.
	 * @param array<string, mixed>|null $taxonomy The taxonomy effective for its period and entry point, or null.
	 *
	 * @return list<string> One sentence per failing item.
	 */
	private function headerProblems(array $instance, ?array $taxonomy): array {
		$problems = [];
		$start    = trim((string) ($instance['reportingPeriodStart'] ?? ''));
		$end      = trim((string) ($instance['reportingPeriodEnd'] ?? ''));
		if ($start === '' || $end === '') {
			$problems[] = $this->l10n->t('The reporting period is missing.');
		}

		if ($taxonomy === null) {
			$entryPoint = trim((string) ($instance['entryPoint'] ?? ''));
			$problems[] = $this->l10n->t('No taxonomy is effective for this period that carries the entry point %s.', [$entryPoint]);
		}

		return $problems;
	}//end headerProblems()

	/**
	 * What is missing from the XBRL document itself: the entity identifier and a period.
	 *
	 * @param DOMDocument $document The parsed instance.
	 *
	 * @return list<string> One sentence per failing item.
	 */
	private function documentProblems(DOMDocument $document): array {
		$problems = [];
		if (self::hasText(document: $document, localName: 'identifier') === false) {
			$problems[] = $this->l10n->t('The entity identifier is missing.');
		}

		if (self::hasPeriod(document: $document) === false) {
			$problems[] = $this->l10n->t('The instance names no period in its context.');
		}

		return $problems;
	}//end documentProblems()

	/**
	 * The required concepts the facts lack.
	 *
	 * @param array<string, mixed> $facts       The facts of the instance.
	 * @param array<string, mixed> $requirement The `taxonomy` record and the `entryPoint`.
	 *
	 * @return list<string> One sentence per missing concept.
	 */
	private function conceptProblems(array $facts, array $requirement): array {
		$problems = [];
		foreach (self::requiredConcepts(taxonomy: $requirement['taxonomy'], entryPoint: $requirement['entryPoint']) as $concept) {
			if (self::factValue(facts: $facts, concept: $concept) === null) {
				$problems[] = $this->l10n->t('The required concept %s is missing.', [$concept]);
			}
		}

		return $problems;
	}//end conceptProblems()

	/**
	 * The summations whose parts do not add up to their total in the facts.
	 *
	 * @param array<string, mixed> $facts       The facts of the instance.
	 * @param array<string, mixed> $requirement The `taxonomy` record and the `entryPoint`.
	 *
	 * @return list<string> One sentence per failing summation.
	 */
	private function summationProblems(array $facts, array $requirement): array {
		$problems = [];
		foreach (self::summations(taxonomy: $requirement['taxonomy'], entryPoint: $requirement['entryPoint']) as $summation) {
			$problem = $this->summationProblem(facts: $facts, total: $summation['total'], parts: $summation['parts']);
			if ($problem !== null) {
				$problems[] = $problem;
			}
		}

		return $problems;
	}//end summationProblems()

	/**
	 * The concepts a taxonomy record requires for an entry point.
	 *
	 * @param array<string, mixed> $taxonomy   The taxonomy record.
	 * @param string               $entryPoint The entry point.
	 *
	 * @return list<string> The concept names.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public static function requiredConcepts(array $taxonomy, string $entryPoint): array {
		$concepts = (($taxonomy['requiredConcepts'] ?? [])[$entryPoint] ?? []);
		if (is_array($concepts) === false) {
			return [];
		}

		$names = [];
		foreach ($concepts as $concept) {
			if (is_string($concept) === true && trim($concept) !== '') {
				$names[] = trim($concept);
			}
		}

		return array_values(array_unique($names));
	}//end requiredConcepts()

	/**
	 * The summations a taxonomy record declares for an entry point.
	 *
	 * @param array<string, mixed> $taxonomy   The taxonomy record.
	 * @param string               $entryPoint The entry point.
	 *
	 * @return list<array{total: string, parts: list<string>}> Each total with its parts.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-2.1
	 */
	public static function summations(array $taxonomy, string $entryPoint): array {
		$declared = ($taxonomy['summations'] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		$out = [];
		foreach ($declared as $summation) {
			$entry = self::summationEntry(summation: $summation, entryPoint: $entryPoint);
			if ($entry !== null) {
				$out[] = $entry;
			}
		}

		return $out;
	}//end summations()

	/**
	 * One declared summation as a total with its parts, null when it is for another entry point or incomplete.
	 *
	 * @param mixed  $summation  The declared summation.
	 * @param string $entryPoint The entry point being checked.
	 *
	 * @return array{total: string, parts: list<string>}|null The entry.
	 */
	private static function summationEntry(mixed $summation, string $entryPoint): ?array {
		if (is_array($summation) === false || ($summation['entryPoint'] ?? '') !== $entryPoint) {
			return null;
		}

		$total = trim((string) ($summation['total'] ?? ''));
		$parts = array_values(
			array_filter((array) ($summation['parts'] ?? []), static fn (mixed $part): bool => is_string($part) === true && trim($part) !== '')
		);
		if ($total === '' || $parts === []) {
			return null;
		}

		return ['total' => $total, 'parts' => $parts];
	}//end summationEntry()

	/**
	 * Why a total does not add up, or null when it does or is not reported.
	 *
	 * @param array<string, string> $facts The facts, by element name.
	 * @param string                $total The total concept.
	 * @param list<string>          $parts The part concepts.
	 *
	 * @return string|null The failing item.
	 */
	private function summationProblem(array $facts, string $total, array $parts): ?string {
		$reported = self::factValue(facts: $facts, concept: $total);
		if ($reported === null || is_numeric($reported) === false) {
			return null;
		}

		$sum = self::sumOfParts(facts: $facts, parts: $parts);
		if (abs((float) $reported - $sum) <= self::TOLERANCE) {
			return null;
		}

		return $this->l10n->t(
			'The total %1$s (%2$s) is not the sum of %3$s (%4$s).',
			[$total, $reported, implode(', ', $parts), self::number(value: $sum)]
		);
	}//end summationProblem()

	/**
	 * The sum of the numeric facts of the part concepts.
	 *
	 * @param array<string, string> $facts The facts, by element name.
	 * @param list<string>          $parts The part concepts.
	 *
	 * @return float The sum.
	 */
	private static function sumOfParts(array $facts, array $parts): float {
		$sum = 0.0;
		foreach ($parts as $part) {
			$value = self::factValue(facts: $facts, concept: $part);
			if ($value !== null && is_numeric($value) === true) {
				$sum += (float) $value;
			}
		}

		return $sum;
	}//end sumOfParts()

	/**
	 * A parsed XBRL document, or null when the text is no XML.
	 *
	 * @param string $xml The instance text.
	 *
	 * @return DOMDocument|null The document.
	 */
	private static function document(string $xml): ?DOMDocument {
		if (trim($xml) === '') {
			return null;
		}

		$document = new DOMDocument();
		$previous = libxml_use_internal_errors(true);
		$loaded   = $document->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if ($loaded === false || $document->documentElement === null) {
			return null;
		}

		return $document;
	}//end document()

	/**
	 * Whether the document carries a non-empty xbrli element of this name.
	 *
	 * @param DOMDocument $document  The document.
	 * @param string      $localName The element name in the instance namespace.
	 *
	 * @return bool True when one has text.
	 */
	private static function hasText(DOMDocument $document, string $localName): bool {
		foreach ($document->getElementsByTagNameNS(self::XBRLI, $localName) as $element) {
			if (trim((string) $element->textContent) !== '') {
				return true;
			}
		}

		return false;
	}//end hasText()

	/**
	 * Whether a context names its period: an instant, or a start and an end date.
	 *
	 * @param DOMDocument $document The document.
	 *
	 * @return bool True when a period is named.
	 */
	private static function hasPeriod(DOMDocument $document): bool {
		return self::hasText(document: $document, localName: 'instant') === true
			|| (self::hasText(document: $document, localName: 'startDate') === true && self::hasText(document: $document, localName: 'endDate') === true);
	}//end hasPeriod()

	/**
	 * The facts of the document: every element outside the instance and link namespaces that carries a context.
	 *
	 * @param DOMDocument $document The document.
	 *
	 * @return array<string, string> The value by element name as written (prefix:local) and by local name.
	 */
	private static function facts(DOMDocument $document): array {
		$facts = [];
		foreach ($document->documentElement->childNodes as $node) {
			if ($node instanceof DOMElement === false || $node->hasAttribute('contextRef') === false) {
				continue;
			}

			$value = trim((string) $node->textContent);
			$facts[$node->tagName] ??= $value;
			$facts['*:' . $node->localName] ??= $value;
		}

		return $facts;
	}//end facts()

	/**
	 * The value of a concept's fact, or null when it has none.
	 *
	 * A concept written with a prefix (`jenv-bw2-i:Equity`) matches that
	 * element; one without (`Equity`) matches any prefix.
	 *
	 * @param array<string, string> $facts   The facts.
	 * @param string                $concept The concept.
	 *
	 * @return string|null The value.
	 */
	private static function factValue(array $facts, string $concept): ?string {
		$key   = $concept;
		if (str_contains($concept, ':') === false) {
			$key = '*:' . $concept;
		}

		$value = ($facts[$key] ?? null);
		if ($value === null || $value === '') {
			return null;
		}

		return $value;
	}//end factValue()

	/**
	 * A sum as text, without trailing zeros.
	 *
	 * @param float $value The sum.
	 *
	 * @return string The text.
	 */
	private static function number(float $value): string {
		return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
	}//end number()
}//end class
