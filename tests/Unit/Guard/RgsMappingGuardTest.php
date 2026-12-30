<?php

/**
 * RgsMappingGuard: the move into BBV mode does not finish while an account has no code
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\RgsMappingGuard;
use OCA\Shillinq\Service\BbvMigration\RgsAccountMapper;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The guard lets the move through only when every account has or gets a code.
 */
final class RgsMappingGuardTest extends TestCase {

	/**
	 * A guard whose mapper answers with this result, for administration adm-1 only.
	 *
	 * @param array<string, mixed> $result The mapper's answer.
	 *
	 * @return RgsMappingGuard
	 */
	private function guard(array $result): RgsMappingGuard {
		$mapper = $this->createMock(RgsAccountMapper::class);
		$mapper->method('suggestMappings')->willReturnCallback(
			static fn (string $administrationId): array => ($administrationId === 'adm-1' ? $result : ['success' => false, 'suggestions' => [], 'unmatched' => [], 'skipped' => 0, 'message' => 'unknown'])
		);

		return new RgsMappingGuard($mapper, $this->createMock(LoggerInterface::class));
	}

	public function testTheMoveFinishesWhenEveryAccountHasOrGetsACode(): void {
		$guard = $this->guard(['success' => true, 'suggestions' => [['accountId' => 'a-1']], 'unmatched' => [], 'skipped' => 2]);

		$this->assertTrue($guard->requireEveryAccountMapped(['id' => 'adm-1']));
		$this->assertTrue($guard->requireEveryAccountMapped(['@self' => ['id' => 'adm-1']]));
	}

	public function testTheMoveIsRefusedWhileAnAccountHasNoCodeAndNoProposal(): void {
		$guard = $this->guard(['success' => true, 'suggestions' => [['accountId' => 'a-1']], 'unmatched' => ['9999'], 'skipped' => 0]);

		$this->assertFalse($guard->requireEveryAccountMapped(['id' => 'adm-1']));
	}

	public function testTheMoveIsRefusedWhenTheAccountsCannotBeRead(): void {
		$guard = $this->guard(['success' => false, 'suggestions' => [], 'unmatched' => [], 'skipped' => 0, 'message' => 'register down']);

		$this->assertFalse($guard->requireEveryAccountMapped(['id' => 'adm-1']));
	}

	public function testAnAdministrationWithoutAnIdIsRefused(): void {
		$guard = $this->guard(['success' => true, 'suggestions' => [], 'unmatched' => [], 'skipped' => 0]);

		$this->assertFalse($guard->requireEveryAccountMapped(['name' => 'no id']));
	}
}
