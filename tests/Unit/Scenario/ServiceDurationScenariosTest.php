<?php

/**
 * Scenario test: the Service schema refuses a negative duration.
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
 * @spec openspec/specs/bookings-service-catalog/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the merged Service schema keeps a duration at zero or above.
 */
class ServiceDurationScenariosTest extends TestCase
{
    /**
     * Scenario: a service with a negative duration is refused, naming the duration.
     *
     * @return void
     */
    public function testAServiceWithANegativeDurationIsRefused(): void
    {
        $service = [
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
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Service', object: $service), message: 'base is valid');
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Service', object: ['duration' => 0] + $service), message: 'zero is allowed');

        $errors = (string) json_encode(RegisterSchema::errors(slug: 'Service', object: ['duration' => -10] + $service));
        $this->assertStringContainsString(needle: 'duration', haystack: $errors);
        $this->assertStringContainsString(needle: 'greater than or equal to 0', haystack: $errors);
    }
}
