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

    def test_addressgroup_sync_validates_and_writes_nft_set(self):
        with tempfile.TemporaryDirectory() as tmp:
            bad = asyncio.run(self.handler.rpc_addressgroup_sync({"group_name": "../bad", "entries": ["1.2.3.4"], "conf_dir": tmp}))
            self.assertFalse(bad["success"])

            bad_ip = asyncio.run(self.handler.rpc_addressgroup_sync({"group_name": "feodo", "entries": ["not-an-ip"], "conf_dir": tmp}))
            self.assertFalse(bad_ip["success"])

            ok = asyncio.run(
                self.handler.rpc_addressgroup_sync(
                    {
                        "group_name": "threat_abusech_feodo",
                        "entries": ["203.0.113.10", "198.51.100.0/24", "203.0.113.10"],
                        "conf_dir": tmp,
                    }
                )
            )
            self.assertTrue(ok["success"])
            self.assertEqual(ok["count"], 2)
            with open(ok["path"], encoding="utf-8") as fh:
                content = fh.read()
            self.assertIn("set micron_grp_threat_abusech_feodo", content)
            self.assertIn("203.0.113.10", content)
            self.assertIn("198.51.100.0/24", content)

    def test_ota_status_and_install_validation(self):
        st = asyncio.run(self.handler.rpc_system_ota_status({}))
        self.assertTrue(st["success"])
        self.assertIn("rauc_installed", st)
        self.assertIn("overlayroot_active", st)

        bad_ext = asyncio.run(self.handler.rpc_system_ota_install({"bundle": "/tmp/image.tar.gz"}))
        self.assertFalse(bad_ext["success"])

        bad_trav = asyncio.run(self.handler.rpc_system_ota_install({"bundle": "/tmp/../etc/evil.raucb"}))
        self.assertFalse(bad_trav["success"])

        bad_dir = asyncio.run(self.handler.rpc_system_ota_install({"bundle": "/root/image.raucb"}))
        self.assertFalse(bad_dir["success"])

    def test_webshield_apply_and_status(self):
        with tempfile.TemporaryDirectory() as tmp:
            os.environ["MICRON_WEBSHIELD_STATE_DIR"] = os.path.join(tmp, "state")
            os.environ["MICRON_WEBSHIELD_UNBOUND_CONF"] = os.path.join(tmp, "unbound", "60-micron-webshield.conf")
            os.environ["MICRON_WEBSHIELD_NFT_CONF"] = os.path.join(tmp, "nft", "65-micron-webshield.nft")
            try:
                res = asyncio.run(
                    self.handler.rpc_webshield_apply(
                        {
                            "profile_id": "school-child-safe",
                            "profile_name": "School / Child-Safe",
                            "enforce_safesearch": True,
                            "youtube_restricted": True,
                            "block_doh_dot": True,
                            "block_quic_udp443": True,
                            "blocked_categories": ["social_media", "gambling"],
                            "allow_domains": ["reddit.com"],
                            "block_domains": ["bad-custom.example"],
                        }
                    )
                )
                self.assertTrue(res["success"])
                self.assertGreaterEqual(res["blocked_domains_count"], 10)
                with open(res["unbound_conf"], encoding="utf-8") as fh:
                    uconf = fh.read()
                self.assertIn("forcesafesearch.google.com", uconf)
                self.assertIn("restrict.youtube.com", uconf)
                self.assertIn("use-application-dns.net", uconf)
                self.assertIn("bad-custom.example", uconf)
                self.assertNotIn('"reddit.com." always_nxdomain', uconf)

                with open(res["nft_conf"], encoding="utf-8") as fh:
                    nconf = fh.read()
                self.assertIn("tcp dport 853", nconf)
                self.assertIn("udp dport 443", nconf)

                st = asyncio.run(self.handler.rpc_webshield_status({}))
                self.assertTrue(st["success"])
                self.assertTrue(st["active"])
                self.assertEqual(st["profile_id"], "school-child-safe")
                self.assertTrue(st["enforce_safesearch"])

                sync = asyncio.run(self.handler.rpc_webshield_sync_feeds({"simulate": True}))
                self.assertTrue(sync["success"])
                self.assertIn("ads_trackers", sync["synced"])
            finally:
                os.environ.pop("MICRON_WEBSHIELD_STATE_DIR", None)
                os.environ.pop("MICRON_WEBSHIELD_UNBOUND_CONF", None)
                os.environ.pop("MICRON_WEBSHIELD_NFT_CONF", None)


if __name__ == "__main__":
    unittest.main()
