<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Models;

use CodeIgniter\Model;

/**
 * FortiGate-style Web Shield Profiles (Certificate-less DNS + SNI + SafeSearch + DoH Blocker)
 * layered cleanly alongside Squid Deep Inspection.
 */
class WebShieldProfileModel extends Model
{
    protected $table            = 'webshield_profiles';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $allowedFields    = [
        'id', 'name', 'description', 'is_active', 'inspection_mode', 'target_zones',
        'enforce_safesearch', 'youtube_restricted', 'block_doh_dot', 'block_quic_udp443',
        'categories_json', 'custom_allow_domains', 'custom_block_domains',
    ];

    /**
     * Grouped category catalog modeled after FortiGuard Web Filtering categories.
     *
     * @var array<string, array<string, array{label: string, desc: string}>>
     */
    public const CATEGORY_GROUPS = [
        'Security Risks' => [
            'malware'      => ['label' => 'Malware & C2', 'desc' => 'Malicious payloads, botnet command-and-control, drive-by exploits'],
            'phishing'     => ['label' => 'Phishing & Fraud', 'desc' => 'Credential harvesting, spoofed banking and brand impersonation'],
            'cryptomining' => ['label' => 'Cryptojacking / Mining', 'desc' => 'Browser-based miners and unauthorized mining pools'],
        ],
        'Adult & Liability' => [
            'adult'           => ['label' => 'Adult / Explicit', 'desc' => 'Adult content, pornography, and mature material'],
            'gambling'        => ['label' => 'Gambling & Betting', 'desc' => 'Online casinos, sports betting, and wagering'],
            'piracy_torrents' => ['label' => 'Piracy & Torrents', 'desc' => 'Torrent trackers, warez, and copyright-infringing hubs'],
        ],
        'Productivity & Bandwidth' => [
            'social_media' => ['label' => 'Social Media', 'desc' => 'Facebook, Instagram, TikTok, X/Twitter, Reddit, Snapchat'],
            'streaming'    => ['label' => 'Video & Audio Streaming', 'desc' => 'Netflix, Twitch, Spotify, high-bandwidth media'],
            'gaming'       => ['label' => 'Online Gaming', 'desc' => 'Game stores, Steam, Roblox, multiplayer platforms'],
            'ai_tools'     => ['label' => 'Generative AI Tools', 'desc' => 'Public LLM chats and unapproved AI data-leak endpoints'],
        ],
        'Bypass & Trackers' => [
            'vpn_proxy_bypass' => ['label' => 'Proxy & VPN Bypass', 'desc' => 'Web proxies, anonymizers, and filter-evasion services'],
            'ads_trackers'     => ['label' => 'Ads & Telemetry Trackers', 'desc' => 'Advertising networks, behavioral trackers, and malvertising'],
        ],
    ];

    /** @return list<string> */
    public static function allCategoryKeys(): array
    {
        $keys = [];
        foreach (self::CATEGORY_GROUPS as $cats) {
            foreach (array_keys($cats) as $k) {
                $keys[] = $k;
            }
        }

        return $keys;
    }

