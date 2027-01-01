<?php

/**
 * Scenario tests for the bookkeeping-year-end-close spec.
 *
 * Each test reads the FiscalYear lifecycle the app ships and asserts the THEN of
 * one spec scenario that the declaration itself decides. The journals the close
 * emits are written by OpenRegister's lifecycle engine, so the scenarios about
 * their lines stay with the engine's own suite.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-year-end-close/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\FiscalYearGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * One test per bookkeeping-year-end-close scenario the FiscalYear lifecycle decides.
 */
final class BookkeepingYearEndCloseScenariosTest extends TestCase {

	/**
	 * The FiscalYear lifecycle as the register declares it.
	 *
	 * @return array<string,mixed>
	 */
	private function lifecycle(): array {
		return RegisterSchema::schema(slug: 'FiscalYear')['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * Scenario: A non-admin role cannot reopen a closed year.
	 *
	 * The only way out of closed is the reopen transition, it needs the admin
	 * role and a reason, so a bookkeeper's attempt fails and the year stays closed.
	 *
	 * @return void
	 */
	public function testANonAdminRoleCannotReopenAClosedYear(): void {
		$transitions = $this->lifecycle()['transitions'];

		$fromClosed = static fn (array $transition): bool => in_array('closed', (array)$transition['from'], true);
		$leavingClosed = array_keys(array_filter($transitions, $fromClosed));
		self::assertSame(['reopen'], $leavingClosed);

		self::assertSame('closed', $transitions['reopen']['from']);
		self::assertSame('reopened', $transitions['reopen']['to']);
		self::assertSame('admin', $transitions['reopen']['requiresRole']);
		self::assertSame('reopenReason', $transitions['reopen']['requires']);
	}//end testANonAdminRoleCannotReopenAClosedYear()

	/**
	 * Scenario: The detail page hides the reopen action from non-admins.
	 *
	 * The page draws its actions from the lifecycle, and the reopen action
	 * carries the admin role, so a bookkeeper is not offered it; the close
	 * action carries no role restriction beyond its guard.
	 *
	 * @return void
	 */
	public function testTheDetailPageHidesTheReopenActionFromNonAdmins(): void {
		$transitions = $this->lifecycle()['transitions'];

		self::assertSame('Reopen fiscal year', $transitions['reopen']['label']);
		self::assertSame('admin', $transitions['reopen']['requiresRole']);
		self::assertArrayNotHasKey('requiresRole', $transitions['beginClose']);
		self::assertSame('open', $transitions['beginClose']['from']);
	}//end testTheDetailPageHidesTheReopenActionFromNonAdmins()

	/**
	 * Scenario: The detail page surfaces the close action when allowed.
	 *
	 * The page draws its actions from the lifecycle. The close action is offered
	 * on an open year, carries no role restriction, and is held back only by the
	 * guard that every period of the year is closed. The register names that
	 * action "Begin year-end close", not "Close fiscal year" as the spec says.
	 *
	 * @return void
	 */
	public function testTheDetailPageOffersTheCloseActionOnAnOpenYearBehindThePeriodGuard(): void {
		$begin = $this->lifecycle()['transitions']['beginClose'];

		self::assertSame('open', $begin['from']);
		self::assertSame('Begin year-end close', $begin['label']);
		self::assertArrayNotHasKey('requiresRole', $begin);
		self::assertSame('OCA\Shillinq\Lifecycle\FiscalYearGuard::requireAllPeriodsClosedForYear', $begin['requires']);

		self::assertTrue(method_exists(FiscalYearGuard::class, 'requireAllPeriodsClosedForYear'));
	}//end testTheDetailPageOffersTheCloseActionOnAnOpenYearBehindThePeriodGuard()

	/**
	 * Scenario: A profitable year credits retained earnings (the pointer half).
	 *
	 * Starting the close moves open to closing and stores the id of the journal
	 * it emitted in closingJournalId.
	 *
	 * @return void
	 */
	public function testStartingTheCloseStoresTheClosingJournalId(): void {
		$begin = $this->lifecycle()['transitions']['beginClose'];

		self::assertSame('open', $begin['from']);
		self::assertSame('closing', $begin['to']);
		self::assertSame(['closingJournalId' => '@created.id'], $begin['sets']);
	}//end testStartingTheCloseStoresTheClosingJournalId()

	/**
	 * Scenario: Opening-balance journal carries only balance-sheet accounts (the declaration half).
	 *
	 * Completing the close moves closing to closed, the year keeps a nullable pointer to the
	 * opening journal, and the transition says it posts balance-sheet accounts only and creates
	 * the next year in state open.
	 *
	 * @return void
	 */
	public function testCompletingTheCloseDeclaresTheOpeningJournalForTheNextYear(): void {
		$close = $this->lifecycle()['transitions']['close'];
		$properties = RegisterSchema::schema(slug: 'FiscalYear')['properties'];

		self::assertSame('closing', $close['from']);
		self::assertSame('closed', $close['to']);
		self::assertStringContainsString('opening-balance JournalEntry for the next FiscalYear', $close['description']);
		self::assertStringContainsString('balance-sheet accounts only', $close['description']);
		self::assertStringContainsString('next FiscalYear record in state open', $close['description']);
		self::assertSame('string', $properties['openingJournalId']['type']);
		self::assertTrue($properties['openingJournalId']['nullable']);
	}//end testCompletingTheCloseDeclaresTheOpeningJournalForTheNextYear()
}//end class
