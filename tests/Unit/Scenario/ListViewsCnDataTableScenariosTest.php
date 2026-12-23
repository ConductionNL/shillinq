<?php

/**
 * Scenarios of list-views-cndatatable that read the view sources: the five
 * record-list views render through CnDataTable and the detail view keeps its
 * own line-item table.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/list-views-cndatatable/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real single-file components.
 */
final class ListViewsCnDataTableScenariosTest extends TestCase
{
    /**
     * The five record-list views the spec names.
     *
     * @return array<string,array{0:string}>
     */
    public static function listViews(): array
    {
        return [
            'invoice list' => ['src/views/invoice/AdminInvoiceList.vue'],
            'documents' => ['src/views/bookkeeping/DocumentsView.vue'],
            'transactions' => ['src/views/bookkeeping/TransactionsView.vue'],
            'three-way match index' => ['src/components/three-way-match/ThreeWayMatchIndex.vue'],
            'vendor performance index' => ['src/components/vendor-performance/VendorPerformanceIndex.vue'],
        ];
    }//end listViews()

    /**
     * The markup of a component with its comments removed, so a comment that
     * talks about the old table does not count as one.
     *
     * @param string $path The path under the app root.
     *
     * @return string
     */
    private function markup(string $path): string
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
        $this->assertNotSame('', $source, $path . ' exists');

        return (string)preg_replace('/<!--.*?-->/s', '', $source);
    }//end markup()

    /**
     * Scenario: All five named views use CnDataTable.
     *
     * @param string $path The view.
     *
     * @return void
     */
    #[DataProvider('listViews')]
    public function testAllFiveNamedViewsUseCnDataTable(string $path): void
    {
        $markup = $this->markup(path: $path);

        $this->assertMatchesRegularExpression('/<CnDataTable[\s>]/', $markup, $path . ' renders through CnDataTable');
        foreach (['<table', '<thead', '<tbody'] as $tag) {
            $this->assertStringNotContainsString($tag, $markup, $path . ' has no hand-rolled ' . $tag);
        }
    }//end testAllFiveNamedViewsUseCnDataTable()

    /**
     * Scenario: Detail/line-item tables are left unchanged.
     *
     * @return void
     */
    public function testDetailLineItemTablesAreLeftUnchanged(): void
    {
        $markup = $this->markup(path: 'src/components/purchase-order/PurchaseOrderDetail.vue');

        $this->assertStringContainsString('<table', $markup, 'the line-item table stays a plain table');
        $this->assertStringNotContainsString('CnDataTable', $markup, 'and is not converted to CnDataTable');
    }//end testDetailLineItemTablesAreLeftUnchanged()
}//end class
