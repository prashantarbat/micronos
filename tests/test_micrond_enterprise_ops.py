# SPDX-License-Identifier: Apache-2.0
"""Unit tests for micrond enterprise operations RPCs (A/B slots, HTTPS GUI, Central timer, firewall counters)."""

import asyncio
import importlib.util
import os
import tempfile
import unittest


def _load_micrond():
    root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    path = os.path.join(root, "system", "micrond", "micrond.py")
    spec = importlib.util.spec_from_file_location("micrond_enterprise_ops_test", path)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


class TestMicrondEnterpriseOps(unittest.TestCase):
    def setUp(self):
        self.mod = _load_micrond()
        self.handler = self.mod.RpcHandler(None, None)

    def test_slot_status_returns_valid_active_and_standby(self):
        res = asyncio.run(self.handler.rpc_system_slot_status({}))
        self.assertTrue(res["success"])
        self.assertIn(res["active_slot"], ("A", "B"))
        self.assertNotEqual(res["active_slot"], res["standby_slot"])

    def test_slot_switch_rejects_invalid_slot(self):
        res = asyncio.run(self.handler.rpc_system_slot_switch({"slot": "Z"}))
        self.assertFalse(res["success"])

    def test_gui_https_apply_handles_missing_template_gracefully(self):
        with tempfile.TemporaryDirectory() as tmp:
            res = asyncio.run(
                self.handler.rpc_system_gui_https_apply(
                    {
                        "enabled": True,
                        "sites_available": os.path.join(tmp, "missing.conf"),
                        "sites_enabled": os.path.join(tmp, "enabled.conf"),
                    }
                )
            )
            self.assertTrue(res["success"])
            self.assertEqual(res["status"], "simulated")

    def test_firewall_counters_returns_structured_payload(self):
        res = asyncio.run(self.handler.rpc_firewall_counters({}))
        self.assertIn("counters", res)
        self.assertIn("by_comment", res)


if __name__ == "__main__":
    unittest.main()
