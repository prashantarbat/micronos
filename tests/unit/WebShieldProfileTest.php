<?php

// SPDX-License-Identifier: Apache-2.0

namespace Tests\Unit;

use App\Models\WebShieldProfileModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Tests FortiGate-style Web Shield Profile seeding, activation, and RPC compilation.
 *
 * @internal
 */
final class WebShieldProfileTest extends CIUnitTestCase
{
    public function testSeededProfilesAndRpcCompilation(): void
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists('webshield_profiles')) {
            (new \App\Database\Migrations\CreateWebShieldProfilesTable())->up();
        }

        $model    = new WebShieldProfileModel();
        $profiles = $model->allProfiles();
        $this->assertGreaterThanOrEqual(4, count($profiles));

        $this->assertTrue($model->activate('school-child-safe'));
        $active = $model->activeProfile();
        $this->assertNotNull($active);
        $this->assertSame('school-child-safe', $active['id']);
        $this->assertSame(1, (int) $active['enforce_safesearch']);
        $this->assertSame(1, (int) $active['youtube_restricted']);
        $this->assertSame(1, (int) $active['block_doh_dot']);

        $active['custom_allow_domains'] = "trusted.example.com\n*.ok.org";
        $active['custom_block_domains'] = 'bad-site.example, invalid domain!';
        $payload = WebShieldProfileModel::compileRpcPayload($active);

        $this->assertTrue($payload['enforce_safesearch']);
        $this->assertTrue($payload['youtube_restricted']);
        $this->assertTrue($payload['block_doh_dot']);
        $this->assertContains('adult', $payload['blocked_categories']);
        $this->assertContains('social_media', $payload['blocked_categories']);
        $this->assertSame(['trusted.example.com', 'ok.org'], $payload['allow_domains']);
        $this->assertSame(['bad-site.example'], $payload['block_domains']);

        // Restore strict-corporate as active default
        $model->activate('strict-corporate');
    }
}
