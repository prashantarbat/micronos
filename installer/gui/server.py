#!/usr/bin/env python3
# SPDX-License-Identifier: Apache-2.0
"""
Micron OS Graphical Installer Server (Kiosk + Remote Web GUI)
=============================================================
Serves the 7-step Enterprise Graphical Installer (`index.html`) over HTTP,
discovers local bare-metal/VM hardware (CPU, RAM, UEFI/BIOS, NICs, disks),
validates choices, writes a 0600 Kickstart file, and executes
`installer/install.sh --kickstart ...` while streaming live progress & logs
over Server-Sent Events (SSE).
"""

from __future__ import annotations

import argparse
import ipaddress
import json
import os
import platform
import queue
import re
import shlex
import subprocess
import sys
import threading
import time
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any
from urllib.parse import urlparse

GUI_DIR = Path(__file__).resolve().parent
INSTALLER_DIR = GUI_DIR.parent
REPO_DIR = INSTALLER_DIR.parent
INDEX_HTML = GUI_DIR / "index.html"
ASSETS_DIR = GUI_DIR / "assets"
INSTALL_SH = INSTALLER_DIR / "install.sh"
EULA_FILE = REPO_DIR / "EULA.txt"
VERSION_FILE = REPO_DIR / "VERSION"

ALLOWED_SLOT_SIZES = {"8G", "10G", "12G", "16G", "20G", "24G", "32G"}
ALLOWED_KEYMAPS = {
    "us", "uk", "de", "fr", "es", "it", "br", "pt", "jp", "pl", "ru",
    "se", "no", "dk", "fi", "ca", "nl", "ch", "dvorak",
}

MILESTONE_PATTERNS: list[tuple[re.Pattern[str], str, int]] = [
    (re.compile(r"Writing hybrid GPT partition table", re.I), "partition", 10),
    (re.compile(r"Formatting filesystems", re.I), "format", 18),
    (re.compile(r"Extracting live root filesystem to Slot A", re.I), "slot_a", 25),
    (re.compile(r"Synchronizing factory baseline to Standby Slot B", re.I), "slot_b", 60),
    (re.compile(r"Preparing chroot virtual filesystems|Regenerating initramfs", re.I), "initramfs", 82),
    (re.compile(r"Installing bootloaders for UEFI", re.I), "bootloader", 88),
    (re.compile(r"Appliance services and initializers configured", re.I), "services", 95),
    (re.compile(r"INSTALLATION COMPLETE", re.I), "complete", 100),
]

RSYNC_PCT_RE = re.compile(r"(\d{1,3})%")


def parse_progress_line(line: str, current_phase: str, current_pct: int) -> tuple[str, int]:
    """Map an install.sh output line to (phase_id, overall_percent)."""
    phase = current_phase
    pct = current_pct
    for pat, phase_id, base_pct in MILESTONE_PATTERNS:
        if pat.search(line):
            phase = phase_id
            pct = max(pct, base_pct)
            break

    # Interpolate rsync transfer progress inside Slot A (25..58%) and Slot B (60..80%)
    m = RSYNC_PCT_RE.search(line)
    if m and phase in ("slot_a", "slot_b"):
        raw = min(100, max(0, int(m.group(1))))
        if phase == "slot_a":
            pct = max(pct, 25 + int(raw * 0.33))
        elif phase == "slot_b":
            pct = max(pct, 60 + int(raw * 0.20))

    return phase, min(100, pct)


