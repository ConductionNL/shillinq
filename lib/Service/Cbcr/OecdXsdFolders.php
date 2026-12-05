<?php

/**
 * Shillinq OECD schema folders
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Cbcr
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

namespace OCA\Shillinq\Service\Cbcr;

use OCA\Shillinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Finds the folder an OECD schema set is read from.
 *
 * The set is not bundled with the app until its licence is confirmed (task
 * 2.1). Until then an admin points the app to a folder on the server that
 * holds the sets they downloaded themselves (app config `oecd_xsd_folder`,
 * set in the admin settings). The folder may hold the set's own folder
 * (`oecd-cbc-v2.0/`, `oecd-gir-2025-01/`, the bundled layout) or the set's
 * files directly. A bundled set always wins; with neither, the bundled path
 * is answered and CbcXsdSet refuses every file, so nothing unvalidated is
 * ever stored.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */
class OecdXsdFolders {

	/**
	 * The app config key holding the admin-set folder.
	 */
	public const CONFIG_KEY = 'oecd_xsd_folder';

	/**
	 * The folder of the CbC set, under lib/Standards/Xsd.
	 */
	public const CBC_FOLDER = 'oecd-cbc-v2.0';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig  $appConfig     Holds the admin-set folder.
	 * @param string|null $bundledFolder The folder holding the bundled sets; null for lib/Standards/Xsd.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?string $bundledFolder = null,
	) {
	}//end __construct()

	/**
	 * The CbC schema set.
	 *
	 * @return CbcXsdSet
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	public function cbc(): CbcXsdSet {
		return new CbcXsdSet(folder: $this->folderFor(folderName: self::CBC_FOLDER, mainXsd: CbcXsdSet::MAIN_XSD));
	}//end cbc()

	/**
	 * The folder the GloBE information return set is read from.
	 *
	 * @return string Absolute.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function girFolder(): string {
		return $this->folderFor(folderName: CbcXsdSet::GIR_FOLDER, mainXsd: CbcXsdSet::GIR_MAIN_XSD);
	}//end girFolder()

	/**
	 * The folder a set is read from: the bundled one when it holds the main
	 * schema, else the admin-set folder's subfolder or the folder itself when
	 * one of those does, else the bundled one (which then refuses).
	 *
	 * @param string $folderName The set's folder name.
	 * @param string $mainXsd    The set's main schema.
	 *
	 * @return string Absolute, without a trailing slash.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function folderFor(string $folderName, string $mainXsd): string {
		$bundled = rtrim(($this->bundledFolder ?? dirname(__DIR__, 2) . '/Standards/Xsd'), '/') . '/' . $folderName;
		if (is_file($bundled . '/' . $mainXsd) === true) {
			return $bundled;
		}

		$configured = self::normalise(folder: $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, ''));
		if ($configured === '') {
			return $bundled;
		}

		foreach ([$configured . '/' . $folderName, $configured] as $candidate) {
			if (is_file($candidate . '/' . $mainXsd) === true) {
				return $candidate;
			}
		}

		return $bundled;
	}//end folderFor()

	/**
	 * Whether a value is acceptable as the folder: empty, or an absolute
	 * path without `..` segments.
	 *
	 * @param string $folder The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	public static function isAcceptable(string $folder): bool {
		$folder = trim($folder);
		if ($folder === '') {
			return true;
		}

		if (str_starts_with($folder, '/') === false || str_contains($folder, "\0") === true) {
			return false;
		}

		return in_array('..', explode('/', $folder), true) === false;
	}//end isAcceptable()

	/**
	 * The folder as used: trimmed, without a trailing slash, '' when not acceptable.
	 *
	 * @param string $folder The stored value.
	 *
	 * @return string
	 */
	private static function normalise(string $folder): string {
		$folder = trim($folder);
		if ($folder === '' || self::isAcceptable(folder: $folder) === false) {
			return '';
		}

		return rtrim($folder, '/');
	}//end normalise()
}//end class
