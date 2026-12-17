<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Created by Mike Hayward — github.com/Skonamonkey
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/layout.php';

require_admin();

$flash     = '';
$flashType = 'success';

$resp = api_get('/settings');
$settings = $resp['data'] ?? [];
$currentDefault = $settings['default_language'] ?? 'en';
$currentTz      = $settings['display_timezone'] ?? '';
$availableLangs = LanguageService::getAvailable();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $defaultLang = trim($_POST['default_language'] ?? 'en');
        $timezone    = trim($_POST['display_timezone'] ?? '');
        $resp = api_put('/settings', ['default_language' => $defaultLang, 'display_timezone' => $timezone]);

        if (api_ok($resp)) {
            // Redirect rather than re-render. display_timezone() caches per request, so
            // rendering here would echo the zone that was in effect *before* the save.
            header('Location: /settings.php?notice=' . urlencode(__('settings.saved')));
            exit;
        }

        $flash     = api_error($resp);
        $flashType = 'danger';
    }
}

page_open(__('settings.title'));
?>

<?php if ($flash): ?>
<div class="alert alert-<?= $flashType ?>" style="margin:0 0 20px"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<div style="max-width:560px;display:grid;gap:24px">

  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg data-feather="settings"></svg>
        <?= __('settings.general') ?>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" class="form-grid">
        <input type="hidden" name="action" value="save_settings" />

        <div class="form-group">
          <label for="defaultLanguage"><?= __('settings.default_language') ?></label>
          <select id="defaultLanguage" name="default_language" style="padding:8px 10px;border-radius:var(--radius);border:1px solid var(--border-input);background:var(--surface-input);color:var(--text-primary);width:100%;font-size:var(--font-sm);color-scheme:dark">
            <?php foreach ($availableLangs as $l): ?>
            <option value="<?= htmlspecialchars($l['code']) ?>"<?= $l['code'] === $currentDefault ? ' selected' : '' ?>>
              <?= htmlspecialchars($l['name_native']) ?> (<?= htmlspecialchars($l['name']) ?>)
            </option>
            <?php endforeach; ?>
          </select>
          <small style="display:block;margin-top:4px;color:var(--text-muted);font-size:0.7rem">
            <?= __('settings.default_language_hint') ?>
          </small>
        </div>

        <div class="form-group">
          <label for="displayTimezone"><?= __('settings.timezone') ?></label>
          <input type="text" id="displayTimezone" name="display_timezone"
                 list="tzList" autocomplete="off" spellcheck="false"
                 value="<?= htmlspecialchars($currentTz) ?>"
                 style="padding:8px 10px;border-radius:var(--radius);border:1px solid var(--border-input);background:var(--surface-input);color:var(--text-primary);width:100%;font-size:var(--font-sm)" />
          <datalist id="tzList"></datalist>
          <small style="display:block;margin-top:4px;color:var(--text-muted);font-size:0.7rem">
            <?= __('settings.timezone_hint') ?>
          </small>
          <small style="display:block;margin-top:4px;color:var(--text-muted);font-size:0.7rem">
            <?= htmlspecialchars(sprintf(
                  __('settings.timezone_current_' . display_timezone_source()),
                  display_timezone()
                )) ?>
          </small>
          <button type="button" class="btn btn-ghost btn-sm" id="tzUseBrowser" style="margin-top:8px">
            <svg data-feather="globe"></svg>
            <?= __('settings.timezone_use_browser') ?>
          </button>
        </div>

        <div>
          <button type="submit" class="btn btn-primary">
            <svg data-feather="save"></svg>
            <?= __('settings.save') ?>
          </button>
        </div>
      </form>
    </div>
  </div>

</div>

<script>
(function () {
  // Fill the datalist from the browser's own tz database rather than shipping a
  // hardcoded list that would go stale. The API validates again on save, so a typo
  // is rejected server-side even if this script never runs.
  var datalist = document.getElementById('tzList');
  if (datalist && typeof Intl !== 'undefined' && Intl.supportedValuesOf) {
    try {
      Intl.supportedValuesOf('timeZone').forEach(function (z) {
        var o = document.createElement('option');
        o.value = z;
        datalist.appendChild(o);
      });
    } catch (e) { /* older browser: the input still works as free text */ }
  }

  var btn = document.getElementById('tzUseBrowser');
  if (!btn) return;
  btn.addEventListener('click', function () {
    var zone = '';
    try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { zone = ''; }
    if (!zone) { return; }
    var input = document.getElementById('displayTimezone');
    if (input) { input.value = zone; }
  });
})();
</script>

<?php page_close(); ?>
