<?php

/**
 * Unit tests for the manifest configuration of consume-platform-abstractions: which detail pages curate their
 * own sidebar tabs, which integration widgets show an expense claim's receipt evidence, and which menu presets
 * surface documents that are still missing (REQ-CPA-001, REQ-CPA-002, REQ-CPA-005, REQ-CPA-008).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Reads the manifest and its fragments the way the app loads them.
 */
class ConsumePlatformAbstractionsManifestTest extends TestCase {

	/**
	 * A manifest page by id, from the base manifest.
	 *
	 * @param string $id The page id.
	 *
	 * @return array<string,mixed>
	 */
	private static function page(string $id): array {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page;
			}
		}

		self::fail('The manifest has no page ' . $id);

	}//end page()

	/**
	 * A detail page that declares its own tabs keeps exactly those tabs: no flow tab is added to it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-a-page-with-a-curated-custom-tab-set-is-not-silently-changed
	 */
	public function testACuratedTabSetCarriesNoRegistryLeaf(): void {
		foreach (['ExpenseClaimDetail', 'PurchaseOrderDetail'] as $id) {
			$tabs = array_column(self::page($id)['config']['sidebarProps']['tabs'], 'id');

			$this->assertNotEmpty($tabs, $id . ' curates its own tabs.');
			$this->assertNotContains('flow', $tabs, $id . ' gets no flow tab added.');
		}

	}//end testACuratedTabSetCarriesNoRegistryLeaf()

	/**
	 * The expense claim's curated tabs include a talk tab backed by the talk integration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-an-expense-claim-approval-discussion-happens-on-the-claim
	 */
	public function testTheExpenseClaimCuratesATalkTab(): void {
		$tabs = self::page('ExpenseClaimDetail')['config']['sidebarProps']['tabs'];
		$talk = array_values(array_filter($tabs, static fn (array $tab): bool => ($tab['id'] === 'talk')));

		$this->assertCount(1, $talk);
		$this->assertSame([['type' => 'integration', 'integrationId' => 'talk']], $talk[0]['widgets']);

	}//end testTheExpenseClaimCuratesATalkTab()

	/**
	 * The expense claim lists its receipts' files through the files integration, fed by the claim's receipt ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-an-expense-claim-shows-all-of-its-receipt-evidence
	 */
	public function testTheExpenseClaimShowsItsReceiptFilesThroughTheFilesIntegration(): void {
		$widgets = array_column(self::page('ExpenseClaimDetail')['config']['widgets'], null, 'id');

		$this->assertSame('integration', $widgets['claim-receipt-files']['type']);
		$this->assertSame('files', $widgets['claim-receipt-files']['integrationId']);
		$this->assertSame(['schema' => 'Receipt', 'ids' => '@object.receiptIds'], $widgets['claim-receipt-files']['props']['related']);

	}//end testTheExpenseClaimShowsItsReceiptFilesThroughTheFilesIntegration()

	/**
	 * A filed VAT return lists its attachment through the files integration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-a-filed-vat-return-exposes-its-submitted-attachment
	 */
	public function testTheVatReturnListsItsAttachmentThroughTheFilesIntegration(): void {
		$widgets = array_column(self::page('BtwAangifteDetail')['config']['widgets'], null, 'id');

		$this->assertSame('integration', $widgets['vat-return-files']['type']);
		$this->assertSame('files', $widgets['vat-return-files']['integrationId']);

	}//end testTheVatReturnListsItsAttachmentThroughTheFilesIntegration()

	/**
	 * The missing-document worklists are menu presets on the canonical supplier invoice and receipt pages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-supplier-invoices-missing-a-source-document-surface-in-a-dedicated-worklist
	 */
	public function testTheMissingDocumentWorklistsAreIsNullPresetsOnTheCanonicalPages(): void {
		$fragment = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/consume-platform-abstractions-missing-document-worklist.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);
		$entries  = array_column($fragment['menu'][0]['children'], null, 'id');

		$this->assertSame('SupplierInvoices', $entries['SupplierInvoicesMissingDocument']['route']);
		$this->assertSame('Receipts', $entries['ReceiptsMissingDocument']['route']);
		foreach ($entries as $entry) {
			$this->assertSame(['sourceDocumentUri_isnull' => 'true'], $entry['query']);
		}

	}//end testTheMissingDocumentWorklistsAreIsNullPresetsOnTheCanonicalPages()

	/**
	 * The receipts worklist filters on a real Receipt field and opens on the index that lists the oldest receipt first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-receipts-missing-a-source-document-surface-in-a-dedicated-worklist
	 */
	public function testTheReceiptsWorklistTargetsARealFieldAndSortsOldestFirst(): void {
		$fragment = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.d/consume-platform-abstractions-missing-document-worklist.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);
		$entries  = array_column($fragment['menu'][0]['children'], null, 'id');
		$entry    = $entries['ReceiptsMissingDocument'];

		$this->assertArrayHasKey('sourceDocumentUri', RegisterSchema::schema(slug: 'Receipt')['properties']);
		$this->assertSame('sourceDocumentUri_isnull', array_key_first($entry['query']));

		$page = self::page($entry['route']);
		$this->assertSame('Receipt', $page['config']['schema']);
		$this->assertSame([['field' => 'receiptDate', 'order' => 'asc']], $page['config']['defaultSort']);

	}//end testTheReceiptsWorklistTargetsARealFieldAndSortsOldestFirst()

	/**
	 * A detail page without a curated tab set declares no talk or flow integration of its own.
	 *
	 * Those two tabs come from the integration registry on such a page; a copy in
	 * the page's own config would show them twice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consume-platform-abstractions/spec.md#scenario-a-page-without-curated-tabs-is-not-double-modified
	 */
	public function testAPageWithoutCuratedTabsDeclaresNoTalkOrFlowOfItsOwn(): void {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);

		$checked = 0;
		foreach ($manifest['pages'] as $page) {
			if ($page['type'] !== 'detail' || isset($page['config']['sidebarProps']['tabs']) === true) {
				continue;
			}

			$checked++;
			$config = json_encode($page['config']);
			$this->assertStringNotContainsString('"integrationId":"talk"', $config, $page['id'] . ' declares its own talk integration.');
			$this->assertStringNotContainsString('"integrationId":"flow"', $config, $page['id'] . ' declares its own flow integration.');
		}

		$this->assertGreaterThan(0, $checked, 'The manifest has detail pages without a curated tab set.');

	}//end testAPageWithoutCuratedTabsDeclaresNoTalkOrFlowOfItsOwn()
}//end class
