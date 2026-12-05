<?php

/**
 * Hands this app's MCP tool provider to OpenRegister when it collects providers.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\Shillinq\Mcp\ShillinqToolProvider;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Registers ShillinqToolProvider on OpenRegister's RegisterMcpToolProvidersEvent.
 *
 * OpenRegister dispatches the event once, when the tool catalogue is first
 * read, so the provider is only built then. Without OpenRegister the event
 * never fires and this listener does nothing.
 *
 * @implements IEventListener<Event>
 */
class McpToolProvidersListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ShillinqToolProvider $provider This app's tool provider.
	 */
	public function __construct(
		private readonly ShillinqToolProvider $provider,
	) {
	}//end __construct()

	/**
	 * Register the provider on the event.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 */
	public function handle(Event $event): void {
		if ($event instanceof RegisterMcpToolProvidersEvent === false) {
			return;
		}

		$event->registerProvider($this->provider);
	}//end handle()
}//end class
