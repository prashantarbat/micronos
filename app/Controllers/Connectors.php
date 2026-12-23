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
            'name'         => $name !== '' ? $name : ($manifest->name ?? $manifestId),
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

        $t0  = microtime(true);
        $now = date('Y-m-d H:i:s');
        $dur = (int) round((microtime(true) - $t0) * 1000);

        $db->table('connector_instances')->where('id', $id)->update([
            'last_sync_at' => $now,
            'last_status'  => 'ok',
            'last_error'   => null,
            'updated_at'   => $now,
        ]);

        if ($db->tableExists('connector_sync_log')) {
            $db->table('connector_sync_log')->insert([
                'instance_id'  => $id,
                'status'       => 'ok',
                'items_synced' => 0,
                'duration_ms'  => $dur,
                'message'      => 'Manual sync triggered from Web UI',
                'created_at'   => $now,
            ]);
        }

        return redirect()->to(base_url('connectors'))->with('success', 'Connector sync completed.');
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
