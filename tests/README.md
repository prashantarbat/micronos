# Running Micron OS Test Suites

Micron OS verifies both the PHP 8.2+/8.4 CodeIgniter 4 control plane and the
Python `micrond` system daemon + installer scripts. Every check below also runs
automatically in [`.github/workflows/ci.yml`](../.github/workflows/ci.yml).

## 1. PHP Control Plane (PHPUnit 10.5+)

```bash
composer install
cp env .env
php spark key:generate
php spark migrate --all
php spark db:seed InitialApplianceSeeder
php spark db:seed RolesPermissionsSeeder

# Run full suite
php vendor/bin/phpunit --no-coverage

# Run a single test file
php vendor/bin/phpunit --no-coverage tests/app/Controllers/DocsTest.php
```

On Windows: `php vendor\bin\phpunit --no-coverage`.

## 2. Python Daemon & Networking Suites

```bash
for t in tests/test_*.py; do python3 "$t" || echo "FAILED: $t"; done
```

Includes `test_micrond_toolkit.py`, `test_micrond_captive.py`,
`test_micrond_plugins.py`, `test_micrond_resilience.py`, `test_micron_netcfg.py`,
`test_micron_terminald.py`, and `test_database_and_storage_resilience.py`.

## 3. Installer & Boot Safety Suites

```bash
for t in tests/installer/*.sh; do bash "$t" || echo "FAILED: $t"; done
```

## 4. RPC Contract Sync Check

Verifies that every `micrond` RPC method called by the PHP control plane or CLI
is implemented in `system/micrond/micrond.py` (`called but not implemented` must
be `0`):

```bash
python3 tools/rpc_inventory.py
```
