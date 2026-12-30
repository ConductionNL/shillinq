<?php

/**
 * Scenario tests for the "schema validator accepts a minimal object" scenarios.
 *
 * Each test validates a minimal object against the real merged register schema
 * and then removes one required field to prove the acceptance is the schema's
 * doing and not an empty check.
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
 * @spec openspec/specs/bookkeeping-lease-contracts/spec.md
 * @spec openspec/specs/recurring-revenue-recognition/spec.md
 * @spec openspec/specs/bookkeeping-ifrs15-revenue/spec.md
 * @spec openspec/specs/bookings-create-appointment/spec.md
 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md
 * @spec openspec/specs/bookings-availability-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the schemas accept the minimal objects their specs describe.
 */
class SchemaAcceptanceScenariosTest extends TestCase
{
    /**
     * A lease contract carrying only the required fields.
     *
     * @return array<string,mixed>
     */
    private function lease(): array
    {
        return [
            'leaseNumber'              => 'L-001',
            'counterparty'             => 'Lease BV',
            'description'              => 'Company car',
            'assetClass'               => 'vehicle',
            'commencementDate'         => '2026-01-01',
            'endDate'                  => '2029-01-01',
            'nonCancellableTermMonths' => 36,
            'paymentFrequency'         => 'monthly',
            'paymentTiming'            => 'in-advance',
            'basePaymentAmount'        => 450.0,
            'paymentCurrency'          => 'EUR',
            'ibrPercent'               => 3.5,
            'ibrDerivationMethod'      => 'group-policy',
            'classification'           => 'IFRS16-capitalised',
            'status'                   => 'draft',
            'administrationId'         => 'adm-1',
        ];
    }

