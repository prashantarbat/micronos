<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Controllers;

use App\Libraries\AppVersion;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Prometheus / OpenMetrics exporter (`GET /metrics`).
 *
 * Accessible to authenticated operators with `system.info.view` OR via a
 * Bearer token matching `MICRON_METRICS_TOKEN` for headless Prometheus /
 * Grafana / LibreNMS scraping.
 */
class Metrics extends BaseController
{
    public function index(): ResponseInterface
    {
        if (! $this->isAuthorized()) {
            return $this->response->setStatusCode(401)->setBody("Unauthorized\n");
        }

        $version = preg_replace('/[^0-9A-Za-z._-]/', '', AppVersion::get());
        $db      = \Config\Database::connect();

        $rulesTotal   = $this->safeCount($db, 'firewall_rules');
        $rulesEnabled = $this->safeCount($db, 'firewall_rules', ['enabled' => 1]);
        $ifacesTotal  = $this->safeCount($db, 'interfaces');
        $wgPeers      = $this->safeCount($db, 'wireguard_peers');
        $captiveAct   = $this->safeCount($db, 'captive_sessions', ['status' => 'active']);

        $uptime   = 0.0;
        $load     = [0.0, 0.0, 0.0];
        $memTotal = 0;
        $memUsed  = 0;

        if (PHP_OS_FAMILY === 'Linux') {
            if (is_readable('/proc/uptime')) {
                $uptime = (float) explode(' ', (string) file_get_contents('/proc/uptime'))[0];
            }
            $sysLoad = @sys_getloadavg();
            if (is_array($sysLoad) && count($sysLoad) >= 3) {
                $load = [(float) $sysLoad[0], (float) $sysLoad[1], (float) $sysLoad[2]];
            }
            if (is_readable('/proc/meminfo')) {
                $mem = [];
                foreach ((array) file('/proc/meminfo') as $line) {
                    if (preg_match('/^(\w+):\s+(\d+)/', (string) $line, $m)) {
                        $mem[$m[1]] = (int) $m[2] * 1024;
                    }
                }
                $memTotal = $mem['MemTotal'] ?? 0;
                $memAvail = $mem['MemAvailable'] ?? (($mem['MemFree'] ?? 0) + ($mem['Buffers'] ?? 0) + ($mem['Cached'] ?? 0));
                $memUsed  = max(0, $memTotal - $memAvail);
            }
        }

        $ipc    = \Config\Services::ipc();
        $health = $ipc->isMock() ? [] : (array) (($ipc->call('system.health')['result'] ?? []));
        $conntrack = (int) ($health['conntrack_active'] ?? 0);

        $lines = [
            '# HELP micronos_info Micron OS build information.',
            '# TYPE micronos_info gauge',
            sprintf('micronos_info{version="%s"} 1', $version),
            '# HELP micronos_uptime_seconds System uptime in seconds.',
            '# TYPE micronos_uptime_seconds counter',
            sprintf('micronos_uptime_seconds %.2f', $uptime),
            '# HELP micronos_load1 1-minute system load average.',
            '# TYPE micronos_load1 gauge',
            sprintf('micronos_load1 %.2f', $load[0]),
            '# HELP micronos_load5 5-minute system load average.',
            '# TYPE micronos_load5 gauge',
            sprintf('micronos_load5 %.2f', $load[1]),
            '# HELP micronos_load15 15-minute system load average.',
            '# TYPE micronos_load15 gauge',
            sprintf('micronos_load15 %.2f', $load[2]),
            '# HELP micronos_memory_total_bytes Total system memory in bytes.',
            '# TYPE micronos_memory_total_bytes gauge',
            'micronos_memory_total_bytes ' . $memTotal,
            '# HELP micronos_memory_used_bytes Used system memory in bytes.',
            '# TYPE micronos_memory_used_bytes gauge',
            'micronos_memory_used_bytes ' . $memUsed,
            '# HELP micronos_conntrack_active Active kernel conntrack sessions.',
            '# TYPE micronos_conntrack_active gauge',
            'micronos_conntrack_active ' . $conntrack,
            '# HELP micronos_firewall_rules_total Total configured firewall policies.',
            '# TYPE micronos_firewall_rules_total gauge',
            'micronos_firewall_rules_total ' . $rulesTotal,
            '# HELP micronos_firewall_rules_enabled Enabled firewall policies.',
            '# TYPE micronos_firewall_rules_enabled gauge',
            'micronos_firewall_rules_enabled ' . $rulesEnabled,
            '# HELP micronos_interfaces_total Configured network interfaces.',
            '# TYPE micronos_interfaces_total gauge',
            'micronos_interfaces_total ' . $ifacesTotal,
            '# HELP micronos_vpn_wireguard_peers_total Configured WireGuard peers.',
            '# TYPE micronos_vpn_wireguard_peers_total gauge',
            'micronos_vpn_wireguard_peers_total ' . $wgPeers,
            '# HELP micronos_captive_sessions_active Active captive portal client sessions.',
            '# TYPE micronos_captive_sessions_active gauge',
            'micronos_captive_sessions_active ' . $captiveAct,
            '',
        ];

        return $this->response
            ->setHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')
            ->setBody(implode("\n", $lines));
    }

    private function isAuthorized(): bool
    {
        $session = session();
        if ($session->get('user_id') !== null) {
            if ((int) $session->get('is_superadmin') === 1) {
                return true;
            }
            $perms = (array) ($session->get('permissions') ?? $session->get('user_permissions') ?? []);
            if (in_array('system.info.view', $perms, true)) {
                return true;
            }
        }

        $expected = trim((string) (getenv('MICRON_METRICS_TOKEN') ?: ($_ENV['MICRON_METRICS_TOKEN'] ?? '')));
        if ($expected === '') {
            try {
                $cfg = (new \App\Models\SystemSettingsModel())->getSettings();
                if ((int) ($cfg['metrics_enabled'] ?? 0) === 1) {
                    $expected = trim((string) ($cfg['metrics_token'] ?? ''));
                }
            } catch (\Throwable $e) {
                $expected = '';
            }
        }
        if ($expected === '') {
            return false;
        }

        $auth = trim((string) $this->request->getHeaderLine('Authorization'));
        if (str_starts_with($auth, 'Bearer ')) {
            $provided = trim(substr($auth, 7));

            return $provided !== '' && hash_equals($expected, $provided);
        }

        return false;
    }

    private function safeCount($db, string $table, array $where = []): int
    {
        try {
            if (! $db->tableExists($table)) {
                return 0;
            }
            $builder = $db->table($table);
            if ($where !== []) {
                $builder->where($where);
            }

            return (int) $builder->countAllResults();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
