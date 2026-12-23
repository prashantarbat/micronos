<?php

// SPDX-License-Identifier: Apache-2.0

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for the Connectors Phase 2 Web UI.
 *
 * @internal
 */
final class ConnectorsControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh   = false;

    public function testConnectorsPageRendersDiscoveredManifests(): void
    {
        $result = $this->withSession([
            'user_id'          => 'usr_superadmin',
            'username'         => 'Ministrator',
            'is_superadmin'    => 1,
            'permissions'      => ['connectors.view', 'connectors.manage'],
            'user_permissions' => ['connectors.view', 'connectors.manage'],
        ])->get('connectors');

        $result->assertOK();
        $result->assertSee('Connector Platform');
        $result->assertSee('Available Connector Manifests');
        $result->assertSee('mdns-reflection');
        $result->assertSee('abusech-feodo');
        $result->assertSee('spamhaus-drop');
        $result->assertSee('oisd-small-dnsbl');
        $result->assertSee('Recent Sync History');
    }
}