def validate_install_payload(payload: dict[str, Any], disks: list[dict[str, Any]]) -> list[str]:
    """Validate installer form choices before touching any disk."""
    errors: list[str] = []

    if not payload.get("accept_eula"):
        errors.append("You must accept the Micron OS Licence Agreement before installing.")

    hostname = str(payload.get("hostname") or "micron-os").strip()
    if not re.match(r"^[a-zA-Z0-9][a-zA-Z0-9-]{0,62}$", hostname):
        errors.append("Hostname must be 1–63 letters, digits, or hyphens (starting with a letter or digit).")

    keymap = str(payload.get("keymap") or "us").strip()
    if not re.match(r"^[a-zA-Z0-9_-]{1,20}$", keymap):
        errors.append("Invalid keyboard layout code.")

    timezone = str(payload.get("timezone") or "Asia/Kolkata").strip()
    if not re.match(r"^[A-Za-z0-9_/+.-]{1,64}$", timezone):
        errors.append("Invalid timezone identifier.")

    slot_size = str(payload.get("slot_size") or "10G").strip().upper()
    if slot_size not in ALLOWED_SLOT_SIZES:
        errors.append(f"Unsupported slot size '{slot_size}'.")

    target_disk = str(payload.get("target_disk") or "").strip()
    if not target_disk:
        errors.append("Please select a target storage disk.")
    else:
        matched = next((d for d in disks if d.get("path") == target_disk or d.get("name") == target_disk), None)
        if matched is None:
            errors.append(f"Selected disk '{target_disk}' is not available.")
        else:
            slot_gb = int(slot_size[:-1]) if slot_size.endswith("G") else 10
            required_mib = 512 + 4096 + (2 * slot_gb * 1024) + 2048
            if int(matched.get("mib", 0)) > 0 and int(matched.get("mib", 0)) < required_mib:
                errors.append(
                    f"Disk {matched['path']} ({matched['size']}) is smaller than the minimum "
                    f"{required_mib // 1024} GB required for A/B slots of {slot_size}."
                )

    pw = str(payload.get("admin_password") or "")
    pw_confirm = str(payload.get("admin_password_confirm") or "")
    if len(pw) < 8:
        errors.append("Ministrator password must be at least 8 characters.")
    elif pw == "M1Cr0N":
        errors.append("Ministrator password must not be the published factory password.")
    elif ":" in pw or "\n" in pw or "\r" in pw:
        errors.append("Ministrator password must not contain ':' or line breaks.")
    elif pw != pw_confirm:
        errors.append("Ministrator passwords do not match.")

    if not payload.get("confirm_erase"):
        errors.append("Please confirm that existing data on the selected disk may be erased.")

    # Validate comprehensive network interface assignments (WAN / LAN / OPT*)
    net_ifaces = payload.get("network_interfaces")
    if isinstance(net_ifaces, list):
        used_devs: set[str] = set()
        for idx, entry in enumerate(net_ifaces):
            if not isinstance(entry, dict):
                continue
            role = str(entry.get("role") or f"OPT{idx + 1}").strip().upper()
            dev = str(entry.get("device") or "").strip()
            mode = str(entry.get("mode") or "dhcp").strip().lower()
            if not dev:
                continue
            if not re.match(r"^[a-zA-Z0-9_.:-]{1,32}$", dev):
                errors.append(f"Interface {role}: invalid device name '{dev}'.")
                continue
            if dev in used_devs:
                errors.append(f"Physical interface '{dev}' is assigned more than once.")
            used_devs.add(dev)
            if mode not in ("dhcp", "static"):
                errors.append(f"Interface {role} ({dev}): mode must be 'dhcp' or 'static'.")
                continue
            if mode == "static":
                ip_str = str(entry.get("ip") or "").strip()
                cidr_raw = str(entry.get("cidr") or "24").strip().lstrip("/")
                try:
                    cidr = int(cidr_raw)
                    if cidr < 1 or cidr > 32:
                        raise ValueError("out of range")
                    ipaddress.IPv4Interface(f"{ip_str}/{cidr}")
                except Exception:
                    errors.append(f"Interface {role} ({dev}): invalid static IPv4/CIDR '{ip_str}/{cidr_raw}'.")
                gw = str(entry.get("gateway") or "").strip()
                if gw:
                    try:
                        ipaddress.IPv4Address(gw)
                    except Exception:
                        errors.append(f"Interface {role} ({dev}): invalid gateway IPv4 '{gw}'.")
    else:
        lan_ip = str(payload.get("lan_ip") or "").strip()
        if lan_ip and not re.match(r"^(\d{1,3}\.){3}\d{1,3}$", lan_ip):
            errors.append("LAN IPv4 address format is invalid.")

    return errors


