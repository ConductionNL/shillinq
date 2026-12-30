<?php

/**
 * Shillinq AdministrationChart
 *
 * The account numbers and posting roles one administration's chart already has.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

/**
 * What an administration's chart holds, as read.
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
final class AdministrationChart {

	/**
	 * Constructor.
	 *
	 * @param string       $id      The administration.
	 * @param array<mixed> $numbers The account numbers in use.
	 * @param array<mixed> $roles   The posting roles already marked.
	 */
	public function __construct(
		public readonly string $id,
		public readonly array $numbers,
		public readonly array $roles,
	) {
	}//end __construct()
}//end class
