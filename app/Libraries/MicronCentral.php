<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Libraries;

use App\Models\SystemSettingsModel;

/**
 * MicronCentral — Opt-in multi-branch fleet management agent.
 *
 * Extends the lightweight InstallCheckin identity with A/B boot slot state,
 * policy/interface counts, and CVE posture while strictly enforcing a
 * zero-secret invariant (never transmits private keys, passwords, or
 * connector_secrets).
 */
class MicronCentral
{
    public const SCHEMA_VERSION = 1;

    private SystemSettingsModel $settingsModel;

    public function __construct(?SystemSettingsModel $settingsModel = null)
    {
        $this->settingsModel = $settingsModel ?? new SystemSettingsModel();
    }

    /**
     * Returns current enrollment & heartbeat state (never exposes raw token).
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $cfg = $this->settingsModel->getSettings();

        return [
            'enabled'           => (int) ($cfg['central_enabled'] ?? 0) === 1,
            'controller_url'    => (string) ($cfg['central_url'] ?? ''),
            'has_token'         => trim((string) ($cfg['central_org_token'] ?? '')) !== '',
            'enrolled_at'       => (string) ($cfg['central_enrolled_at'] ?? ''),
            'last_heartbeat_at' => (string) ($cfg['central_last_heartbeat_at'] ?? ''),
            'last_status'       => (string) ($cfg['central_last_status'] ?? 'not_enrolled'),
        ];
    }

    /**
     * Enrolls this appliance with a Micron Central controller URL (HTTPS only).
     *
     * @return array{ok: bool, message: string}
     */
    public function enroll(string $url, string $token): array
    {
        $url   = rtrim(trim($url), '/');
        $token = trim($token);

        if ($url === '' || ! str_starts_with(strtolower($url), 'https://')) {
            return ['ok' => false, 'message' => 'Controller URL must start with https://'];
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return ['ok' => false, 'message' => 'Controller URL is not valid.'];
        }
        if (strlen($token) < 12) {
            return ['ok' => false, 'message' => 'Enrollment token must be at least 12 characters.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->settingsModel->saveSettings([
            'central_enabled'     => 1,
            'central_url'         => $url,
            'central_org_token'   => $token,
            'central_enrolled_at' => $now,
            'central_last_status' => 'enrolled',
        ]);

        return ['ok' => true, 'message' => "Enrolled with Micron Central at {$url}."];
    }

    /**
     * Immediately revokes local Micron Central enrollment and clears the token.
     *
     * @return array{ok: bool, message: string}
     */
    public function unenroll(): array
    {
        $this->settingsModel->saveSettings([
            'central_enabled'     => 0,
            'central_url'         => '',
            'central_org_token'   => '',
            'central_enrolled_at' => null,
            'central_last_status' => 'unenrolled',
        ]);

        return ['ok' => true, 'message' => 'Appliance unenrolled from Micron Central.'];
    }

    /**
     * Builds the zero-secret fleet heartbeat payload.
     *
     * @return array<string, mixed>
     */
    public function heartbeatPayload(): array
    {
        $cfg = $this->settingsModel->getSettings();
        $db  = \Config\Database::connect();

        $activeSlot = 'A';
        if (is_file('/etc/micron/boot-slot') && is_readable('/etc/micron/boot-slot')) {
            $raw = strtoupper(trim((string) file_get_contents('/etc/micron/boot-slot')));
            if ($raw === 'A' || $raw === 'B') {
                $activeSlot = $raw;
            }
        }

        $safeCount = static function (string $table, array $where = []) use ($db): int {
            try {
                if (! $db->tableExists($table)) {
                    return 0;
                }
                $b = $db->table($table);
                if ($where !== []) {
                    $b->where($where);
                }

                return (int) $b->countAllResults();
            } catch (\Throwable $e) {
                return 0;
            }
        };

        return [
            'schema'       => self::SCHEMA_VERSION,
            'sent_at'      => gmdate('c'),
            'micron_id'    => (string) ($cfg['micron_id'] ?? ''),
            'hostname'     => (string) ($cfg['hostname'] ?? 'micronos-fw01'),
            'version'      => AppVersion::get(),
            'boot_slot'    => [
                'active'  => $activeSlot,
                'standby' => $activeSlot === 'A' ? 'B' : 'A',
            ],
            'counts'       => [
                'firewall_rules'   => $safeCount('firewall_rules'),
                'interfaces'       => $safeCount('interfaces'),
                'wireguard_peers'  => $safeCount('wireguard_peers'),
                'captive_sessions' => $safeCount('captive_sessions', ['status' => 'active']),
            ],
        ];
    }
}
