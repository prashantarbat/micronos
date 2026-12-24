# Installing Micron OS

This guide takes you from a downloaded ISO to a running appliance. Building the
ISO yourself is covered in [ISO_CREATION_AND_INSTALLER_GUIDE.md](ISO_CREATION_AND_INSTALLER_GUIDE.md).

## 1. Requirements

| Item | Minimum | Recommended |
| :--- | :--- | :--- |
| CPU | 64-bit x86 (amd64), 2 cores | 4 cores with AES-NI |
| Memory | 2 GB | 4 GB or more (8 GB with IDS or SSL inspection) |
| Disk | 32 GB (the A/B layout uses about 25 GB before data) | 64 GB SSD or NVMe |
| Network | 2 NICs (WAN and LAN) | Intel or Realtek NICs supported by Debian 13 |
| Firmware | Legacy BIOS or UEFI | UEFI |

Virtual machines work on Proxmox VE, VMware ESXi, Hyper-V (generation 2, Secure
Boot off) and KVM/QEMU. Give the VM at least two network adapters.

## 2. Download and verify

Download `micronos-<version>-amd64.hybrid.iso` and `SHA256SUMS` from the
project's GitHub **Releases** page, then verify the image:

```bash
sha256sum -c SHA256SUMS --ignore-missing
```

On Windows: `Get-FileHash .\micronos-<version>-amd64.hybrid.iso -Algorithm SHA256`.

## 3. Write the installer media

The ISO is a hybrid image. Write it byte-for-byte to a USB drive of 4 GB or more
with Rufus (DD mode), balenaEtcher, or:

```bash
sudo dd if=micronos-<version>-amd64.hybrid.iso of=/dev/sdX bs=4M status=progress oflag=sync
```

For a virtual machine, attach the ISO as a virtual DVD instead.

## 4. Run the installer

Boot from the USB drive or virtual DVD. Both **UEFI (GRUB)** and **Legacy BIOS (GRUB / ISOLINUX / SYSLINUX)** present the same 8-entry Micron OS Boot Menu:

1. **Install Micron OS (Graphical GUI Installer) [Default]** — launches the full-screen 8-step Graphical Installer (`micron.installer=1 micron.gui=1`). Also reachable over the network on port `8090`, and falls back automatically to the CLI installer if no display/GPU is present.
2. **Install Micron OS (CLI / Command-Line Text Installer)** — launches the interactive text/console installer (`micron.installer=1 micron.text=1`).
3. **Install Micron OS (Graphical GUI — Safe Graphics / nomodeset)** — uses `nomodeset` for older GPUs, IPMI, or KVM consoles.
4. **Install Micron OS (Automated Unattended / Kickstart)** — runs hands-free from a Kickstart answer file (`micron.installer=1 micron.autoinstall=1`).
5. **Install Micron OS (Serial Console ttyS0 115200 — CLI)** — directs the CLI installer to `ttyS0` at 115200 8N1 for headless rackmount appliances.
6. **Recovery: Emergency A/B Boot Slot Switcher (Slot A / B)** — switches the active boot slot if an upgrade fails (`micron.slot_rescue=1`).
7. **Recovery: Live Appliance Console & Diagnostics** — boots the live console menu without touching disks.
8. **Recovery: Root Emergency Maintenance Shell (Bash)** — drops directly to a root maintenance shell (`micron.shell=1`).

![Micron OS 8-Entry UEFI/BIOS Boot Menu](images/install/00-boot-menu-hyperv.png)

### Graphical GUI Installer (8 Steps)

You can switch to the CLI installer at any time using the **Switch to CLI Installer** button in the top bar:

1. **Welcome & Hardware Pre-Flight** — displays detected CPU, RAM, UEFI/BIOS firmware, physical NICs, and writable storage drives with pass/warn readiness checks.

   ![Step 1 — Welcome & Hardware Pre-Flight](images/install/01-welcome-hardware.png)

2. **Licence Agreement (`EULA.txt`)** — review and accept the Micron OS Licence Agreement before any disk is touched.

   ![Step 2 — Licence Agreement](images/install/02-eula-licence.png)

