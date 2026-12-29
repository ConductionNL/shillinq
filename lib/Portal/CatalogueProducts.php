<?php

/**
 * CatalogueProducts: reads the public CatalogueProduct objects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

use OCA\Shillinq\Util\ObjectRows;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The public catalogue products as plain arrays, through OpenRegister's
 * object service. A read that fails answers no rows and logs why, so the
 * portal shows no price rather than a made-up one. The read skips the
 * register's rights and tenancy: a visitor without a session asks, and only
 * products flagged public are read.
 *
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-an-unreadable-catalogue-answers-nothing-req-pcp-003
 */
class CatalogueProducts {
	/**
	 * OpenRegister's object service, by name: shillinq does not import it.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * The most products the portal is offered.
	 *
	 * @var int
	 */
	private const LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Hands out the object service and the logger.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The products flagged for the public catalogue.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-an-unreadable-catalogue-answers-nothing-req-pcp-003
	 */
	public function publicRows(): array {
		if ($this->container === null) {
			return [];
		}

		try {
			$rows = $this->container->get(self::OBJECT_SERVICE)
				->setRegister('shillinq')
				->setSchema('CatalogueProduct')
				->findAll(config: ['filters' => ['publicCatalogue' => true], 'limit' => self::LIMIT], _rbac: false, _multitenancy: false);

			return ObjectRows::all(rows: $rows);
		} catch (Throwable $e) {
			$this->log(reason: $e->getMessage());
			return [];
		}
	}//end publicRows()

	/**
	 * Logs a failed read, when a logger is at hand.
	 *
	 * @param string $reason Why the read failed.
	 *
	 * @return void
	 */
	private function log(string $reason): void {
		try {
			$this->container?->get(LoggerInterface::class)->warning('Shillinq: catalogue products could not be read', ['reason' => $reason]);
		} catch (Throwable) {
			// No logger: the empty answer already tells the portal there is no price.
		}
	}//end log()
}//end class
