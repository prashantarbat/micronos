<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration 161: Fine-grained RBAC permissions for the Diagnostic Toolkit.
 *
 *   diag.telnet — TCP reachability & banner probe (diag.telnet)
 *   diag.scan   — Bounded Nmap network scans (diag.nmap / diag.nmap_start)
 *   diag.tls    — TLS certificate, protocol & cipher inspection (diag.tls_probe)
 *   diag.http   — HTTP/HTTPS endpoint & timing probe (diag.http)
 *   diag.iperf  — iPerf3 throughput benchmark client (diag.iperf3)
 */
class AddDiagnosticToolkitPermissions extends Migration
{
    private const PERMISSIONS = [
        [
            'id'          => 'perm_diag_telnet',
            'key'         => 'diag.telnet',
            'module'      => 'Diagnostics',
            'label'       => 'TCP Telnet Probe',
            'description' => 'Run bounded TCP port reachability and banner probes',
        ],
        [
            'id'          => 'perm_diag_scan',
            'key'         => 'diag.scan',
            'module'      => 'Diagnostics',
            'label'       => 'Network Port Scan (Nmap)',
            'description' => 'Run bounded Nmap scans against authorized targets',
        ],
        [
            'id'          => 'perm_diag_tls',
            'key'         => 'diag.tls',
            'module'      => 'Diagnostics',
            'label'       => 'TLS Certificate Probe',
            'description' => 'Inspect TLS handshakes, certificates, and cipher suites',
        ],
        [
            'id'          => 'perm_diag_http',
            'key'         => 'diag.http',
            'module'      => 'Diagnostics',
            'label'       => 'HTTP Endpoint Probe',
            'description' => 'Run HTTP/HTTPS header and timing diagnostics',
        ],
        [
            'id'          => 'perm_diag_iperf',
            'key'         => 'diag.iperf',
            'module'      => 'Diagnostics',
            'label'       => 'iPerf3 Throughput Test',
            'description' => 'Run bounded iPerf3 bandwidth benchmarks',
        ],
    ];

    private const GRANTS = [
        'NetworkAdmin'  => ['diag.telnet', 'diag.scan', 'diag.tls', 'diag.http', 'diag.iperf'],
        'SecurityAdmin' => ['diag.telnet', 'diag.scan', 'diag.tls', 'diag.http'],
        'Operator'      => ['diag.tls', 'diag.http'],
    ];

    public function up(): void
    {
        if (! $this->db->tableExists('permissions')) {
            return;
        }

        $now    = date('Y-m-d H:i:s');
        $ids    = [];
        $fields = $this->db->getFieldNames('permissions');

        foreach (self::PERMISSIONS as $p) {
            $row = $this->db->table('permissions')->where('key', $p['key'])->get()->getRowArray();
            if ($row) {
                $ids[$p['key']] = $row['id'];
                continue;
            }
            $this->db->table('permissions')->insert(array_intersect_key($p + ['created_at' => $now], array_flip($fields)));
            $ids[$p['key']] = $p['id'];
        }

        if (! $this->db->tableExists('roles') || ! $this->db->tableExists('role_permissions')) {
            return;
        }

        foreach (self::GRANTS as $roleName => $keys) {
            $role = $this->db->table('roles')->where('name', $roleName)->get()->getRowArray();
            if (! $role) {
                continue;
            }
            foreach ($keys as $key) {
                if (
                    $this->db->table('role_permissions')
                        ->where('role_id', $role['id'])
                        ->where('permission_id', $ids[$key])
                        ->countAllResults() === 0
                ) {
                    $this->db->table('role_permissions')->insert([
                        'role_id'       => $role['id'],
                        'permission_id' => $ids[$key],
                        'granted'       => 1,
                        'created_at'    => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists('permissions')) {
            return;
        }
        $keys = array_column(self::PERMISSIONS, 'key');
        $ids  = array_column($this->db->table('permissions')->whereIn('key', $keys)->get()->getResultArray(), 'id');
        if ($ids !== [] && $this->db->tableExists('role_permissions')) {
            $this->db->table('role_permissions')->whereIn('permission_id', $ids)->delete();
        }
        $this->db->table('permissions')->whereIn('key', $keys)->delete();
    }
}
