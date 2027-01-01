<?php

/**
 * The guard behind the close transition of a consolidation period: the snapshot
 * is frozen only once every elimination entry is approved.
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
 * @spec openspec/specs/bookkeeping-consolidation-commercial/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\ConsolidationGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Proves canClosePeriod() refuses every period that still has an unapproved elimination.
 */
#[CoversClass(ConsolidationGuard::class)]
#[UsesClass(\OCA\Shillinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class ConsolidationGuardClosePeriodTest extends TestCase
{
    /**
     * Build the guard over an object service that answers the given elimination rows.
     *
     * @param array<int,mixed>|RuntimeException $rows The rows the period's eliminations read as, or an error.
     *
     * @return ConsolidationGuard The guard.
     */
    private function guard(array|RuntimeException $rows): ConsolidationGuard
    {
        // phpcs:disable CustomSniffs.Functions.NamedParameters
        $config = $this->createStub(IAppConfig::class);
        $config->method('getValueString')->willReturn('shillinq');

        $objects = $this->createStub(ObjectServiceInterface::class);
        $objects->method('setRegister')->willReturnSelf();
        $objects->method('setSchema')->willReturnSelf();
        if ($rows instanceof RuntimeException) {
            $objects->method('findAll')->willThrowException($rows);
        } else {
            $objects->method('findAll')->willReturn($rows);
        }

        $guard = new ConsolidationGuard(appConfig: $config, logger: $this->createStub(LoggerInterface::class), objectService: $objects);
        // phpcs:enable CustomSniffs.Functions.NamedParameters

        return $guard;
    }

    /**
     * A period whose every elimination is approved may close.
     *
     * @return void
     */
    public function testAPeriodWithEveryEliminationApprovedMayClose(): void
    {
        $guard = $this->guard(rows: [['reviewStatus' => 'approved'], ['reviewStatus' => 'approved']]);

        $this->assertTrue(condition: $guard->canClosePeriod(periodId: 'period-1'));
    }

    /**
     * A pending or rejected elimination, or none at all, keeps the period open.
     *
     * @return void
     */
    public function testAPeriodWithAnUnapprovedOrNoEliminationMayNotClose(): void
    {
        $withPending = $this->guard(rows: [['reviewStatus' => 'approved'], ['reviewStatus' => 'pending']]);
        $this->assertFalse(condition: $withPending->canClosePeriod(periodId: 'period-2'));
        $this->assertFalse(condition: $this->guard(rows: [['reviewStatus' => 'rejected']])->canClosePeriod(periodId: 'period-3'));
        $withoutStatus = $this->guard(rows: [['amount' => 10]]);
        $this->assertFalse(condition: $withoutStatus->canClosePeriod(periodId: 'period-4'), message: 'A missing status reads as pending.');
        $this->assertFalse(condition: $this->guard(rows: [])->canClosePeriod(periodId: 'period-5'));
    }

    /**
     * Without a period id, or when the read fails, the period stays open (fail closed).
     *
     * @return void
     */
    public function testAnEmptyPeriodIdOrAFailedReadKeepsThePeriodOpen(): void
    {
        $this->assertFalse(condition: $this->guard(rows: [['reviewStatus' => 'approved']])->canClosePeriod(periodId: ''));
        $this->assertFalse(condition: $this->guard(rows: new RuntimeException('read failed'))->canClosePeriod(periodId: 'period-6'));
    }

    /**
     * In the register a closed period can only be archived, and closing it is behind the guard.
     *
     * @return void
     */
    public function testAClosedPeriodCanOnlyBeArchivedAndClosingIsGuarded(): void
    {
        $lifecycle   = RegisterSchema::schema(slug: 'ConsolidationPeriod')['x-openregister-lifecycle'];
        $transitions = $lifecycle['transitions'];

        $leavingClosed = [];
        foreach ($transitions as $name => $transition) {
            if ($transition['from'] === 'closed') {
                $leavingClosed[$name] = $transition['to'];
            }
        }

        $this->assertSame(expected: ['archive' => 'archived'], actual: $leavingClosed);
        $requires = str_replace(search: '\\\\', replace: '\\', subject: $transitions['close']['requires']);
        $this->assertSame(expected: ConsolidationGuard::class . '::canClosePeriod', actual: $requires);
    }
}