3. **System & Region** — set the appliance hostname, keyboard layout, and timezone (default `Asia/Kolkata`, plus UTC and global regions).

   ![Step 3 — System Identity & Region](images/install/03-system-region.png)

4. **Network Interfaces (Optional)** — assign **WAN**, **LAN**, and additional **OPT / DMZ / MGMT** interfaces up to the number of detected physical NICs, each with **DHCP** or **Static IPv4 + CIDR prefix (`/8`–`/32`)**, optional gateway, and **Blink LED** physical port identification. Leave devices unassigned to configure from the console after first boot (section 5).

   ![Step 4 — Network Interfaces with CIDR & Blink LED](images/install/04-network-interfaces.png)

5. **Storage & A/B Dual-Slot Layout** — select the target disk (with SMART health & existing-data warnings), choose the Root Slot A/B size (`8G`–`20G`, recommended `10G`), and inspect the live **6-partition hybrid GPT** bar: 512 MB EFI, 2 MB BIOS boot, 4 GB swap, Slot A, Standby Slot B, and remainder for `/var/lib/micron`. **Everything on the target disk is erased.**

   ![Step 5 — Storage & A/B Dual-Slot Layout](images/install/05-storage-ab-slots.png)

6. **Ministrator Credentials** — set the unified password (minimum 8 characters; `M1Cr0N` is refused) for the Web UI (`Ministrator`), console/SSH (`ministrator`), and `root`, or use the built-in **Generate Strong Password** button.

   ![Step 6 — Ministrator Credentials](images/install/06-ministrator-credentials.png)

7. **Review & Confirm** — inspect every setting with **Edit** buttons to jump directly back to any step, optionally click **Download Kickstart (.cfg)** for fleet deployments, then confirm erasure before writing to disk.

   ![Step 7 — Review & Confirm](images/install/07-review-confirm.png)

8. **Install Appliance** — real-time progress bar, transfer throughput, 6-milestone checklist, downloadable live log, and a **Ready for First Boot** card with **Reboot Appliance Now** / **Power Off** buttons.

   ![Step 8 — Live Installation Progress](images/install/08-installing-progress.png)

   ![Step 8 — Installation Complete & Ready for First Boot](images/install/09-install-complete.png)

Remove the installation media as soon as the screen turns off during reboot.

### Automated Unattended Installation (Kickstart)

For branch rollouts and repeatable lab/VM builds, use a Kickstart answer file (see [installer/micron-kickstart.cfg.example](../installer/micron-kickstart.cfg.example)):

```bash
ACCEPT_EULA="yes"              # Required — any other value aborts before touching disk
HOSTNAME="micron-branch01"     # Appliance hostname
KEYMAP="us"
TIMEZONE="Asia/Kolkata"
TARGET_DISK="auto"             # 'auto' picks first suitable drive (>= 27 GB), or '/dev/sda', '/dev/nvme0n1'
PART_STRATEGY="1"              # 1 = Guided A/B Dual-Slot
SLOT_SIZE="10G"                # Root Slot A & Slot B size (e.g. 10G, 16G, 20G)
ADMIN_PW="YourStrongPass!2026" # Min 8 chars, cannot be M1Cr0N; leave "" to auto-generate
REBOOT="yes"                   # Auto-reboot after 5s countdown

# Simple WAN + LAN pre-configuration:
WAN_IF="eth0"                  # Auto-resolves to first physical NIC (e.g. enp1s0)
LAN_IF="eth1"                  # Auto-resolves to second physical NIC (e.g. enp2s0)
LAN_IP="10.10.10.10"
LAN_NETMASK="255.255.255.0"

# Or multi-interface CIDR JSON (WAN + LAN + OPT1/DMZ, static or DHCP):
# NET_INTERFACES_JSON='[{"role":"WAN","device":"enp1s0","mode":"dhcp"},{"role":"LAN","device":"enp2s0","mode":"static","ip":"10.10.10.10","cidr":24},{"role":"OPT1","device":"enp3s0","mode":"static","ip":"172.16.50.1","cidr":22}]'
```

