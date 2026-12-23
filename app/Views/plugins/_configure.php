<?php
// SPDX-License-Identifier: Apache-2.0
/**
 * Generic Schema-Driven Plugin Configuration Form partial.
 *
 * Renders typed form fields from a plugin manifest's `settings_schema` array
 * using consistent Micron OS form controls, labels, hints, and CSRF protection.
 *
 * Expected variables:
 *   @var array<string, mixed>              $plugin
 *   @var array<string, array<string,mixed>> $schema
 *   @var array<string, mixed>              $values
 *   @var string                            $actionUrl
 */
$schema    = $schema ?? (array) ($plugin['settings_schema'] ?? []);
$values    = $values ?? [];
$actionUrl = $actionUrl ?? base_url('plugins/' . ($plugin['id'] ?? '') . '/apply');
?>
<div class="card card-glass animate-in" style="padding:20px;">
  <div style="font-weight:700; font-size:0.95rem; color:var(--text-primary); margin-bottom:14px;">
    Plugin Configuration
  </div>
  <?php if ($schema === []): ?>
    <p style="font-size:0.84rem; color:var(--text-muted); margin:0;">
      This plugin does not expose configurable schema fields.
    </p>
  <?php else: ?>
    <form method="post" action="<?= esc($actionUrl) ?>">
      <?= csrf_field() ?>
      <div class="mno-workspace-metrics" style="margin-bottom:16px;">
        <?php foreach ($schema as $key => $field): ?>
          <?php
            $type    = (string) ($field['type'] ?? 'text');
            $label   = (string) ($field['label'] ?? ucfirst(str_replace('_', ' ', (string) $key)));
            $hint    = (string) ($field['description'] ?? '');
            $val     = $values[$key] ?? ($field['default'] ?? '');
            $inputId = 'plug_cfg_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key);
          ?>
          <div>
            <label class="form-label" for="<?= esc($inputId) ?>"><?= esc($label) ?></label>
            <?php if ($type === 'boolean' || $type === 'bool'): ?>
              <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer; font-size:0.85rem;">
                <input type="checkbox" id="<?= esc($inputId) ?>" name="<?= esc($key) ?>" value="1" <?= ! empty($val) ? 'checked' : '' ?>>
                <span>Enabled</span>
              </label>
            <?php elseif ($type === 'select' && ! empty($field['options']) && is_array($field['options'])): ?>
              <select id="<?= esc($inputId) ?>" name="<?= esc($key) ?>" class="form-control">
                <?php foreach ($field['options'] as $optVal => $optLabel): ?>
                  <option value="<?= esc((string) $optVal) ?>" <?= (string) $val === (string) $optVal ? 'selected' : '' ?>>
                    <?= esc((string) $optLabel) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input
                type="<?= $type === 'integer' || $type === 'number' ? 'number' : 'text' ?>"
                id="<?= esc($inputId) ?>"
                name="<?= esc($key) ?>"
                class="form-control"
                value="<?= esc((string) $val) ?>"
                <?= isset($field['min']) ? 'min="' . esc((string) $field['min']) . '"' : '' ?>
                <?= isset($field['max']) ? 'max="' . esc((string) $field['max']) . '"' : '' ?>
              >
            <?php endif; ?>
            <?php if ($hint !== ''): ?>
              <div style="font-size:0.72rem; color:var(--text-muted); margin-top:4px;"><?= esc($hint) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex; justify-content:flex-end;">
        <button type="submit" class="btn btn-primary">Save &amp; Apply Settings</button>
      </div>
    </form>
  <?php endif; ?>
</div>
