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

    public function testEvaluateDomainCoversSafeSearchDohCategoryAndOverrides(): void
    {
        $profile = [
            'enforce_safesearch'   => 1,
            'youtube_restricted'   => 1,
            'block_doh_dot'        => 1,
            'categories'           => ['social_media' => 'block', 'ai_tools' => 'monitor'],
            'custom_allow_domains' => 'facebook.com',
            'custom_block_domains' => 'distraction.example',
        ];

        $ss = WebShieldProfileModel::evaluateDomain($profile, 'https://www.google.com/search?q=test');
        $this->assertSame('redirect', $ss['verdict']);
        $this->assertSame('safesearch', $ss['category']);

        $yt = WebShieldProfileModel::evaluateDomain($profile, 'www.youtube.com');
        $this->assertSame('redirect', $yt['verdict']);
        $this->assertSame('youtube_safe', $yt['category']);

        $doh = WebShieldProfileModel::evaluateDomain($profile, 'dns.google');
        $this->assertSame('block', $doh['verdict']);
        $this->assertSame('anti_doh', $doh['category']);

        // Whitelist overrides blocked social_media category
        $wl = WebShieldProfileModel::evaluateDomain($profile, 'm.facebook.com');
        $this->assertSame('allow', $wl['verdict']);
        $this->assertSame('whitelist', $wl['category']);

        // Other social_media domain still blocked
        $sm = WebShieldProfileModel::evaluateDomain($profile, 'tiktok.com');
        $this->assertSame('block', $sm['verdict']);
        $this->assertSame('social_media', $sm['category']);

        // Monitored category
        $ai = WebShieldProfileModel::evaluateDomain($profile, 'chatgpt.com');
        $this->assertSame('monitor', $ai['verdict']);

        // Custom blacklist
        $bl = WebShieldProfileModel::evaluateDomain($profile, 'sub.distraction.example');
        $this->assertSame('block', $bl['verdict']);
        $this->assertSame('blacklist', $bl['category']);
    }
}
