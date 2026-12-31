<?php

/**
 * Unit tests for the action that writes a direct debit batch's pain.008 file.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Kernel\Contracts\DirectDebitFileServiceInterface;
use OCA\Shillinq\Lifecycle\Action\GenerateDirectDebitFileAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-SDD-012: the batch is written as a validated pain.008 file as it is generated.
 */
#[CoversClass(GenerateDirectDebitFileAction::class)]
final class GenerateDirectDebitFileActionTest extends TestCase {
	/**
	 * A context holding the batch after the transition.
	 *
	 * @param array<string, mixed> $batch The batch.
	 *
	 * @return LifecycleActionContext
	 */
	private function contextFor(array $batch): LifecycleActionContext {
		return new LifecycleActionContext(objectData: $batch, previousData: [], parameters: [], actionName: 'generate-file');
	}//end contextFor()

	/**
	 * The batch goes to the file service and the service's result is what gets saved.
	 *
	 * @return void
	 */
	public function testTheServiceResultIsTheBatchToSave(): void {
		$batch = ['id' => 'batch-1', 'lifecycleState' => 'generated'];
		$written = $batch + ['fileCount' => 3, 'controlSum' => 1210.5, 'file' => '<Document/>'];

		$files = $this->createMock(type: DirectDebitFileServiceInterface::class);
		$files->expects($this->once())->method('generate')->with($batch)->willReturn($written);

		$result = (new GenerateDirectDebitFileAction(files: $files))->execute(context: $this->contextFor(batch: $batch));

		$this->assertSame(expected: $written, actual: $result);
	}//end testTheServiceResultIsTheBatchToSave()

	/**
	 * A file with errors stops the transition: the service's exception is not swallowed.
	 *
	 * @return void
	 */
	public function testFileErrorsStopTheTransition(): void {
		$files = $this->createStub(type: DirectDebitFileServiceInterface::class);
		$files->method('generate')->willThrowException(new RuntimeException('pain.008 has errors'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'pain.008 has errors');

		(new GenerateDirectDebitFileAction(files: $files))->execute(context: $this->contextFor(batch: ['id' => 'batch-2']));
	}//end testFileErrorsStopTheTransition()
}//end class
