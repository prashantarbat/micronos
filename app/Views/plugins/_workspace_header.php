<?php
// SPDX-License-Identifier: Apache-2.0
/**
 * Shared Plugin Workspace Header partial.
 *
 * Ensures every installed plugin renders the exact same Micron OS breadcrumb,
 * class badge, version chip, service status widget, and action bar.
 *
 * Expected variables:
 *   @var array<string, mixed> $plugin
 *   @var string               $title
 *   @var string               $subtitle
 *   @var string|null          $serviceId
 *   @var string|null          $actionsHtml
 */
$pluginClass = strtoupper((string) ($plugin['class'] ?? 'B'));
$classBadge  = $pluginClass === 'C' ? 'badge-warning' : 'badge-success';
?>
<div class="page-header animate-in">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px;">
    <div>
      <div class="page-breadcrumb">
        <a href="<?= base_url('dashboard') ?>">Dashboard</a>
        <span>/</span>
        <a href="<?= base_url('plugins') ?>">Plugins</a>
        <span>/</span>
        <span><?= esc($title ?? ($plugin['name'] ?? $plugin['id'])) ?></span>
      </div>
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-top:4px;">
        <h1 class="page-title" style="margin:0;"><?= esc($title ?? ($plugin['name'] ?? $plugin['id'])) ?></h1>
        <span class="badge <?= $classBadge ?>">CLASS <?= esc($pluginClass) ?></span>
        <span class="badge badge-muted"><?= esc($plugin['id'] ?? '') ?> &middot; v<?= esc($plugin['version'] ?? '1.0.0') ?></span>
      </div>
      <?php if (! empty($subtitle)): ?>
        <p class="page-subtitle" style="margin-top:6px;"><?= esc($subtitle) ?></p>
      <?php endif; ?>
    </div>
    <div class="page-header-actions" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
      <?= $actionsHtml ?? '' ?>
      <a href="<?= base_url('plugins') ?>" class="btn btn-ghost btn-sm">All Plugins</a>
      <?php if (! empty($serviceId)): ?>
        <?= \App\Libraries\ServiceStatus::widget($serviceId) ?>
      <?php endif; ?>
    </div>
  </div>
</div>
