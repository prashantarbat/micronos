# SPDX-License-Identifier: Apache-2.0
"""Unit tests for micrond Captive Portal watchdog synchronization."""

import asyncio
import importlib.util
import os
import sqlite3
import tempfile
import unittest


def _load_micrond():
    root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    path = os.path.join(root, "system", "micrond", "micrond.py")
    spec = importlib.util.spec_from_file_location("micrond_captive_test", path)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


class TestMicrondCaptiveWatchdog(unittest.TestCase):
    def setUp(self):
        self.mod = _load_micrond()
        self.handler = self.mod.RpcHandler(None, None)
        self.tmpdir = tempfile.TemporaryDirectory()
        self.db_path = os.path.join(self.tmpdir.name, "micron_config.db")
        conn = sqlite3.connect(self.db_path)
        conn.executescript(
            """
            CREATE TABLE captive_zones (id TEXT PRIMARY KEY, slug TEXT);
            CREATE TABLE captive_sessions (
                id TEXT PRIMARY KEY,
                zone_id TEXT,
                ip_address TEXT,
                mac_address TEXT,
                status TEXT,
                expires_at TEXT,
                quota_bytes INTEGER DEFAULT 0,
                bytes_in INTEGER DEFAULT 0,
                bytes_out INTEGER DEFAULT 0,
                ended_at TEXT
            );
            INSERT INTO captive_zones VALUES ('z1', 'guest');
            INSERT INTO captive_sessions VALUES
                ('s_expired', 'z1', '10.10.20.10', 'aa:bb:cc:dd:ee:01', 'active', '2020-01-01 00:00:00', 0, 0, 0, NULL),
                ('s_quota',   'z1', '10.10.20.11', 'aa:bb:cc:dd:ee:02', 'active', '2099-01-01 00:00:00', 1000, 600, 500, NULL),
                ('s_valid',   'z1', '10.10.20.12', 'aa:bb:cc:dd:ee:03', 'active', '2099-01-01 00:00:00', 10000, 100, 100, NULL);
            """
        )
        conn.commit()
        conn.close()

    def tearDown(self):
        self.tmpdir.cleanup()

    def test_watchdog_evicts_expired_and_over_quota_sessions(self):
        res = asyncio.run(self.handler.rpc_captive_watchdog_sync({"db_path": self.db_path}))
        self.assertTrue(res["success"])
        self.assertEqual(res["checked"], 3)
        self.assertEqual(res["revoked"], 2)
        reasons = {item["id"]: item["reason"] for item in res["revoked_sessions"]}
        self.assertEqual(reasons, {"s_expired": "expired", "s_quota": "quota_exceeded"})

        conn = sqlite3.connect(self.db_path)
        rows = dict(conn.execute("SELECT id, status FROM captive_sessions").fetchall())
        conn.close()
        self.assertEqual(rows["s_expired"], "expired")
        self.assertEqual(rows["s_quota"], "quota_exceeded")
        self.assertEqual(rows["s_valid"], "active")

    def test_watchdog_handles_missing_db_gracefully(self):
        res = asyncio.run(
            self.handler.rpc_captive_watchdog_sync({"db_path": os.path.join(self.tmpdir.name, "nope.db")})
        )
        self.assertTrue(res["success"])
        self.assertEqual(res["status"], "skipped")
        self.assertEqual(res["revoked"], 0)


if __name__ == "__main__":
    unittest.main()
