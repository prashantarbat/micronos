<?php

// SPDX-License-Identifier: Apache-2.0

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for the Diagnostic Toolkit Web UI endpoints & RBAC guards.
 *
 * @internal
 */
final class DiagnosticToolkitTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh   = false;

    private function adminSession(): array
    {
        return [
            'user_id'          => 'usr_superadmin',
            'username'         => 'Ministrator',
            'is_superadmin'    => 1,
            'permissions'      => ['system.info.view', 'diag.ping', 'diag.arp.view', 'diag.telnet', 'diag.scan', 'diag.tls', 'diag.http', 'diag.iperf'],
            'user_permissions' => ['system.info.view', 'diag.ping', 'diag.arp.view', 'diag.telnet', 'diag.scan', 'diag.tls', 'diag.http', 'diag.iperf'],
        ];
    }

    public function testDiagnosticsPageIncludesAdvancedToolkitTab(): void
    {
        $result = $this->withSession($this->adminSession())->get('diag');
        $result->assertOK();
        $result->assertSee('Advanced Toolkit');
        $result->assertSee('btnRunToolkit');
        $result->assertSee('Support Bundle');
    }

    public function testSupportBundleReturnsSanitizedJson(): void
    {
        $result = $this->withSession($this->adminSession())->get('diag/support-bundle');
        $result->assertOK();
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertTrue($json['redacted'] ?? false);
        $this->assertArrayHasKey('appliance', $json);
        $this->assertArrayHasKey('boot_slots', $json);
        $this->assertArrayNotHasKey('password', $json);
    }

    public function testToolsEndpointReturnsToolkitInventory(): void
    {
        $result = $this->withSession($this->adminSession())->get('diag/tools');
        $result->assertOK();
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertTrue($json['success'] ?? false);
        $this->assertArrayHasKey('tools', $json);
    }

    private function postWithCsrf(string $uri, array $payload)
    {
        return $this->withSession($this->adminSession())->post($uri, $payload + [csrf_token() => csrf_hash()]);
    }

    public function testTelnetProbeReturnsStructuredOutput(): void
    {
        $result = $this->postWithCsrf('diag/telnet', [
            'host' => '1.1.1.1',
            'port' => '443',
        ]);
        $result->assertOK();
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertTrue($json['success'] ?? false);
        $this->assertSame('telnet', $json['tool'] ?? null);
    }

    public function testNmapRequiresExplicitAuthorizationCheckbox(): void
    {
        $result = $this->postWithCsrf('diag/nmap', [
            'target'     => '10.10.10.0/24',
            'profile'    => 'quick',
            'authorized' => '0',
        ]);
        $result->assertStatus(422);
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertFalse($json['success'] ?? true);
        $this->assertSame('blocked', $json['status'] ?? null);
    }

    public function testNmapRunsWhenAuthorized(): void
    {
        $result = $this->postWithCsrf('diag/nmap', [
            'target'     => '10.10.10.0/24',
            'profile'    => 'quick',
            'authorized' => '1',
        ]);
        $result->assertOK();
        $json = json_decode((string) $result->getJSON(), true);
        $this->assertTrue($json['success'] ?? false);
        $this->assertSame('nmap', $json['tool'] ?? null);
    }

    public function testRemainingToolkitEndpointsRespondCleanly(): void
    {
        $cases = [
            ['diag/mtr',        ['host' => '1.1.1.1', 'cycles' => '3']],
            ['diag/dns-query',  ['name' => 'example.com', 'type' => 'A']],
            ['diag/whois',      ['object' => 'AS13335']],
            ['diag/arping',     ['interface' => 'eth1', 'target' => '10.10.10.1', 'count' => '2']],
            ['diag/sockets',    ['listen' => '1', 'tcp' => '1', 'udp' => '1']],
            ['diag/tls-probe',  ['host' => 'cloudflare.com', 'port' => '443']],
            ['diag/http-probe', ['url' => 'https://1.1.1.1', 'method' => 'HEAD']],
            ['diag/iperf3',     ['host' => '10.10.10.1', 'port' => '5201', 'time' => '5']],
            ['diag/ethtool',    ['interface' => 'eth0', 'mode' => 'link']],
        ];

        foreach ($cases as [$uri, $payload]) {
            $result = $this->postWithCsrf($uri, $payload);
            $result->assertOK();
            $json = json_decode((string) $result->getJSON(), true);
            $this->assertTrue($json['success'] ?? false, "Expected success=true for {$uri}");
            $this->assertNotEmpty($json['output'] ?? '', "Expected non-empty output for {$uri}");
        }
    }
}