def _cidr_to_netmask(cidr: int) -> str:
    return str(ipaddress.IPv4Network(f"0.0.0.0/{cidr}", strict=False).netmask)


def build_kickstart_content(payload: dict[str, Any]) -> str:
    """Render a safely shell-quoted Kickstart file for installer/install.sh."""
    slot_size = str(payload.get("slot_size") or "10G").strip().upper()
    lines = [
        "# Generated by Micron OS Graphical Installer",
        'ACCEPT_EULA="yes"',
        f"HOSTNAME={shlex.quote(str(payload.get('hostname') or 'micron-os').strip())}",
        f"KEYMAP={shlex.quote(str(payload.get('keymap') or 'us').strip())}",
        f"TIMEZONE={shlex.quote(str(payload.get('timezone') or 'Asia/Kolkata').strip())}",
        f"PART_STRATEGY={shlex.quote('1' if slot_size == '10G' else '2')}",
        f"SLOT_SIZE={shlex.quote(slot_size)}",
        f"TARGET_DISK={shlex.quote(str(payload.get('target_disk') or '').strip())}",
        f"ADMIN_PW={shlex.quote(str(payload.get('admin_password') or ''))}",
        'INSTALL_CHECKIN="yes"',
        'REBOOT="no"',
    ]

    net_ifaces = payload.get("network_interfaces")
    normalized: list[dict[str, Any]] = []
    if isinstance(net_ifaces, list):
        for entry in net_ifaces:
            if not isinstance(entry, dict):
                continue
            dev = str(entry.get("device") or "").strip()
            if not dev:
                continue
            role = str(entry.get("role") or "OPT").strip().upper()
            mode = str(entry.get("mode") or "dhcp").strip().lower()
            item: dict[str, Any] = {"role": role, "device": dev, "mode": mode}
            if mode == "static":
                cidr = int(str(entry.get("cidr") or "24").strip().lstrip("/"))
                item["ip"] = str(entry.get("ip") or "").strip()
                item["cidr"] = cidr
                item["netmask"] = _cidr_to_netmask(cidr)
                gw = str(entry.get("gateway") or "").strip()
                if gw:
                    item["gateway"] = gw
            normalized.append(item)

    if normalized:
        wan = next((i for i in normalized if i["role"] == "WAN"), None)
        lan = next((i for i in normalized if i["role"] == "LAN"), None)
        if wan:
            lines.append(f"WAN_IF={shlex.quote(wan['device'])}")
        if lan:
            lines.append(f"LAN_IF={shlex.quote(lan['device'])}")
            if lan["mode"] == "static":
                lines.append(f"LAN_IP={shlex.quote(lan['ip'])}")
                lines.append(f"LAN_NETMASK={shlex.quote(lan['netmask'])}")
        lines.append(f"NET_INTERFACES_JSON={shlex.quote(json.dumps(normalized))}")
    else:
        wan_if = str(payload.get("wan_if") or "").strip()
        lan_if = str(payload.get("lan_if") or "").strip()
        lan_ip = str(payload.get("lan_ip") or "10.10.10.10").strip()
        lan_netmask = str(payload.get("lan_netmask") or "255.255.255.0").strip()
        if wan_if:
            lines.append(f"WAN_IF={shlex.quote(wan_if)}")
        if lan_if:
            lines.append(f"LAN_IF={shlex.quote(lan_if)}")
            lines.append(f"LAN_IP={shlex.quote(lan_ip)}")
            lines.append(f"LAN_NETMASK={shlex.quote(lan_netmask)}")

    return "\n".join(lines) + "\n"


