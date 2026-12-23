<?php

// SPDX-License-Identifier: Apache-2.0

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for the Prometheus /metrics endpoint.
 *
 * @internal
 */
final class MetricsControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh   = false;

    public function testMetricsRendersPrometheusExpositionForAuthenticatedOperator(): void
    {
        $result = $this->withSession([
            'user_id'          => 'usr_superadmin',
            'username'         => 'Ministrator',
            'is_superadmin'    => 1,
            'permissions'      => ['system.info.view'],
            'user_permissions' => ['system.info.view'],
        ])->get('metrics');

        $result->assertOK();
        $body = (string) $result->getBody();
        $this->assertStringContainsString('micronos_info{version="', $body);
        $this->assertStringContainsString('micronos_firewall_rules_total ', $body);
        $this->assertStringContainsString('micronos_interfaces_total ', $body);
        $this->assertStringContainsString('micronos_captive_sessions_active ', $body);
    }

    public function testMetricsRejectsUnauthenticatedRequests(): void
    {
        $result = $this->get('metrics');
        $result->assertStatus(401);
    }

    public function testMetricsAllowsValidBearerToken(): void
    {
        putenv('MICRON_METRICS_TOKEN=test-prom-token-12345');
        try {
            $result = $this->withHeaders(['Authorization' => 'Bearer test-prom-token-12345'])->get('metrics');
            $result->assertOK();
            $this->assertStringContainsString('micronos_info{version="', (string) $result->getBody());
        } finally {
            putenv('MICRON_METRICS_TOKEN');
        }
    }
}
