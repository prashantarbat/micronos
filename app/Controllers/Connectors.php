<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Controllers;

use App\Connectors\ManifestRegistry;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Connectors Controller — Phase 2 Web UI for Micron OS Connector Platform.
 *
 * Lists registered connector manifests from `app/Connectors/definitions/`,
 * manages configured instances in `connector_instances`, and displays recent
 * sync telemetry from `connector_sync_log`.
 */
class Connectors extends BaseController
{
    public function index(): string
    {
        $registry  = new ManifestRegistry();
        $manifests = $registry->all();
        $db        = \Config\Database::connect();

        $instances = $db->tableExists('connector_instances')
            ? $db->table('connector_instances')->orderBy('name', 'ASC')->get()->getResultArray()
            : [];

        $recentLogs = $db->tableExists('connector_sync_log')
            ? $db->table('connector_sync_log')->orderBy('id', 'DESC')->limit(20)->get()->getResultArray()
            : [];

        return view('connectors/index', [
            'title'      => 'Connectors & External Feeds — Micron OS',
            'breadcrumb' => 'Connectors',
            'manifests'  => $manifests,
            'instances'  => $instances,
            'recentLogs' => $recentLogs,
        ]);
    }

    public function create(): RedirectResponse
    {
        $manifestId = trim((string) $this->request->getPost('manifest_id'));
        $name       = trim((string) $this->request->getPost('name'));

        $registry = new ManifestRegistry();
        $manifest = $manifestId !== '' ? $registry->get($manifestId) : null;
        if ($manifest === null) {
            return redirect()->to(base_url('connectors'))->with('error', 'Unknown connector manifest.');
        }

        $db = \Config\Database::connect();
        if (! $db->tableExists('connector_instances')) {
            return redirect()->to(base_url('connectors'))->with('error', 'Connector tables are not migrated yet.');
        }

        $now = date('Y-m-d H:i:s');
        $db->table('connector_instances')->insert([
            'id'           => 'conn_' . bin2hex(random_bytes(6)),
            'connector_id' => $manifestId,
            'name'         => $name !== '' ? $name : $manifest->name(),
            'enabled'      => 1,
            'config_json'  => '{}',
            'last_status'  => 'never',
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return redirect()->to(base_url('connectors'))->with('success', 'Connector instance created.');
    }

    public function toggle(string $id): RedirectResponse
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists('connector_instances')) {
            return redirect()->to(base_url('connectors'));
        }
        $row = $db->table('connector_instances')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return redirect()->to(base_url('connectors'))->with('error', 'Connector instance not found.');
        }
        $next = ((int) ($row['enabled'] ?? 0)) === 1 ? 0 : 1;
        $db->table('connector_instances')->where('id', $id)->update([
            'enabled'    => $next,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(base_url('connectors'))->with('success', $next ? 'Connector enabled.' : 'Connector disabled.');
    }

    public function sync(string $id): RedirectResponse
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists('connector_instances')) {
            return redirect()->to(base_url('connectors'));
        }
        $row = $db->table('connector_instances')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return redirect()->to(base_url('connectors'))->with('error', 'Connector instance not found.');
        }

        $t0      = microtime(true);
        $now     = date('Y-m-d H:i:s');
        $status  = 'ok';
        $items   = 0;
        $message = 'Manual sync completed';
        $errMsg  = null;

        $connectorId = (string) ($row['connector_id'] ?? '');
        $ipc         = \Config\Services::ipc();

        if (! $ipc->isMock() && $connectorId !== '') {
            try {
                $run     = (new \App\Connectors\ConnectorRunner())->run($connectorId);
                $status  = ($run['success'] ?? false) ? 'ok' : 'failed';
                $msgs    = [];
                foreach ((array) ($run['sources'] ?? []) as $src) {
                    $items += (int) ($src['entries'] ?? 0);
                    if (! empty($src['message'])) {
                        $msgs[] = (string) $src['message'];
                    }
                }
                $message = $msgs !== [] ? implode('; ', $msgs) : $message;
                if ($status !== 'ok') {
                    $errMsg = $message;
                }
            } catch (\Throwable $e) {
                $status  = 'failed';
                $errMsg  = $e->getMessage();
                $message = $e->getMessage();
            }
        } else {
            $message = 'Simulated sync completed (dev mock)';
        }

        $dur = (int) round((microtime(true) - $t0) * 1000);

        $db->table('connector_instances')->where('id', $id)->update([
            'last_sync_at' => $now,
            'last_status'  => $status,
            'last_error'   => $errMsg,
            'updated_at'   => $now,
        ]);

        if ($db->tableExists('connector_sync_log')) {
            $db->table('connector_sync_log')->insert([
                'instance_id'  => $id,
                'status'       => $status,
                'items_synced' => $items,
                'duration_ms'  => $dur,
                'message'      => $message,
                'created_at'   => $now,
            ]);
        }

        return redirect()->to(base_url('connectors'))
            ->with($status === 'ok' ? 'success' : 'error', 'Connector sync: ' . $message);
    }

    public function delete(string $id): RedirectResponse
    {
        $db = \Config\Database::connect();
        if ($db->tableExists('connector_instances')) {
            $db->table('connector_instances')->where('id', $id)->delete();
        }
        if ($db->tableExists('connector_secrets')) {
            $db->table('connector_secrets')->where('instance_id', $id)->delete();
        }

        return redirect()->to(base_url('connectors'))->with('success', 'Connector instance removed.');
    }
}
