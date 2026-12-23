<?php

// SPDX-License-Identifier: Apache-2.0

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Verifies the unauthenticated `/healthz` readiness endpoint.
 *
 * @internal
 */
final class HealthControllerTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHealthzReturnsMinimalReadinessJson(): void
    {
        $res = $this->get('healthz');
        $res->assertStatus(200);

        $json = json_decode((string) $res->getJSON(), true);
        $this->assertIsArray($json);
        $this->assertSame('ok', $json['status'] ?? null);
        $this->assertSame('ok', $json['db'] ?? null);
        $this->assertNotEmpty($json['version'] ?? '');
        $this->assertContains($json['boot_slot'] ?? '', ['A', 'B']);
        $this->assertArrayNotHasKey('password', $json);
        $this->assertArrayNotHasKey('hostname', $json);
    }
}
