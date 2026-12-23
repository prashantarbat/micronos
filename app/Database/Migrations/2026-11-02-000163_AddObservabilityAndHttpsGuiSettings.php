<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration 163: Adds Prometheus `/metrics` bearer token & opt-in Management
 * HTTPS (port 8443) toggles to `system_settings`.
 */
class AddObservabilityAndHttpsGuiSettings extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('system_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('system_settings');
        $add    = [];

        if (! in_array('metrics_enabled', $fields, true)) {
            $add['metrics_enabled'] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0];
        }
        if (! in_array('metrics_token', $fields, true)) {
            $add['metrics_token'] = ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true];
        }
        if (! in_array('gui_https_enabled', $fields, true)) {
            $add['gui_https_enabled'] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0];
        }

        if ($add !== []) {
            $this->forge->addColumn('system_settings', $add);
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists('system_settings')) {
            return;
        }
        foreach (['metrics_enabled', 'metrics_token', 'gui_https_enabled'] as $col) {
            if ($this->db->fieldExists($col, 'system_settings')) {
                $this->forge->dropColumn('system_settings', $col);
            }
        }
    }
}
