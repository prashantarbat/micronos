<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Controllers;

use App\Libraries\AppVersion;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Lightweight unauthenticated liveness/readiness endpoint (`GET /healthz`).
 *
 * Designed for load balancers, HA probes, and external uptime monitors.
 * Deliberately exposes only minimal status fields (no hostname, IPs, rules,
 * or configuration secrets).
 */
class Health extends BaseController
{
    public function index(): ResponseInterface
    {
        $dbOk = false;
        try {
            \Config\Database::connect()->query('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $daemonState = 'mock';
        try {
            $ipc = \Config\Services::ipc();
            if (! $ipc->isMock()) {
                $ping        = $ipc->call('system.health', []);
                $daemonState = is_array($ping['result'] ?? null) ? 'ok' : 'degraded';
            }
        } catch (\Throwable) {
            $daemonState = 'degraded';
        }

        $bootSlot = 'A';
        if (is_file('/etc/micron/boot-slot') && is_readable('/etc/micron/boot-slot')) {
            $raw = strtoupper(trim((string) file_get_contents('/etc/micron/boot-slot')));
            if ($raw === 'A' || $raw === 'B') {
                $bootSlot = $raw;
            }
        }

        $overall = $dbOk ? 'ok' : 'error';

        return $this->response
            ->setStatusCode($dbOk ? 200 : 503)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'status'    => $overall,
                'version'   => AppVersion::get(),
                'db'        => $dbOk ? 'ok' : 'error',
                'daemon'    => $daemonState,
                'boot_slot' => $bootSlot,
                'timestamp' => gmdate('c'),
            ]);
    }
}
