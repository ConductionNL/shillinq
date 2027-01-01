<?php

/**
 * Unit tests for the AuditLedger service.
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

use OCA\Shillinq\Service\AuditLedger;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The audit ledger of a supplier invoice: its events in time order, and the summary.
 */
final class AuditLedgerTest extends TestCase {
	private function ledger(): AuditLedger {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no task reader'));

		return new AuditLedger($container, new NullLogger());
	}

	private static function bundle(): array {
		return [
			'invoice' => ['id' => 'inv-1', 'invoiceNumber' => 'F-9', 'supplierId' => 's-1', 'totalInclVat' => '12100', 'peppolReceivedAt' => '2026-03-05T10:00:00Z', 'statusCode' => 'matched'],
			'purchaseOrders' => [[
				'id' => 'po-1',
				'poNumber' => 'PO-1',
				'supplierId' => 's-1',
				'requesterId' => 'alice',
				'createdAt' => '2026-03-01T09:00:00Z',
				'totalAmount' => 100.5,
				'peppolSentAt' => '2026-03-02T09:00:00Z',
				'peppolMessageId' => 'msg-7',
				'approvalChain' => [
					['decision' => 'approved', 'userId' => 'bob', 'decidedAt' => '2026-03-01T12:00:00Z', 'comment' => 'ok'],
					['decision' => 'pending', 'userId' => 'carol'],
					'not-an-entry',
				],
			]],
			'goodsReceiptNotes' => [
				['@self' => ['id' => 'grn-1'], 'receivedAt' => '2026-03-03T08:00:00Z', 'receivedBy' => 'dave', 'grnNumber' => 'G-1', 'photos' => ['a', 'b'], 'statusCode' => 'accepted', 'qualityCheckPassed' => true],
				['id' => 'grn-2', 'statusCode' => 'draft'],
			],
			'threeWayMatches' => [
				['id' => 'm-1', 'createdAt' => '2026-03-05T11:00:00Z', 'matchStatus' => 'matched', 'matchedPoIds' => ['po-1'], 'resolvedAt' => '2026-03-06T08:00:00Z', 'resolvedBy' => 'erin', 'resolutionAction' => 'accept'],
			],
		];
	}

	public function testEventsComeOutInTimeOrderAcrossAllRecords(): void {
		$ledger = $this->ledger()->build(self::bundle());

		$this->assertSame(
			['po_created', 'po_approval_decision', 'po_sent_to_supplier', 'grn_received', 'invoice_received', 'match_evaluated', 'match_resolved'],
			array_values(array_filter(array_column($ledger['events'], 'event'), static fn (string $e): bool => in_array($e, ['grn_lifecycle_state', 'invoice_lifecycle_state'], true) === false))
		);
		$this->assertSame(9, $ledger['summary']['eventCount']);
	}

	public function testEventsAtTheSameTimeAreOrderedByEventName(): void {
		$ledger = $this->ledger()->build(self::bundle());
		$events = array_column($ledger['events'], 'event');

		$received = array_search('invoice_received', $events, true);
		$this->assertSame('invoice_lifecycle_state', $events[$received - 1] ?? null);
	}

	public function testPurchaseOrderCreatedCarriesRequesterAndDetails(): void {
		$events = $this->ledger()->build(self::bundle())['events'];
		$created = $events[0];

		$this->assertSame('po_created', $created['event']);
		$this->assertSame('alice', $created['actor']);
		$this->assertSame('PurchaseOrder', $created['objectType']);
		$this->assertSame('po-1', $created['objectId']);
		$this->assertSame(100.5, $created['details']['totalAmount']);
		$this->assertSame('EUR', $created['details']['currency']);
	}

	public function testOnlyDecidedApprovalEntriesBecomeEvents(): void {
		$events = array_values(array_filter($this->ledger()->build(self::bundle())['events'], static fn (array $e): bool => $e['event'] === 'po_approval_decision'));

		$this->assertCount(1, $events);
		$this->assertSame('bob', $events[0]['actor']);
		$this->assertSame('2026-03-01T12:00:00Z', $events[0]['timestamp']);
		$this->assertSame(['decision' => 'approved', 'comment' => 'ok'], $events[0]['details']);
	}

	public function testPeppolSendIsAnEventFromThePeppolTransmitter(): void {
		$events = array_values(array_filter($this->ledger()->build(self::bundle())['events'], static fn (array $e): bool => $e['event'] === 'po_sent_to_supplier'));

		$this->assertSame('peppol_transmitter', $events[0]['actor']);
		$this->assertSame(['peppolMessageId' => 'msg-7'], $events[0]['details']);
	}

	public function testGoodsReceiptEventsSkipDraftsAndReadTheNestedId(): void {
		$events = array_values(array_filter($this->ledger()->build(self::bundle())['events'], static fn (array $e): bool => $e['objectType'] === 'GoodsReceiptNote'));

		// Same timestamp, so the event name decides the order.
		$this->assertSame(['grn_lifecycle_state', 'grn_received'], array_column($events, 'event'));
		$this->assertSame('grn-1', $events[1]['objectId']);
		$this->assertSame(2, $events[1]['details']['photoCount']);
		$this->assertTrue($events[0]['details']['qualityCheckPassed']);
	}

	public function testInvoiceWithoutPeppolReceiptStillShowsItsState(): void {
		$bundle = self::bundle();
		unset($bundle['invoice']['peppolReceivedAt']);

		$events = array_column($this->ledger()->build($bundle)['events'], 'event');

		$this->assertNotContains('invoice_received', $events);
		$this->assertContains('invoice_lifecycle_state', $events);
	}

	public function testUnresolvedMatchHasNoResolvedEvent(): void {
		$bundle = self::bundle();
		unset($bundle['threeWayMatches'][0]['resolvedAt']);

		$events = array_column($this->ledger()->build($bundle)['events'], 'event');

		$this->assertContains('match_evaluated', $events);
		$this->assertNotContains('match_resolved', $events);
	}

	public function testSummaryNamesTheInvoiceAndItsPurchaseOrders(): void {
		$bundle = self::bundle();
		$bundle['purchaseOrders'][] = ['id' => ' '];

		$summary = $this->ledger()->build($bundle)['summary'];

		$this->assertSame('inv-1', $summary['invoiceId']);
		$this->assertSame('F-9', $summary['invoiceNumber']);
		$this->assertSame(12100, $summary['totalInclVat']);
		$this->assertSame('EUR', $summary['currency']);
		$this->assertSame(['po-1'], $summary['purchaseOrderIds']);
	}

	public function testAnEmptyBundleGivesNoEventsAndABlankSummary(): void {
		$ledger = $this->ledger()->build(['invoice' => [], 'purchaseOrders' => [], 'goodsReceiptNotes' => [], 'threeWayMatches' => []]);

		$this->assertSame([], $ledger['events']);
		$this->assertSame(0, $ledger['summary']['eventCount']);
		$this->assertSame('', $ledger['summary']['invoiceId']);
	}
}//end class
