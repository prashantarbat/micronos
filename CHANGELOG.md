# Changelog

All notable changes to Micron OS are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/) as described in
[docs/MICRONOS_VERSIONING_AND_RELEASE_LIFECYCLE_SPECIFICATION.md](docs/MICRONOS_VERSIONING_AND_RELEASE_LIFECYCLE_SPECIFICATION.md).

## [Unreleased]

### Added
- Live `nftables` per-rule packet and byte hit counters (`firewall.counters`
  RPC, `GET /firewall/rules/counters`, and live Firewall UI refresh via
  `MicronScheduler.fetch`).
- Opt-in **Micron Central** multi-branch fleet agent (`000164`,
  `App\Libraries\MicronCentral`, `php spark central`, `microctl central`,
  `micron-central.{service,timer}`, System Settings UI, and architecture spec).
- A/B root boot slot RPCs (`system.slot_status`, `system.slot_switch`), System
  Updates standby slot switcher, and `microctl slot` / `microctl update` CLIs.
- Opt-in Management HTTPS proxy template (`system/micron-gui-https.conf` on
  port `8443`) and live apply RPCs (`system.gui_https_apply`,
  `system.central_timer_apply`) wired to System Settings (`000163`).
- Automated Captive Portal session watchdog timer (`micron-captive-watchdog.timer`,
  `microctl captive watchdog-sync`, `captive.watchdog_sync` RPC).
- Diagnostic Toolkit Web UI (`Diagnostics > Advanced Toolkit`), fine-grained
  RBAC migration (`000161`: `diag.telnet`, `diag.scan`, `diag.tls`, `diag.http`,
  `diag.iperf`), 14 `/diag/*` endpoints, and `microctl diag` CLI subcommands.
- Captive Portal session watchdog RPC (`captive.watchdog_sync`) in `micrond.py`
  to evict expired and over-quota client sessions from nftables sets.
- Automated encrypted scheduled backup options on `php spark backup:create`
  (`--passphrase-file`, `--passphrase-env`, and `--retain <N>`).
- Prometheus / OpenMetrics exporter at `GET /metrics` (guarded by operator
  session or `MICRON_METRICS_TOKEN` Bearer token).
- Connector Platform Phase 2 database tables & permissions (`000162`) and
  `/connectors` Web UI.
- Shared Plugin Workspace partials (`_workspace_header.php`, `_configure.php`)
  and unified Micron OS theme tokens for WireGuard tabs and cards.
- GitHub Actions CI workflow (`.github/workflows/ci.yml`) running PHPUnit,
  Python daemon tests, installer shell tests, and `tools/rpc_inventory.py`.
- Micron OS Licence Agreement (`EULA.txt`, version 1.0). The installer shows
  it before any step with **Accept** / **Decline** (Decline stops before any
  disk is touched; kickstart needs `ACCEPT_EULA="yes"`), and the web interface
  opens it after sign-in, before any other page, until an administrator
  accepts it for the appliance.
- Install check-in: once after boot and then daily, the appliance reports its
  Micron Appliance ID, hostname, version, uptime, boot slot, active rule count,
  last config save and basic hardware to micronos.microninfo.com
  (`micron-checkin.timer`, `php spark micron:checkin`). On by default; the
  installer asks, and System > Networking turns it off. See
  [docs/INSTALL_CHECKIN.md](docs/INSTALL_CHECKIN.md).

### Changed
- Console **1) Assign Interfaces** follows the pfSense dialogue: optional
  VLANs, WAN (or `a` to auto-detect by link-up), LAN, OPT1..n, then an
  explicit `y|n`. Factory reset (option 4) uses the same dialogue.
- WAN and LAN are no longer bound to `eth0`/`eth1` or guessed at boot. A fresh
  install starts unassigned and the console opens the assignment on first
  login. It also opens when an assigned port is missing. Kickstart
  `WAN_IF`/`LAN_IF` choices, including WAN-only, are still honoured.
- Assigned 802.1Q VLANs are re-created on every boot.
- The login banner and console header no longer put 10.10.10.10 on a guessed
  port. The firewall and DHCP compilers skip roles with no port.

## [1.0.0-rc.1] - not yet released

First public release candidate under the Apache License 2.0.

### Added
- Clientless Gateway (ZTNA): separate gateway sign-in page at
  `/vpn/clientless-gateway/login`, independent of the appliance login.
- Clientless Gateway: HTTPS certificate upload, selection from the certificate
  store, and Let's Encrypt (ACME) issuance with automatic renewal.
- Clientless Gateway: **Gateway Access** mode. *Controlled by firewall rules*
  restricts the gateway port with ordinary firewall policies whose outgoing
  interface is **This Firewall**, with a seeded, logged allow-all starter
  policy and an in-page step-by-step guide.
- Firewall rules: **This Firewall** outgoing interface for policies that
  protect services running on the appliance itself.
- Dashboard: active and standby boot slot display.
- Project documents: NOTICE, THIRD_PARTY_LICENSES, CONTRIBUTING (DCO),
  SECURITY, CODE_OF_CONDUCT, installation and hardening guides.

### Changed
- The default theme for new installations is **Micron OS**.
- guacd is built against FreeRDP 3.

### Fixed
- ISO build failures.
- OSPF status tab returning "Permission denied".
- WireGuard status legend text contrast.

### Security
- Gateway sessions use their own session key and can never reach the
  management UI.
