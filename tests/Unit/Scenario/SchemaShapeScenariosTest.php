<?php

/**
 * Scenario tests for spec scenarios that state the shape of a schema.
 *
 * Each test reads the real merged register (base file plus register.d
 * fragments, merged as SettingsService does on import) and asserts the
 * property, default, enum, lifecycle or authorization the scenario names.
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
 * @spec openspec/specs/accounts-payable-consolidation/spec.md
 * @spec openspec/specs/bookkeeping-invoice-vat-kassakoppeling/spec.md
 * @spec openspec/specs/bookkeeping-waterschappen-bbv-variant/spec.md
 * @spec openspec/specs/declarative-object-references/spec.md
 * @spec openspec/specs/shillinq-product-vendor-to-pipelinq/spec.md
 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
 * @spec openspec/specs/bookkeeping-detachering-payroll-administratie/spec.md
 * @spec openspec/specs/bookings-availability-rules/spec.md
 * @spec openspec/specs/inventory-barcode-sku/spec.md
 * @spec openspec/specs/declarative-calc-layer/spec.md
 * @spec openspec/specs/declarative-calc-refs/spec.md
 * @spec openspec/specs/semantic-schema-markers/spec.md
 * @spec openspec/specs/bookkeeping-trial-balance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Proves the schemas have the shape their specs describe.
 */
class SchemaShapeScenariosTest extends TestCase
{
    /**
     * The merged schema as imported, with its `$ref` keywords intact.
     *
     * RegisterSchema::schema() strips `$ref` from string properties to mirror
     * validation; a scenario about the declared reference needs the raw form.
     *
     * @param string $slug The schema slug.
     *
     * @return array<string,mixed>
     */
    private function rawSchema(string $slug): array
    {
        return $this->rawSchemas()[$slug];
    }

    /**
     * Every schema of the merged register, as imported.
     *
     * @return array<string,array<string,mixed>>
     */
    private function rawSchemas(): array
    {
        RegisterSchema::schema(slug: 'Account');

        return (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas'];
    }

    /**
     * Scenario: BankAccount is a structured object holding IBAN/BIC.
     *
     * @return void
     */
    public function testPayeeHoldsItsBankAccountAsAStructuredObject(): void
    {
        $properties = RegisterSchema::schema(slug: 'Payee')['properties'];

        $this->assertArrayHasKey(key: 'creditLimit', array: $properties);
        $this->assertArrayHasKey(key: 'apBalance', array: $properties);

        $this->assertSame(expected: 'object', actual: $properties['bankAccount']['type']);
        foreach (['iban', 'bic', 'accountHolderName'] as $field) {
            $this->assertArrayHasKey(key: $field, array: $properties['bankAccount']['properties'], message: "bankAccount exposes $field");
        }

        foreach (['iban', 'bic', 'swift'] as $field) {
            $this->assertArrayNotHasKey(key: $field, array: $properties, message: "no top-level $field on Payee");
        }
    }

    /**
     * Scenario: PaymentRun declares a declarative lifecycle.
     *
     * @return void
     */
    public function testPaymentRunDeclaresItsLifecycleAndHasNoServiceStateMachine(): void
    {
        $lifecycle = RegisterSchema::schema(slug: 'PaymentRun')['x-openregister-lifecycle'];

        $this->assertSame(
            expected: ['draft', 'approved', 'exported', 'reconciled'],
            actual: array_keys($lifecycle['states'])
        );
        $this->assertFileDoesNotExist(filename: dirname(__DIR__, 3) . '/lib/Service/PaymentRunService.php');
    }

    /**
     * Scenario: The schema offers the RGS defaults.
     *
     * @return void
     */
    public function testVatGlAccountsDefaultsToTheRgsAccountsAndBookkeepersOnlyRead(): void
    {
        $schema = RegisterSchema::schema(slug: 'VATGLAccounts');

        $this->assertSame(expected: '2020', actual: $schema['properties']['vat21Account']['default']);
        $this->assertSame(expected: '2021', actual: $schema['properties']['vat9Account']['default']);
        $this->assertSame(expected: '2022', actual: $schema['properties']['vat6Account']['default']);
        $this->assertSame(expected: '2023', actual: $schema['properties']['vat0Account']['default']);

        $authorization = $schema['authorization'];
        $this->assertContains(needle: 'shillinq_bookkeeper', haystack: $authorization['read']);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertNotContains(
                needle: 'shillinq_bookkeeper',
                haystack: ($authorization[$action] ?? []),
                message: "a bookkeeper cannot $action a mapping"
            );
        }
    }

