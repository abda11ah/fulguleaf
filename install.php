<?php

declare(strict_types=1);

// Standalone installer (oat default theme). Refuses to run once installed.
// Vendor classes are checked, never installed from here.

// Plain-include fallback strings for the vendor-missing branch below.
$fallbackLang = preg_replace('/[^A-Za-z_]/', '', (string) ($_GET['lang'] ?? 'fr_FR')) ?: 'fr_FR';
$fallbackStrings = [];
foreach ([$fallbackLang, 'fr_FR'] as $candidate) {
  $candidateFile = __DIR__ . '/src/Lang/' . $candidate . '.php';
  if (is_file($candidateFile)) {
    $loaded = include $candidateFile;
    if (is_array($loaded)) {
      $fallbackStrings = $loaded;
      break;
    }
  }
}
$fallbackText = static fn(string $key): string => (string) ($fallbackStrings[$key] ?? $key);

if (!is_file(__DIR__ . '/vendor/autoload.php')) {
  http_response_code(500);
  echo $fallbackText('vendor_missing') . "\n";
  exit;
}

require __DIR__ . '/vendor/autoload.php';

use Pluxleaf\Core\Config;
use Pluxleaf\Core\Installer;
use Pluxleaf\Services\Settings;
use Pluxleaf\Services\Translations;

$config = new Config(__DIR__);
$basePath = getenv('BASE_URL') ?: '';
$translations = Translations::create($config);
$locale = $translations->normalizeLocale(is_string($_GET['lang'] ?? null) ? $_GET['lang'] : null);
$t = static fn(string $key): string => $translations->get($key, $locale);

if (Installer::isInstalled($config)) {
  header('Location: ' . ($basePath === '' ? '/' : $basePath . '/'), true, 303);
  exit;
}

if (
  !class_exists(\Pluxleaf\Core\Database::class) || !class_exists(\Pluxleaf\Services\Settings::class)
  || !function_exists('Pluxleaf\\Helpers\\valid_origin')
) {
  http_response_code(500);
  echo $fallbackText('vendor_missing') . "\n";
  exit;
}

$installer = new Installer($config);
$errors = [];
$values = [
  'driver' => 'sqlite',
  'sqlite_path' => $config->defaultSqlitePath(),
  'host' => '127.0.0.1',
  'port' => '3306',
  'database' => '',
  'user' => '',
  'username' => '',
  'db_prefix' => '',
  'tables_action' => '',
  'base_url' => full_base_url(),
  'site_title' => Config::SITE_NAME,
  'theme' => 'default',
];

// AJAX probe: JS checks for existing tables without reloading the page,
// so typed passwords stay in the form when the confirmation dialog submits.
if (($_GET['probe'] ?? '') === '1' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json');
  $probeInstaller = new Installer($config);
  try {
    $tables = $probeInstaller->existingTables((array) $_POST);
    echo json_encode(['exists' => $tables !== [], 'count' => count($tables)]);
  } catch (Throwable $e) {
    echo json_encode(['exists' => false, 'error' => $e->getMessage()]);
  }
  exit;
}

$confirmTables = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $input = (array) $_POST;
  $checked = $installer->validate($input);
  $values = array_merge($values, $checked['values']);
  $errors = $checked['errors'];
  if ($errors === []) {
    try {
      $action = (string) ($input['tables_action'] ?? '');
      if (
        !in_array($action, ['overwrite', 'skip'], true)
        && $installer->existingTables($input) !== []
      ) {
        $confirmTables = true;
      } else {
        $installer->install($input);
        header('Location: ' . ($basePath === '' ? '/' : $basePath . '/'), true, 303);
        exit;
      }
    } catch (Throwable $e) {
      $msg = $e->getMessage();
      $errors['_global'] = $msg !== '' && preg_match('/^[a-z0-9_]+$/', $msg) === 1 ? $translations->get($msg, $locale) : $msg;
    }
  }
  unset($values['admin_password'], $values['admin_password_confirm'], $values['password']);
}

$themes = Settings::themes();
$checkIcon = static fn(bool $ok): string => $ok
  ? '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#15803d" stroke-width="3" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5"/></svg>'
  : '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="3" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
