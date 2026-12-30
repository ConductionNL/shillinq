<?php

/**
 * Contact cache of the pipelinq customer bridge.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The read-through contact cache and the fallbacks of a failed contact lookup, split out of the adapter.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Pipelinq
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Pipelinq;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Exception\PipelinqTransportException;
use OCA\Shillinq\Kernel\Model\PipelinqContact;
use OCP\ICache;
use Psr\Log\LoggerInterface;

/**
 * The read-through contact cache and the fallbacks of a failed contact lookup, split out of the adapter.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
 */
class PipelinqContactCache {
	/**
	 * Constructor.
	 *
	 * @param ICache                            $cache   The cache layer.
	 * @param LoggerInterface                   $logger  PSR logger.
	 * @param CustomerBridgeMetricsService|null $metrics Optional metrics aggregator.
	 */
	public function __construct(
		private readonly ICache $cache,
		private readonly LoggerInterface $logger,
		private readonly ?CustomerBridgeMetricsService $metrics = null,
	) {
	}//end __construct()

	/**
	 * Log and count a cache hit, then serve the cached Contact.
	 *
	 * @param string          $id      The trimmed external id.
	 * @param PipelinqContact $contact The cached Contact.
	 *
	 * @return PipelinqContact
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function serveCachedContact(string $id, PipelinqContact $contact): PipelinqContact {
		$this->logger->debug(
			'pipelinq contact cache hit',
			[
				'app' => AppIdentity::APP_ID,
				'externalId' => $id,
			]
		);
		$this->metrics?->recordContactSuccess(fromCache: true);
		return $contact;

	}//end serveCachedContact()

	/**
	 * Build the Contact from a fetched payload, cache it and count the success.
	 *
	 * @param string               $id      The trimmed external id.
	 * @param array<string, mixed> $payload The decoded pipelinq response body.
	 *
	 * @return PipelinqContact
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function storeFetchedContact(string $id, array $payload): PipelinqContact {
		$contact = PipelinqContact::fromApiPayload(externalId: $id, payload: $payload);
		$this->writeCachedContact(key: PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . $id, contact: $contact);
		$this->metrics?->recordContactSuccess(fromCache: false);

		return $contact;

	}//end storeFetchedContact()

	/**
	 * Log, cache and count a not-found Contact.
	 *
	 * @param string $id The trimmed external id.
	 *
	 * @return PipelinqContact The fallback DTO.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function cacheNotFoundContact(string $id): PipelinqContact {
		$this->logger->debug(
			'pipelinq contact not found',
			[
				'app' => AppIdentity::APP_ID,
				'externalId' => $id,
			]
		);
		$contact = PipelinqContact::notFound(externalId: $id);
		$this->writeCachedContact(key: PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . $id, contact: $contact);
		$this->metrics?->recordContactFallback(reason: 'not_found');
		return $contact;

	}//end cacheNotFoundContact()

	/**
	 * Log and count a malformed Contact response; return the fallback DTO.
	 *
	 * @param string                     $id    The trimmed external id.
	 * @param PipelinqTransportException $error The failure wrapping a JsonException.
	 *
	 * @return PipelinqContact The fallback DTO.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function malformedContactFallback(string $id, PipelinqTransportException $error): PipelinqContact {
		$this->logger->warning(
			'pipelinq contact response malformed',
			[
				'app' => AppIdentity::APP_ID,
				'externalId' => $id,
				'status' => $error->statusCode(),
				'reason' => $error->getPrevious()?->getMessage(),
			]
		);
		$this->metrics?->recordContactFallback(reason: 'malformed');
		return PipelinqContact::notFound(externalId: $id);

	}//end malformedContactFallback()

	/**
	 * Serve a still-valid cached Contact while pipelinq is unavailable.
	 *
	 * @param string                     $id    The trimmed external id.
	 * @param PipelinqTransportException $error The unavailability failure.
	 *
	 * @return PipelinqContact The cached Contact.
	 *
	 * @throws PipelinqTransportException When no cache entry can be served.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function serveStaleContact(string $id, PipelinqTransportException $error): PipelinqContact {
		$stale = $this->readCachedContact(key: PipelinqContactAdapter::CONTACT_CACHE_KEY_PREFIX . $id);
		if ($stale === null) {
			throw $error;
		}

		$this->logger->warning(
			'pipelinq unavailable; serving cached contact',
			[
				'app' => AppIdentity::APP_ID,
				'externalId' => $id,
				'status' => $error->statusCode(),
			]
		);
		$this->metrics?->recordContactStaleServed();
		return $stale;

	}//end serveStaleContact()

	/**
	 * Read a cached Contact entry by key.
	 *
	 * Returns `null` on miss or when the cached value cannot be decoded
	 * (treated as a miss so the caller refreshes from pipelinq).
	 *
	 * @param string $key Full cache key, including the prefix.
	 *
	 * @return PipelinqContact|null
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function readCachedContact(string $key): ?PipelinqContact {
		$raw = $this->cache->get($key);
		if (is_string($raw) === false || $raw === '') {
			return null;
		}

		try {
			$decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return null;
		}

		if (is_array($decoded) === false) {
			return null;
		}

		return PipelinqContact::fromArray(data: $decoded);
	}//end readCachedContact()

	/**
	 * Persist a Contact in the cache with the configured TTL.
	 *
	 * Serialised as JSON because {@see ICache::set()} is documented to
	 * accept arbitrary "mixed" but the concrete distributed backends
	 * (APCu / Redis / Memcached) only round-trip scalars reliably.
	 *
	 * @param string $key Full cache key, including the prefix.
	 * @param PipelinqContact $contact Contact DTO to persist.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/tasks.md
	 */
	public function writeCachedContact(string $key, PipelinqContact $contact): void {
		try {
			$encoded = json_encode($contact->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
		} catch (\JsonException $e) {
			$this->logger->warning(
				'pipelinq contact cache write skipped — encode failed',
				[
					'app' => AppIdentity::APP_ID,
					'reason' => $e->getMessage(),
				]
			);
			return;
		}

		$this->cache->set($key, $encoded, PipelinqContactAdapter::CONTACT_CACHE_TTL_SECONDS);

	}//end writeCachedContact()
}//end class
