<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Created by Mike Hayward — github.com/Skonamonkey
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/LanguageService.php';
require_once __DIR__ . '/includes/timezone.php';

session_init();

if (is_logged_in()) {
    header('Location: /home.php');
    exit;
}

// Init language from cookie (if set) — user isn't logged in yet
$langCode = get_effective_language();
LanguageService::init($langCode);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = __('login.error_required');
    } else {
        $resp = api_post('/login', ['username' => $username, 'password' => $password]);

        if (api_ok($resp) && !empty($resp['access_token'])) {
            $_SESSION['access_token']  = $resp['access_token'];
            $_SESSION['username']      = $resp['user']['name']         ?? $username;
            $_SESSION['display_name']  = $resp['user']['display_name'] ?? $username;
            $_SESSION['is_admin']      = !empty($resp['user']['is_admin']);
            $_SESSION['user_id']       = $resp['user']['id']           ?? 0;

            // Set language from user preference, or keep cookie/session default
            $userLang = $resp['user']['language'] ?? '';
            if ($userLang) {
                set_session_language($userLang);
            } elseif (!empty($_COOKIE['skona_lang'])) {
                set_session_language($_COOKIE['skona_lang']);
            }

            // Remember the browser's timezone for the automatic display-timezone
            // default. It is only a default: an explicit setting, or TZ on the
            // container, still wins. Ignored silently if absent or invalid.
            if (!empty($_POST['browser_timezone'])) {
                set_session_timezone((string) $_POST['browser_timezone']);
            }

            header('Location: /home.php');
            exit;
        } else {
            $error = api_error($resp);
            if (str_contains($error, '401') || str_contains(strtolower($error), 'unauthori')) {
                $error = __('login.error_invalid');
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="<?= LanguageService::getCode() ?>" data-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= __('login.title') ?> | <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="icon" type="image/x-icon" href="/assets/favicon.ico" />
  <link rel="icon" type="image/svg+xml" href="/assets/icon.svg" />
  <link rel="stylesheet" href="/assets/theme.css" />
  <link rel="stylesheet" href="/assets/style.css" />
</head>
<body>

<div class="login-page">
  <div class="login-card">
    <div class="login-brand">
      <img src="/assets/icon.png" alt="<?= APP_NAME ?>" />
      <h1><?= APP_NAME ?></h1>
      <p><?= __('app.tagline') ?></p>
    </div>

    <?php if ($error): ?>
    <div class="login-error">
      <svg data-feather="alert-circle" style="width:16px;height:16px;flex-shrink:0"></svg>
      <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST" class="login-form" autocomplete="on">
      <input type="hidden" name="browser_timezone" id="browserTimezone" value="" />
      <div class="form-group">
        <label for="username"><?= __('login.username') ?></label>
        <input type="text" id="username" name="username" autocomplete="username"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
               placeholder="<?= __('login.username') ?>" required autofocus />
      </div>
      <div class="form-group">
        <label for="password"><?= __('login.password') ?></label>
        <input type="password" id="password" name="password" autocomplete="current-password"
               placeholder="<?= __('login.password') ?>" required />
      </div>
      <button type="submit" class="btn btn-primary">
        <svg data-feather="log-in"></svg>
        <?= __('login.sign_in') ?>
      </button>
    </form>
    <p style="font-size:0.65rem;color:var(--text-muted);text-align:center;margin-top:16px">
      <?= __('login.built_on') ?> <a href="https://rustdesk.com" target="_blank" rel="noopener"
        style="color:var(--text-muted);text-decoration:underline;text-underline-offset:2px">RustDesk</a>
      <?= __('login.open_source') ?>
    </p>
  </div>
</div>

<script src="https://unpkg.com/feather-icons@4.29.1/dist/feather.min.js"></script>
<script>
  const saved = localStorage.getItem('skona-theme') || 'dark';
  document.documentElement.setAttribute('data-theme', saved);
  document.addEventListener('DOMContentLoaded', () => feather.replace({ 'stroke-width': 2 }));

  // Hand the browser's timezone to the server so timestamps can be rendered in local
  // time without the user having to configure anything. The API/dashboard still treat
  // this as the lowest-priority default.
  (function () {
    var field = document.getElementById('browserTimezone');
    if (!field) return;
    try {
      field.value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch (e) { /* leave empty: the server falls back to UTC */ }
  })();
</script>
</body>
</html>
