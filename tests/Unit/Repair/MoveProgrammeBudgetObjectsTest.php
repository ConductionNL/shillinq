<?php

/**
 * Tests for MoveProgrammeBudgetObjects.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Budget\BbvParagraphType;
use OCA\Shillinq\Repair\MoveProgrammeBudgetObjects;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Stored programme budget objects move from the Dutch schemas to the English ones.
 */
class MoveProgrammeBudgetObjectsTest extends TestCase {

	/**
	 * Build the step over a store and collect its info messages.
	 *
	 * @param InMemoryObjectServiceStub $store    The store.
	 * @param array<int,string>         $messages Collected messages, filled in place.
	 *
	 * @return array{0: MoveProgrammeBudgetObjects, 1: IOutput}
	 */
	private function step(InMemoryObjectServiceStub $store, array &$messages): array {
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		return [new MoveProgrammeBudgetObjects($store, $settings, $this->createMock(LoggerInterface::class)), $output];
	}//end step()

	/**
	 * Every object of a schema, read back from the store.
	 *
	 * @param InMemoryObjectServiceStub $store  The store.
	 * @param string                    $schema The schema slug.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(InMemoryObjectServiceStub $store, string $schema): array {
		$out = [];
		foreach ($store->setRegister('shillinq')->setSchema($schema)->findAll(['limit' => 1000]) as $row) {
			$out[] = is_array($row) === true ? $row : $row->jsonSerialize();
		}

		return $out;
	}//end rows()

	/**
	 * Each schema's objects move once, with the new field names; a rerun moves nothing.
	 *
	 * @return void
	 */
	public function testStoredObjectsMoveOnceWithTheNewFieldNames(): void {
		$store = new InMemoryObjectServiceStub(
			[
				'Begrotingswijziging' => [
					['id' => 'bw-1', 'administrationId' => 'adm-1', 'number' => 'BW-2026-01', 'reason' => 'Extra handhaving', 'councilResolutionNumber' => 'RB-12', 'councilResolutionDate' => '2026-03-01', 'effectievedatum' => '2026-04-01', 'status' => 'verwerkt', 'programme' => 'P1', 'taskField' => '1.1', 'amountChangeCents' => 500000],
					['id' => 'bw-2', 'administrationId' => 'adm-1', 'budgetId' => 'b-1', 'changeNumber' => 'BW-2026-02', 'description' => 'Fragment shape', 'movements' => [['taskFieldCode' => '2.1']], 'status' => 'draft'],
				],
				'Paragraaf' => [
					['id' => 'p-1', 'administrationId' => 'adm-1', 'financialYear' => 2026, 'type' => 'Resilience', 'content' => 'Ratio boven 1', 'weerstandsratio' => 1.4, 'complete' => true],
					['id' => 'p-2', 'administrationId' => 'adm-1', 'budgetId' => 'b-1', 'type' => 'grondbeleid', 'narrative' => 'Actief grondbeleid'],
				],
				'Reserve' => [
					['id' => 'r-1', 'administrationId' => 'adm-1', 'name' => 'Algemene reserve', 'openingBalance' => 100],
					['id' => 'r-2', 'administrationId' => 'adm-1', 'budgetId' => 'b-1', 'name' => 'Reserve sociaal domein', 'openingBalance' => 50],
				],
				'Voorziening' => [
					['id' => 'v-1', 'administrationId' => 'adm-1', 'budgetId' => 'b-1', 'name' => 'Onderhoud wegen', 'basis' => 'beheerplan'],
				],
				'BudgetReserve' => [
					['id' => 'br-1', 'administrationId' => 'adm-1', 'budgetId' => 'b-1', 'name' => 'Reserve sociaal domein', 'openingBalance' => 50],
				],
			]
		);
		$messages = [];
		[$step, $output] = $this->step($store, $messages);
		$step->run($output);
		$step->run($output);

		$this->assertSame(
			[
				'Shillinq: 2 Begrotingswijziging object(s) moved to BudgetAmendment.',
				'Shillinq: 2 Paragraaf object(s) moved to BudgetParagraph.',
				'Shillinq: 0 Reserve object(s) moved to BudgetReserve.',
				'Shillinq: 1 Voorziening object(s) moved to BudgetProvision.',
				'Shillinq: 0 Begrotingswijziging object(s) moved to BudgetAmendment.',
				'Shillinq: 0 Paragraaf object(s) moved to BudgetParagraph.',
				'Shillinq: 0 Reserve object(s) moved to BudgetReserve.',
				'Shillinq: 0 Voorziening object(s) moved to BudgetProvision.',
			],
			$messages
		);

		$amendments = array_column($this->rows($store, 'BudgetAmendment'), null, 'changeNumber');
		$legacy = $amendments['BW-2026-01'];
		$this->assertSame('Extra handhaving', $legacy['description']);
		$this->assertSame('RB-12', $legacy['councilResolution']);
		$this->assertSame('2026-03-01', $legacy['determinationDate']);
		$this->assertSame('2026-04-01', $legacy['effectiveFrom']);
		$this->assertSame('determined', $legacy['status']);
		$this->assertSame([['programme' => 'P1', 'taskField' => '1.1', 'amountChangeCents' => 500000]], $legacy['movements']);
		$this->assertArrayNotHasKey('number', $legacy);
		$this->assertArrayNotHasKey('programme', $legacy);
		$this->assertSame([['taskFieldCode' => '2.1']], $amendments['BW-2026-02']['movements']);

		$paragraphs = array_column($this->rows($store, 'BudgetParagraph'), null, 'type');
		$this->assertSame(['resilience', 'land-policy'], array_keys($paragraphs));
		$this->assertSame('Ratio boven 1', $paragraphs['resilience']['narrative']);
		$this->assertSame(1.4, $paragraphs['resilience']['resilienceRatio']);
		$this->assertArrayNotHasKey('content', $paragraphs['resilience']);
		$this->assertArrayNotHasKey('weerstandsratio', $paragraphs['resilience']);

		// The standing reserve stays; the per-budget one was already there.
		$this->assertCount(1, $this->rows($store, 'BudgetReserve'));
		$this->assertCount(2, $this->rows($store, 'Reserve'));
		$this->assertSame('beheerplan', $this->rows($store, 'BudgetProvision')[0]['basis']);
	}//end testStoredObjectsMoveOnceWithTheNewFieldNames()