def _read_text(path: Path, default: str = "") -> str:
    try:
        return path.read_text(encoding="utf-8", errors="replace").strip()
    except OSError:
        return default


def discover_disks(dry_run: bool = False) -> list[dict[str, Any]]:
    """Discover writable block storage drives (excluding optical/live medium)."""
    if dry_run or platform.system() != "Linux":
        return [
            {
                "name": "nvme0n1",
                "path": "/dev/nvme0n1",
                "size": "128G",
                "mib": 131072,
                "model": "Micron 2450 NVMe SSD (Preview)",
                "serial": "MN2450-001A9F",
                "smart": "PASSED",
                "type": "NVMe SSD",
                "has_data": False,
            },
            {
                "name": "sda",
                "path": "/dev/sda",
                "size": "64G",
                "mib": 65536,
                "model": "QEMU HARDDISK (Preview)",
                "serial": "QM00001",
                "smart": "N/A",
                "type": "Virtual Disk",
                "has_data": True,
            },
        ]

    live_dev = ""
    try:
        src = subprocess.check_output(
            ["findmnt", "-n", "-o", "SOURCE", "/run/live/medium"],
            stderr=subprocess.DEVNULL,
            text=True,
        ).strip()
        if src:
            pk = subprocess.check_output(
                ["lsblk", "-no", "PKNAME", src], stderr=subprocess.DEVNULL, text=True
            ).strip()
            live_dev = os.path.basename(pk or src)
    except Exception:
        pass

    disks: list[dict[str, Any]] = []
    try:
        raw = subprocess.check_output(
            ["lsblk", "-J", "-b", "-d", "-o", "NAME,SIZE,TYPE,MODEL,SERIAL,TRAN,ROTA,RM,RO"],
            stderr=subprocess.DEVNULL,
            text=True,
        )
        data = json.loads(raw)
        for dev in data.get("blockdevices", []):
            name = str(dev.get("name") or "")
            if not name or re.match(r"^(loop|ram|sr|zram)", name):
                continue
            if dev.get("ro") in (True, 1, "1") or (live_dev and name == live_dev):
                continue

            size_bytes = int(dev.get("size") or 0)
            mib = size_bytes // 1048576
            size_gb = round(size_bytes / (1024 ** 3), 1)
            size_str = f"{size_gb:g} GB" if size_gb >= 1 else f"{mib} MiB"
            model = str(dev.get("model") or "").strip() or "Storage Drive"
            serial = str(dev.get("serial") or "").strip()
            tran = str(dev.get("tran") or "").lower()
            rota = dev.get("rota") in (True, 1, "1")
            rm = dev.get("rm") in (True, 1, "1")

            if name.startswith("nvme"):
                dtype = "NVMe SSD"
            elif tran == "usb" or rm:
                dtype = "USB"
            elif re.search(r"Virtual|QEMU|VBOX|VMware", model, re.I) or name.startswith("vd"):
                dtype = "Virtual Disk"
            elif not rota:
                dtype = "SATA SSD"
            else:
                dtype = "SATA HDD"

            has_data = False
            try:
                children = subprocess.check_output(
                    ["lsblk", "-n", f"/dev/{name}"], stderr=subprocess.DEVNULL, text=True
                ).splitlines()
                has_data = len(children) > 1
            except Exception:
                pass

            smart_state = "N/A"
            try:
                sm = subprocess.run(
                    ["smartctl", "-H", f"/dev/{name}"],
                    capture_output=True,
                    text=True,
                    timeout=2,
                    check=False,
                )
                out_sm = (sm.stdout or "") + (sm.stderr or "")
                if re.search(r"PASSED|OK", out_sm, re.I):
                    smart_state = "PASSED"
                elif re.search(r"FAILED", out_sm, re.I):
                    smart_state = "FAILED"
            except Exception:
                pass

            disks.append({
                "name": name,
                "path": f"/dev/{name}",
                "size": size_str,
                "mib": mib,
                "model": model,
                "serial": serial,
                "smart": smart_state,
                "type": dtype,
                "has_data": has_data,
            })
    except Exception:
        pass

    return sorted(disks, key=lambda d: (d["type"] == "USB", d["name"]))


