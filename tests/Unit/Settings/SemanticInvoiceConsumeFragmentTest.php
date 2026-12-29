<?php

/**
 * Unit tests for the semantic invoice consume register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-invoice-consume/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The quote to contract to invoice handoff is declared by kind, with provenance, and lands as a draft.
 */
final class SemanticInvoiceConsumeFragmentTest extends TestCase
{
    private const KIND = 'https://openregister.app/ns#';

    /**
     * The decoded fragment.
     *
     * @return array<string,mixed> The fragment document.
     */
    private function fragment(): array
    {
        $path = dirname(path: __DIR__, levels: 3).'/lib/Settings/register.d/semantic-invoice-consume.json';

        return json_decode(json: (string) file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Every schema across the register files that implements a kind.
     *
     * @param string $kind The kind URI.
     *
     * @return array<int,string> Schema names implementing it.
     */
    private function implementers(string $kind): array
    {
        $root  = dirname(path: __DIR__, levels: 3).'/lib/Settings';
        $files = array_merge(glob(pattern: $root.'/*.json'), glob(pattern: $root.'/register.d/*.json'));
        $hits  = [];
        foreach ($files as $file) {
            $json = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
            foreach (($json['components']['schemas'] ?? []) as $name => $schema) {
                if (in_array(needle: $kind, haystack: ($schema['configuration']['implements'] ?? []), strict: true) === true) {
                    $hits[] = $name;
                }
            }
        }

        return $hits;
    }

    /**
     * One schema answers each kind, so the resolver meets no ambiguity.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-ns-invoice-resolves-to-arinvoice
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-ns-contract-resolves-to-contract
     */
    public function testExactlyOneSchemaImplementsEachKind(): void
    {
        self::assertSame(expected: ['ARInvoice'], actual: $this->implementers(kind: self::KIND.'Invoice'));
        self::assertSame(expected: ['Contract'], actual: $this->implementers(kind: self::KIND.'Contract'));
        self::assertSame(expected: ['Quote'], actual: $this->implementers(kind: self::KIND.'Quote'));
    }

    /**
     * Handoff rules target kinds and name no concrete schema slug or app id.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-handoff-keys-survive-slug-changes
     */
    public function testHandoffRulesAreKeyedToKinds(): void
    {
        $schemas = $this->fragment()['components']['schemas'];
        $rules   = array_merge($schemas['Quote']['x-openregister-handoff'], $schemas['Contract']['x-openregister-handoff']);

        self::assertCount(expectedCount: 2, haystack: $rules);
        foreach ($rules as $rule) {
            self::assertStringStartsWith(prefix: self::KIND, string: $rule['targetSemanticType'], message: $rule['id']);
            self::assertMatchesRegularExpression(
                pattern: '#^'.preg_quote(str: self::KIND, delimiter: '#').'(Quote|Contract|Invoice)$#',
                string: $rule['targetSemanticType'],
                message: $rule['id']
            );
            self::assertStringNotContainsString(needle: 'pipelinq', haystack: $rule['trigger'], message: $rule['id']);
        }

        self::assertSame(expected: self::KIND.'Contract', actual: $rules[0]['targetSemanticType']);
        self::assertSame(expected: self::KIND.'Invoice', actual: $rules[1]['targetSemanticType']);
    }

    /**
     * A rule never maps a lifecycle state, so what it creates starts in the schema's initial state.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-handed-off-ar-invoice-arrives-as-draft
     */
    public function testHandoffMappingsNeverSetALifecycleState(): void
    {
        $schemas = $this->fragment()['components']['schemas'];
        foreach (['Quote', 'Contract'] as $name) {
            foreach ($schemas[$name]['x-openregister-handoff'] as $rule) {
                self::assertArrayNotHasKey(key: 'lifecycleState', array: $rule['mapping'], message: $rule['id']);
                self::assertArrayNotHasKey(key: 'status', array: $rule['mapping'], message: $rule['id']);
            }
        }
    }

    /**
     * Provenance pointers exist on the targets, are bound to the kind's source field, and are optional.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-operator-created-objects-are-unaffected
     */
    public function testProvenancePointersAreBoundAndOptional(): void
    {
        $schemas = $this->fragment()['components']['schemas'];

        $contract = $schemas['Contract']['configuration']['handoffContract'][self::KIND.'Contract'];
        $invoice  = $schemas['ARInvoice']['configuration']['handoffContract'][self::KIND.'Invoice'];

        self::assertSame(expected: 'sourceQuoteReference', actual: $contract['source']);
        self::assertSame(expected: 'sourceContractReference', actual: $invoice['source']);
        foreach ([['Contract', 'sourceQuoteReference'], ['ARInvoice', 'sourceContractReference']] as [$schema, $property]) {
            self::assertSame(expected: 'string', actual: $schemas[$schema]['properties'][$property]['type'], message: $property);
            self::assertNotContains(needle: $property, haystack: ($schemas[$schema]['required'] ?? []), message: $property.' must stay optional');
        }
    }

    /**
     * The contract-to-invoice handoff writes the provenance pointer the invoice reads back:
     * its source template, filled with the contract number, is the pointer a handed-off invoice holds.
     *
     * @return void
     *
     * @spec openspec/specs/semantic-invoice-consume/spec.md#scenario-handed-off-invoice-links-to-its-contract
     */
    public function testHandedOffInvoiceHoldsTheContractPointerTheHandoffWrites(): void
    {
        $fragment = $this->fragment();
        $schemas  = $fragment['components']['schemas'];
        $handoff  = $schemas['Contract']['x-openregister-handoff'][0];

        self::assertSame(expected: 'contract-to-initial-invoice', actual: $handoff['id']);
        self::assertSame(expected: self::KIND.'Invoice', actual: $handoff['targetSemanticType']);

        $template = $handoff['mapping']['source']['template'];
        self::assertSame(expected: 'shillinq:contract:{{contractNumber}}', actual: $template);

        $byType = [];
        foreach ($fragment['components']['objects'] as $object) {
            $byType[$object['@self']['schema']] = $object;
        }

        $written = str_replace(search: '{{contractNumber}}', replace: $byType['Contract']['contractNumber'], subject: $template);
        self::assertSame(expected: $written, actual: $byType['ARInvoice']['sourceContractReference']);
        self::assertSame(
            expected: 'sourceContractReference',
            actual: $schemas['ARInvoice']['configuration']['handoffContract'][self::KIND.'Invoice']['source']
        );
    }

    /**
     * The demo handed-off invoice is a draft that points at its demo contract.
     *
     * @return void
     */
    public function testDemoHandedOffInvoiceIsADraftLinkedToItsContract(): void
    {
        $objects = $this->fragment()['components']['objects'];
        $byType  = [];
        foreach ($objects as $object) {
            $byType[$object['@self']['schema']] = $object;
        }

        self::assertSame(expected: 'draft', actual: $byType['ARInvoice']['lifecycleState']);
        $expected = 'shillinq:contract:'.$byType['Contract']['contractNumber'];

        self::assertSame(expected: $expected, actual: $byType['ARInvoice']['sourceContractReference']);
    }

    /**
     * A handed-off Contract or invoice notifies the finance group, and only when its provenance pointer is set.
     *
     * @return void
     */
    public function testHandoffNotificationsGoToTheFinanceGroupOnlyWithProvenance(): void
    {
        $schemas = $this->fragment()['components']['schemas'];
        $cases   = [
            ['Contract', 'sourceQuoteReference', 'contractNumber'],
            ['ARInvoice', 'sourceContractReference', 'invoiceNumber'],
        ];
        foreach ($cases as [$schema, $provenance, $number]) {
            $rule = $schemas[$schema]['x-openregister-notifications']['handoffReceived'];

            self::assertTrue(condition: $rule['enabled'], message: $schema);
            self::assertSame(expected: 'created', actual: $rule['trigger']['type'], message: $schema);
            // The rule fires only when the provenance pointer holds a value, so an operator-created object stays silent.
            $filter = ['field' => $provenance, 'operator' => 'notIn', 'values' => ['']];
            self::assertSame(expected: $filter, actual: $rule['trigger']['filter'], message: $schema);

            $groups = [];
            foreach ($rule['recipients'] as $recipient) {
                if ($recipient['kind'] === 'groups') {
                    $groups = array_merge($groups, $recipient['groups']);
                }
            }

            self::assertContains(needle: 'shillinq-finance', haystack: $groups, message: $schema);

            // Metadata only: the subject names the number, in both languages, and carries no amount.
            foreach (['nl', 'en'] as $language) {
                $subject = $rule['subject'][$language];
                self::assertStringContainsString(needle: '{{'.$number.'}}', haystack: $subject, message: $schema.' '.$language);
                self::assertStringNotContainsStringIgnoringCase(needle: 'amount', haystack: $subject, message: $schema.' '.$language);
            }
        }
    }
}
