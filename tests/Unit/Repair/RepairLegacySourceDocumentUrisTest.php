<?php

/**
 * RepairLegacySourceDocumentUrisTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Kernel\Contracts\SourceDocumentAttachmentLookupInterface;
use OCA\Shillinq\Repair\RepairLegacySourceDocumentUris;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The records of a few schemas, read in pages and saved in place.
 */
final class SourceDocumentStore {
	public array $rows = [];

	public array $saved = [];

	private string $schema = '';

	public function setRegister(string|int $register): static {
		return $this;
	}

	public function setSchema(string|int $schema): static {
		$this->schema = (string) $schema;
		return $this;
	}

	public function findAll(array $config = []): array {
		$matches = [];
		foreach ($this->rows[$this->schema] ?? [] as $uuid => $row) {
			$matches[] = $row + ['id' => $uuid, '@self' => ['id' => $uuid]];
		}

		return array_slice($matches, (int) ($config['offset'] ?? 0), (int) ($config['limit'] ?? count($matches)));
	}

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$schema = (string) ($options->target->schema ?? $this->schema);
		$this->saved[] = ['uuid' => $options->uuid, 'schema' => $schema];
		$this->rows[$schema][(string) $options->uuid] = $object;
		return $object + ['id' => $options->uuid];
	}
}

/**
 * Old docudesk files links on the four schemas are rewritten or kept aside, once.
 */
class RepairLegacySourceDocumentUrisTest extends TestCase {
	private const UUID = '0b7f5147-d098-4dbb-817e-2b8f13f2fdd5';

	private function step(SourceDocumentStore $store): RepairLegacySourceDocumentUris {
		$settings = $this->createStub(RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$lookup = $this->createStub(SourceDocumentAttachmentLookupInterface::class);
		$lookup->method('attachmentFor')->willReturnCallback(static fn (string $path): ?string => ($path === 'inbox/f-17.pdf' ? self::UUID : null));

		return new RepairLegacySourceDocumentUris(
			settingsService: $settings,
			logger: new NullLogger(),
			objectService: new DuckObjectServiceAdapter($store),
			attachments: $lookup
		);
	}

	public function testOldLinksAreRewrittenOrKeptAsideAndCounted(): void {
		$store = new SourceDocumentStore();
		$store->rows = [
			'APInvoice' => ['a1' => ['sourceDocumentUri' => 'docudesk://files/inbox/f-17.pdf']],
			'BankStatement' => ['b1' => ['sourceDocumentUri' => 'docudesk://files/gone.pdf']],
			'ARInvoice' => ['r1' => ['sourceDocumentUri' => 'https://example.nl/r1.pdf']],
		];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Shillinq: 1 old source document link(s) rewritten to an attachment, 1 kept aside and cleared.');

		$this->step($store)->run($output);

		$this->assertSame('docudesk://attachments/'.self::UUID.'/f-17.pdf', $store->rows['APInvoice']['a1']['sourceDocumentUri']);
		$this->assertNull($store->rows['BankStatement']['b1']['sourceDocumentUri']);
		$this->assertSame('docudesk://files/gone.pdf', $store->rows['BankStatement']['b1']['legacySourceDocumentUri']);
		$this->assertSame(['a1', 'b1'], array_column($store->saved, 'uuid'));
	}

	public function testASecondRunSavesNothing(): void {
		$store = new SourceDocumentStore();
		$store->rows = [
			'APTransaction' => ['t1' => ['sourceDocumentUri' => 'docudesk://files/gone.pdf']],
		];
		$this->step($store)->run($this->createMock(IOutput::class));
		$store->saved = [];

		$this->step($store)->run($this->createMock(IOutput::class));

		$this->assertSame([], $store->saved);
	}
}
