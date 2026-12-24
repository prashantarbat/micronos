#!/bin/bash
# SPDX-License-Identifier: Apache-2.0
# ==============================================================================
# Micron OS — Graphical ISO Installer Launcher (Kiosk + Graceful Console Fallback)
# ==============================================================================
# Starts installer/gui/server.py on port 8090 and launches a frameless full-screen
# kiosk browser on X11 when a graphics framebuffer/DRM device is present.
# If running headless (serial console / no GPU) or X11 fails to start, falls back
# seamlessly to the interactive console installer (installer/install.sh).
# ==============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
INSTALLER_SH="${SCRIPT_DIR}/../install.sh"
SERVER_PY="${SCRIPT_DIR}/server.py"
GUI_PORT="${MICRON_INSTALLER_PORT:-8090}"
GUI_URL="http://127.0.0.1:${GUI_PORT}/"

# Respect explicit text/kickstart/autoinstall flags
if [ -r /proc/cmdline ] && grep -E -q "micron\.(text|autoinstall|kickstart|ks)" /proc/cmdline 2>/dev/null; then
    exec bash "${INSTALLER_SH}" "$@"
fi

# Check whether X11 + a kiosk browser + a display device exist
BROWSER_BIN=""
for candidate in chromium chromium-browser google-chrome firefox-esr; do
    if command -v "${candidate}" >/dev/null 2>&1; then
        BROWSER_BIN="$(command -v "${candidate}")"
        break
    fi
done

HAS_DISPLAY=0
if [ -e /dev/dri/card0 ] || [ -e /dev/fb0 ]; then
    HAS_DISPLAY=1
fi

if [ -z "${BROWSER_BIN}" ] || ! command -v xinit >/dev/null 2>&1 || [ "${HAS_DISPLAY}" -eq 0 ]; then
    echo "Graphical display or browser unavailable — launching Micron OS Console Installer..."
    exec bash "${INSTALLER_SH}" "$@"
fi

# Bind localhost by default so untrusted LAN hosts cannot hit the installer API.
# Pass micron.remote_gui=1 on the boot command line to allow remote LAN access.
GUI_HOST="127.0.0.1"
if [ -r /proc/cmdline ] && grep -q "micron\.remote_gui=1" /proc/cmdline 2>/dev/null; then
    GUI_HOST="0.0.0.0"
fi

# Start the local graphical installer backend
python3 "${SERVER_PY}" --host "${GUI_HOST}" --port "${GUI_PORT}" >/var/log/micron-gui-installer.log 2>&1 &
SERVER_PID=$!

cleanup() {
    kill "${SERVER_PID}" 2>/dev/null || true
}
trap cleanup EXIT

# Wait briefly for HTTP backend readiness
for _ in $(seq 1 30); do
    if curl -fsS "${GUI_URL}api/system" >/dev/null 2>&1; then
        break
    fi
    sleep 0.25
done

# Create temporary xinitrc to launch openbox + fullscreen kiosk browser
XINITRC="/tmp/micron-gui-xinitrc"
cat > "${XINITRC}" << EOF
#!/bin/sh
xset -dpms 2>/dev/null || true
xset s off 2>/dev/null || true
xset s noblank 2>/dev/null || true
if command -v openbox >/dev/null 2>&1; then
    openbox &
fi
if command -v unclutter >/dev/null 2>&1; then
    unclutter -idle 5 &
fi
case "${BROWSER_BIN}" in
    *chromium*|*chrome*)
        exec "${BROWSER_BIN}" --no-sandbox --kiosk --noerrdialogs --disable-infobars \
            --disable-session-crashed-bubble --disable-features=TranslateUI \
            --disable-gpu-sandbox --start-maximized "${GUI_URL}"
        ;;
    *)
        exec "${BROWSER_BIN}" --kiosk "${GUI_URL}"
        ;;
esac
EOF
chmod 0755 "${XINITRC}"

# Launch X11 kiosk; if X fails to initialize (unsupported GPU) or operator chose CLI fallback, launch console installer
rm -f /tmp/micron-fallback-cli
if ! xinit "${XINITRC}" -- :0 vt1 -nolisten tcp >/var/log/micron-gui-xorg.log 2>&1 || [ -f /tmp/micron-fallback-cli ]; then
    rm -f /tmp/micron-fallback-cli
    echo "Switching to Micron OS CLI Console Installer..."
    cleanup
    trap - EXIT
    exec bash "${INSTALLER_SH}" "$@"
fi