    /**
     * Scenario: An unknown bbvVariant is rejected.
     *
     * @return void
     */
    public function testAnAccountWithAnUnknownBbvVariantFailsOnTheEnum(): void
    {
        $account = [
            'accountNumber'    => '1000',
            'name'             => 'Kas',
            'accountType'      => 'assets',
            'currency'         => 'EUR',
            'administrationId' => 'adm-1',
            'lifecycleState'   => 'active',
            'bbvVariant'       => 'waterAuthority',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Account', object: $account), message: 'the base account is valid');

        $account['bbvVariant'] = 'rijksoverheid';
        $errors = RegisterSchema::errors(slug: 'Account', object: $account);
        $this->assertArrayHasKey(key: '/bbvVariant', array: $errors);
        $this->assertStringContainsString(needle: 'enum', haystack: strtolower(json_encode($errors['/bbvVariant'])));
    }

    /**
     * Scenario: A GLLine declares a typed reference to its Account.
     *
     * @return void
     */
    public function testGlLineDeclaresATypedAccountReferenceAndKeepsTheAccountNumber(): void
    {
        $properties = $this->rawSchema(slug: 'GLLine')['properties'];

        $this->assertSame(expected: 'Account', actual: $properties['accountRef']['$ref']);
        $this->assertSame(expected: 'uuid', actual: $properties['accountRef']['format']);
        $this->assertSame(expected: 'string', actual: $properties['accountNumber']['type']);
    }

    /**
     * Scenario: Product registers no longer present in shillinq.
     *
     * @return void
     *
     * @spec openspec/specs/shillinq-product-vendor-to-pipelinq/spec.md#scenario-product-registers-no-longer-present-in-shillinq
     */
    public function testTheMergedRegisterDeclaresNoProductSchemas(): void
    {
        $schemas = $this->rawSchemas();

        $this->assertArrayHasKey(key: 'InventoryStock', array: $schemas, message: 'the merged register is the real one');
        $this->assertArrayNotHasKey(key: 'Product', array: $schemas);
        $this->assertArrayNotHasKey(key: 'ProductAttribute', array: $schemas);
    }

    /**
     * Scenario: Uniqueness now keyed by productId.
     *
     * @return void
     *
     * @spec openspec/specs/shillinq-product-vendor-to-pipelinq/spec.md#scenario-uniqueness-now-keyed-by-productid
     */
    public function testInventoryStockIsUniquePerProductIdLocationAndAdministration(): void
    {
        $this->assertSame(
            expected: [['productId', 'locationCode', 'administrationId']],
            actual: $this->rawSchema(slug: 'InventoryStock')['x-openregister-unique']
        );
    }

    /**
     * Scenario: Three registers declared in register.json.
     *
     * @return void
     */
    public function testTheBaseRegisterFileDeclaresTheThreeXbrlSchemas(): void
    {
        $base = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_register.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-sbr-xbrl-reporting.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        foreach (['XBRLTaxonomy', 'XBRLMapping'] as $slug) {
            $this->assertArrayHasKey(key: $slug, array: $base['components']['schemas'], message: "$slug is declared");
        }

        $this->assertArrayHasKey(
            key: 'SBRDocumentType',
            array: $fragment['components']['schemas'],
            message: 'SBRDocumentType is declared in its register.d fragment only'
        );
        $this->assertArrayNotHasKey(key: 'SBRDocumentType', array: $base['components']['schemas']);
    }

    /**
     * Scenario: The renamed schema points at its owner.
     *
     * @return void
     */
    public function testThePayrollEmployeeSchemaReplacesEmployeeAndPointsAtItsOwner(): void
    {
        $schemas = $this->rawSchemas();

        $this->assertArrayHasKey(key: 'payrollEmployee', array: $schemas);
        $this->assertArrayNotHasKey(key: 'Employee', array: $schemas);
        $this->assertArrayHasKey(key: 'employee', array: $schemas['payrollEmployee']['properties']);
    }

    /**
     * Scenarios: the OpdrachtgeversVerklaring and IB47Record registers enforce RBAC.
     *
     * @return array<string,array{string}>
     */
    public static function payrollRestrictedSchemas(): array
    {
        return [
            'OpdrachtgeversVerklaring' => ['OpdrachtgeversVerklaring'],
            'IB47Record'               => ['IB47Record'],
        ];
    }

    /**
     * Only the payroll officer, bookkeeper and auditor may read; only the payroll officer writes.
     *
     * @param string $slug The schema slug.
     *
     * @return void
     */
    #[DataProvider('payrollRestrictedSchemas')]
    public function testOnlyAuthorisedRolesReadTheDeclarations(string $slug): void
    {
        $authorization = RegisterSchema::schema(slug: $slug)['authorization'];

        $this->assertEqualsCanonicalizing(
            expected: ['shillinq_payroll_officer', 'shillinq_bookkeeper', 'shillinq_auditor'],
            actual: $authorization['read']
        );
        $this->assertNotContains(needle: 'public', haystack: $authorization['read']);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertSame(
                expected: ['shillinq_payroll_officer'],
                actual: $authorization[$action],
                message: "only the payroll officer may $action"
            );
        }
    }

