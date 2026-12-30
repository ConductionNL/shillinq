<?php

/**
 * PipelinqContactCacheTest — the cache rules of the Pipelinq contact lookup: hit, store, not found, malformed, stale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Pipelinq
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Pipelinq;

use OCA\Shillinq\Kernel\Exception\PipelinqTransportException;
use OCA\Shillinq\Kernel\Model\PipelinqContact;
use OCA\Shillinq\Service\Pipelinq\PipelinqContactAdapter;
use OCA\Shillinq\Service\Pipelinq\PipelinqContactCache;
use OCP\ICache;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers OCA\Shillinq\Service\Pipelinq\PipelinqContactCache.
 */
final class PipelinqContactCacheTest extends TestCase {

	public function testAWrittenContactReadsBackWithTheSameFields(): void {
		$store = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value, int $ttl=0) use (&$store): bool {
				$store[$key] = ['value' => $value, 'ttl' => $ttl];
				return true;
			}
		);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store): mixed {
			return ($store[$key]['value'] ?? null);
		});
		$records = new PipelinqContactCache($cache, new NullLogger());

		$records->writeCachedContact('k', new PipelinqContact(externalId: 'c-1', legalName: 'Acme', email: 'a@acme.nl', kvkNumber: '123'));

		$this->assertSame(PipelinqContactAdapter::CONTACT_CACHE_TTL_SECONDS, $store['k']['ttl']);
		$this->assertSame(
			['externalId' => 'c-1', 'legalName' => 'Acme', 'email' => 'a@acme.nl', 'phone' => '', 'address' => '', 'kvkNumber' => '123', 'found' => true],
			$records->readCachedContact('k')->toArray()
		);
	}

	public function testNothingOrJunkInTheCacheReadsAsAMiss(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnOnConsecutiveCalls(null, '', 42, 'not json', '"just a string"');
		$records = new PipelinqContactCache($cache, new NullLogger());

		for ($i = 0; $i < 5; $i++) {
			$this->assertNull($records->readCachedContact('k'));
		}
	}

	public function testAFetchedContactIsStoredUnderItsKeyAndReturned(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('set')->with(
			PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . 'c-1',
			$this->stringContains('"legalName":"Acme"'),
			PipelinqContactAdapter::CONTACT_CACHE_TTL_SECONDS
		);
		$records = new PipelinqContactCache($cache, new NullLogger());

		$contact = $records->storeFetchedContact('c-1', ['legalName' => 'Acme']);

		$this->assertTrue($contact->isFound());
		$this->assertSame('Acme', $contact->legalName);
	}

	public function testAContactThatIsNotFoundIsCachedAsNotFound(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('set')->with(
			PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . 'c-9',
			$this->stringContains('"found":false'),
			$this->anything()
		);
		$records = new PipelinqContactCache($cache, new NullLogger());

		$contact = $records->cacheNotFoundContact('c-9');

		$this->assertFalse($contact->isFound());
		$this->assertSame('c-9', $contact->externalId);
	}

	public function testACacheHitIsServedAsIs(): void {
		$records = new PipelinqContactCache($this->createMock(ICache::class), new NullLogger());
		$contact = new PipelinqContact(externalId: 'c-1', legalName: 'Acme');

		$this->assertSame($contact, $records->serveCachedContact('c-1', $contact));
	}

	public function testAMalformedResponseFallsBackToNotFoundWithoutCaching(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->never())->method('set');
		$records = new PipelinqContactCache($cache, new NullLogger());

		$contact = $records->malformedContactFallback('c-1', new PipelinqTransportException('bad body', 200, new \RuntimeException('syntax')));

		$this->assertFalse($contact->isFound());
		$this->assertSame('c-1', $contact->externalId);
	}

	public function testWhenPipelinqIsDownTheCachedContactIsServed(): void {
		$stored = json_encode((new PipelinqContact(externalId: 'c-1', legalName: 'Acme'))->toArray());
		$cache  = $this->createMock(ICache::class);
		$cache->method('get')->with(PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . 'c-1')->willReturn($stored);
		$records = new PipelinqContactCache($cache, new NullLogger());

		$contact = $records->serveStaleContact('c-1', new PipelinqTransportException('down', 503));

		$this->assertSame('Acme', $contact->legalName);
	}

	public function testWhenPipelinqIsDownAndNothingIsCachedTheFailureIsRethrown(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$records = new PipelinqContactCache($cache, new NullLogger());
		$error   = new PipelinqTransportException('down', 503);

		try {
			$records->serveStaleContact('c-1', $error);
			$this->fail('The transport failure must reach the caller.');
		} catch (PipelinqTransportException $thrown) {
			$this->assertSame($error, $thrown);
		}
	}
}
