<?php
// SPDX-License-Identifier: Apache-2.0
/** @var list<array<string, mixed>> $shieldProfiles */
/** @var array<string, mixed>|null $activeShield */
/** @var array<string, mixed>|null $editShield */
/** @var array<string, mixed> $shieldStatus */
/** @var array<string, array<string, array{label: string, desc: string}>> $shieldGroups */
$edit     = is_array($editShield) ? $editShield : ($activeShield ?? []);
$editCats = is_array($edit['categories'] ?? null) ? $edit['categories'] : [];
?>
<div id="tabContent-shield" class="wf-tab-pane <?= ($activeTab ?? '') === 'shield' ? 'active' : '' ?>">

  <!-- Turnkey Profile Selector Cards -->
  <div class="card card-glass animate-in" style="margin-bottom:20px;">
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

    <div style="padding:18px;">
      <div style="font-size:0.8rem; color:var(--text-secondary); margin-bottom:14px;">
        Enforces category-based web filtering across HTTP, HTTPS, QUIC, and mobile apps via <strong>Unbound RPZ + SafeSearch + DoH/DoT Guardrails</strong> — no client proxy config or CA certificate required. Squid + C-ICAP remains available for optional Deep SSL Inspection.
      </div>
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(230px, 1fr)); gap:12px;">
        <?php foreach ($shieldProfiles as $sp): ?>
          <?php
          $isAct  = ! empty($sp['is_active']);
          $isEdit = ($edit['id'] ?? '') === $sp['id'];
          $blkCnt = count(array_filter($sp['categories'] ?? [], static fn ($v) => $v === 'block'));
          ?>
          <div style="border:1px solid <?= $isAct ? 'var(--color-emerald)' : ($isEdit ? 'var(--color-cyan)' : 'var(--color-border)') ?>; border-radius:var(--radius-md); padding:14px; background:var(--color-surface-2); display:flex; flex-direction:column; justify-content:space-between; gap:10px;">
            <div>
              <div style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
                <strong style="font-size:0.88rem; color:var(--text-primary);"><?= esc($sp['name']) ?></strong>
                <?php if ($isAct): ?>
                  <span class="badge badge-success" style="font-size:0.62rem;">ACTIVE</span>
                <?php endif; ?>
              </div>
              <div style="font-size:0.74rem; color:var(--text-muted); margin-top:4px; line-height:1.4;"><?= esc($sp['description'] ?? '') ?></div>
              <div style="display:flex; gap:5px; flex-wrap:wrap; margin-top:8px;">
                <span class="badge badge-muted" style="font-size:0.62rem;"><?= $blkCnt ?> categories blocked</span>
                <?php if (! empty($sp['enforce_safesearch'])): ?><span class="badge badge-cyan" style="font-size:0.62rem;">SafeSearch</span><?php endif; ?>
                <?php if (! empty($sp['youtube_restricted'])): ?><span class="badge badge-purple" style="font-size:0.62rem;">YouTube Safe</span><?php endif; ?>
                <?php if (! empty($sp['block_doh_dot'])): ?><span class="badge badge-warning" style="font-size:0.62rem;">Anti-DoH</span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
              <a href="<?= base_url('webfilter?tab=shield&shield_edit=' . rawurlencode($sp['id'])) ?>" class="btn btn-ghost btn-sm" style="font-size:0.72rem; padding:4px 10px;">Configure</a>
              <?php if (! $isAct): ?>
                <form method="POST" action="<?= base_url('webfilter/shield/' . rawurlencode($sp['id']) . '/activate') ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-success btn-sm" style="font-size:0.72rem; padding:4px 10px;">Activate</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Interactive Profile Editor -->
  <form method="POST" action="<?= base_url('webfilter/shield/save') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="profile_id" value="<?= esc($edit['id'] ?? 'strict-corporate') ?>">

    <div class="card card-glass animate-in" style="margin-bottom:20px;">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <span class="card-title">Edit Profile: <strong style="color:var(--color-cyan);"><?= esc($edit['name'] ?? 'New Profile') ?></strong></span>
        <div style="display:flex; gap:8px; align-items:center;">
          <label style="display:flex; align-items:center; gap:6px; font-size:0.78rem; color:var(--text-secondary); margin:0; cursor:pointer;">
            <input type="checkbox" name="activate_now" value="1" <?= ! empty($edit['is_active']) ? 'checked' : '' ?> style="accent-color:var(--color-emerald);">
            Enforce immediately on save
          </label>
          <button type="submit" class="btn btn-primary btn-sm">Save &amp; Apply Profile</button>
        </div>
      </div>

      <div style="padding:18px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-bottom:16px;">
          <div>
            <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Profile Name</label>
            <input type="text" class="form-control" name="name" required value="<?= esc($edit['name'] ?? '') ?>">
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

        <div style="margin-bottom:16px;">
          <label style="display:block; font-size:0.76rem; font-weight:600; margin-bottom:5px;">Description</label>
          <input type="text" class="form-control" name="description" value="<?= esc($edit['description'] ?? '') ?>">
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

        <!-- Category Matrix -->
        <div style="font-weight:700; font-size:0.86rem; margin-bottom:10px;">Web Category Action Matrix (Allow / Monitor / Block)</div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:12px; margin-bottom:18px;">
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
                    <select name="cat[<?= esc($catKey) ?>]" class="form-control" style="width:104px; height:30px; padding:2px 6px; font-size:0.74rem; flex-shrink:0;">
                      <option value="allow" <?= $cur === 'allow' ? 'selected' : '' ?>>Allow</option>
                      <option value="monitor" <?= $cur === 'monitor' ? 'selected' : '' ?>>Monitor</option>
                      <option value="block" <?= $cur === 'block' ? 'selected' : '' ?>>Block</option>
                    </select>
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