**Four ways to deliver `micron-kickstart.cfg`:**

1. **Second USB Drive (no ISO remastering):** Format a FAT32 USB stick with volume label **`OEMDRV`** or **`MICRON_KS`**, copy `micron-kickstart.cfg` (or `ks.cfg`) to its root, plug in alongside the Micron OS ISO USB, and boot **Automated Unattended / Kickstart**.
2. **Root of the Installer USB:** Place `micron-kickstart.cfg` on the root of the bootable USB (`/run/live/medium/micron-kickstart.cfg`); the live ISO detects and runs it automatically.
3. **HTTP / PXE URL:** Press `e` (GRUB) or `Tab` (SYSLINUX) on the Kickstart boot entry and append:
   ```text
   micron.ks=http://192.168.1.50/micron-kickstart.cfg
   ```
4. **Manual CLI from Live Rescue Shell:**
   ```bash
   sudo /usr/local/micron/installer/install.sh --kickstart /path/to/micron-kickstart.cfg
   ```

If `ADMIN_PW` is left empty in Kickstart, a random 16-character password is generated, displayed on the console at completion, and saved root-only to `/etc/micron/initial-admin-password` (delete it after first sign-in). Install check-in is on by default (see [INSTALL_CHECKIN.md](INSTALL_CHECKIN.md); set `INSTALL_CHECKIN="no"` in Kickstart or toggle it in **System → Networking**).

## 5. First boot

Sign in on the console as `ministrator` with your administrator password.
Because no interface is assigned yet, the console starts **1) Assign
Interfaces** by itself (the same dialogue as pfSense):

1. `Should VLANs be set up now [y|n]?` Answer `n` unless your ISP needs a VLAN
   tag on the WAN port. With `y`, enter a parent port and a tag (1-4094) for
   each VLAN, and press Enter when finished.
2. Enter the **WAN** port name from the list (for example `enp1s0` or `igc0`),
   or `a` to auto-detect it: plug in that port's cable when asked, and the
   port whose link comes up is used.
3. Enter the **LAN** port name, or press Enter for a WAN-only appliance.
4. Enter **OPT1**, **OPT2** ... ports, or press Enter to skip them.
5. Check the summary and answer `y` to apply it.

The LAN gets the factory address 10.10.10.10/24 and the WAN asks for an
address by DHCP. The console then shows the management address. The same
dialogue runs again when an assigned port is missing (new hardware), and from
option 1 or option 4 (factory reset) at any time. From the menu you can also
change the LAN address, ping, and reset the administrator password. The Web
GUI is not offered on WAN, so a WAN-only appliance is managed from the console
until a LAN or OPT port is assigned. `sudo` asks for the same password, and SSH does not
accept password logins as `root`: sign in as `ministrator` instead.

## 6. First login

1. Connect a computer to the LAN port.
2. Browse to `http://<LAN address>/` shown on the console banner (the
   management web UI runs on port 80; port 443 is reserved for the Clientless
   Gateway).
3. Sign in as `Ministrator` with the password you set during installation.
4. The first sign-in opens the **licence agreement**. An administrator ticks
   *I have read and accept* and chooses **Accept**; until then no other page
   opens. It is asked once per appliance, and again only when a release ships
   a new version of the agreement.
5. Then, in this order:
   - Enable two-step verification for your account (`/profile`).
   - Set the hostname, DNS servers and time zone (System Settings, `/system`).
   - Install a trusted certificate for the Clientless Gateway (Certificates, `/certificates`).
   - Review the default firewall policies (`/firewall/rules`).
   - Take a first configuration backup (Backup & Restore, `/backup`).

## 7. Next steps

- Harden the appliance: [SECURITY_HARDENING.md](SECURITY_HARDENING.md).
- Upgrades and rollback: [MICRONOS_UPDATE_AND_UPGRADE_SPECIFICATION.md](MICRONOS_UPDATE_AND_UPGRADE_SPECIFICATION.md).
- Every module explained: [MICRONOS_MODULE_REFERENCE.md](MICRONOS_MODULE_REFERENCE.md).
- Check health at any time from the console with `microctl doctor`.
