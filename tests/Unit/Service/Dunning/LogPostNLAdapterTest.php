<?php

/**
 * Unit tests for LogPostNLAdapter.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Dunning
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-credit-control-dunning/tasks.md#task-21
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Dunning;

use OCA\Shillinq\Service\Dunning\LogPostNLAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the log-backed PostNL registered-letter adapter.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LogPostNLAdapterTest extends TestCase {

	/**
	 * Logger stub.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the logger mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createStub(LoggerInterface::class);
	}//end setUp()

	/**
	 * A send answers DELIVERED on the registered post channel with a tracking url for its barcode.
	 *
	 * @return void
	 */
	public function testSendAnswersDeliveredWithTrackingUrl(): void {
		$result = (new LogPostNLAdapter($this->logger))->sendRegisteredLetter(['recipientAdres' => 'Straat 1']);

		$this->assertSame('REGISTERED_POST', $result->channel);
		$this->assertSame('DELIVERED', $result->deliveryStatus);
		$this->assertMatchesRegularExpression('/^postnl-log-[0-9a-f]{16}$/', (string)$result->providerMessageId);
		$this->assertMatchesRegularExpression('/^3S\d{13,}$/', $result->extras['barcode']);
		$this->assertSame('https://postnl.nl/tracktrace/' . $result->extras['barcode'], $result->extras['trackingUrl']);
	}//end testSendAnswersDeliveredWithTrackingUrl()

	/**
	 * The log line carries the barcode and the payload without the letter bytes.
	 *
	 * @return void
	 */
	public function testLogLeavesOutTheLetterBytes(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->willReturnCallback(
				function (string $message, array $context) use (&$logged): void {
					$logged = $context;
				}
			);

		$result = (new LogPostNLAdapter($logger))->sendRegisteredLetter(
			['recipientAdres' => 'Straat 1', 'letterPdfRef' => 'file-7', 'letterPdfBytes' => 'PDFDATA']
		);

		$this->assertSame($result->extras['barcode'], $logged['barcode']);
		$this->assertSame(['recipientAdres' => 'Straat 1', 'letterPdfRef' => 'file-7'], $logged['payload']);
	}//end testLogLeavesOutTheLetterBytes()

	/**
	 * Two sends get different barcodes and message ids.
	 *
	 * @return void
	 */
	public function testEachSendGetsItsOwnIdentifiers(): void {
		$adapter = new LogPostNLAdapter($this->logger);
		$first = $adapter->sendRegisteredLetter([]);
		$second = $adapter->sendRegisteredLetter([]);

		$this->assertNotSame($first->providerMessageId, $second->providerMessageId);
		$this->assertNotSame($first->extras['barcode'], $second->extras['barcode']);
	}//end testEachSendGetsItsOwnIdentifiers()
}//end class
