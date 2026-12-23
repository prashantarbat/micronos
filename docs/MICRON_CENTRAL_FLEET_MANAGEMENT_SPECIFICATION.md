# Micron Central — Multi-Branch Fleet Management Architecture Specification

**Status:** Design Blueprint (v1.1+ Target)  
**Author:** Micron OS Engineering  
**License:** Apache License, Version 2.0  

---

## 1. Executive Summary

Micron OS appliances already ship an opt-out **Install Check-in** (`app/Libraries/InstallCheckin.php`, `system/micron-checkin.timer`) that reports minimal appliance identity (`micron_id`, hostname, version, uptime, active boot slot, rule count, hardware summary) to `micronos.microninfo.com`.

**Micron Central** extends this lightweight heartbeat into an **optional, self-hostable or cloud-hosted multi-branch fleet controller** purpose-built for MSPs, distributed enterprises, and branch offices operating over unstable power and WAN links.

---

## 2. Core Design Principles

1. **Pull-Only / Outbound-Only from Branches:** Appliances never open inbound WAN management ports. Every branch initiates an outbound HTTPS (TLS 1.3 + Ed25519 / mTLS) session to Micron Central.
2. **Zero-Trust Identity:** Each appliance generates a hardware-bound Ed25519 keypair under `/var/lib/micron/central/device.key` (`0600`) during enrollment, tied to its `micron_id`.
3. **Strict Opt-In:** Disabled by default. An operator must explicitly enroll an appliance via **System → Fleet Management** or `microctl central enroll <controller-url> <one-time-token>`.
4. **Autonomous Survival:** If Micron Central is unreachable, every branch continues operating at 100% capacity with full local Web GUI, CLI, and A/B rollback.

---

## 3. Fleet Capabilities

| Capability | Description | Appliance Endpoint / Mechanism |
| :--- | :--- | :--- |
| **Fleet Inventory & Health** | Real-time status of all branches: online/offline, active A/B slot, CPU/RAM/disk, WAN failover state, uptime, and latency. | Extends `InstallCheckin::payload()` + `system.health` + `system.slot_status` |
| **Fleet-Wide CVE & Compliance** | Aggregates `CveAuditEngine` findings across all sites to highlight unpatched appliances by CVE severity. | `CveAuditEngine` summary digest |
| **Staged A/B OTA Rollouts** | Canary-group upgrades (e.g., Lab → 10% branches → 100% branches) using signed A/B slot images with automatic health-checked rollback. | `system.slot_status`, `system.slot_switch`, signed image manifest |
| **Centralized Config Templates** | Push shared address objects, service groups, DNSBL policies, and baseline firewall rules while preserving site-specific WAN/LAN IPs and VPN keys. | Reuses `HaConfigSync` HMAC/AES-GCM envelope format |
| **Encrypted Off-Box Backup Vault** | Automated encrypted `.mbk.enc` snapshots uploaded to Micron Central (zero-knowledge: passphrase stays with the operator). | `php spark backup:create --encrypt --passphrase-file ...` |
| **Prometheus Federation** | Scrapes or receives remote-write telemetry from `/metrics` (`MICRON_METRICS_TOKEN`) across all branches. | `GET /metrics` (`App\Controllers\Metrics`) |

---

## 4. Enrollment & Protocol Flow

```
Branch Appliance (Micron OS)                   Micron Central Controller
────────────────────────────                   ─────────────────────────
1. Operator runs:
   microctl central enroll https://central.example.com <OTT>
2. Generates Ed25519 keypair locally
3. POST /api/v1/fleet/enroll ────────────────► Verifies OTT + issues signed
   { micron_id, pubkey, version }              device certificate / tenant ID
4. Periodic check-in (60s–300s):
   POST /api/v1/fleet/heartbeat ─────────────► Updates fleet inventory, returns
   (mTLS / Ed25519-signed JSON)                signed pending job queue (if any)
5. Job execution (e.g., template sync, A/B stage):
   Verifies controller Ed25519 signature ────► Executes via micrond RPC
   POST /api/v1/fleet/job-result ────────────► Records audit trail & status
```

---

## 5. Security Controls

- **Dual-Signature Jobs:** Every mutating fleet job (config push, A/B upgrade, slot switch) must carry a valid controller Ed25519 signature + monotonic nonce + expiration timestamp (replay-resistant).
- **Local Override & Unenroll:** Any local SuperAdmin can revoke enrollment immediately (`microctl central unenroll`), deleting `/var/lib/micron/central/` keys and stopping the heartbeat timer.
- **No Secret Exfiltration:** Private keys (WireGuard, IPsec, TLS, `connector_secrets`, `secrets.key`) are **never** transmitted to Micron Central unless inside an operator-encrypted `.mbk.enc` backup envelope.