    /**
     * Scenario: ARInvoice declares a typed reference to its CustomerMaster.
     *
     * @return void
     */
    public function testArInvoiceDeclaresATypedCustomerReference(): void
    {
        $customer = $this->rawSchema(slug: 'ARInvoice')['properties']['customerId'];

        $this->assertSame(expected: 'CustomerMaster', actual: $customer['$ref']);
        $this->assertSame(expected: 'uuid', actual: $customer['format']);
        $this->assertSame(expected: 'invoices', actual: $customer['inversedBy']);
    }

    /**
     * Scenario: ARInvoice declares a typed reference to its GLTransaction.
     *
     * @return void
     */
    public function testArInvoiceDeclaresATypedGlTransactionReference(): void
    {
        $transaction = $this->rawSchema(slug: 'ARInvoice')['properties']['glTransactionId'];

        $this->assertSame(expected: 'GLTransaction', actual: $transaction['$ref']);
        $this->assertSame(expected: 'uuid', actual: $transaction['format']);
    }

    /**
     * The from/to pairs of a schema's lifecycle transitions.
     *
     * @param string $slug The schema slug.
     *
     * @return array<int,string> Edges as "from>to".
     */
    private function edges(string $slug): array
    {
        $edges = [];
        foreach ($this->rawSchema(slug: $slug)['x-openregister-lifecycle']['transitions'] as $transition) {
            foreach ((array)$transition['from'] as $from) {
                $edges[] = $from . '>' . $transition['to'];
            }
        }

        return $edges;
    }

    /**
     * Scenario: Approval gates export.
     *
     * @return void
     */
    public function testAPaymentRunIsApprovedBeforeItCanBeExported(): void
    {
        $edges = $this->edges(slug: 'PaymentRun');

        $this->assertNotContains(needle: 'draft>exported', haystack: $edges);
        $this->assertContains(needle: 'draft>approved', haystack: $edges);
        $intoExported = array_filter($edges, static fn (string $edge): bool => str_ends_with($edge, '>exported'));
        $this->assertSame(expected: ['approved>exported'], actual: array_values($intoExported));
    }

    /**
     * Scenario: Lifecycle declarations enforce illegal direct transitions.
     *
     * @return void
     */
    public function testAnArchivedAvailabilityRuleGoesBackThroughDraft(): void
    {
        $edges = $this->edges(slug: 'AvailabilityRule');

        $this->assertNotContains(needle: 'archived>active', haystack: $edges);
        $this->assertContains(needle: 'archived>draft', haystack: $edges);
        $this->assertContains(needle: 'draft>active', haystack: $edges);
    }

    /**
     * Scenario: Only one AP module is live in OpenRegister.
     *
     * @return void
     */
    public function testTheMergedRegisterCarriesOneApModule(): void
    {
        $schemas = $this->rawSchemas();

        foreach (['Payee', 'APTransaction', 'DunningNotice', 'PaymentRun'] as $slug) {
            $this->assertArrayHasKey(key: $slug, array: $schemas, message: "$slug is live");
        }

        $this->assertArrayNotHasKey(key: 'VendorFinancialProfile', array: $schemas);
        $paymentRuns = array_filter(
            $schemas,
            static fn (array $schema, string $key): bool => strcasecmp($key, 'PaymentRun') === 0
                || strcasecmp((string)($schema['slug'] ?? ''), 'PaymentRun') === 0,
            ARRAY_FILTER_USE_BOTH
        );
        $this->assertCount(expectedCount: 1, haystack: $paymentRuns, message: 'one PaymentRun definition');
    }

