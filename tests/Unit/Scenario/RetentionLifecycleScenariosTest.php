<?php

/**
 * Scenarios of bookkeeping-archiefwet-retention that state the shape of the
 * retention schemas and the lifecycle of a document under retention.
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
 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * One test per scenario, over the real merged register.
 */
final class RetentionLifecycleScenariosTest extends TestCase
{
    /**
     * The DocumentRetention lifecycle as imported.
     *
     * @return array<string,mixed>
     */
    private function lifecycle(): array
    {
        RegisterSchema::schema(slug: 'DocumentRetention');

        $schemas = (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas'];

        return $schemas['DocumentRetention']['x-openregister-lifecycle'];
    }//end lifecycle()

    /**
     * Scenario: A policy without a document type is refused.
     *
     * @return void
     */
    public function testAPolicyWithoutADocumentTypeIsRefused(): void
    {
        $policy = ['name' => 'Financial records', 'documentType' => 'invoice', 'retentionYears' => 7];
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'RetentionPolicy', object: $policy));

        unset($policy['documentType']);
        $errors = RegisterSchema::errors(slug: 'RetentionPolicy', object: $policy);
        $this->assertNotSame(expected: [], actual: $errors);
        $this->assertStringContainsString(needle: 'documentType', haystack: (string)json_encode($errors));
    }//end testAPolicyWithoutADocumentTypeIsRefused()

    /**
     * Scenario: The lifecycle names the OpenRegister workflow.
     *
     * @return void
     */
    public function testTheLifecycleNamesTheOpenregisterArchivalDestructionWorkflow(): void
    {
        $this->assertSame(expected: 'openregister:archival-destruction', actual: $this->lifecycle()['consumes']);
    }//end testTheLifecycleNamesTheOpenregisterArchivalDestructionWorkflow()

    /**
     * Scenario: An active document cannot be scheduled for disposal.
     *
     * @return void
     */
    public function testAnActiveDocumentCannotBeScheduledForDisposal(): void
    {
        $transitions = $this->lifecycle()['transitions'];

        $this->assertSame(expected: 'retained', actual: $transitions['scheduleDisposal']['from'], message: 'disposal is offered only after the review kept the document');
        foreach ($transitions as $name => $transition) {
            if ($transition['to'] === 'scheduled-for-deletion') {
                $this->assertNotSame(expected: 'active', actual: $transition['from'], message: $name . ' does not start from active');
            }
        }
    }//end testAnActiveDocumentCannotBeScheduledForDisposal()

    /**
     * Scenario: A review cannot start before its due date (the transition asks the guard).
     *
     * @return void
     */
    public function testTheReviewTransitionIsGuardedByTheDueDateCheck(): void
    {
        $review = $this->lifecycle()['transitions']['initiateReview'];

        $this->assertSame(expected: 'active', actual: $review['from']);
        $this->assertSame(expected: 'under-review', actual: $review['to']);
        $this->assertSame(expected: 'OCA\Shillinq\Guard\RetentionGuard::requiresReview', actual: $review['requires']);
    }//end testTheReviewTransitionIsGuardedByTheDueDateCheck()
}//end class
