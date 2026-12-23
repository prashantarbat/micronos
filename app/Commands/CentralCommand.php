<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Commands;

use App\Libraries\MicronCentral;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Micron Central Fleet Management CLI (`php spark central ...`).
 */
class CentralCommand extends BaseCommand
{
    protected $group       = 'MicronOS';
    protected $name        = 'central';
    protected $description = 'Manage opt-in Micron Central multi-branch fleet enrollment and heartbeat.';
    protected $usage       = 'central <status|enroll <https://url> <token>|heartbeat [--dry-run]|unenroll>';

    public function run(array $params)
    {
        $sub     = strtolower((string) ($params[0] ?? 'status'));
        $central = new MicronCentral();

        if ($sub === 'status') {
            $st = $central->status();
            CLI::write('Micron Central Fleet Status', 'cyan');
            CLI::write('  Enabled        : ' . ($st['enabled'] ? 'yes' : 'no'));
            CLI::write('  Controller URL : ' . ($st['controller_url'] !== '' ? $st['controller_url'] : '(not set)'));
            CLI::write('  Enrolled At    : ' . ($st['enrolled_at'] !== '' ? $st['enrolled_at'] : 'never'));
            CLI::write('  Last Heartbeat : ' . ($st['last_heartbeat_at'] !== '' ? $st['last_heartbeat_at'] : 'never'));
            CLI::write('  Last Status    : ' . $st['last_status']);

            return EXIT_SUCCESS;
        }

        if ($sub === 'enroll') {
            $url   = (string) ($params[1] ?? '');
            $token = (string) ($params[2] ?? '');
            $res   = $central->enroll($url, $token);
            if (! $res['ok']) {
                CLI::error($res['message']);

                return EXIT_ERROR;
            }
            CLI::write($res['message'], 'green');

            return EXIT_SUCCESS;
        }

        if ($sub === 'unenroll') {
            $res = $central->unenroll();
            CLI::write($res['message'], 'yellow');

            return EXIT_SUCCESS;
        }

        if ($sub === 'heartbeat') {
            if (array_key_exists('send', $params) || CLI::getOption('send') !== null) {
                $res = $central->sendHeartbeat();
                CLI::write('Heartbeat: ' . $res['status'], $res['ok'] ? 'green' : 'yellow');

                return $res['ok'] || $res['status'] === 'disabled' ? EXIT_SUCCESS : EXIT_ERROR;
            }
            $payload = $central->heartbeatPayload();
            CLI::write((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return EXIT_SUCCESS;
        }

        CLI::error('Usage: php spark ' . $this->usage);

        return EXIT_ERROR;
    }
}
