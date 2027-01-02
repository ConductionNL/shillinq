<?php

/**
 * The Conduction example set's contract CON-2026-112 belongs to its client, has an owner,
 * is activated and is linked from the client's ticket.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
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

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped conduction example-set fragment from disk.
 */
class ConductionContractExampleSetTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/example-sets/conduction.json';

	/**
	 * The decoded fragment.
	 *
	 * @return array<string, mixed> The fragment
	 */
	private static function fragment(): array {
		self::assertFileExists(filename: self::FRAGMENT);
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		self::assertIsArray(actual: $fragment);

		return $fragment;
	}//end fragment()

	/**
	 * The contract names the client by its contacts uid and has an owner.
	 *
	 * @return void
	 */
	public function testTheContractNamesItsClientByUidAndHasAnOwner(): void {
		$contract = null;
		foreach (self::fragment()['objects'] as $object) {
			if ($object['key'] === 'cd-contract-veldhuis') {
				$contract = $object['data'];
			}
		}

		self::assertIsArray(actual: $contract);
		self::assertSame(expected: '{{cast:veldhuis.contactsUid}}', actual: $contract['counterpartyReference']);
		self::assertSame(expected: '{{cast:noor.uid}}', actual: $contract['contractOwner']);
		self::assertSame(expected: 'outbound', actual: $contract['direction']);
	}//end testTheContractNamesItsClientByUidAndHasAnOwner()

	/**
	 * The contract is activated and the ticket links to it.
	 *
	 * @return void
	 */
	public function testTheContractIsActivatedAndTheTicketLinksToIt(): void {
		$changes = [];
		foreach (self::fragment()['changes'] as $change) {
			$changes[$change['key']] = $change;
		}

		$activate = $changes['cd-contract-veldhuis-active'];
		self::assertSame(expected: 'Contract', actual: $activate['schema']);
		self::assertSame(expected: ['contractNumber' => 'CON-2026-112'], actual: $activate['where']);
		self::assertSame(expected: ['status' => 'active'], actual: $activate['set']);

		$link = $changes['cd-ticket-0880-contract'];
		self::assertSame(expected: 'pipelinq', actual: $link['register']);
		self::assertSame(expected: ['reference' => 'T-2026-0880'], actual: $link['where']);
		self::assertTrue(condition: $link['optional']);
		self::assertSame(expected: ['contract' => '{{object:cd-contract-veldhuis.id}}'], actual: $link['set']);
	}//end testTheContractIsActivatedAndTheTicketLinksToIt()
}//end class