	/**
	 * Every old paragraph type maps onto the English list the guards check.
	 *
	 * @return void
	 */
	public function testEveryOldParagraphTypeMapsOntoTheRequiredList(): void {
		$targets = array_values(array_unique(MoveProgrammeBudgetObjects::PARAGRAPH_TYPES));
		sort($targets);
		$required = BbvParagraphType::REQUIRED;
		sort($required);

		$this->assertSame($required, $targets);
		$this->assertCount(14, MoveProgrammeBudgetObjects::PARAGRAPH_TYPES);
	}//end testEveryOldParagraphTypeMapsOntoTheRequiredList()

	/**
	 * A row of a schema the step does not know is not moved.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaMapsToNothing(): void {
		$this->assertNull(MoveProgrammeBudgetObjects::map('Taakveld', ['code' => '1.1']));
		$this->assertSame('a|b|', MoveProgrammeBudgetObjects::naturalKey(['x' => 'a', 'y' => ' b '], ['x', 'y', 'z']));
	}//end testAnUnknownSchemaMapsToNothing()

	/**
	 * A failing schema is reported and the others still run.
	 *
	 * @return void
	 */
	public function testAFailureIsReportedAndDoesNotStopTheStep(): void {
		$store = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnSelf();
		$store->method('findAll')->willThrowException(new \RuntimeException('no table'));
		$settings = $this->createMock(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(4))->method('warning');

		(new MoveProgrammeBudgetObjects($store, $settings, $this->createMock(LoggerInterface::class)))->run($output);
		$this->assertSame('Shillinq: move stored programme budget objects to their English schemas', (new MoveProgrammeBudgetObjects($store, $settings, $this->createMock(LoggerInterface::class)))->getName());
	}//end testAFailureIsReportedAndDoesNotStopTheStep()
}//end class
