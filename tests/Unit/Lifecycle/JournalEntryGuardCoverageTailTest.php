<?php

/**
 * Coverage tail tests for JournalEntryGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\JournalEntryGuard;
use OCA\Shillinq\Lifecycle\LineDimensionCheck;
use OCA\Shillinq\Lifecycle\PostingRestrictionGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A stored journal entry that carries no embedded lines cannot post.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\JournalEntryGuard::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class JournalEntryGuardCoverageTailTest extends TestCase {

	/**
	 * Looked up by id, an entry without a lines array resolves to no lines, so posting is refused.
	 *
	 * @return void
	 */
	public function testStoredEntryWithoutLinesCannotPost(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->expects($this->once())->method('setSchema')->with('JournalEntry')->willReturnSelf();
		$store->expects($this->once())->method('findAll')
			->with(['filters' => ['id' => 'je-7']])
			->willReturn([['id' => 'je-7', 'lines' => 'not-a-list'], ['id' => 'je-7']]);

		$guard = new JournalEntryGuard(
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			objectService: $store,
			restrictions: $this->createMock(PostingRestrictionGuard::class),
			dimensions: $this->createMock(LineDimensionCheck::class),
		);

		$this->assertFalse($guard->canPost(journalEntryId: 'je-7'));
	}
}
