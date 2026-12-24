<?php
// SPDX-License-Identifier: Apache-2.0
/** @var list<array<string, mixed>> $shieldProfiles */
/** @var array<string, mixed>|null $activeShield */
/** @var array<string, mixed>|null $editShield */
/** @var array<string, mixed> $shieldStatus */
/** @var array<string, array<string, array{label: string, desc: string}>> $shieldGroups */
$isNew    = (string) (request()->getGet('shield_edit') ?? '') === 'new';
$edit     = $isNew ? ['id' => 'new', 'name' => '', 'description' => '', 'is_active' => 0, 'inspection_mode' => 'certless_dns_sni', 'target_zones' => 'all', 'enforce_safesearch' => 1, 'youtube_restricted' => 0, 'block_doh_dot' => 1, 'block_quic_udp443' => 0, 'categories' => [], 'custom_allow_domains' => '', 'custom_block_domains' => ''] : (is_array($editShield) ? $editShield : ($activeShield ?? []));
$editCats = is_array($edit['categories'] ?? null) ? $edit['categories'] : [];
$builtinIds = ['strict-corporate', 'guest-wifi', 'school-child-safe', 'monitor-only'];
?>
<style>
.ws-seg{display:inline-flex;border:1px solid var(--color-border);border-radius:8px;overflow:hidden;background:var(--color-surface-3);flex-shrink:0}
.ws-seg label{margin:0;cursor:pointer;position:relative}
.ws-seg input{position:absolute;opacity:0;pointer-events:none}
.ws-seg span{display:block;padding:4px 9px;font-size:0.7rem;font-weight:700;color:var(--text-muted);transition:all .14s;user-select:none}
.ws-seg input[value="allow"]:checked + span{background:rgba(16,185,129,0.22);color:var(--color-emerald,#10b981)}
.ws-seg input[value="monitor"]:checked + span{background:rgba(245,158,11,0.22);color:var(--color-amber,#f59e0b)}
.ws-seg input[value="block"]:checked + span{background:rgba(239,68,68,0.24);color:var(--color-red,#ef4444)}
</style>

<div id="tabContent-shield" class="wf-tab-pane <?= ($activeTab ?? '') === 'shield' ? 'active' : '' ?>">

  <!-- Live Domain Verdict Tester (FortiGuard-style instant lookup + 1-click override) -->
  <div class="card card-glass animate-in" style="margin-bottom:18px; padding:16px 18px; border-left:3px solid var(--color-cyan);">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
      <div>
        <strong style="font-size:0.9rem; color:var(--text-primary);">Live Domain Policy Tester</strong>
        <span style="font-size:0.74rem; color:var(--text-muted); margin-left:8px;">Check how <strong><?= esc($edit['name'] ?: ($activeShield['name'] ?? 'Active Profile')) ?></strong> treats any website or URL</span>
      </div>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <form method="POST" action="<?= base_url('webfilter/shield/sync-feeds') ?>" style="margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-sm" title="Download latest HaGeZi &amp; URLhaus open category lists">Sync Open Category Lists</button>
        </form>
        <a href="<?= base_url('webfilter?tab=shield&shield_edit=new') ?>" class="btn btn-primary btn-sm">+ New Custom Profile</a>
      </div>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <input type="text" id="wsTestDomainInput" class="form-control" placeholder="Enter domain or URL to test (e.g. facebook.com, google.com, dns.google, pornhub.com)..." style="flex:1; min-width:260px; font-family:var(--font-mono); font-size:0.8rem;" onkeydown="if(event.key==='Enter'){event.preventDefault();wsRunDomainTest();}">
      <button type="button" class="btn btn-primary btn-sm" id="wsTestBtn" onclick="wsRunDomainTest()">Test Domain</button>
    </div>
    <div id="wsTestResult" style="display:none; margin-top:10px; padding:10px 14px; border-radius:var(--radius-md); background:var(--color-surface-2); border:1px solid var(--color-border); align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <span id="wsTestBadge" class="badge badge-cyan" style="font-size:0.7rem;">—</span>
        <code id="wsTestHost" style="font-size:0.82rem; font-weight:700;"></code>
        <span id="wsTestReason" style="font-size:0.78rem; color:var(--text-secondary);"></span>
      </div>
      <div id="wsQuickOverrideWrap" style="display:flex; gap:6px;">
        <form method="POST" action="<?= base_url('webfilter/shield/override') ?>" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="profile_id" value="<?= esc($edit['id'] !== 'new' ? ($edit['id'] ?? '') : ($activeShield['id'] ?? '')) ?>">
          <input type="hidden" name="domain" id="wsOverrideAllowDom" value="">
          <input type="hidden" name="override_action" value="allow">
          <button type="submit" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px; color:var(--color-emerald);">+ Always Allow</button>
        </form>
        <form method="POST" action="<?= base_url('webfilter/shield/override') ?>" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="profile_id" value="<?= esc($edit['id'] !== 'new' ? ($edit['id'] ?? '') : ($activeShield['id'] ?? '')) ?>">
          <input type="hidden" name="domain" id="wsOverrideBlockDom" value="">
          <input type="hidden" name="override_action" value="block">
          <button type="submit" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px; color:var(--color-red);">+ Always Block</button>
        </form>
      </div>
    </div>
  </div>

  <!-- Turnkey Profile Selector Cards -->
  <div class="card card-glass animate-in" style="margin-bottom:18px;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <span class="card-title" style="display:flex; align-items:center; gap:8px;">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="color:var(--color-emerald);">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
        </svg>
        Micron Web Shield — Certificate-less Category Profiles (FortiGate-Style)
      </span>
      <div style="display:flex; align-items:center; gap:8px;">
        <span class="badge badge-success" style="font-size:0.7rem;">ZERO CLIENT CA CERT</span>
        <?php if (! empty($shieldStatus['blocked_domains_count'])): ?>
          <span class="badge badge-cyan" style="font-size:0.7rem;"><?= number_format((int) $shieldStatus['blocked_domains_count']) ?> BLOCKED DOMAINS</span>
        <?php endif; ?>
      </div>
    </div>

    <div style="padding:16px 18px;">
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
        <?php foreach ($shieldProfiles as $sp): ?>
          <?php
          $isAct  = ! empty($sp['is_active']);
          $isEdit = ! $isNew && ($edit['id'] ?? '') === $sp['id'];
          $blkCnt = count(array_filter($sp['categories'] ?? [], static fn ($v) => $v === 'block'));
          $monCnt = count(array_filter($sp['categories'] ?? [], static fn ($v) => $v === 'monitor'));
          ?>
          <div style="border:1px solid <?= $isAct ? 'var(--color-emerald)' : ($isEdit ? 'var(--color-cyan)' : 'var(--color-border)') ?>; border-radius:var(--radius-md); padding:13px; background:var(--color-surface-2); display:flex; flex-direction:column; justify-content:space-between; gap:10px;">
            <div>
              <div style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
                <strong style="font-size:0.86rem; color:var(--text-primary);"><?= esc($sp['name']) ?></strong>
                <?php if ($isAct): ?>
                  <span class="badge badge-success" style="font-size:0.6rem;">ACTIVE</span>
                <?php endif; ?>
              </div>
              <div style="font-size:0.73rem; color:var(--text-muted); margin-top:4px; line-height:1.4;"><?= esc($sp['description'] ?? '') ?></div>
              <div style="display:flex; gap:5px; flex-wrap:wrap; margin-top:8px;">
                <span class="badge badge-rose" style="font-size:0.6rem;"><?= $blkCnt ?> blocked</span>
                <span class="badge badge-warning" style="font-size:0.6rem;"><?= $monCnt ?> monitor</span>
                <?php if (! empty($sp['enforce_safesearch'])): ?><span class="badge badge-cyan" style="font-size:0.6rem;">SafeSearch</span><?php endif; ?>
                <?php if (! empty($sp['youtube_restricted'])): ?><span class="badge badge-purple" style="font-size:0.6rem;">YouTube Safe</span><?php endif; ?>
                <?php if (! empty($sp['block_doh_dot'])): ?><span class="badge badge-muted" style="font-size:0.6rem;">Anti-DoH</span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
              <a href="<?= base_url('webfilter?tab=shield&shield_edit=' . rawurlencode($sp['id'])) ?>" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px;">Configure</a>
              <?php if (! $isAct): ?>
                <form method="POST" action="<?= base_url('webfilter/shield/' . rawurlencode($sp['id']) . '/activate') ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-success btn-sm" style="font-size:0.71rem; padding:3px 9px;">Activate</button>
                </form>
                <?php if (! in_array($sp['id'], $builtinIds, true)): ?>
                  <form method="POST" action="<?= base_url('webfilter/shield/' . rawurlencode($sp['id']) . '/delete') ?>" style="margin:0;" onsubmit="return confirm('Delete custom profile <?= esc($sp['name']) ?>?');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 8px; color:var(--color-red);">Delete</button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Interactive Profile Editor -->
  <form method="POST" action="<?= base_url('webfilter/shield/save') ?>" id="wsProfileForm">
    <?= csrf_field() ?>
    <input type="hidden" name="profile_id" value="<?= esc($edit['id'] ?? 'new') ?>">

    <div class="card card-glass animate-in" style="margin-bottom:20px;">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <span class="card-title"><?= $isNew ? 'Create New Web Shield Profile' : 'Edit Profile: <strong style="color:var(--color-cyan);">' . esc($edit['name'] ?? '') . '</strong>' ?></span>
        <div style="display:flex; gap:8px; align-items:center;">
          <label style="display:flex; align-items:center; gap:6px; font-size:0.78rem; color:var(--text-secondary); margin:0; cursor:pointer;">
            <input type="checkbox" name="activate_now" value="1" <?= ! empty($edit['is_active']) ? 'checked' : '' ?> style="accent-color:var(--color-emerald);">
            Enforce immediately on save
          </label>
          <button type="submit" class="btn btn-primary btn-sm">Save &amp; Apply Profile</button>
        </div>
      </div>

      <div style="padding:18px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-bottom:14px;">
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Profile Name</label>
            <input type="text" class="form-control" name="name" required value="<?= esc($edit['name'] ?? '') ?>" placeholder="e.g. Engineering VLAN or Executive Wi-Fi">
          </div>
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Inspection Engine</label>
            <select class="form-control" name="inspection_mode">
              <option value="certless_dns_sni" <?= ($edit['inspection_mode'] ?? 'certless_dns_sni') === 'certless_dns_sni' ? 'selected' : '' ?>>Certificate-less DNS + SNI (Zero CA Cert — Recommended)</option>
              <option value="deep_squid_icap" <?= ($edit['inspection_mode'] ?? '') === 'deep_squid_icap' ? 'selected' : '' ?>>Hybrid + Squid Deep SSL / C-ICAP Antivirus</option>
            </select>
          </div>
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Target Zones</label>
            <input type="text" class="form-control" name="target_zones" value="<?= esc($edit['target_zones'] ?? 'all') ?>" placeholder="all or lan,opt1">
          </div>
        </div>

        <div style="margin-bottom:14px;">
          <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Description</label>
          <input type="text" class="form-control" name="description" value="<?= esc($edit['description'] ?? '') ?>" placeholder="Short policy summary for administrators">
        </div>

        <!-- One-Click FortiGate-Style Guardrails -->
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px; margin-bottom:18px;">
          <label style="display:flex; align-items:flex-start; gap:8px; padding:10px 12px; border:1px solid var(--color-border); border-radius:var(--radius-md); background:var(--color-surface-2); cursor:pointer;">
            <input type="checkbox" name="enforce_safesearch" value="1" <?= ! empty($edit['enforce_safesearch']) ? 'checked' : '' ?> style="margin-top:3px; accent-color:var(--color-cyan);">
            <span><strong style="font-size:0.8rem;">Enforce SafeSearch</strong><br><span style="font-size:0.71rem; color:var(--text-muted);">Forces Google &amp; Bing SafeSearch via DNS CNAME</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:8px; padding:10px 12px; border:1px solid var(--color-border); border-radius:var(--radius-md); background:var(--color-surface-2); cursor:pointer;">
            <input type="checkbox" name="youtube_restricted" value="1" <?= ! empty($edit['youtube_restricted']) ? 'checked' : '' ?> style="margin-top:3px; accent-color:var(--color-cyan);">
            <span><strong style="font-size:0.8rem;">YouTube Restricted Mode</strong><br><span style="font-size:0.71rem; color:var(--text-muted);">Enforces strict YouTube filtering network-wide</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:8px; padding:10px 12px; border:1px solid var(--color-border); border-radius:var(--radius-md); background:var(--color-surface-2); cursor:pointer;">
            <input type="checkbox" name="block_doh_dot" value="1" <?= ! empty($edit['block_doh_dot']) ? 'checked' : '' ?> style="margin-top:3px; accent-color:var(--color-cyan);">
            <span><strong style="font-size:0.8rem;">Block DoH / DoT Bypass</strong><br><span style="font-size:0.71rem; color:var(--text-muted);">Blocks public DoH resolvers &amp; outbound TCP/853</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:8px; padding:10px 12px; border:1px solid var(--color-border); border-radius:var(--radius-md); background:var(--color-surface-2); cursor:pointer;">
            <input type="checkbox" name="block_quic_udp443" value="1" <?= ! empty($edit['block_quic_udp443']) ? 'checked' : '' ?> style="margin-top:3px; accent-color:var(--color-cyan);">
            <span><strong style="font-size:0.8rem;">Block QUIC (UDP/443)</strong><br><span style="font-size:0.71rem; color:var(--text-muted);">Forces HTTP/3 down to TLS/TCP for Squid Deep Inspection</span></span>
          </label>
        </div>

        <!-- Category Matrix Header + Bulk Presets -->
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <div style="font-weight:700; font-size:0.86rem;">Web Category Action Matrix (Allow / Monitor / Block)</div>
          <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <button type="button" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px;" onclick="wsApplyBulk('risks')">Block Security &amp; Adult</button>
            <button type="button" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px;" onclick="wsApplyBulk('block_all')">Block All</button>
            <button type="button" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px;" onclick="wsApplyBulk('monitor_all')">Monitor All</button>
            <button type="button" class="btn btn-ghost btn-sm" style="font-size:0.71rem; padding:3px 9px;" onclick="wsApplyBulk('allow_all')">Allow All</button>
          </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(330px, 1fr)); gap:12px; margin-bottom:18px;">
          <?php foreach ($shieldGroups as $groupName => $cats): ?>
            <div style="border:1px solid var(--color-border); border-radius:var(--radius-md); background:var(--color-surface-2); overflow:hidden;">
              <div style="padding:8px 12px; background:var(--color-surface-3); font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--color-cyan);"><?= esc($groupName) ?></div>
              <div style="padding:8px 12px; display:flex; flex-direction:column; gap:8px;">
                <?php foreach ($cats as $catKey => $meta): ?>
                  <?php $cur = (string) ($editCats[$catKey] ?? 'allow'); ?>
                  <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding-bottom:6px; border-bottom:1px solid rgba(148,163,184,0.1);">
                    <div>
                      <div style="font-size:0.8rem; font-weight:600; color:var(--text-primary);"><?= esc($meta['label']) ?></div>
                      <div style="font-size:0.69rem; color:var(--text-muted);"><?= esc($meta['desc']) ?></div>
                    </div>
                    <div class="ws-seg" data-cat-key="<?= esc($catKey) ?>">
                      <label><input type="radio" name="cat[<?= esc($catKey) ?>]" value="allow" <?= $cur === 'allow' ? 'checked' : '' ?>><span>Allow</span></label>
                      <label><input type="radio" name="cat[<?= esc($catKey) ?>]" value="monitor" <?= $cur === 'monitor' ? 'checked' : '' ?>><span>Monitor</span></label>
                      <label><input type="radio" name="cat[<?= esc($catKey) ?>]" value="block" <?= $cur === 'block' ? 'checked' : '' ?>><span>Block</span></label>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Custom Allow / Block Domain Overrides -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Always Allow Domains (Whitelist Overrides)</label>
            <textarea class="form-control" name="custom_allow_domains" rows="3" placeholder="One domain per line, e.g.&#10;internal.company.com&#10;trusted-partner.org" style="font-family:var(--font-mono); font-size:0.76rem;"><?= esc($edit['custom_allow_domains'] ?? '') ?></textarea>
          </div>
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Always Block Domains (Blacklist Overrides)</label>
            <textarea class="form-control" name="custom_block_domains" rows="3" placeholder="One domain per line, e.g.&#10;bad-site.example&#10;distraction.net" style="font-family:var(--font-mono); font-size:0.76rem;"><?= esc($edit['custom_block_domains'] ?? '') ?></textarea>
          </div>
        </div>
      </div>
    </div>
  </form>
</div>

<script>
function wsApplyBulk(preset) {
  const risks = ['malware', 'phishing', 'cryptomining', 'adult', 'gambling', 'piracy_torrents', 'vpn_proxy_bypass'];
  document.querySelectorAll('.ws-seg').forEach(seg => {
    const key = seg.getAttribute('data-cat-key');
    let target = 'allow';
    if (preset === 'block_all') target = 'block';
    else if (preset === 'monitor_all') target = 'monitor';
    else if (preset === 'risks') target = risks.includes(key) ? 'block' : 'allow';
    const radio = seg.querySelector('input[value="' + target + '"]');
    if (radio) radio.checked = true;
  });
}

async function wsRunDomainTest() {
  const input = document.getElementById('wsTestDomainInput');
  const domain = (input.value || '').trim();
  if (!domain) return;
  const btn = document.getElementById('wsTestBtn');
  btn.disabled = true;
  btn.textContent = 'Checking...';
  try {
    const csrfEl = document.querySelector('#wsProfileForm input[name="<?= csrf_token() ?>"]');
    const fd = new FormData();
    fd.append('domain', domain);
    fd.append('profile_id', '<?= esc($edit['id'] !== 'new' ? ($edit['id'] ?? '') : ($activeShield['id'] ?? '')) ?>');
    if (csrfEl) fd.append(csrfEl.name, csrfEl.value);

    const res = await MicronScheduler.fetch('<?= base_url('webfilter/shield/test-domain') ?>', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.csrf && csrfEl) csrfEl.value = data.csrf;

    const box = document.getElementById('wsTestResult');
    const badge = document.getElementById('wsTestBadge');
    const host = document.getElementById('wsTestHost');
    const reason = document.getElementById('wsTestReason');
    box.style.display = 'flex';
    host.textContent = data.domain || domain;
    reason.textContent = data.reason || '';

    const v = (data.verdict || 'allow').toLowerCase();
    if (v === 'block') { badge.className = 'badge badge-rose'; badge.textContent = 'BLOCKED'; }
    else if (v === 'monitor') { badge.className = 'badge badge-warning'; badge.textContent = 'MONITORED'; }
    else if (v === 'redirect') { badge.className = 'badge badge-cyan'; badge.textContent = 'SAFESEARCH / RESTRICTED'; }
    else if (v === 'invalid') { badge.className = 'badge badge-muted'; badge.textContent = 'INVALID'; }
    else { badge.className = 'badge badge-success'; badge.textContent = 'ALLOWED'; }

    document.getElementById('wsOverrideAllowDom').value = data.domain || '';
    document.getElementById('wsOverrideBlockDom').value = data.domain || '';
    document.getElementById('wsQuickOverrideWrap').style.display = v === 'invalid' ? 'none' : 'flex';
  } finally {
    btn.disabled = false;
    btn.textContent = 'Test Domain';
  }
}
</script>
