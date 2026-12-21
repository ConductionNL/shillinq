<?php

/**
 * Fee Description
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sentence a payer reads on the checkout and the receipt for a leges
 * request. A fee schedule's typeValue is whatever the case app keys its types
 * by, and for dossiq that is the case type's uuid, so a description built from
 * it alone read "Leges 0c1fd066-ad97-..." to a citizen. A uuid says nothing to
 * a person, so the schedule's own name stands in for it.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Builds the payer-facing description of a leges request.
 *
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */
final class FeeDescription {
	/**
	 * Pattern of an RFC 4122 style uuid.
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The description: "Leges <what>", with the citation in brackets when there is one.
	 *
	 * @param string $typeValue The schedule's typeValue (an identifier, or a uuid).
	 * @param string $name      The schedule's name, or ''.
	 * @param string $citation  The regulation citation, or ''.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function describe(string $typeValue, string $name, string $citation): string {
		$subject = $this->subject(typeValue: $typeValue, name: $name);

		if ($citation === '') {
			return $subject;
		}

		return sprintf('%s (%s)', $subject, $citation);
	}//end describe()

	/**
	 * The citation as an administrator reads it beside the amount
	 * (REQ-FPCR-001).
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 *
	 * @return string The citation, or an empty string when there is none.
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function citation(array $schedule): string {
		$basis = ($schedule['legalBasis'] ?? null);
		if (is_array($basis) === false) {
			return '';
		}

		$regulation = (string)($basis['regulation'] ?? '');
		$article = (string)($basis['article'] ?? '');
		$effective = (string)($basis['effectiveDate'] ?? '');

		if ($regulation === '' || $article === '') {
			return '';
		}

		if ($effective === '') {
			return sprintf('%s, article %s', $regulation, $article);
		}

		return sprintf('%s, article %s, in force since %s', $regulation, $article, $effective);
	}//end citation()

	/**
	 * "Leges <type>" for a readable type, else the schedule's name, else "Leges application".
	 *
	 * @param string $typeValue The schedule's typeValue.
	 * @param string $name      The schedule's name.
	 *
	 * @return string The subject of the sentence.
	 */
	private function subject(string $typeValue, string $name): string {
		$typeValue = trim($typeValue);
		$name      = trim($name);

		if ($typeValue !== '' && preg_match(self::UUID, $typeValue) !== 1) {
			return sprintf('Leges %s', $typeValue);
		}

		if ($name === '') {
			return 'Leges application';
		}

		// A schedule named "Leges omgevingsvergunning" is not "Leges Leges ...".
		if (stripos($name, 'leges') === 0) {
			return $name;
		}

		return sprintf('Leges %s', $name);
	}//end subject()
}//end class
