#!/usr/bin/env python3
# SPDX-License-Identifier: Apache-2.0
"""Unit tests for the Micron OS Graphical ISO Installer (`installer/gui/server.py`)."""

from __future__ import annotations

import importlib.util
import unittest
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
SERVER_PATH = REPO_ROOT / "installer" / "gui" / "server.py"
INDEX_PATH = REPO_ROOT / "installer" / "gui" / "index.html"

spec = importlib.util.spec_from_file_location("micron_gui_installer", SERVER_PATH)
assert spec is not None and spec.loader is not None
gui_server = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gui_server)


class InstallerGuiTest(unittest.TestCase):
    def test_index_html_exists_and_is_self_contained(self) -> None:
        html = INDEX_PATH.read_text(encoding="utf-8")
        self.assertIn("Micron OS", html)
        self.assertIn("Ministrator Credentials", html)
        self.assertIn("Switch to CLI Installer", html)
        self.assertIn("Review &amp; Confirm", html)
        self.assertIn("Add OPT / Other Interface", html)
        self.assertNotIn("installCheckin", html)
        self.assertIn("/api/system", html)
        self.assertIn("/api/install", html)
        self.assertIn("/api/events", html)
        self.assertIn("/api/fallback-cli", html)
        self.assertIn("/api/nic/identify", html)
        self.assertIn("/api/kickstart-export", html)
        self.assertIn("Blink LED", html)
        self.assertIn("Generate Strong Password", html)
        self.assertIn("Download Kickstart", html)
        self.assertNotIn("https://cdn.", html)

    def test_discover_system_info_dry_run_shape(self) -> None:
        info = gui_server.discover_system_info(dry_run=True)
        self.assertTrue(info["dry_run"])
        self.assertIn("version", info)
        self.assertIn("eula_text", info)
        self.assertGreaterEqual(len(info["disks"]), 1)
        self.assertGreaterEqual(len(info["interfaces"]), 1)

    def test_validation_rejects_bad_inputs_and_accepts_valid_payload(self) -> None:
        disks = gui_server.discover_disks(dry_run=True)
        bad = {
            "accept_eula": False,
            "hostname": "bad host!",
            "target_disk": "/dev/nonexistent",
            "slot_size": "10G",
            "admin_password": "M1Cr0N",
            "admin_password_confirm": "M1Cr0N",
            "confirm_erase": False,
            "network_interfaces": [
                {"role": "WAN", "device": "enp1s0", "mode": "static", "ip": "999.1.1.1", "cidr": "24"},
                {"role": "OPT1", "device": "enp1s0", "mode": "dhcp"},
            ],
        }
        errs = gui_server.validate_install_payload(bad, disks)
        self.assertGreaterEqual(len(errs), 7)

        good = {
            "accept_eula": True,
            "hostname": "micron-hq-01",
            "keymap": "us",
            "timezone": "Asia/Kolkata",
            "target_disk": disks[0]["path"],
            "slot_size": "10G",
            "admin_password": "StrongPassword!2026",
            "admin_password_confirm": "StrongPassword!2026",
            "confirm_erase": True,
            "network_interfaces": [
                {"role": "WAN", "device": "enp1s0", "mode": "static", "ip": "203.0.113.10", "cidr": "30", "gateway": "203.0.113.9"},
                {"role": "LAN", "device": "enp2s0", "mode": "static", "ip": "10.10.10.10", "cidr": "24"},
                {"role": "OPT1", "device": "enp3s0", "mode": "static", "ip": "172.16.50.1", "cidr": "22"},
            ],
        }
        self.assertEqual(gui_server.validate_install_payload(good, disks), [])

        ks = gui_server.build_kickstart_content(good)
        self.assertIn('ACCEPT_EULA="yes"', ks)
        self.assertIn('INSTALL_CHECKIN="yes"', ks)
        self.assertIn("HOSTNAME=micron-hq-01", ks)
        self.assertIn("TARGET_DISK=/dev/nvme0n1", ks)
        self.assertIn("WAN_IF=enp1s0", ks)
        self.assertIn("LAN_IF=enp2s0", ks)
        self.assertIn("NET_INTERFACES_JSON=", ks)
        self.assertIn("OPT1", ks)
        self.assertIn("172.16.50.1", ks)

    def test_progress_line_parser_tracks_milestones_and_rsync(self) -> None:
        phase, pct = gui_server.parse_progress_line(
            "Writing hybrid GPT partition table to /dev/sda...", "starting", 2
        )
        self.assertEqual(phase, "partition")
        self.assertEqual(pct, 10)

        phase, pct = gui_server.parse_progress_line(
            "Extracting live root filesystem to Slot A...", phase, pct
        )
        self.assertEqual(phase, "slot_a")
        self.assertEqual(pct, 25)

        phase, pct = gui_server.parse_progress_line(
            "  50%  220.4MB/s", phase, pct
        )
        self.assertEqual(phase, "slot_a")
        self.assertGreater(pct, 35)

        phase, pct = gui_server.parse_progress_line(
            "MICRON FIREWALL OS (Micron OS) INSTALLATION COMPLETE!", phase, pct
        )
        self.assertEqual(phase, "complete")
        self.assertEqual(pct, 100)


if __name__ == "__main__":
    unittest.main()
