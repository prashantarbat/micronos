<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration 162: Connector Platform Phase 2 tables & RBAC permissions.
 *
 * Creates `connector_instances`, `connector_secrets`, and `connector_sync_log`
 * along with `connectors.view` and `connectors.manage` permissions.
 */
class CreateConnectorPlatformTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('connector_instances')) {
            $this->forge->addField([
                'id'           => ['type' => 'VARCHAR', 'constraint' => 64],
                'connector_id' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'name'         => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
                'enabled'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'config_json'  => ['type' => 'TEXT', 'null' => true],
                'last_sync_at' => ['type' => 'DATETIME', 'null' => true],
                'last_status'  => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'never'],
                'last_error'   => ['type' => 'TEXT', 'null' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('connector_id');
            $this->forge->createTable('connector_instances', true);
        }

        if (! $this->db->tableExists('connector_secrets')) {
            $this->forge->addField([
                'id'          => ['type' => 'VARCHAR', 'constraint' => 64],
                'instance_id' => ['type' => 'VARCHAR', 'constraint' => 64],
                'field_key'   => ['type' => 'VARCHAR', 'constraint' => 64],
                'ciphertext'  => ['type' => 'TEXT'],
                'nonce'       => ['type' => 'VARCHAR', 'constraint' => 64],
                'tag'         => ['type' => 'VARCHAR', 'constraint' => 64],
                'key_version' => ['type' => 'INT', 'default' => 1],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['instance_id', 'field_key']);
            $this->forge->createTable('connector_secrets', true);
        }

        if (! $this->db->tableExists('connector_sync_log')) {
            $this->forge->addField([
                'id'           => ['type' => 'INTEGER', 'auto_increment' => true],
                'instance_id'  => ['type' => 'VARCHAR', 'constraint' => 64],
                'status'       => ['type' => 'VARCHAR', 'constraint' => 32],
                'items_synced' => ['type' => 'INT', 'default' => 0],
                'duration_ms'  => ['type' => 'INT', 'default' => 0],
                'message'      => ['type' => 'TEXT', 'null' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('instance_id');
            $this->forge->createTable('connector_sync_log', true);
        }

        $this->seedPermissions();
    }

    private function seedPermissions(): void
    {
        if (! $this->db->tableExists('permissions')) {
            return;
        }
        $now    = date('Y-m-d H:i:s');
        $fields = $this->db->getFieldNames('permissions');
        $perms  = [
            [
                'id'          => 'perm_connectors_view',
                'key'         => 'connectors.view',
                'module'      => 'Connectors',
                'label'       => 'View Connectors',
                'description' => 'View external threat-feed and service connectors',
            ],
            [
                'id'          => 'perm_connectors_manage',
                'key'         => 'connectors.manage',
                'module'      => 'Connectors',
                'label'       => 'Manage Connectors',
                'description' => 'Enable, configure, and trigger connector sync runs',
            ],
        ];

        $ids = [];
        foreach ($perms as $p) {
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
        foreach (['NetworkAdmin', 'SecurityAdmin'] as $roleName) {
            $role = $this->db->table('roles')->where('name', $roleName)->get()->getRowArray();
            if (! $role) {
                continue;
            }
            foreach (['connectors.view', 'connectors.manage'] as $key) {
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
        $this->forge->dropTable('connector_sync_log', true);
        $this->forge->dropTable('connector_secrets', true);
        $this->forge->dropTable('connector_instances', true);
    }
}