    /** @return list<array<string, mixed>> */
    public function allProfiles(): array
    {
        if (! $this->db->tableExists($this->table)) {
            return [];
        }

        $rows = $this->orderBy('is_active', 'DESC')->orderBy('name', 'ASC')->findAll();
        foreach ($rows as &$r) {
            $r['categories'] = self::decodeCategories((string) ($r['categories_json'] ?? ''));
        }
        unset($r);

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function activeProfile(): ?array
    {
        if (! $this->db->tableExists($this->table)) {
            return null;
        }
        $row = $this->where('is_active', 1)->first() ?? $this->first();
        if (! is_array($row)) {
            return null;
        }
        $row['categories'] = self::decodeCategories((string) ($row['categories_json'] ?? ''));

        return $row;
    }

    public function activate(string $id): bool
    {
        if (! $this->db->tableExists($this->table)) {
            return false;
        }
        $row = $this->find($id);
        if (! is_array($row)) {
            return false;
        }
        $this->db->table($this->table)->update(['is_active' => 0]);

        return (bool) $this->update($id, ['is_active' => 1]);
    }

    /** @return array<string, string> */
    public static function decodeCategories(string $json): array
    {
        $decoded = json_decode($json, true);
        $out     = [];
        foreach (self::allCategoryKeys() as $k) {
            $val     = is_array($decoded) ? (string) ($decoded[$k] ?? 'allow') : 'allow';
            $out[$k] = in_array($val, ['allow', 'monitor', 'block'], true) ? $val : 'allow';
        }

        return $out;
    }

    /**
     * Compiles a profile row into the normalized RPC payload for `webshield.apply`.
     *
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    public static function compileRpcPayload(array $profile): array
    {
        $cats    = is_array($profile['categories'] ?? null)
            ? $profile['categories']
            : self::decodeCategories((string) ($profile['categories_json'] ?? ''));
        $blocked = [];
        foreach ($cats as $cat => $action) {
            if ($action === 'block') {
                $blocked[] = $cat;
            }
        }

        return [
            'profile_id'         => (string) ($profile['id'] ?? 'custom'),
            'profile_name'       => (string) ($profile['name'] ?? 'Custom'),
            'inspection_mode'    => (string) ($profile['inspection_mode'] ?? 'certless_dns_sni'),
            'enforce_safesearch' => ! empty($profile['enforce_safesearch']),
            'youtube_restricted' => ! empty($profile['youtube_restricted']),
            'block_doh_dot'      => ! empty($profile['block_doh_dot']),
            'block_quic_udp443'  => ! empty($profile['block_quic_udp443']),
            'blocked_categories' => $blocked,
            'allow_domains'      => self::parseDomains((string) ($profile['custom_allow_domains'] ?? '')),
            'block_domains'      => self::parseDomains((string) ($profile['custom_block_domains'] ?? '')),
        ];
    }

    /** @return list<string> */
    public static function parseDomains(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $line) {
            $d = strtolower(trim($line));
            $d = ltrim($d, '*.');
            if ($d !== '' && preg_match('/^[a-z0-9][a-z0-9.-]{1,250}\.[a-z]{2,}$/', $d)) {
                $out[] = $d;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Built-in baseline domain map mirrored from micrond for instant verdict previews.
     *
     * @var array<string, list<string>>
     */
    public const BUILTIN_DOMAINS = [
        'social_media'     => ['facebook.com', 'instagram.com', 'tiktok.com', 'x.com', 'twitter.com', 'snapchat.com', 'reddit.com'],
        'streaming'        => ['netflix.com', 'twitch.tv', 'hulu.com', 'disneyplus.com', 'primevideo.com'],
        'gaming'           => ['steampowered.com', 'store.steampowered.com', 'roblox.com', 'epicgames.com', 'ea.com'],
        'gambling'         => ['bet365.com', 'draftkings.com', 'pokerstars.com', '888casino.com'],
        'piracy_torrents'  => ['thepiratebay.org', '1337x.to', 'yts.mx', 'nyaa.si'],
        'vpn_proxy_bypass' => ['hidemyass.com', 'proxysite.com', 'kproxy.com', 'croxyproxy.com'],
        'ads_trackers'     => ['doubleclick.net', 'googlesyndication.com', 'adnxs.com', 'taboola.com', 'outbrain.com'],
        'cryptomining'     => ['coinhive.com', 'minergate.com', 'cryptoloot.pro'],
        'ai_tools'         => ['chat.openai.com', 'chatgpt.com', 'claude.ai', 'character.ai'],
        'adult'            => ['pornhub.com', 'xvideos.com', 'xnxx.com', 'xhamster.com'],
        'malware'          => ['eicar.org'],
        'phishing'         => [],
    ];

    /**
     * Evaluates how a Web Shield profile treats a given domain or URL.
     *
     * @param array<string, mixed> $profile
     *
     * @return array{domain: string, verdict: string, category: string, reason: string}
     */
    public static function evaluateDomain(array $profile, string $input): array
    {
        $raw = strtolower(trim($input));
        $raw = preg_replace('#^https?://#', '', $raw) ?? $raw;
        $raw = explode('/', $raw, 2)[0];
        $raw = explode(':', $raw, 2)[0];
        $dom = ltrim($raw, '*.');

        if ($dom === '' || ! preg_match('/^[a-z0-9][a-z0-9.-]{1,250}\.[a-z]{2,}$/', $dom)) {
            return ['domain' => $dom, 'verdict' => 'invalid', 'category' => 'none', 'reason' => 'Enter a valid domain name (e.g. facebook.com).'];
        }

        $matches = static function (string $host, string $rule): bool {
            return $host === $rule || str_ends_with($host, '.' . $rule);
        };

        foreach (self::parseDomains((string) ($profile['custom_allow_domains'] ?? '')) as $allow) {
            if ($matches($dom, $allow)) {
                return ['domain' => $dom, 'verdict' => 'allow', 'category' => 'whitelist', 'reason' => "Matched Custom Whitelist override ({$allow})"];
            }
        }

        foreach (self::parseDomains((string) ($profile['custom_block_domains'] ?? '')) as $blk) {
            if ($matches($dom, $blk)) {
                return ['domain' => $dom, 'verdict' => 'block', 'category' => 'blacklist', 'reason' => "Matched Custom Blacklist override ({$blk})"];
            }
        }

        if (! empty($profile['enforce_safesearch']) && in_array($dom, ['www.google.com', 'google.com', 'www.bing.com', 'bing.com'], true)) {
            return ['domain' => $dom, 'verdict' => 'redirect', 'category' => 'safesearch', 'reason' => 'SafeSearch CNAME enforced (forcesafesearch.google.com / strict.bing.com)'];
        }

        if (! empty($profile['youtube_restricted']) && in_array($dom, ['www.youtube.com', 'youtube.com', 'm.youtube.com'], true)) {
            return ['domain' => $dom, 'verdict' => 'redirect', 'category' => 'youtube_safe', 'reason' => 'YouTube Restricted Mode CNAME enforced (restrict.youtube.com)'];
        }

        if (! empty($profile['block_doh_dot'])) {
            foreach (['use-application-dns.net', 'dns.google', 'cloudflare-dns.com', 'dns.quad9.net', 'doh.opendns.com', 'dns.nextdns.io'] as $doh) {
                if ($matches($dom, $doh)) {
                    return ['domain' => $dom, 'verdict' => 'block', 'category' => 'anti_doh', 'reason' => 'Blocked by Anti-DoH/DoT Bypass Guardrail (always_nxdomain)'];
                }
            }
        }

        $cats = is_array($profile['categories'] ?? null)
            ? $profile['categories']
            : self::decodeCategories((string) ($profile['categories_json'] ?? ''));

        foreach (self::BUILTIN_DOMAINS as $catKey => $domains) {
            foreach ($domains as $d) {
                if ($matches($dom, $d)) {
                    $act = (string) ($cats[$catKey] ?? 'allow');

                    return [
                        'domain'   => $dom,
                        'verdict'  => $act,
                        'category' => $catKey,
                        'reason'   => sprintf('Matched category "%s" → %s', str_replace('_', ' ', $catKey), strtoupper($act)),
                    ];
                }
            }
        }

        return ['domain' => $dom, 'verdict' => 'allow', 'category' => 'uncategorized', 'reason' => 'No block rule matched — allowed by default'];
    }
}
