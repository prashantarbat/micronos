<?php

// SPDX-License-Identifier: Apache-2.0

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for live nftables per-rule hit counters (`GET /firewall/rules/counters`).
 *
 * @internal
 */
final class FirewallCountersTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh   = false;

    public function testCountersEndpointReturnsStructuredRuleCounts(): void
    {
        $result = $this->withSession([
            'user_id'          => 'usr_superadmin',
            'username'         => 'Ministrator',
            'is_superadmin'    => 1,
            'permissions'      => ['firewall.rules.view'],
            'user_permissions' => ['firewall.rules.view'],
        ])->get('firewall/rules/counters');

        $result->assertOK();
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertTrue($json['success'] ?? false);
        $this->assertArrayHasKey('counters', $json);
        $this->assertArrayHasKey('by_comment', $json);
    }
}
