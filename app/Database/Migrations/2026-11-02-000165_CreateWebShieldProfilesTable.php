<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates `webshield_profiles` for FortiGate-style certificate-less Web Filtering
 * (Unbound RPZ categories, SafeSearch, YouTube Restricted Mode, DoH/DoT blocking)
 * layered alongside existing Squid + C-ICAP Deep Inspection.
 */
class CreateWebShieldProfilesTable extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('webshield_profiles')) {
            $this->forge->addField([
                'id'                   => ['type' => 'VARCHAR', 'constraint' => 64],
                'name'                 => ['type' => 'VARCHAR', 'constraint' => 120],
                'description'          => ['type' => 'TEXT', 'null' => true],
                'is_active'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'inspection_mode'      => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'certless_dns_sni'],
                'target_zones'         => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => 'all'],
                'enforce_safesearch'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'youtube_restricted'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'block_doh_dot'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'block_quic_udp443'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'categories_json'      => ['type' => 'TEXT', 'null' => true],
                'custom_allow_domains' => ['type' => 'TEXT', 'null' => true],
                'custom_block_domains' => ['type' => 'TEXT', 'null' => true],
                'created_at'           => ['type' => 'DATETIME', 'null' => true],
                'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('webshield_profiles', true);

            $now = date('Y-m-d H:i:s');
            $seeds = [
                [
                    'id'                 => 'strict-corporate',
                    'name'               => 'Strict Corporate',
                    'description'        => 'Blocks security threats, adult, gambling, piracy, cryptomining, ads & proxy bypass; monitors social media and AI tools.',
                    'is_active'          => 1,
                    'inspection_mode'    => 'certless_dns_sni',
                    'target_zones'       => 'all',
                    'enforce_safesearch' => 1,
                    'youtube_restricted' => 0,
                    'block_doh_dot'      => 1,
                    'block_quic_udp443'  => 0,
                    'categories_json'    => json_encode([
                        'malware'          => 'block',
                        'phishing'         => 'block',
                        'cryptomining'     => 'block',
                        'adult'            => 'block',
                        'gambling'         => 'block',
                        'piracy_torrents'  => 'block',
                        'vpn_proxy_bypass' => 'block',
                        'ads_trackers'     => 'block',
                        'social_media'     => 'monitor',
                        'streaming'        => 'monitor',
                        'gaming'           => 'block',
                        'ai_tools'         => 'monitor',
                    ]),
                    'custom_allow_domains' => '',
                    'custom_block_domains' => '',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ],
                [
                    'id'                 => 'guest-wifi',
                    'name'               => 'Guest Wi-Fi',
                    'description'        => 'Blocks malware, phishing, adult, gambling & piracy while permitting social media and streaming.',
                    'is_active'          => 0,
                    'inspection_mode'    => 'certless_dns_sni',
                    'target_zones'       => 'opt1',
                    'enforce_safesearch' => 0,
                    'youtube_restricted' => 0,
                    'block_doh_dot'      => 1,
                    'block_quic_udp443'  => 0,
                    'categories_json'    => json_encode([
                        'malware'          => 'block',
                        'phishing'         => 'block',
                        'cryptomining'     => 'block',
                        'adult'            => 'block',
                        'gambling'         => 'block',
                        'piracy_torrents'  => 'block',
                        'vpn_proxy_bypass' => 'monitor',
                        'ads_trackers'     => 'allow',
                        'social_media'     => 'allow',
                        'streaming'        => 'allow',
                        'gaming'           => 'allow',
                        'ai_tools'         => 'allow',
                    ]),
                    'custom_allow_domains' => '',
                    'custom_block_domains' => '',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ],
                [
                    'id'                 => 'school-child-safe',
                    'name'               => 'School / Child-Safe',
                    'description'        => 'Maximum content safety with SafeSearch, YouTube Restricted Mode, and strict social/gaming blocks.',
                    'is_active'          => 0,
                    'inspection_mode'    => 'certless_dns_sni',
                    'target_zones'       => 'all',
                    'enforce_safesearch' => 1,
                    'youtube_restricted' => 1,
                    'block_doh_dot'      => 1,
                    'block_quic_udp443'  => 0,
                    'categories_json'    => json_encode([
                        'malware'          => 'block',
                        'phishing'         => 'block',
                        'cryptomining'     => 'block',
                        'adult'            => 'block',
                        'gambling'         => 'block',
                        'piracy_torrents'  => 'block',
                        'vpn_proxy_bypass' => 'block',
                        'ads_trackers'     => 'block',
                        'social_media'     => 'block',
                        'streaming'        => 'monitor',
                        'gaming'           => 'block',
                        'ai_tools'         => 'monitor',
                    ]),
                    'custom_allow_domains' => '',
                    'custom_block_domains' => '',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ],
                [
                    'id'                 => 'monitor-only',
                    'name'               => 'Monitor & Audit Only',
                    'description'        => 'Observes all categories without blocking — ideal for initial deployment baselining.',
                    'is_active'          => 0,
                    'inspection_mode'    => 'certless_dns_sni',
                    'target_zones'       => 'all',
                    'enforce_safesearch' => 0,
                    'youtube_restricted' => 0,
                    'block_doh_dot'      => 0,
                    'block_quic_udp443'  => 0,
                    'categories_json'    => json_encode([
                        'malware'          => 'monitor',
                        'phishing'         => 'monitor',
                        'cryptomining'     => 'monitor',
                        'adult'            => 'monitor',
                        'gambling'         => 'monitor',
                        'piracy_torrents'  => 'monitor',
                        'vpn_proxy_bypass' => 'monitor',
                        'ads_trackers'     => 'monitor',
                        'social_media'     => 'monitor',
                        'streaming'        => 'monitor',
                        'gaming'           => 'monitor',
                        'ai_tools'         => 'monitor',
                    ]),
                    'custom_allow_domains' => '',
                    'custom_block_domains' => '',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ],
            ];
            $this->db->table('webshield_profiles')->insertBatch($seeds);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('webshield_profiles', true);
    }
}
