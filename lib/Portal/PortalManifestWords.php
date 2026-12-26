<?php

/**
 * Shillinq Portal Manifest Words
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

use OCP\IL10N;

/**
 * Puts the words of a portal manifest in the reader's language.
 *
 * A manifest is data: the words a visitor reads are its page and block
 * `label`s, a page's `group` (the menu heading), a note's `textTemplate`,
 * a detail action's `buttonTemplate`, a lead's `one` and `many`
 * and the `valueLabels` that name a field's values. They are written in
 * English, the catalogue's source language, and translated here through
 * shillinq's own IL10N. portaliq asks for a contribution with the portal's
 * language forced for that one call, so a Dutch portal reads Dutch and an
 * English one English. Everything else (ids, field names, collection
 * references, tones) is left as it is.
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 */
final class PortalManifestWords {
	/**
	 * The keys whose string value a visitor reads.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_KEYS = ['label', 'group', 'subtitleTemplate', 'textTemplate', 'template', 'buttonTemplate', 'one', 'many'];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Shillinq's translator, in the reader's language.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The manifest with every word a visitor reads translated.
	 *
	 * @param array<int|string, mixed> $manifest The manifest, words in English.
	 *
	 * @return array<int|string, mixed> The same manifest in the reader's language.
	 *
	 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
	 */
	public function translate(array $manifest): array {
		foreach ($manifest as $key => $value) {
			if (in_array($key, ['valueLabels', 'subtitleTemplates'], true) === true && is_array($value) === true) {
				$manifest[$key] = $this->translateValues(values: $value);
				continue;
			}

			if (is_array($value) === true) {
				$manifest[$key] = $this->translate(manifest: $value);
				continue;
			}

			$manifest[$key] = $this->translateText(key: $key, value: $value);
		}

		return $manifest;
	}//end translate()

	/**
	 * Translate one leaf when its key is a text key; an empty label is the choice of no label.
	 *
	 * @param int|string $key   The manifest key.
	 * @param mixed      $value The leaf value.
	 *
	 * @return mixed The translated or untouched value.
	 */
	private function translateText(int|string $key, mixed $value): mixed {
		if (is_string($value) === true && $value !== '' && in_array($key, self::TEXT_KEYS, true) === true) {
			return $this->l10n->t($value);
		}

		return $value;
	}//end translateText()

	/**
	 * A field's value names, translated; anything that is not a string stays.
	 *
	 * @param array<int|string, mixed> $values Value => name.
	 *
	 * @return array<int|string, mixed> Value => name in the reader's language.
	 */
	private function translateValues(array $values): array {
		foreach ($values as $value => $name) {
			if (is_string($name) === true) {
				$values[$value] = $this->l10n->t($name);
			}
		}

		return $values;
	}//end translateValues()
}//end class
