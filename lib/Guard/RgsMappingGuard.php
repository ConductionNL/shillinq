<?php

/**
 * Refuses the move into BBV mode while an account has no RGS-decentraal code
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `enterBbv` transition of an Administration requires that every ledger
 * account either carries an RGS-decentraal code already or gets one proposed
 * by RgsAccountMapper (REQ-BBV-001). An account for which the mapper finds no
 * candidate keeps the administration out of BBV mode until it is mapped.
 *
 * @category Guard
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\Shillinq\Service\BbvMigration\RgsAccountMapper;
use Psr\Log\LoggerInterface;

/**
 * Guard for the Administration `enterBbv` transition.
 *
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */
class RgsMappingGuard {

	/**
	 * The lifecycle guard tag the register names.
	 *
	 * @var string
	 */
	public const TAG = 'OCA\Shillinq\Guard\RgsMappingGuard::requireEveryAccountMapped';

	/**
	 * The refusal shown when an account stays without a code.
	 *
	 * @var string
	 */
	public const DENY_MESSAGE = 'REQ-BBV-001: every ledger account needs an RGS-decentraal code before the administration moves into BBV mode.';

	/**
	 * Constructor.
	 *
	 * @param RgsAccountMapper $mapper The RGS-decentraal proposals.
	 * @param LoggerInterface  $logger For the accounts that block the move.
	 */
	public function __construct(
		private readonly RgsAccountMapper $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether every account of the administration has or gets a code.
	 *
	 * Fails closed: an administration without an id, or a read that fails,
	 * refuses the move.
	 *
	 * @param array<string, mixed> $administration The administration being moved.
	 *
	 * @return bool True when the move may finish.
	 *
	 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public function requireEveryAccountMapped(array $administration): bool {
		$administrationId = self::administrationId(administration: $administration);
		$result = $this->readMappings(administrationId: $administrationId);
		if ($result['success'] !== true) {
			$this->logRefusal(message: 'the accounts could not be read', context: ['message' => ($result['message'] ?? '')]);
			return false;
		}

		return $this->allMatched(administrationId: $administrationId, unmatched: (array)($result['unmatched'] ?? []));
	}//end requireEveryAccountMapped()

	/**
	 * The mapper's result for the administration; a failed read for one without an id.
	 *
	 * @param string $administrationId The administration's id, empty when it has none.
	 *
	 * @return array<string, mixed> The mapper's result.
	 */
	private function readMappings(string $administrationId): array {
		if ($administrationId === '') {
			return ['success' => false, 'suggestions' => [], 'unmatched' => [], 'skipped' => 0, 'message' => 'the administration has no id'];
		}

		return $this->mapper->suggestMappings(administrationId: $administrationId);
	}//end readMappings()

	/**
	 * Whether no account is left without a proposal; logs the ones that are.
	 *
	 * @param string       $administrationId The administration.
	 * @param list<string> $unmatched        The accounts without a code or proposal.
	 *
	 * @return bool True when there are none.
	 */
	private function allMatched(string $administrationId, array $unmatched): bool {
		if ($unmatched !== []) {
			$this->logRefusal(
				message: 'accounts without an RGS-decentraal code',
				context: ['administrationId' => $administrationId, 'accounts' => $unmatched]
			);
		}

		return $unmatched === [];
	}//end allMatched()

	/**
	 * Log why the move into BBV mode was refused.
	 *
	 * @param string               $message What refused it.
	 * @param array<string, mixed> $context The details.
	 *
	 * @return void
	 */
	private function logRefusal(string $message, array $context): void {
		$this->logger->info('RgsMappingGuard: refusing the move into BBV mode: '.$message, $context);
	}//end logRefusal()

	/**
	 * The administration's id, from the object or its @self block.
	 *
	 * @param array<string, mixed> $administration The administration.
	 *
	 * @return string The id, empty when it has none.
	 *
	 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public static function administrationId(array $administration): string {
		$self = (array)($administration['@self'] ?? []);
		return (string)($administration['id'] ?? $administration['uuid'] ?? $self['id'] ?? '');
	}//end administrationId()
}//end class