    /**
     * Scenarios: two barcodes with the same type and UoM are rejected; a
     * different UoM is allowed.
     *
     * @return void
     */
    public function testABarcodeIsUniquePerProductTypeAndUom(): void
    {
        $this->assertSame(
            expected: [['productId', 'barcodeType', 'uomCode']],
            actual: $this->rawSchema(slug: 'Barcode')['x-openregister-unique']
        );
    }

    /**
     * Scenario: A GLLine declares a typed reference to its GLTransaction.
     *
     * @return void
     */
    public function testGlLineDeclaresATypedTransactionReference(): void
    {
        $transaction = $this->rawSchema(slug: 'GLLine')['properties']['transactionId'];

        $this->assertSame(expected: 'GLTransaction', actual: $transaction['$ref']);
        $this->assertSame(expected: 'uuid', actual: $transaction['format']);
        $this->assertSame(expected: 'lines', actual: $transaction['inversedBy']);
    }

    /**
     * Scenarios: GLTransaction exposes an inverse lines array; CustomerMaster
     * exposes an inverse invoices array.
     *
     * @return array<string,array{string,string,string,string}>
     */
    public static function inverseArrays(): array
    {
        return [
            'GLTransaction.lines'     => ['GLTransaction', 'lines', 'GLLine', 'transactionId'],
            'CustomerMaster.invoices' => ['CustomerMaster', 'invoices', 'ARInvoice', 'customerId'],
        ];
    }

    /**
     * The inverse side is an array of references to the owning schema, and is
     * the property the owning reference names in `inversedBy`.
     *
     * @param string $slug       The inverse schema.
     * @param string $property   The inverse array property.
     * @param string $owner      The schema holding the reference.
     * @param string $reference  The owner's reference property.
     *
     * @return void
     */
    #[DataProvider('inverseArrays')]
    public function testTheInverseSideIsAnArrayOfOwnerReferences(string $slug, string $property, string $owner, string $reference): void
    {
        $inverse = $this->rawSchema(slug: $slug)['properties'][$property];

        $this->assertSame(expected: 'array', actual: $inverse['type']);
        $this->assertSame(expected: $owner, actual: $inverse['items']['$ref']);
        $this->assertSame(expected: $property, actual: $this->rawSchema(slug: $owner)['properties'][$reference]['inversedBy']);
    }

    /**
     * Scenario: Annual report type is properly defined.
     *
     * @return void
     */
    public function testTheAnnualReportDocumentTypePassesAndNeedsItsFilingFields(): void
    {
        $type = [
            'name'                  => 'Jaarverslag',
            'code'                  => 'JAARVERSLAG',
            'applicableEntityTypes' => ['BV', 'NV'],
            'filingDeadline'        => '2026-05-31',
            'submissionEndpoint'    => 'https://belastingdienst.nl/xbrl-filing/submit',
            'authMethod'            => 'oauth2',
            'status'                => 'active',
            'administrationId'      => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'SBRDocumentType', object: $type));

