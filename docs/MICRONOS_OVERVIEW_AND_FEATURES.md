# Micron OS 1.0 — Complete Platform Overview & Feature Deep-Dive

**Website:** [https://os.microninfo.com/](https://os.microninfo.com/) · **Source Code:** [github.com/prashantarbat/micronos](https://github.com/prashantarbat/micronos) · **License:** Apache 2.0

Micron OS is an open-source, Debian 13 (Trixie) based enterprise Linux firewall, router, and unified security appliance built to survive hard power cuts and real-world remote deployments. Every core feature in Community Edition is free forever under Apache 2.0, with optional commercial support plans and LTS channels available through [os.microninfo.com](https://os.microninfo.com/).

![Slide 1 — What is Micron OS?](images/overview/01-what-is-micron-os.png)

---

## 1. Core Architecture & Power-Cut Resilience

Every Micron OS installation deploys a resilient **6-partition hybrid UEFI + Legacy BIOS GPT layout** with two complete root OS slots: **Active Slot A** and **Standby Slot B**.

- **Automatic A/B Rollback:** If a kernel update or power outage prevents a clean boot, GRUB and `micron-healthcheck` automatically roll back to the healthy standby slot.
- **RAUC `.raucb` OTA & Read-Only OverlayFS:** Full readiness for cryptographically signed RAUC over-the-air bundles and read-only SquashFS/OverlayFS root slots (`microctl ota`, `microctl slot`).
- **Transactional Configuration Commits:** Network and firewall changes apply inside a timed transaction that automatically reverts if the administrator loses connectivity.
- **Privilege Separation (`micrond`):** The Web GUI runs unprivileged while 230+ audited JSON-RPC daemon handlers execute kernel changes safely.

![Slide 2 — Architecture & Power-Cut Resilience](images/overview/02-architecture-and-resilience.png)

---

## 2. Stateful Firewall, NAT & Live Rule Counters (`nftables`)

Micron OS replaces legacy iptables with a pure, high-performance **Linux `nftables`** data plane:

- **Object-Based Policies:** Reusable Address Groups, Service Objects, GeoIP country groups, FQDN aliases, and time schedules.
- **Live Per-Rule Hit Counters:** Real-time packet and byte counters polled straight from `nftables` right inside the Firewall Policies table.
- **Full NAT Engine:** Source NAT, Destination NAT, Port Forwarding, 1:1 NAT, Hairpin NAT, and outbound masquerade.
- **Hardened Defaults:** Default-deny WAN inbound, anti-spoofing, stateful `conntrack` inspection, and live filter log streaming.

![Slide 3 — Stateful Firewall & NAT](images/overview/03-stateful-firewall-and-nat.png)

---

## 3. Dynamic Routing (`FRRouting`), Multi-WAN & SD-WAN Probes

- **FRRouting Suite:** Static routes plus full **BGP**, **OSPF / OSPFv3**, **RIP**, **IS-IS**, **BFD** fast failover, and **PIM** multicast routing.
- **Multi-WAN & Failover:** Combine fiber, broadband, and LTE/5G uplinks with active/standby failover or weighted load balancing.
- **SD-WAN SLA Probes:** Continuous ICMP latency (RTT), jitter, and packet-loss probes with policy-based traffic steering.
- **Layer-2 Networking:** 802.1Q VLAN tagging, LACP link aggregation bonds, bridges, and Wi-Fi AP/station modes.

![Slide 4 — Dynamic Routing & SD-WAN](images/overview/04-dynamic-routing-and-sdwan.png)

---

## 4. VPN Suite: WireGuard, IPsec (`strongSwan`) & OpenVPN

- **Kernel WireGuard:** ChaCha20-Poly1305 gigabit tunnels with one-click key generation, client configs, and scannable mobile QR codes.
- **IPsec IKEv2 (`strongSwan`):** Standards-compliant site-to-site tunnels interoperable with Cisco, FortiGate, AWS, and Azure.
- **OpenVPN Road Warrior:** TLS multi-client SSL VPN with integrated PKI Certificate Authority and downloadable `.ovpn` profiles.
- **Unified Telemetry:** Live handshake timers, RX/TX counters, and tunnel health on the main Dashboard.

![Slide 5 — VPN Suite](images/overview/05-vpn-suite.png)

---

## 5. Clientless Zero-Trust Gateway (ZTNA)

Never expose raw RDP or SSH ports to the public Internet again:

- **Zero Client Software:** Launch internal Windows **RDP**, Linux **SSH**, **VNC**, and intranet web apps directly in any modern browser on port 443.
- **Dedicated ZTNA Portal:** Isolated sign-in portal with per-user **TOTP 2FA** and session audit logging.
- **Automated Let's Encrypt:** Built-in ACME HTTP-01 certificate issuance and automatic renewal.
- **Policy-Enforced:** Access is strictly gated by user, group, and firewall rules.

![Slide 6 — Clientless ZTNA Gateway](images/overview/06-clientless-ztna-gateway.png)

---

## 6. Micron Web Shield (Zero-Cert) & Squid Deep Inspection

Inspired by **FortiGate Web Filtering**, Micron OS offers two complementary layers under **Security → Web Filter & Proxy**:

- **Micron Web Shield (Zero-Cert — Recommended):** Turnkey profiles (*Strict Corporate*, *Guest Wi-Fi*, *School / Child-Safe*, *Monitor Only*, plus unlimited custom profiles) enforcing 12 web categories via **Unbound RPZ** with **no client CA certificates required**.
- **1-Click Guardrails:** Enforce Google/Bing **SafeSearch**, **YouTube Restricted Mode**, **Anti-DoH/DoT Bypass** (`TCP/853` + DoH resolvers), and optional **QUIC (`UDP/443`)** blocking.
- **Live Domain Policy Tester:** Test any domain or URL for instant `BLOCKED` / `MONITORED` / `SAFESEARCH` / `ALLOWED` verdicts with 1-click whitelist/blacklist overrides.
- **Squid + C-ICAP + ClamAV:** Full Squid proxy, WPAD/PAC auto-discovery, SSL-Bump, and inline ClamAV antivirus scanning remain available for managed deep-inspection environments.

![Slide 7 — Micron Web Shield & Deep Proxy](images/overview/07-micron-web-shield-and-proxy.png)

---

## 7. Core Network Services & Captive Portal

- **Kea DHCPv4/v6 & Relay:** High-performance subnets, static reservations, and multi-VLAN DHCP relay.
- **Unbound DNSSEC & DNSBL:** Validating recursive resolver with DNS blocklists and local host overrides.
- **Captive Portal & Hotspot:** Branded guest Wi-Fi splash pages, vouchers, RADIUS authentication, and automated session watchdog (`micron-captive-watchdog.timer`).
- **PPPoE, QoS, mDNS & SNMP:** PPPoE WAN client & server with RADIUS, traffic shaping queues, cross-VLAN mDNS reflector (AirPrint/Chromecast), SNMP, and LLDP discovery.

![Slide 8 — Network Services & Captive Portal](images/overview/08-network-services-and-captive-portal.png)

---

## 8. Suricata IDS/IPS, CVE Advisories & Threat-Intel Connectors

- **Suricata IDS / IPS:** Deep packet signature inspection detecting exploits, scans, and lateral movement.
- **Connector Platform:** Built-in manifests for **abuse.ch Feodo C2 Tracker**, **Spamhaus DROP/EDROP**, and **OISD DNSBL**.
- **Atomic Kernel Sync:** Scheduled `micron-connector-sync.timer` (6h) updates `nftables` address groups and Unbound DNSBL atomically with zero packet drops.
- **CVE & Audit Visibility:** Appliance vulnerability advisories, sync run history, and full administrator audit logs.

![Slide 9 — IDS, Threat Intel & Connectors](images/overview/09-ids-threat-intel-and-connectors.png)

---

## 9. High Availability (`keepalived` VRRP, `conntrackd` & Sync-to-Peer)

- **VRRP Virtual IPs:** Floating WAN/LAN Virtual IPs shared across Active and Standby nodes.
- **Stateful Failover:** `conntrackd` replicates live firewall connection states so active sessions survive hardware failure.
- **Encrypted Sync-to-Peer:** Replicates firewall rules, NAT, objects, VIPs, local DNS, and admins over an encrypted, HMAC-signed, replay-protected channel bound to the peer's IP.

![Slide 10 — High Availability & Clustering](images/overview/10-high-availability-and-clustering.png)

---

## 10. Enterprise Operations, Observability & `microctl` CLI

- **Live Hardware Faceplate:** Interactive chassis ports with real-time link LEDs, live traffic charts, and **Platform & Fleet Posture** card.
- **Diagnostic Toolkit:** Web UI & CLI `ping`, `mtr`, `tcpdump`, DNS/TLS probes, `conntrack` state viewer, and one-click sanitized **Support Bundle** (`GET /diag/support-bundle` & `microctl support-bundle`).
- **Observability:** Native Prometheus `/metrics` exporter, `/healthz` readiness probe, opt-in Management HTTPS proxy (port 8443), and encrypted scheduled backups with retention.
- **Browser Web Terminal & `microctl`:** Built-in Web Terminal (`micron-terminald`) plus `microctl` (`doctor`, `diag`, `slot`, `ota`, `central`, `connectors`, `backup`).

![Slide 11 — Operations, Observability & CLI](images/overview/11-operations-observability-and-cli.png)

---

## 11. Micron Central Multi-Branch Fleet & Signed Plugins

- **Micron Central Agent:** Opt-in agent sends encrypted heartbeats (version, boot slot, rule counts) to [os.microninfo.com](https://os.microninfo.com/).
- **Two-Way Job Runner:** Queue allowlisted remote actions (health check, backup, connector sync) from the Central Admin Console.
- **Global World Map & Customer Portal:** Track global deployments via GeoIP, manage registered customer appliances, and link support SLA tiers.
- **Signed Plugin Manager:** Extend appliances with cryptographically verified plugins (e.g., LightSquid reporting).

![Slide 12 — Micron Central & Plugins](images/overview/12-micron-central-and-plugins.png)

---

## 12. Graphical GUI, CLI & Zero-Touch Kickstart Installation

- **8-Option UEFI & BIOS Boot Menu:** Graphical GUI (default), CLI Text, Safe Graphics, Automated Kickstart, Serial 115200, Emergency A/B Slot Switcher, Live Console, and Root Recovery Shell.
- **8-Step Graphical Installer:** Live hardware pre-flight, **Blink NIC LED**, WAN/LAN/OPT CIDR setup, SMART disk health, 6-partition GPT visualizer, strong password generator, Review & Edit jumps, and live progress bar.
- **Zero-Touch Kickstart:** Export `micron-kickstart.cfg` straight from the GUI Review step and deploy via `OEMDRV`/`MICRON_KS` USB stick or HTTP/PXE URL.

See the full step-by-step installation guide in [INSTALL.md](INSTALL.md) or [install.html](install.html).

![Slide 13 — Graphical & Kickstart Installer](images/overview/13-graphical-and-kickstart-installer.png)

---

## 13. Get Started

- **Download Micron OS Free (Apache 2.0):** [https://os.microninfo.com/](https://os.microninfo.com/)
- **Source Code & Issues:** [https://github.com/prashantarbat/micronos](https://github.com/prashantarbat/micronos)
- **Contact:** General `info@microninfo.com` · Sales `sales@microninfo.com` · Support `support@microninfo.com`

![Slide 14 — Get Started with Micron OS](images/overview/14-get-started-outro.png)
