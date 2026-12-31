<?php

/**
 * A statement parser that throws.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

use OCA\Shillinq\Lifecycle\StatementParser;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Anything a format parser throws is logged with the format and turned into
 * "no lines", so no partial import happens.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\StatementParser::class)]
final class StatementParserFailureTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * An XML loader blowing up gives no lines and one logged error.
	 *
	 * @return void
	 */
	public function testAThrowingParserIsLoggedAndYieldsNothing(): void {
		FunctionShadow::set(
			'simplexml_load_string',
			static function (): never {
				throw new \RuntimeException('libxml exploded');
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			'StatementParser: parse failed',
			['format' => 'camt053', 'exception' => 'libxml exploded']
		);
		$parser = new StatementParser(
			container: $this->createMock(ContainerInterface::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $logger,
		);

		self::assertSame([], $parser->parse('<Document><Ntry/></Document>', 'camt053'));

	}//end testAThrowingParserIsLoggedAndYieldsNothing()
}//end class