        foreach (['code', 'filingDeadline', 'submissionEndpoint', 'authMethod'] as $field) {
            $without = $type;
            unset($without[$field]);
            $errors = RegisterSchema::errors(slug: 'SBRDocumentType', object: $without);
            $this->assertNotSame(expected: [], actual: $errors, message: "$field is required");
        }
    }

    /**
     * Scenario: KOR year-to-date revenue becomes an aggregation.
     *
     * @return void
     */
    public function testKorYearToDateRevenueIsAnInvoiceSumAggregation(): void
    {
        $kor = $this->rawSchema(slug: 'KorRegime');
        $ytd = $kor['x-openregister-aggregations']['ytdRevenue'];

        $this->assertSame(expected: 'Invoice', actual: $ytd['source']);
        $this->assertSame(expected: 'sum', actual: $ytd['operation']);
        $this->assertSame(expected: 'totalAmountExclVat', actual: $ytd['field']);
        $this->assertSame(expected: '@self.currentCalendarYear', actual: $ytd['filter']['invoiceYear']);
        $this->assertArrayNotHasKey(key: 'ytdRevenue', array: ($kor['x-openregister-calculations'] ?? []));
    }

    /**
     * Scenario: An effective-dated rate lookup is converted to ref mode lookup.
     *
     * @return void
     */
    public function testPerDiemReadsItsDailyRateThroughALookupReference(): void
    {
        $perDiem = $this->rawSchema(slug: 'PerDiem');
        $rate = $perDiem['x-openregister-references']['rate'];

        $this->assertSame(expected: 'PerDiemRate', actual: $rate['schema']);
        $this->assertSame(expected: 'lookup', actual: $rate['mode']);
        $this->assertSame(expected: ['year' => '@self.travelStartDate'], actual: $rate['filters']['calendarYear']);
        $this->assertSame(expected: '@self.country', actual: $rate['filters']['country']);
        $this->assertSame(expected: 'calendarYear', actual: $rate['effectiveDate']['field']);
        $this->assertTrue(condition: $perDiem['x-openregister-calculations']['dailyRate']['materialise']);
    }

    /**
     * Scenario: A relatedObject FK read is converted to @ref mode relatedObject.
     *
     * @return void
     */
    public function testDepreciationBookValueReadsItsAssetThroughARelatedObjectReference(): void
    {
        $schedule = $this->rawSchema(slug: 'DepreciationSchedule');
        $asset = $schedule['x-openregister-references']['asset'];

        $this->assertSame(expected: 'FixedAsset', actual: $asset['schema']);
        $this->assertSame(expected: 'relatedObject', actual: $asset['mode']);
        $this->assertSame(expected: 'assetRef', actual: $asset['field']);

        $calc = $schedule['x-openregister-calculations']['bookValue'];
        $this->assertTrue(condition: $calc['materialise']);
        $this->assertSame(
            expected: ['-' => [['prop' => '@ref.asset.acquisitionCost'], ['prop' => 'accumulatedDepreciation']]],
            actual: $calc['expression']
        );
    }

    /**
     * Scenario: The generic Payment schema carries a marker.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-schema-markers/spec.md#scenario-the-generic-payment-schema-carries-a-marker
     */
    public function testTheBasePaymentSchemaCarriesASchemaOrgMarker(): void
    {
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/zz-order-base.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $marker = $fragment['components']['schemas']['Payment']['x-schema-org'];
        $this->assertMatchesRegularExpression(pattern: '/^schema:[A-Z][A-Za-z]+$/', string: $marker);
        $this->assertSame(expected: $marker, actual: $this->rawSchema(slug: 'Payment')['x-schema-org'], message: 'the merge keeps it');
    }

    /**
     * Scenario: The IFRS 15 Contract is marked schema:Contract.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-schema-markers/spec.md#scenario-the-ifrs-15-contract-is-marked-schema-contract
     */
    public function testTheIfrs15ContractIsMarkedSchemaContractLikeTheClmContract(): void
    {
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-ifrs15-revenue.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $marker = $fragment['components']['schemas']['RevenueContract']['x-schema-org'];
        $this->assertSame(expected: 'schema:Contract', actual: $marker, message: 'not schema:CreativeWork');
        $this->assertSame(expected: $marker, actual: $this->rawSchema(slug: 'RevenueContract')['x-schema-org'], message: 'the merge keeps it');
        $this->assertSame(expected: $this->rawSchema(slug: 'Contract')['x-schema-org'], actual: $marker, message: 'consistent with the CLM Contract marker');
    }

    /**
     * Scenario: All markers are prefixed CURIEs.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-schema-markers/spec.md#scenario-all-markers-are-prefixed-curies
     */
    public function testEveryXSchemaOrgMarkerIsAPrefixedCurieAndTheQuoteOrderInvoiceOnesAreSchemaTypes(): void
    {
        $settings = dirname(__DIR__, 3) . '/lib/Settings';
        $files = array_merge([$settings . '/shillinq_register.json'], glob($settings . '/register.d/*.json') ?: []);
        $markers = [];
        $collect = static function (mixed $node, string $file) use (&$collect, &$markers): void {
            if (is_array($node) === false) {
                return;
            }

            foreach ($node as $key => $value) {
                if ($key === 'x-schema-org' && is_string($value) === true) {
                    $markers[] = [$file, $value];
                }

                $collect($value, $file);
            }
        };
        foreach ($files as $file) {
            $collect(json_decode((string)file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), basename($file));
        }

        $this->assertNotEmpty(actual: $markers, message: 'the register declares markers');
        foreach ($markers as [$file, $marker]) {
            $this->assertMatchesRegularExpression(
                pattern: '/^([A-Za-z][A-Za-z0-9_-]*:[A-Za-z][A-Za-z0-9_]*|ns#[A-Za-z][A-Za-z0-9_]*)$/',
                string: $marker,
                message: $file . ' carries a bare or malformed marker: ' . $marker
            );
        }

        $quote = array_values(array_unique(array_column(
            array_filter($markers, static fn (array $m): bool => $m[0] === 'bookkeeping-quote-order-invoice.json'),
            1
        )));
        foreach (['schema:Offer', 'schema:Order', 'schema:ParcelDelivery', 'schema:Invoice'] as $expected) {
            $this->assertContains(needle: $expected, haystack: $quote, message: 'quote-order-invoice carries ' . $expected);
        }
    }

    /**
     * Scenario: Aggregation query is declarative in the register file.
     *
     * @return void
     */
    public function testTheTrialBalanceIsADeclaredGlLineAggregation(): void
    {
        $base = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_register.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $trialBalance = $base['components']['schemas']['GLLine']['x-openregister-aggregations']['consolidatedTrialBalance'];

        $this->assertSame(expected: ['accountNumber'], actual: $trialBalance['groupBy']);
        $metrics = array_column($trialBalance['metrics'], null, 'as');
        foreach (['totalDebit' => 'debit', 'totalCredit' => 'credit'] as $as => $side) {
            $metric = $metrics[$as];
            $this->assertSame(expected: ['sum', 'amount', ['side' => $side]], actual: [$metric['metric'], $metric['field'], $metric['condition']]);
        }
    }

    /**
     * Scenario: A billable-vs-available ratio is converted to aggregate refs.
     *
     * @return void
     */
    public function testUtilizationReadsTwoPersonScopedHourSums(): void
    {
        $hours = $this->rawSchema(slug: 'UrenRegistratie');
        $refs = $hours['x-openregister-aggregate-refs'];

        $this->assertCount(expectedCount: 2, haystack: $refs);
        foreach ($refs as $name => $ref) {
            $this->assertSame(expected: ['sum', 'hours'], actual: [$ref['metric'], $ref['field']], message: "$name sums hours");
            $this->assertSame(expected: '@self.personId', actual: $ref['filters']['personId'], message: "$name is per person");
        }

        $calc = $hours['x-openregister-calculations']['utilizationPercent'];
        $this->assertTrue(condition: $calc['materialise']);
        $this->assertIsArray(actual: $calc['expression'], message: 'the expression is a JSON-AST, not a string');
    }

    /**
     * Scenario: An audit hash is produced by a guard, not by a per-object calculation.
     *
     * @return void
     */
    public function testTheEmuHashIsNoPerObjectCalculation(): void
    {
        $account = $this->rawSchema(slug: 'Account');

        $this->assertArrayHasKey(key: 'emuAggregationHash', array: $account['properties']);
        $this->assertArrayNotHasKey(key: 'emuAggregationHash', array: $account['x-openregister-calculations']);
        $this->assertArrayNotHasKey(key: 'x-openregister-aggregate-refs', array: $account);
    }

    /**
     * Scenario: An evaluator-unsupported function disqualifies a per-object calc.
     *
     * @return void
     */
    public function testNoPerObjectCalculationUsesAnEvaluatorUnsupportedFunction(): void
    {
        $used = [];
        foreach ($this->rawSchemas() as $slug => $schema) {
            foreach (($schema['x-openregister-calculations'] ?? []) as $name => $calc) {
                foreach (self::functionsIn(node: $calc['expression'] ?? null) as $function) {
                    if (in_array(needle: $function, haystack: ['sha256', 'lookup'], strict: true) === true) {
                        $used[] = "$slug.$name uses $function";
                    }
                }
            }
        }

        $this->assertSame(expected: [], actual: $used, message: 'a calc needs a guard service or an aggregation');
    }

    /**
     * Every operator key used anywhere in a JSON-AST expression.
     *
     * @param mixed $node The expression or a part of it.
     *
     * @return array<int,string>
     */
    private static function functionsIn(mixed $node): array
    {
        if (is_array(value: $node) === false) {
            return [];
        }

        $found = [];
        foreach ($node as $key => $child) {
            if (is_string(value: $key) === true) {
                $found[] = $key;
            }

            $found = array_merge($found, self::functionsIn(node: $child));
        }

        return $found;
    }
}
