<?php

/**
 * In-process HTTP response for the customer-bridge integration tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Integration;

use OCP\Http\Client\IResponse;

/**
 * Minimal in-process {@see IResponse} implementation used by the
 * integration harness to wrap the mock router's response envelope.
 *
 * A file of its own so every customer-bridge test that builds a response
 * (CustomerBridgeIntegrationTest, CustomerBridgeLifecycleEventsTest) loads it
 * through the autoloader, whichever runs first or alone.
 */
final class IntegrationTestResponse implements IResponse {
	/**
	 * @param int $statusCode HTTP status code.
	 * @param string $body Response body.
	 */
	public function __construct(
		private readonly int $statusCode,
		private readonly string $body,
	) {

	}//end __construct()

	/**
	 * @return string
	 */
	public function getBody() {
		return $this->body;
	}//end getBody()

	/**
	 * @return int
	 */
	public function getStatusCode(): int {
		return $this->statusCode;
	}//end getStatusCode()

	/**
	 * @param string $key Header name.
	 *
	 * @return string
	 */
	public function getHeader(string $key): string {
		return '';
	}//end getHeader()

	/**
	 * @return array<string, string>
	 */
	public function getHeaders(): array {
		return [];
	}//end getHeaders()
}//end class