def discover_interfaces(dry_run: bool = False) -> list[dict[str, Any]]:
    """Discover physical network interfaces from /sys/class/net."""
    if dry_run or platform.system() != "Linux":
        return [
            {"name": "enp1s0", "mac": "52:54:00:aa:10:01", "carrier": "up", "speed": "1000 Mbps", "driver": "virtio_net"},
            {"name": "enp2s0", "mac": "52:54:00:aa:10:02", "carrier": "up", "speed": "1000 Mbps", "driver": "virtio_net"},
            {"name": "enp3s0", "mac": "52:54:00:aa:10:03", "carrier": "down", "speed": "—", "driver": "igb"},
        ]

    ifaces: list[dict[str, Any]] = []
    net_root = Path("/sys/class/net")
    if not net_root.is_dir():
        return ifaces

    for entry in sorted(net_root.iterdir()):
        name = entry.name
        if re.match(r"^(lo|virbr|docker|veth|wg|tun|br|bond)", name):
            continue
        mac = _read_text(entry / "address", "—")
        carrier_raw = _read_text(entry / "carrier", "0")
        carrier = "up" if carrier_raw == "1" else "down"
        speed_raw = _read_text(entry / "speed", "")
        speed = f"{speed_raw} Mbps" if speed_raw.isdigit() and int(speed_raw) > 0 else "—"
        driver = ""
        drv_link = entry / "device" / "driver"
        if drv_link.is_symlink():
            driver = drv_link.resolve().name
        ifaces.append({
            "name": name,
            "mac": mac,
            "carrier": carrier,
            "speed": speed,
            "driver": driver or "nic",
        })
    return ifaces


def discover_system_info(dry_run: bool = False) -> dict[str, Any]:
    """Gather appliance hardware & live environment summary for Step 1."""
    version = _read_text(VERSION_FILE, "1.0.0")
    eula_text = _read_text(EULA_FILE, "Micron OS Licence Agreement (Apache-2.0)")
    m = re.search(r"^Version\s+([0-9][0-9.]*)$", eula_text, re.M)
    eula_version = m.group(1) if m else "1.0"

    cpu_model = platform.processor() or "x86_64 Processor"
    cpu_cores = os.cpu_count() or 2
    ram_mb = 4096
    firmware = "UEFI"

    if not dry_run and platform.system() == "Linux":
        firmware = "UEFI" if Path("/sys/firmware/efi").is_dir() else "Legacy BIOS"
        try:
            for line in Path("/proc/cpuinfo").read_text(errors="replace").splitlines():
                if line.lower().startswith("model name"):
                    cpu_model = line.split(":", 1)[1].strip()
                    break
        except OSError:
            pass
        try:
            for line in Path("/proc/meminfo").read_text(errors="replace").splitlines():
                if line.startswith("MemTotal:"):
                    kb = int(line.split()[1])
                    ram_mb = kb // 1024
                    break
        except OSError:
            pass

    return {
        "version": version,
        "firmware": firmware,
        "cpu_model": cpu_model,
        "cpu_cores": cpu_cores,
        "ram_mb": ram_mb,
        "dry_run": dry_run or platform.system() != "Linux",
        "eula_version": eula_version,
        "eula_text": eula_text,
        "disks": discover_disks(dry_run=dry_run),
        "interfaces": discover_interfaces(dry_run=dry_run),
    }


