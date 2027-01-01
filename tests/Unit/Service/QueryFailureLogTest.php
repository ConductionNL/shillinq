<?php

/**
 * Unit tests for QueryFailureLog.
 *
 * QueryFailureLog writes one error line when a read from OpenRegister fails,
 * naming the component that read, the schema it asked for and the error's
 * message. These tests pin that line and its context.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\QueryFailureLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * report() on a failed read.
 */
#[CoversClass(QueryFailureLog::class)]
final class QueryFailureLogTest extends TestCase {

	/**
	 * A failure is one error line that names the component, with the schema
	 * and the error's message as context.
	 *
	 * @return void
	 */
	public function testAFailureIsOneErrorNamingTheComponentSchemaAndMessage(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'ProjectUtilisation: failed to query OpenRegister',
			['schema' => 'TimeEntry', 'exception' => 'Register not found']
		);
		$logger->expects(self::never())->method('warning');

		(new QueryFailureLog(logger: $logger, component: 'ProjectUtilisation'))->report(schema: 'TimeEntry', error: new RuntimeException('Register not found'));
	}//end testAFailureIsOneErrorNamingTheComponentSchemaAndMessage()

	/**
	 * Only the message goes into the context, never the exception object,
	 * so the log line carries no stack trace with object data.
	 *
	 * @return void
	 */
	public function testOnlyTheMessageGoesIntoTheContext(): void {
		$context = null;
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->willReturnCallback(
			static function (string $message, array $logContext) use (&$context): void {
				$context = $logContext;
			}
		);

		(new QueryFailureLog(logger: $logger, component: 'Dunning'))->report(schema: 'Invoice', error: new RuntimeException('boom', 7));

		self::assertSame(['schema' => 'Invoice', 'exception' => 'boom'], $context);
	}//end testOnlyTheMessageGoesIntoTheContext()
}//end class