    /**
     * Scenario: schema validator accepts a minimal lease contract.
     *
     * @return void
     */
    public function testALeaseContractWithOnlyItsRequiredFieldsPasses(): void
    {
        $lease = $this->lease();
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'LeaseContract', object: $lease));

        $required = RegisterSchema::schema(slug: 'LeaseContract')['required'];
        $this->assertEqualsCanonicalizing(expected: $required, actual: array_keys($lease), message: 'the object carries exactly the required fields');

        unset($lease['ibrPercent']);
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'LeaseContract', object: $lease));
    }

    /**
     * Scenario: schema validator accepts an order with an indefinite term and no contract.
     *
     * @return void
     *
     * @spec openspec/specs/recurring-revenue-recognition/spec.md#scenario-schema-validator-accepts-an-order-with-an-indefinite-term-and-no-contract
     */
    public function testAnActiveOrderWithoutTermEndOrContractPasses(): void
    {
        $order = [
            'orderId'           => 'so-1',
            'enterpriseId'      => 'ent-1',
            'administrationId'  => 'adm-1',
            'customerId'        => 'cust-1',
            'orderDate'         => '2026-01-01',
            'termStart'         => '2026-01-01',
            'termEnd'           => null,
            'status'            => 'active',
            'currency'          => 'EUR',
            'orderNumber'       => 'SO-0001',
            'customerReference' => 'PO-77',
        ];
        $this->assertArrayNotHasKey(key: 'contractId', array: $order);
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'SalesOrder', object: $order));

        $order['termStart'] = 'not-a-date';
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'SalesOrder', object: $order));
    }

    /**
     * Scenario: schema validator accepts a simple one-PO contract.
     *
     * @return void
     */
    public function testARevenueContractNeedsNoContractLifecycleField(): void
    {
        $contract = [
            'contractNumber'     => 'RC-001',
            'customerId'         => 'cust-1',
            'signedAt'           => '2026-01-05',
            'startDate'          => '2026-01-05',
            'fixedConsideration' => 12000.0,
            'currency'           => 'EUR',
            'lifecycleState'     => 'draft',
            'administrationId'   => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RevenueContract', object: $contract));

        $schema = RegisterSchema::schema(slug: 'RevenueContract');
        $this->assertEqualsCanonicalizing(expected: array_keys($contract), actual: $schema['required']);
        $this->assertArrayNotHasKey(key: 'contractType', array: $schema['properties']);
        $this->assertArrayNotHasKey(key: 'status', array: $schema['properties']);

        $po = [
            'contractId'         => 'rc-1',
            'description'        => 'Implementation service completed on site',
            'satisfactionPattern' => 'point-in-time',
            'sspAmount'          => 12000.0,
            'statusAtPeriodEnd'  => 'not-started',
            'administrationId'   => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'PerformanceObligation', object: $po));

        $event = [
            'poId'             => 'po-1',
            'contractId'       => 'rc-1',
            'periodStart'      => '2026-03-31',
            'periodEnd'        => '2026-03-31',
            'recognisedAmount' => 12000.0,
            'basisDescription' => 'Completed on site',
            'administrationId' => 'adm-1',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RevenueRecognitionEvent', object: $event));
    }

    /**
     * Scenario: validator rejects an invalid status enum.
     *
     * @return void
     */
    public function testAnAppointmentWithAnUnknownStatusIsRefused(): void
    {
        $appointment = [
            'administrationId' => 'adm-1',
            'appointmentId'    => 'apt-001',
            'startTime'        => '2026-05-22T10:00:00Z',
            'endTime'          => '2026-05-22T10:30:00Z',
            'serviceId'        => 'svc-001',
            'resourceId'       => 'res-001',
            'customerId'       => 'cust-001',
            'status'           => 'pending_confirmation',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Appointment', object: $appointment), message: 'base is valid');

        $errors = RegisterSchema::errors(slug: 'Appointment', object: ['status' => 'booked'] + $appointment);

        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'status', haystack: (string) json_encode($errors));
    }

    /**
     * Scenario: a minimal appointment object is created successfully.
     *
     * @return void
     *
     * @spec openspec/specs/bookings-create-appointment/spec.md#scenario-a-minimal-appointment-object-is-created-successfully
     */
    public function testAMinimalAppointmentCarryingOnlyItsRequiredFieldsPasses(): void
    {
        $appointment = [
            'administrationId' => 'adm-1',
            'appointmentId'    => 'apt-001',
            'startTime'        => '2026-05-22T10:00:00Z',
            'endTime'          => '2026-05-22T10:30:00Z',
            'serviceId'        => 'svc-001',
            'resourceId'       => 'res-001',
            'customerId'       => 'cust-001',
            'status'           => 'pending_confirmation',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Appointment', object: $appointment));

        $required = RegisterSchema::schema(slug: 'Appointment')['required'];
        $this->assertEqualsCanonicalizing(
            expected: $required,
            actual: array_keys($appointment),
            message: 'the object carries exactly the required fields'
        );

        // `status` is required too, but its default (pending_confirmation) fills it before validation.
        foreach (['appointmentId', 'startTime', 'endTime', 'serviceId', 'resourceId', 'customerId'] as $field) {
            $incomplete = $appointment;
            unset($incomplete[$field]);
            $errors = RegisterSchema::errors(slug: 'Appointment', object: $incomplete);
            $this->assertNotSame(expected: [], actual: $errors, message: $field . ' is required');
        }
    }

    /**
     * A payee carrying only its required fields plus the type.
     *
     * @return array<string,mixed>
     */
    private function payee(): array
    {
        return [
            'vendorNumber'     => 'V-010',
            'name'             => 'Jan de Vries',
            'payeeType'        => 'freelancer',
            'paymentTermDays'  => 14,
            'administrationId' => 'adm-1',
            'lifecycleState'   => 'active',
        ];
    }

    /**
     * Scenario: payee validates a freelancer.
     *
     * @return void
     */
    public function testAFreelancerPayeeValidates(): void
    {
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Payee', object: $this->payee()));

        $unknownType = ['payeeType' => 'pirate'] + $this->payee();
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'Payee', object: $unknownType));
    }

    /**
     * Scenario: bankAccount object and folded financial fields validate.
     *
     * @return void
     */
    public function testAPayeeBankAccountObjectAndFoldedFinancialFieldsValidate(): void
    {
        $payee = $this->payee() + [
            'bankAccount' => ['iban' => 'NL00BANK0123456789', 'bic' => 'BANKNL2A', 'accountHolderName' => 'Jan de Vries'],
            'creditLimit' => 5000,
            'apBalance'   => 1250,
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Payee', object: $payee));

        $schema = RegisterSchema::schema(slug: 'Payee');
        foreach (['iban', 'bic', 'swift'] as $flat) {
            $this->assertArrayNotHasKey(key: $flat, array: $schema['properties'], message: 'no top-level ' . $flat);
            $this->assertNotContains(needle: $flat, haystack: $schema['required']);
        }

        $payee['creditLimit'] = 'lots';
        $this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'Payee', object: $payee));
    }

    /**
     * A resource break that satisfies every required field.
     *
     * @return array<string,mixed>
     */
    private function resourceBreak(): array
    {
        return [
            'administrationId' => 'adm-1',
            'resourceBreakId'  => 'brk-1',
            'availabilityRule' => 'rule-1',
            'breakType'        => 'lunch',
            'dayOfWeek'        => 'monday',
            'startTime'        => '12:00',
            'endTime'          => '13:00',
            'status'           => 'active',
        ];
    }

    /**
     * Scenarios: reject break with invalid time string, reject break with unknown day of week.
     *
     * @return void
     */
    public function testABreakWithAnInvalidTimeOrDayIsRefused(): void
    {
        $base = RegisterSchema::errors(slug: 'ResourceBreak', object: $this->resourceBreak());
        $this->assertSame(expected: [], actual: $base, message: 'base is valid');

        $time = RegisterSchema::errors(slug: 'ResourceBreak', object: ['startTime' => '25:99'] + $this->resourceBreak());
        $this->assertNotSame(expected: [], actual: $time);
        $this->assertStringContainsString(needle: 'startTime', haystack: (string) json_encode($time));

        $day = RegisterSchema::errors(slug: 'ResourceBreak', object: ['dayOfWeek' => 'funday'] + $this->resourceBreak());
        $this->assertNotSame(expected: [], actual: $day);
        $this->assertStringContainsString(needle: 'dayOfWeek', haystack: (string) json_encode($day));
    }

    /**
     * Scenario: reject constraint with negative buffer.
     *
     * @return void
     */
    public function testAConstraintWithANegativeBufferIsRefused(): void
    {
        $constraint = [
            'administrationId'    => 'adm-1',
            'bookingConstraintId' => 'bc-1',
            'availabilityRule'    => 'rule-1',
            'status'              => 'active',
        ];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'BookingConstraint', object: $constraint), message: 'base is valid');

        $errors = RegisterSchema::errors(slug: 'BookingConstraint', object: ['preBufferMinutes' => -5] + $constraint);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'preBufferMinutes', haystack: (string) json_encode($errors));
    }

    /**
     * A catalogue Service that satisfies every required field.
     *
     * @return array<string,mixed>
     */
    private function catalogueService(): array
    {
        return [
            'serviceId'        => 'svc-1',
            'administrationId' => 'adm-1',
            'code'             => 'haircut',
            'name'             => 'Haircut',
            'duration'         => 30,
            'prepareTime'      => 0,
            'bufferBefore'     => 0,
            'bufferAfter'      => 0,
            'basePrice'        => 25.00,
            'currency'         => 'EUR',
            'dynamicPricing'   => false,
            'serviceCategory'  => 'Hair',
            'status'           => 'active',
        ];
    }

    /**
     * Scenarios: a salon haircut with prepare time and turnover buffer, a consultant visit with travel buffers
     * and a non-scheduled subscription with zero duration and buffers all validate; a negative buffer does not.
     *
     * @return void
     */
    public function testServiceTimingOfASalonAConsultantAndASubscriptionValidates(): void
    {
        $shapes = [
            'salon'        => ['duration' => 30, 'prepareTime' => 5, 'bufferBefore' => 0, 'bufferAfter' => 15],
            'consultant'   => ['duration' => 60, 'prepareTime' => 0, 'bufferBefore' => 15, 'bufferAfter' => 15],
            'subscription' => ['name' => 'Monthly Plan', 'duration' => 0, 'prepareTime' => 0, 'bufferBefore' => 0, 'bufferAfter' => 0],
        ];
        foreach ($shapes as $label => $shape) {
            $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Service', object: $shape + $this->catalogueService()), message: $label);
        }

        $errors = RegisterSchema::errors(slug: 'Service', object: ['bufferAfter' => -1] + $this->catalogueService());
        $this->assertStringContainsString(needle: 'bufferAfter', haystack: (string) json_encode($errors));
    }
}
