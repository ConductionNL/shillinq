<?php

/**
 * Tests for MoveBudgetLines.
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Repair\MoveBudgetLines;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Budget lines saved before the English schemas move to them, once.
 */
#[CoversClass(\OCA\Shillinq\Repair\MoveBudgetLines::class)]
#[UsesTrait(\OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
class MoveBudgetLinesTest extends TestCase {

	/**
	 * Objects per schema, keyed by id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * The schema the fake service is set to.
	 *
	 * @var string
	 */
	private string $schema = '';

	/**
	 * The output.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput&MockObject $output;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = [
			'Programma' => [],
			'Taakveld' => [],
			'Voorziening' => [],
			'Reserve' => [],
			'Paragraaf' => [],
			'BudgetProgramme' => [],
			'BudgetTaskField' => [],
			'BudgetProvision' => [],
			'BudgetReserve' => [],
			'BudgetParagraph' => [],
		];
		$this->output = $this->createMock(IOutput::class);
	}//end setUp()

	/**
	 * The step over an in-memory object service.
	 *
	 * @return MoveBudgetLines
	 */
	private function step(): MoveBudgetLines {
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturn($service);
		$service->method('setSchema')->willReturnCallback(function (string|int $schema) use ($service) {
			$this->schema = (string)$schema;
			return $service;
		});
		$service->method('findAll')->willReturnCallback(function (array $config): array {
			return array_slice(array_values($this->store[$this->schema]), (int)$config['offset'], (int)$config['limit']);
		});
		$service->method('find')->willReturnCallback(function (int|string $id): ?ObjectEntityInterface {
			$object = ($this->store[$this->schema][(string)$id] ?? null);
			if ($object === null) {
				return null;
			}

			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn($object);
			return $entity;
		});
		$service->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
			$this->store[$options->target->schema][(string)$options->uuid] = ['id' => $options->uuid] + $object;
			return $this->createMock(ObjectEntityInterface::class);
		});
		$service->method('deleteObject')->willReturnCallback(function (ObjectDeletion $deletion): bool {
			unset($this->store[$this->schema][$deletion->uuid]);
			return true;
		});

		return new MoveBudgetLines(
			location: $location,
			objectService: $service,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end step()

	/**
	 * A budget line moves with its values and id; a reference record stays.
	 *
	 * @return void
	 */
	public function testBudgetLinesMoveAndReferenceRecordsStay(): void {
		$this->store['Programma'] = [
			'p1' => ['id' => 'p1', 'budgetId' => 'b1', 'name' => 'Sport'],
			'p2' => ['id' => 'p2', 'name' => 'Reference programme'],
		];
		$this->store['Taakveld'] = [
			't1' => ['id' => 't1', 'budgetId' => 'b1', 'taakveldCode' => '5.1'],
		];

		$this->step()->run($this->output);

		self::assertSame(['id' => 'p1', 'budgetId' => 'b1', 'name' => 'Sport'], $this->store['BudgetProgramme']['p1']);
		self::assertSame('5.1', $this->store['BudgetTaskField']['t1']['taakveldCode']);
		self::assertSame(['p2'], array_keys($this->store['Programma']), 'the reference record is neither copied nor removed');
		self::assertSame([], $this->store['Taakveld']);
		self::assertSame(['p1'], array_keys($this->store['BudgetProgramme']));
	}//end testBudgetLinesMoveAndReferenceRecordsStay()

	/**
	 * A provision saved as a budget line moves to BudgetProvision; a standing provision stays.
	 *
	 * @return void
	 */
	public function testABudgetProvisionMovesAndAStandingProvisionStays(): void {
		$this->store['Voorziening'] = [
			'v1' => ['id' => 'v1', 'budgetId' => 'b1', 'name' => 'Onderhoud gebouwen', 'basis' => 'c', 'closingBalance' => 1250.5],
			'v2' => ['id' => 'v2', 'name' => 'Wachtgelden', 'bbvArticle44Category' => 'a'],
		];

		$this->step()->run($this->output);

		self::assertSame(
			expected: ['id' => 'v1', 'budgetId' => 'b1', 'name' => 'Onderhoud gebouwen', 'basis' => 'c', 'closingBalance' => 1250.5],
			actual: $this->store['BudgetProvision']['v1']
		);
		self::assertSame(expected: ['v1'], actual: array_keys(array: $this->store['BudgetProvision']));
		self::assertSame(
			expected: ['v2'],
			actual: array_keys(array: $this->store['Voorziening']),
			message: 'the standing provision is neither copied nor removed'
		);
	}//end testABudgetProvisionMovesAndAStandingProvisionStays()

	/**
	 * A reserve saved as a budget line moves to BudgetReserve; a standing reserve stays.
	 *
	 * @return void
	 */
	public function testABudgetReserveMovesAndAStandingReserveStays(): void {
		$this->store['Reserve'] = [
			'r1' => ['id' => 'r1', 'budgetId' => 'b1', 'type' => 'bestemmingsreserve', 'name' => 'Sportpark', 'closingBalance' => 800.0],
			'r2' => ['id' => 'r2', 'name' => 'Algemene reserve', 'kind' => 'algemeen', 'plafondCents' => 500000],
		];

		$this->step()->run($this->output);

		self::assertSame(
			expected: ['id' => 'r1', 'budgetId' => 'b1', 'type' => 'bestemmingsreserve', 'name' => 'Sportpark', 'closingBalance' => 800.0],
			actual: $this->store['BudgetReserve']['r1']
		);
		self::assertSame(expected: ['r1'], actual: array_keys(array: $this->store['BudgetReserve']));
		self::assertSame(
			expected: ['r2'],
			actual: array_keys(array: $this->store['Reserve']),
			message: 'the standing reserve is neither copied nor removed'
		);
	}//end testABudgetReserveMovesAndAStandingReserveStays()

	/**
	 * A paragraph saved with a budget moves to BudgetParagraph; an annual paragraph stays.
	 *
	 * @return void
	 */
	public function testABudgetParagraphMovesAndAnAnnualParagraphStays(): void {
		$this->store['Paragraaf'] = [
			'g1' => ['id' => 'g1', 'budgetId' => 'b1', 'type' => 'financiering', 'keyFigures' => ['netDebt' => 12]],
			'g2' => ['id' => 'g2', 'type' => 'Financing', 'financialYear' => 2026],
		];

		$this->step()->run($this->output);

		self::assertSame(
			expected: ['id' => 'g1', 'budgetId' => 'b1', 'type' => 'financiering', 'keyFigures' => ['netDebt' => 12]],
			actual: $this->store['BudgetParagraph']['g1']
		);
		self::assertSame(
			expected: ['g2'],
			actual: array_keys(array: $this->store['Paragraaf']),
			message: 'the annual paragraph is neither copied nor removed'
		);
	}//end testABudgetParagraphMovesAndAnAnnualParagraphStays()

	/**
	 * A provision saved with both field sets is copied to BudgetProvision and also kept.
	 *
	 * @return void
	 */
	public function testAProvisionWithBothFieldSetsIsCopiedAndKept(): void {
		$both = ['id' => 'v3', 'budgetId' => 'b1', 'name' => 'Pensioenen', 'basis' => 'a', 'bbvArticle44Category' => 'a'];
		$this->store['Voorziening'] = ['v3' => $both];

		$messages = [];
		$this->output->method('info')->willReturnCallback(callback: static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->step()->run($this->output);
		$this->step()->run($this->output);

		$copies = $this->store['BudgetProvision'];
		self::assertCount(expectedCount: 1, haystack: $copies, message: 'the second run adds no copy');
		$copyId = (string)array_key_first(array: $copies);
		self::assertNotSame(expected: 'v3', actual: $copyId, message: 'the copy has an id of its own');
		self::assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $copyId);
		self::assertSame(expected: ['id' => $copyId] + array_diff_key($both, ['id' => true]), actual: $copies[$copyId]);
		self::assertSame(expected: $both, actual: $this->store['Voorziening']['v3'], message: 'the standing provision is kept');
		self::assertSame(
			expected: [
				'Shillinq: 1 budget line(s) moved to the English budget schemas.',
				'Shillinq: 0 budget line(s) moved to the English budget schemas.',
			],
			actual: $messages
		);
	}//end testAProvisionWithBothFieldSetsIsCopiedAndKept()

	/**
	 * A reserve saved with both field sets is copied to BudgetReserve and also kept.
	 *
	 * @return void
	 */
	public function testAReserveWithBothFieldSetsIsCopiedAndKept(): void {
		$both = ['id' => 'r3', 'budgetId' => 'b1', 'type' => 'algemene-reserve', 'name' => 'Algemeen', 'kind' => 'algemeen'];
		$this->store['Reserve'] = ['r3' => $both];

		$this->step()->run($this->output);
		$this->step()->run($this->output);

		$copies = $this->store['BudgetReserve'];
		self::assertCount(expectedCount: 1, haystack: $copies, message: 'the second run adds no copy');
		self::assertNotSame(expected: 'r3', actual: (string)array_key_first(array: $copies), message: 'the copy has an id of its own');
		self::assertSame(expected: array_diff_key($both, ['id' => true]), actual: array_diff_key(reset($copies), ['id' => true]));
		self::assertSame(expected: $both, actual: $this->store['Reserve']['r3'], message: 'the standing reserve is kept');
	}//end testAReserveWithBothFieldSetsIsCopiedAndKept()

	/**
	 * A copy an earlier version of the step saved under the original id is not copied again.
	 *
	 * @return void
	 */
	public function testACopyUnderTheOriginalIdIsNotCopiedAgain(): void {
		$both = ['id' => 'v4', 'budgetId' => 'b1', 'name' => 'Groot onderhoud', 'basis' => 'b', 'bbvArticle44Category' => 'b'];
		$this->store['Voorziening'] = ['v4' => $both];
		$this->store['BudgetProvision'] = ['v4' => $both];

		$this->step()->run($this->output);

		self::assertSame(expected: ['v4'], actual: array_keys(array: $this->store['BudgetProvision']));
		self::assertSame(expected: $both, actual: $this->store['Voorziening']['v4'], message: 'the standing provision is kept');
	}//end testACopyUnderTheOriginalIdIsNotCopiedAgain()

	/**
	 * A paragraph saved with both field sets is copied to BudgetParagraph and also kept.
	 *
	 * @return void
	 */
	public function testAParagraphWithBothFieldSetsIsCopiedAndKept(): void {
		$both = ['id' => 'g3', 'budgetId' => 'b1', 'type' => 'Financing', 'keyFigures' => [], 'financialYear' => 2026];
		$this->store['Paragraaf'] = ['g3' => $both];

		$this->step()->run($this->output);
		$this->step()->run($this->output);

		$copies = $this->store['BudgetParagraph'];
		self::assertCount(expectedCount: 1, haystack: $copies, message: 'the second run adds no copy');
		self::assertNotSame(expected: 'g3', actual: (string)array_key_first(array: $copies), message: 'the copy has an id of its own');
		self::assertSame(expected: array_diff_key($both, ['id' => true]), actual: array_diff_key(reset($copies), ['id' => true]));
		self::assertSame(expected: $both, actual: $this->store['Paragraaf']['g3'], message: 'the annual paragraph is kept');
	}//end testAParagraphWithBothFieldSetsIsCopiedAndKept()

	/**
	 * A second run creates no duplicates.
	 *
	 * @return void
	 */
	public function testRunningTwiceChangesNothing(): void {
		$this->store['Programma'] = ['p1' => ['id' => 'p1', 'budgetId' => 'b1', 'name' => 'Sport']];
		$step = $this->step();

		$step->run($this->output);
		$after = $this->store;
		$step->run($this->output);

		self::assertSame($after, $this->store);
	}//end testRunningTwiceChangesNothing()

	/**
	 * A line already copied by an interrupted run is not saved again, only its original removed.
	 *
	 * @return void
	 */
	public function testAnInterruptedRunIsCompleted(): void {
		$this->store['Taakveld'] = ['t1' => ['id' => 't1', 'budgetId' => 'b1', 'taakveldCode' => 'old']];
		$this->store['BudgetTaskField'] = ['t1' => ['id' => 't1', 'budgetId' => 'b1', 'taakveldCode' => 'kept']];

		$this->step()->run($this->output);

		self::assertSame('kept', $this->store['BudgetTaskField']['t1']['taakveldCode']);
		self::assertSame([], $this->store['Taakveld']);
	}//end testAnInterruptedRunIsCompleted()

	/**
	 * A failure is reported as a warning and does not stop the upgrade.
	 *
	 * @return void
	 */
	public function testAFailureWarnsInsteadOfThrowing(): void {
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willThrowException(new RuntimeException('no register'));
		$step = new MoveBudgetLines(
			location: $location,
			objectService: $this->createMock(ObjectServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);
		$this->output->expects(self::once())->method('warning')->with(self::stringContains('no register'));

		$step->run($this->output);
	}//end testAFailureWarnsInsteadOfThrowing()
}//end class
