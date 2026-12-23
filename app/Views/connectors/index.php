<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="page-header animate-in">
  <div class="page-header-content">
    <div class="page-breadcrumb">
      <a href="<?= base_url('dashboard') ?>">Dashboard</a>
      <span>/</span>
      <span>Connectors &amp; External Feeds</span>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-top:4px;">
      <h1 class="page-title" style="margin:0;">Connector Platform</h1>
      <span class="badge badge-info">ZERO-TRUST EGRESS</span>
      <span class="badge badge-muted"><?= count($manifests) ?> Manifests</span>
    </div>
    <p class="page-subtitle" style="margin-top:6px;">
      Sandboxed threat-intelligence feeds and service connectors with AEAD-encrypted secret storage and SSRF egress guards.
    </p>
  </div>
</div>

<div class="mno-workspace-metrics animate-in" style="margin-bottom:20px;">
  <div class="mno-metric-tile">
    <div class="mno-metric-label">Registered Manifests</div>
    <div class="mno-metric-value"><?= count($manifests) ?></div>
  </div>
  <div class="mno-metric-tile">
    <div class="mno-metric-label">Configured Instances</div>
    <div class="mno-metric-value"><?= count($instances) ?></div>
  </div>
  <div class="mno-metric-tile">
    <div class="mno-metric-label">Recent Sync Runs</div>
    <div class="mno-metric-value"><?= count($recentLogs) ?></div>
  </div>
</div>

<div class="card card-glass animate-in" style="padding:20px; margin-bottom:20px;">
  <div style="font-weight:700; font-size:0.95rem; color:var(--text-primary); margin-bottom:12px;">
    Configured Connector Instances
  </div>
  <div style="overflow-x:auto;">
    <table class="iface-table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Manifest</th>
          <th>Status</th>
          <th>Last Sync</th>
          <th style="text-align:right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($instances === []): ?>
          <tr><td colspan="5" style="color:var(--text-muted);">No connector instances configured yet. Add one from the manifest catalogue below.</td></tr>
        <?php else: ?>
          <?php foreach ($instances as $inst): ?>
            <tr>
              <td style="font-weight:600;"><?= esc((string) $inst['name']) ?></td>
              <td style="font-family:var(--font-mono); color:var(--color-cyan);"><?= esc((string) ($inst['connector_id'] ?? '')) ?></td>
              <td>
                <?php if ((int) ($inst['enabled'] ?? 0) === 1): ?>
                  <span class="badge badge-success">ENABLED</span>
                <?php else: ?>
                  <span class="badge badge-muted">DISABLED</span>
                <?php endif; ?>
              </td>
              <td style="font-family:var(--font-mono); font-size:0.78rem; color:var(--text-secondary);">
                <?= esc((string) ($inst['last_sync_at'] ?? 'Never')) ?> (<?= esc((string) ($inst['last_status'] ?? 'never')) ?>)
              </td>
              <td style="text-align:right; white-space:nowrap;">
                <form method="post" action="<?= base_url('connectors/' . $inst['id'] . '/sync') ?>" style="display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-primary btn-sm">Sync Now</button>
                </form>
                <form method="post" action="<?= base_url('connectors/' . $inst['id'] . '/toggle') ?>" style="display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-ghost btn-sm"><?= ((int) ($inst['enabled'] ?? 0) === 1) ? 'Disable' : 'Enable' ?></button>
                </form>
                <form method="post" action="<?= base_url('connectors/' . $inst['id'] . '/delete') ?>" style="display:inline;" onsubmit="return confirm('Remove this connector instance?');">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--color-rose, #f43f5e);">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card card-glass animate-in" style="padding:20px; margin-bottom:20px;">
  <div style="font-weight:700; font-size:0.95rem; color:var(--text-primary); margin-bottom:12px;">
    Available Connector Manifests
  </div>
  <div style="overflow-x:auto;">
    <table class="iface-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Version</th>
          <th>Kind</th>
          <th>Description</th>
          <th style="text-align:right;">Add</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($manifests === []): ?>
          <tr><td colspan="6" style="color:var(--text-muted);">No connector manifests discovered.</td></tr>
        <?php else: ?>
          <?php foreach ($manifests as $m): ?>
            <?php $raw = $m->toArray(); ?>
            <tr>
              <td style="font-family:var(--font-mono); font-weight:600; color:var(--color-cyan);"><?= esc($m->id()) ?></td>
              <td style="font-weight:600;"><?= esc($m->name()) ?></td>
              <td><span class="badge badge-muted">v<?= esc($m->version()) ?></span></td>
              <td><span class="badge badge-info"><?= esc((string) ($raw['category'] ?? 'Connector')) ?></span></td>
              <td style="color:var(--text-secondary);"><?= esc((string) ($raw['description'] ?? '')) ?></td>
              <td style="text-align:right;">
                <form method="post" action="<?= base_url('connectors/create') ?>" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="manifest_id" value="<?= esc($m->id()) ?>">
                  <input type="hidden" name="name" value="<?= esc($m->name()) ?>">
                  <button type="submit" class="btn btn-primary btn-sm">Add Instance</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card card-glass animate-in" style="padding:20px;">
  <div style="font-weight:700; font-size:0.95rem; color:var(--text-primary); margin-bottom:12px;">
    Recent Sync History
  </div>
  <div style="overflow-x:auto;">
    <table class="iface-table">
      <thead>
        <tr>
          <th>Timestamp</th>
          <th>Instance</th>
          <th>Status</th>
          <th>Items Synced</th>
          <th>Duration</th>
          <th>Message</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($recentLogs === []): ?>
          <tr><td colspan="6" style="color:var(--text-muted);">No connector sync runs recorded yet. Click <strong>Sync Now</strong> on an instance or run <code>microctl connectors sync --all</code>.</td></tr>
        <?php else: ?>
          <?php foreach ($recentLogs as $log): ?>
            <tr>
              <td style="font-family:var(--font-mono); font-size:0.78rem; color:var(--text-secondary);"><?= esc((string) ($log['created_at'] ?? '')) ?></td>
              <td style="font-family:var(--font-mono); font-size:0.78rem;"><?= esc((string) ($log['instance_id'] ?? '')) ?></td>
              <td>
                <?php if (($log['status'] ?? '') === 'ok'): ?>
                  <span class="badge badge-success">OK</span>
                <?php else: ?>
                  <span class="badge badge-warning"><?= esc(strtoupper((string) ($log['status'] ?? 'ERR'))) ?></span>
                <?php endif; ?>
              </td>
              <td style="font-family:var(--font-mono);"><?= number_format((int) ($log['items_synced'] ?? 0)) ?></td>
              <td style="font-family:var(--font-mono); font-size:0.78rem;"><?= (int) ($log['duration_ms'] ?? 0) ?> ms</td>
              <td style="color:var(--text-secondary);"><?= esc((string) ($log['message'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
