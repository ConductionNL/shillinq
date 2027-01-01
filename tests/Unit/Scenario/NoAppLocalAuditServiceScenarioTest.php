<?php

/**
 * Scenario of bookkeeping-rekenkamer-audit-pack: the app keeps no audit service
 * of its own, because OpenRegister's audit trail is the one source (ADR-022).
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the lib/ tree holds no generic app-local audit service or audit-trail mapper.
 */
final class NoAppLocalAuditServiceScenarioTest extends TestCase
{
    /**
     * Scenario: reviewer rejects app-local audit service (the app half).
     *
     * @return void
     */
    public function testNoGenericAuditServiceOrAuditTrailMapperExistsInLib(): void
    {
        $lib = dirname(__DIR__, 3) . '/lib';

        $forbidden = [
            'Service/AuditService.php',
            'Service/AuditTrailService.php',
            'Service/AuditLogService.php',
            'Db/AuditTrailMapper.php',
            'Db/AuditTrail.php',
        ];

        foreach ($forbidden as $path) {
            $this->assertFileDoesNotExist(filename: $lib . '/' . $path, message: $path . ' is an app-local audit store that ADR-022 forbids.');
        }

        $this->assertDirectoryExists(directory: $lib . '/Service', message: 'lib/Service was not found.');
    }
}
