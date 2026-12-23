<?php

// SPDX-License-Identifier: Apache-2.0

use App\Libraries\MicronCentral;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Unit tests for the Micron Central opt-in fleet agent.
 *
 * @internal
 */
final class MicronCentralTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $refresh   = false;

    public function testEnrollRejectsPlainHttpAndShortToken(): void
    {
        $central = new MicronCentral();

        $r1 = $central->enroll('http://central.example.com', 'valid-token-123456');
        $this->assertFalse($r1['ok']);

        $r2 = $central->enroll('https://central.example.com', 'short');
        $this->assertFalse($r2['ok']);
    }

    public function testEnrollHeartbeatAndUnenrollLifecycle(): void
    {
        $central = new MicronCentral();

        $res = $central->enroll('https://central.example.com/', 'org-enroll-token-987654');
        $this->assertTrue($res['ok']);

        $st = $central->status();
        $this->assertTrue($st['enabled']);
        $this->assertSame('https://central.example.com', $st['controller_url']);
        $this->assertTrue($st['has_token']);
        $this->assertArrayNotHasKey('central_org_token', $st);

        $hb = $central->heartbeatPayload();
        $this->assertSame(MicronCentral::SCHEMA_VERSION, $hb['schema']);
        $this->assertArrayHasKey('boot_slot', $hb);
        $this->assertArrayHasKey('counts', $hb);
        $this->assertArrayNotHasKey('central_org_token', $hb);
        $this->assertArrayNotHasKey('password', $hb);

        $un = $central->unenroll();
        $this->assertTrue($un['ok']);
        $this->assertFalse($central->status()['enabled']);

        $sent = $central->sendHeartbeat();
        $this->assertFalse($sent['ok']);
        $this->assertSame('disabled', $sent['status']);

        $jobOk = $central->executeAllowlistedJob('slot.status');
        $this->assertTrue($jobOk['ok']);

        $jobBad = $central->executeAllowlistedJob('shell.exec');
        $this->assertFalse($jobBad['ok']);
    }
}
