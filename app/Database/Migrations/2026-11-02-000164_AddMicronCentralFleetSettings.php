<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration 164: Opt-in Micron Central multi-branch fleet management columns
 * on `system_settings`.
 */
class AddMicronCentralFleetSettings extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('system_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('system_settings');
        $add    = [];

        $spec = [
            'central_enabled'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'central_url'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'central_org_token'         => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
            'central_enrolled_at'       => ['type' => 'DATETIME', 'null' => true],
            'central_last_heartbeat_at' => ['type' => 'DATETIME', 'null' => true],
            'central_last_status'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
        ];

        foreach ($spec as $col => $def) {
            if (! in_array($col, $fields, true)) {
                $add[$col] = $def;
            }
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
        foreach ([
            'central_enabled',
            'central_url',
            'central_org_token',
            'central_enrolled_at',
            'central_last_heartbeat_at',
            'central_last_status',
        ] as $col) {
            if ($this->db->fieldExists($col, 'system_settings')) {
                $this->forge->dropColumn('system_settings', $col);
            }
        }
    }
}