?>
<!DOCTYPE html>
<html lang="<?= e(str_replace('_', '-', $locale)) ?>" dir="<?= e($translations->meta($locale, 'locale_dir', 'ltr')) ?>"
  data-theme="default">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(\Pluxleaf\Core\Config::SITE_NAME) ?> — <?= e($t('installation')) ?></title>
  <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/oat.min.css">
  <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/app.css">
  <style>
    /* Three labelled actions overflow oat's single-row dialog footer; stack them. */
    #tables-dialog > footer {
      flex-direction: column;
      align-items: stretch;
    }
  </style>
</head>
<body>
  <div class="container">
    <h1 class="hstack"><img class="site-logo" src="<?= e(base_path()) ?>/assets/logo.png"
      alt="<?= e($t('site_title')) ?>"> <?= e($t('installation')) ?></h1>
    <?php if ($errors !== []): ?>
      <p role="alert" data-variant="danger">
      <?php foreach ($errors as $errKey => $err): ?>
        <?= e($errKey === '_global' ? $err : $t($err)) ?><br>
      <?php endforeach; ?>
      </p>
    <?php endif; ?>
    <form method="post" action="<?= e(base_path()) ?>/install.php" id="install-form" novalidate>
      <fieldset>
        <legend><?= e($t('database')) ?></legend>
        <div data-field>
          <label for="driver"><?= e($t('engine')) ?></label>
          <select id="driver" name="driver">
            <option value="sqlite"<?= ($values['driver'] ?? '') === 'sqlite' ? ' selected' : '' ?>>SQLite</option>
            <option value="mariadb"<?= ($values['driver'] ?? '') === 'mariadb' ? ' selected' : '' ?>>MariaDB</option>
            <option value="pgsql"<?= ($values['driver'] ?? '') === 'pgsql' ? ' selected' : '' ?>>PostgreSQL</option>
          </select>
        </div>
        <div data-field data-driver-for="sqlite">
          <label for="sqlite_path"><?= e($t('sqlite_file_path')) ?></label>
          <input id="sqlite_path" name="sqlite_path" value="<?= e($values['sqlite_path']) ?>">
        </div>
        <div data-driver-for="server"<?= ($values['driver'] ?? 'sqlite') === 'sqlite' ? ' hidden' : '' ?>>
          <div data-field>
            <label for="host"><?= e($t('host')) ?></label>
            <input id="host" name="host" value="<?= e($values['host']) ?>">
          </div>
          <div data-field>
            <label for="port"><?= e($t('port')) ?></label>
            <input id="port" name="port" type="number" min="1" max="65535" step="1" value="<?= e($values['port']) ?>">
          </div>
          <div data-field>
            <label for="database"><?= e($t('database_name')) ?></label>
            <input id="database" name="database" value="<?= e($values['database']) ?>">
          </div>
          <div data-field>
            <label for="user"><?= e($t('database_user')) ?></label>
            <input id="user" name="user" value="<?= e($values['user']) ?>">
          </div>
          <div data-field>
            <label for="password"><?= e($t('database_password')) ?></label>
            <input id="password" name="password" type="password" autocomplete="off">
          </div>
        </div>
        <div data-field>
          <label for="db_prefix"><?= e($t('db_prefix')) ?></label>
          <input id="db_prefix" name="db_prefix" value="<?= e($values['db_prefix']) ?>" placeholder="pl_">
          <span data-hint><?= e($t('db_prefix_hint')) ?></span>
        </div>
      </fieldset>

      <fieldset>
        <legend><?= e($t('admin_account')) ?></legend>
        <div data-field>
          <label for="username"><?= e($t('username')) ?></label>
          <input id="username" name="username" autocomplete="username" value="<?= e($values['username']) ?>">
        </div>
        <div data-field>
          <label for="admin_password"><?= e($t('password')) ?></label>
          <input id="admin_password" name="admin_password" type="password" autocomplete="new-password">
        </div>
        <div data-field>
          <label for="admin_password_confirm"><?= e($t('confirm_password')) ?></label>
          <input id="admin_password_confirm" name="admin_password_confirm" type="password" autocomplete="new-password">
        </div>
        <ul class="unstyled" id="password-checks">
          <li data-check="username"><?= $checkIcon(false) ?> <?= e($t('username_entered')) ?></li>
          <li data-check="nonempty"><?= $checkIcon(false) ?> <?= e($t('password_entered')) ?></li>
          <li data-check="match"><?= $checkIcon(false) ?> <?= e($t('passwords_match')) ?></li>
        </ul>
        <p class="text-light" data-hint><?= e($t('password_any')) ?></p>
      </fieldset>

      <fieldset>
        <legend><?= e($t('site')) ?></legend>
        <div data-field>
          <label for="site_title"><?= e($t('site_title_label')) ?></label>
          <input id="site_title" name="site_title" value="<?= e($values['site_title']) ?>">
        </div>
        <div data-field>
          <label for="base_url"><?= e($t('base_url')) ?></label>
          <input id="base_url" name="base_url" value="<?= e($values['base_url']) ?>" placeholder="/pluxleaf">
          <span data-hint><?= e($t('base_url_hint')) ?></span>
        </div>
      </fieldset>

      <button type="submit"><?= e($t('install')) ?></button>

      <dialog id="tables-dialog" closedby="any" aria-labelledby="tables-dialog-title">
        <header>
          <h3 id="tables-dialog-title"><?= e($t('tables_detected')) ?></h3>
        </header>
        <footer>
          <button type="submit" name="tables_action" value="overwrite"
            data-variant="danger"><?= e($t('overwrite_all_data')) ?></button>
          <button type="submit" name="tables_action" value="skip"
            class="outline"><?= e($t('continue_without_tables')) ?></button>
          <button type="button" id="tables-dialog-cancel" class="outline"><?= e($t('cancel')) ?></button>
        </footer>
      </dialog>
    </form>
  </div>
  <script>
    (function () {
      var driver = document.getElementById('driver');
      function syncDriver() {
        var v = driver.value;
        document.querySelectorAll('[data-driver-for]').forEach(function (el) {
          el.hidden = el.dataset.driverFor === 'sqlite' ? v !== 'sqlite' : v === 'sqlite';
        });
        var port = document.getElementById('port');
        if (port && !port.dataset.touched) {
          port.value = v === 'pgsql' ? '5432' : '3306';
        }
      }
      driver.addEventListener('change', syncDriver);
      document.getElementById('port').addEventListener('input', function () { this.dataset.touched = '1'; });
      syncDriver();

      var okSvg = '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#15803d" stroke-width="3" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5"/></svg>';
      var badSvg = '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="3" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
      function setCheck(name, ok) {
        var li = document.querySelector('#password-checks [data-check="' + name + '"]');
        if (!li) return;
        var first = li.firstElementChild;
        if (first) first.outerHTML = ok ? okSvg : badSvg;
      }
      function syncChecks() {
        var u = document.getElementById('username').value.trim();
        var pw = document.getElementById('admin_password').value;
        var pc = document.getElementById('admin_password_confirm').value;
        setCheck('username', u !== '');
        setCheck('nonempty', pw !== '');
        setCheck('match', pw !== '' && pc !== '' && pw === pc);
      }
      var installForm = document.getElementById('install-form');
      var probeDone = false;
      installForm.addEventListener('submit', function (ev) {
        if (probeDone) return;
        if (ev.submitter && ev.submitter.name === 'tables_action') return;
        ev.preventDefault();
        var body = new FormData(installForm);
        fetch(location.pathname + '?probe=1', { method: 'POST', body: body })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data && data.exists) {
              document.getElementById('tables-dialog').showModal();
            } else {
              probeDone = true;
              installForm.submit();
            }
          })
          .catch(function () { probeDone = true; installForm.submit(); });
      });
      var tablesDialog = document.getElementById('tables-dialog');
      if (<?= $confirmTables ? 'true' : 'false' ?> && tablesDialog && !tablesDialog.open) {
        tablesDialog.showModal();
      }
      var cancelBtn = document.getElementById('tables-dialog-cancel');
      if (cancelBtn) {
        cancelBtn.addEventListener('click', function () { tablesDialog.close(); });
      }
      ['username', 'admin_password', 'admin_password_confirm'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', syncChecks);
      });
      syncChecks();
    })();
  </script>
</body>
</html>
