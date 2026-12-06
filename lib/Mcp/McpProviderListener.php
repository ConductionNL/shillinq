<?php

/**
 * Shillinq McpProviderListener
 *
 * Announces Shillinq's action-tool provider to OpenRegister's MCP catalogue.
 *
 * @category Mcp
 * @package  OCA\Shillinq\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/mcp-action-tool-surface/specs/shillinq-mcp-tool-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Mcp;

use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Contributes ShillinqToolProvider when OpenRegister collects MCP tool providers.
 *
 * OpenRegister dispatches `RegisterMcpToolProvidersEvent` once, when the tool
 * catalogue is first read (openregister or-mcp-registration-event). The
 * listener is built only on that dispatch, so a request that never reads the
 * catalogue never builds the provider.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/mcp-action-tool-surface/specs/shillinq-mcp-tool-surface/spec.md
 */
final class McpProviderListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ShillinqToolProvider $provider Shillinq's action-tool provider.
	 */
	public function __construct(
		private readonly ShillinqToolProvider $provider,
	) {
	}//end __construct()

	/**
	 * Register Shillinq's tool provider on the collector.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mcp-action-tool-surface/specs/shillinq-mcp-tool-surface/spec.md
	 */
	public function handle(Event $event): void {
		if ($event instanceof RegisterMcpToolProvidersEvent === false) {
			return;
		}

		$event->registerProvider($this->provider);
	}//end handle()
}//end class