class InstallJobManager:
    """Runs installer/install.sh once and broadcasts SSE progress events."""

    def __init__(self, dry_run: bool = False) -> None:
        self.dry_run = dry_run
        self.lock = threading.Lock()
        self.running = False
        self.done = False
        self.exit_code: int | None = None
        self.phase = "idle"
        self.percent = 0
        self.logs: list[str] = []
        self._last_rsync_emit = 0.0
        self.subscribers: list[queue.Queue[dict[str, Any]]] = []

    def subscribe(self) -> queue.Queue[dict[str, Any]]:
        q: queue.Queue[dict[str, Any]] = queue.Queue()
        with self.lock:
            self.subscribers.append(q)
            q.put({
                "type": "state",
                "running": self.running,
                "done": self.done,
                "exit_code": self.exit_code,
                "phase": self.phase,
                "percent": self.percent,
                "logs": self.logs[-120:],
            })
        return q

    def unsubscribe(self, q: queue.Queue[dict[str, Any]]) -> None:
        with self.lock:
            if q in self.subscribers:
                self.subscribers.remove(q)

    def _emit(self, event: dict[str, Any]) -> None:
        with self.lock:
            for q in list(self.subscribers):
                q.put(event)

    def start(self, payload: dict[str, Any]) -> tuple[bool, str]:
        with self.lock:
            if self.running:
                return False, "An installation is already in progress."
            self.running = True
            self.done = False
            self.exit_code = None
            self.phase = "starting"
            self.percent = 2
            self.logs = []

        t = threading.Thread(target=self._run_worker, args=(payload,), daemon=True)
        t.start()
        return True, "started"

    def _append_log(self, line: str) -> None:
        clean = re.sub(r"\x1b\[[0-9;]*[a-zA-Z]", "", line).rstrip()
        if not clean:
            return
        is_rsync_progress = ("xfr#" in clean or "to-chk=" in clean or "ir-chk=" in clean) and "%" in clean
        now = time.monotonic()
        with self.lock:
            self.phase, self.percent = parse_progress_line(clean, self.phase, self.percent)
            if is_rsync_progress:
                # Throttle high-frequency rsync --info=progress2 ticks to ~2.5/sec so the browser never lags
                if now - self._last_rsync_emit < 0.4:
                    return
                self._last_rsync_emit = now
                evt = {
                    "type": "progress",
                    "phase": self.phase,
                    "percent": self.percent,
                    "status_line": clean,
                    "ephemeral": True,
                }
            else:
                self.logs.append(clean)
                if len(self.logs) > 400:
                    self.logs = self.logs[-300:]
                evt = {
                    "type": "progress",
                    "phase": self.phase,
                    "percent": self.percent,
                    "line": clean,
                    "ephemeral": False,
                }
        self._emit(evt)

    def _run_worker(self, payload: dict[str, Any]) -> None:
        ks_path = Path("/tmp/micron-gui-kickstart.cfg")
        try:
            if self.dry_run or platform.system() != "Linux":
                demo_lines = [
                    "Writing hybrid GPT partition table to /dev/nvme0n1...",
                    "Formatting filesystems...",
                    "Extracting live root filesystem to Slot A...",
                    "  25%  180.4MB/s",
                    "  68%  210.2MB/s",
                    " 100%  225.0MB/s",
                    "Synchronizing factory baseline to Standby Slot B...",
                    "  50%  410.0MB/s",
                    " 100%  420.0MB/s",
                    "Preparing chroot virtual filesystems...",
                    "Installing bootloaders for UEFI & Legacy BIOS...",
                    "  [OK] Appliance services and initializers configured in /mnt/micron_target",
                    "  MICRON FIREWALL OS (Micron OS) INSTALLATION COMPLETE!",
                ]
                for line in demo_lines:
                    self._append_log(line)
                    time.sleep(0.45)
                rc = 0
            else:
                ks_content = build_kickstart_content(payload)
                fd = os.open(str(ks_path), os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
                with os.fdopen(fd, "w", encoding="utf-8") as fh:
                    fh.write(ks_content)

                proc = subprocess.Popen(
                    ["bash", str(INSTALL_SH), "--kickstart", str(ks_path)],
                    stdout=subprocess.PIPE,
                    stderr=subprocess.STDOUT,
                    text=True,
                    bufsize=1,
                )
                assert proc.stdout is not None
                for raw_line in proc.stdout:
                    self._append_log(raw_line)
                rc = proc.wait()
        except Exception as exc:
            self._append_log(f"ERROR: Installer launcher exception: {exc}")
            rc = 1
        finally:
            try:
                if ks_path.exists():
                    ks_path.unlink()
            except OSError:
                pass
            with self.lock:
                self.running = False
                self.done = True
                self.exit_code = rc
                if rc == 0:
                    self.phase = "complete"
                    self.percent = 100
                evt = {
                    "type": "complete",
                    "exit_code": rc,
                    "phase": self.phase,
                    "percent": self.percent,
                }
            self._emit(evt)


def make_handler(manager: InstallJobManager, dry_run: bool = False) -> type[BaseHTTPRequestHandler]:
    class InstallerHandler(BaseHTTPRequestHandler):
        def log_message(self, fmt: str, *args: Any) -> None:
            return

        def _send_json(self, code: int, data: dict[str, Any]) -> None:
            body = json.dumps(data).encode("utf-8")
            self.send_response(code)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Cache-Control", "no-store")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_GET(self) -> None:
            parsed = urlparse(self.path)
            if parsed.path in ("/", "/index.html"):
                html = INDEX_HTML.read_bytes()
                self.send_response(HTTPStatus.OK)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("Cache-Control", "no-store")
                self.send_header("Content-Length", str(len(html)))
                self.end_headers()
                self.wfile.write(html)
                return

            if parsed.path.startswith("/assets/"):
                fname = Path(parsed.path).name
                asset = (ASSETS_DIR / fname).resolve()
                if asset.is_file() and asset.parent == ASSETS_DIR.resolve():
                    ext = asset.suffix.lower()
                    ctype = {
                        ".png": "image/png",
                        ".ico": "image/x-icon",
                        ".svg": "image/svg+xml",
                        ".jpg": "image/jpeg",
                    }.get(ext, "application/octet-stream")
                    data = asset.read_bytes()
                    self.send_response(HTTPStatus.OK)
                    self.send_header("Content-Type", ctype)
                    self.send_header("Cache-Control", "public, max-age=3600")
                    self.send_header("Content-Length", str(len(data)))
                    self.end_headers()
                    self.wfile.write(data)
                    return

            if parsed.path == "/api/system":
                info = discover_system_info(dry_run=dry_run)
                with manager.lock:
                    info["install_active"] = manager.running
                    info["install_done"] = manager.done
                self._send_json(HTTPStatus.OK, info)
                return

            if parsed.path == "/api/events":
                self.send_response(HTTPStatus.OK)
                self.send_header("Content-Type", "text/event-stream")
                self.send_header("Cache-Control", "no-cache")
                self.send_header("Connection", "keep-alive")
                self.end_headers()
                q = manager.subscribe()
                try:
                    while True:
                        try:
                            evt = q.get(timeout=15)
                            payload = f"data: {json.dumps(evt)}\n\n".encode("utf-8")
                            self.wfile.write(payload)
                            self.wfile.flush()
                        except queue.Empty:
                            self.wfile.write(b": keepalive\n\n")
                            self.wfile.flush()
                except (BrokenPipeError, ConnectionResetError, OSError):
                    pass
                finally:
                    manager.unsubscribe(q)
                return

            self._send_json(HTTPStatus.NOT_FOUND, {"error": "Not found"})

        def do_POST(self) -> None:
            parsed = urlparse(self.path)
            length = int(self.headers.get("Content-Length", "0") or "0")
            raw = self.rfile.read(min(length, 65536)) if length > 0 else b"{}"
            try:
                payload = json.loads(raw.decode("utf-8"))
                if not isinstance(payload, dict):
                    payload = {}
            except Exception:
                self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "errors": ["Invalid JSON payload."]})
                return

            if parsed.path == "/api/install":
                disks = discover_disks(dry_run=dry_run)
                errors = validate_install_payload(payload, disks)
                if errors:
                    self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "errors": errors})
                    return
                ok, msg = manager.start(payload)
                if not ok:
                    self._send_json(HTTPStatus.CONFLICT, {"ok": False, "errors": [msg]})
                    return
                self._send_json(HTTPStatus.ACCEPTED, {"ok": True, "message": "Installation started."})
                return

            if parsed.path == "/api/nic/identify":
                iface = str(payload.get("interface") or "").strip()
                known = {i["name"] for i in discover_interfaces(dry_run=dry_run)}
                if not iface or iface not in known:
                    self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "error": "Unknown network interface."})
                    return
                if not dry_run and platform.system() == "Linux":
                    def _blink(dev: str) -> None:
                        subprocess.run(["ethtool", "-p", dev, "5"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=False)
                    threading.Thread(target=_blink, args=(iface,), daemon=True).start()
                self._send_json(HTTPStatus.OK, {"ok": True, "interface": iface, "seconds": 5})
                return

            if parsed.path == "/api/kickstart-export":
                safe_payload = dict(payload)
                if not payload.get("include_password"):
                    safe_payload["admin_password"] = ""
                ks_text = build_kickstart_content(safe_payload)
                self._send_json(HTTPStatus.OK, {"ok": True, "filename": "micron-kickstart.cfg", "content": ks_text})
                return

            if parsed.path == "/api/fallback-cli":
                if manager.running:
                    self._send_json(HTTPStatus.CONFLICT, {"ok": False, "error": "Cannot switch to CLI while installation is running."})
                    return
                self._send_json(HTTPStatus.OK, {"ok": True, "dry_run": dry_run or platform.system() != "Linux"})
                if not dry_run and platform.system() == "Linux":
                    def _trigger_cli() -> None:
                        time.sleep(0.4)
                        try:
                            Path("/tmp/micron-fallback-cli").write_text("1\n", encoding="utf-8")
                        except OSError:
                            pass
                        subprocess.run(["pkill", "-TERM", "-f", "xinit"], check=False)
                        os._exit(0)
                    threading.Thread(target=_trigger_cli, daemon=True).start()
                return

            if parsed.path == "/api/power":
                action = str(payload.get("action") or "").strip().lower()
                if action not in ("reboot", "poweroff"):
                    self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "error": "Invalid power action."})
                    return
                self._send_json(HTTPStatus.OK, {"ok": True, "action": action})
                if not dry_run and platform.system() == "Linux":
                    def _do_power() -> None:
                        time.sleep(0.8)
                        subprocess.run(["sync"], check=False)
                        if action == "reboot":
                            subprocess.run(["systemctl", "reboot", "-f"], check=False)
                        else:
                            subprocess.run(["systemctl", "poweroff", "-f"], check=False)
                    threading.Thread(target=_do_power, daemon=True).start()
                return

            self._send_json(HTTPStatus.NOT_FOUND, {"error": "Not found"})

    return InstallerHandler


def main() -> int:
    parser = argparse.ArgumentParser(description="Micron OS Graphical Installer Server")
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=8090)
    parser.add_argument("--dry-run", action="store_true", help="Preview mode (simulated disks & install)")
    args = parser.parse_args()

    manager = InstallJobManager(dry_run=args.dry_run)
    server = ThreadingHTTPServer((args.host, args.port), make_handler(manager, dry_run=args.dry_run))
    display_host = "127.0.0.1" if args.host == "0.0.0.0" else args.host
    print(f"Micron OS Graphical Installer listening on http://{display_host}:{args.port}/ (bound to {args.host})", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
