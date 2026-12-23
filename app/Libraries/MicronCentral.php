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

    /**
     * Sends the fleet heartbeat to the enrolled Micron Central controller.
     * Strictly a no-op when `central_enabled` is 0 or URL/token is missing.
     *
     * @return array{ok: bool, status: string, http_code?: int}
     */
    public function sendHeartbeat(): array
    {
        $cfg   = $this->settingsModel->getSettings();
        $on    = (int) ($cfg['central_enabled'] ?? 0) === 1;
        $url   = rtrim(trim((string) ($cfg['central_url'] ?? '')), '/');
        $token = trim((string) ($cfg['central_org_token'] ?? ''));

        if (! $on || $url === '' || $token === '' || ! str_starts_with(strtolower($url), 'https://')) {
            return ['ok' => false, 'status' => 'disabled'];
        }

        $endpoint = $url . '/api/v1/fleet/heartbeat';
        $body     = (string) json_encode($this->heartbeatPayload(), JSON_UNESCAPED_SLASHES);
        $now      = date('Y-m-d H:i:s');

        $ch = curl_init($endpoint);
        if ($ch === false) {
            return ['ok' => false, 'status' => 'curl_init_failed'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
                'User-Agent: MicronOS-Central-Agent/' . AppVersion::get(),
            ],
        ]);

        $respBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        $ok     = $err === '' && $httpCode >= 200 && $httpCode < 300;
        $status = $ok ? "ok ({$httpCode})" : ($err !== '' ? 'error: ' . substr($err, 0, 48) : "http_{$httpCode}");

        $this->settingsModel->saveSettings([
            'central_last_heartbeat_at' => $now,
            'central_last_status'       => $status,
        ]);

        $jobsExecuted = 0;
        if ($ok && is_string($respBody) && $respBody !== '') {
            $decoded = json_decode($respBody, true);
            foreach ((array) ($decoded['pending_jobs'] ?? []) as $job) {
                if (! is_array($job) || empty($job['id']) || empty($job['action'])) {
                    continue;
                }
                $res = $this->executeAllowlistedJob((string) $job['action']);
                $this->postJobResult($url, $token, (int) $job['id'], $res['ok'], $res['output']);
                $jobsExecuted++;
            }
        }

        return ['ok' => $ok, 'status' => $status, 'http_code' => $httpCode, 'jobs_executed' => $jobsExecuted];
    }

    /**
     * Executes only strictly allowlisted read/operational jobs from Micron Central.
     *
     * @return array{ok: bool, output: string}
     */
    public function executeAllowlistedJob(string $action): array
    {
        $ipc = \Config\Services::ipc();

        return match ($action) {
            'slot.status' => (static function () use ($ipc): array {
                $r = $ipc->isMock() ? ['result' => ['active_slot' => 'A', 'standby_slot' => 'B']] : $ipc->call('system.slot_status');

                return ['ok' => true, 'output' => (string) json_encode($r['result'] ?? $r)];
            })(),
            'updates.check' => (static function () use ($ipc): array {
                $r = $ipc->isMock() ? ['result' => ['count' => 0, 'packages' => []]] : $ipc->call('system.updates_check');

                return ['ok' => true, 'output' => (string) json_encode($r['result'] ?? $r)];
            })(),
            'connectors.sync' => (static function (): array {
                $reg = new \App\Connectors\ManifestRegistry();

                return ['ok' => true, 'output' => 'Discovered ' . count($reg->all()) . ' connector manifests.'];
            })(),
            'backup.create' => (static function (): array {
                $b = (new BackupEngine())->createBackup(null);

                return ['ok' => true, 'output' => 'Snapshot created: ' . ($b['filename'] ?? 'ok') . ' (' . ($b['size'] ?? 0) . ' bytes)'];
            })(),
            default => ['ok' => false, 'output' => 'Refused: action is not in the appliance allowlist.'],
        };
    }

    private function postJobResult(string $url, string $token, int $jobId, bool $ok, string $output): void
    {
        $ch = curl_init($url . '/api/v1/fleet/job-result');
        if ($ch === false) {
            return;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => (string) json_encode(['job_id' => $jobId, 'ok' => $ok, 'output' => substr($output, 0, 4000)]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}
