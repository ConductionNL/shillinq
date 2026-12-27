<?php

/**
 * BBV Paragraph Type
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seven mandatory BBV paragraphs (art. 9) as the BudgetParagraph schema
 * stores them in its `type` property, and the check which of them a set of
 * paragraph rows lacks. One list, read by every guard that checks the
 * paragraphs are complete.
 *
 * @category Budget
 * @package  OCA\Shillinq\Budget
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Budget;

/**
 * The mandatory BBV paragraph types and the missing-paragraph check.
 */
final class BbvParagraphType {

	/**
	 * The seven mandatory paragraph types, in BBV art. 9 order.
	 *
	 * @var array<int,string>
	 */
	public const REQUIRED = [
		'local-levies',
		'resilience',
		'maintenance-of-capital-goods',
		'financing',
		'operations',
		'affiliated-parties',
		'land-policy',
	];

	/**
	 * The mandatory types that none of the given paragraph rows carries.
	 *
	 * @param array<int,mixed> $rows BudgetParagraph rows, each with a `type`.
	 *
	 * @return array<int,string> The missing types, in BBV order; empty when all seven are present.
	 */
	public static function missing(array $rows): array {
		$present = [];
		foreach ($rows as $row) {
			if (is_array($row) === true && is_string($row['type'] ?? null) === true) {
				$present[$row['type']] = true;
			}
		}

		$missing = [];
		foreach (self::REQUIRED as $type) {
			if (isset($present[$type]) === false) {
				$missing[] = $type;
			}
		}

		return $missing;
	}//end missing()
}//end class
