<section class="card login-card">
  <h2><?= e(t('login_title')) ?></h2>
  <?php if (!empty($error)): ?>
    <p role="alert" data-variant="danger"><span><?php
      if (isset($lock_seconds)) {
          $parts = explode('%s', $error, 2);
          echo e($parts[0]);
          ?><span data-login-countdown="<?= (int) $lock_seconds ?>"><?= (int) $lock_seconds ?></span><?= e($parts[1] ?? '') ?><?php
      } else {
          echo e($error);
      }
    ?></span></p>
  <?php endif; ?>
  <form method="post" action="<?= e(base_path()) ?>/admin/login?lang=<?= e(current_locale()) ?>">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <div data-field>
      <label for="username"><?= e(t('username')) ?></label>
      <input id="username" name="username" required autocomplete="username" value="<?= e($username ?? '') ?>">
    </div>
    <div data-field>
      <label for="password"><?= e(t('password')) ?></label>
      <input id="password" name="password" type="password" required autocomplete="current-password">
    </div>
    <?php if (\Fulguleaf\Services\Settings::bool((string) ($settings['login_captcha_enabled'] ?? '0'))): ?>
      <?php if (($settings['captcha_provider'] ?? '') === 'hcaptcha' && !empty($settings['captcha_site_key'])): ?>
        <div class="h-captcha" data-sitekey="<?= e($settings['captcha_site_key']) ?>"></div>
        <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
      <?php elseif (($settings['captcha_provider'] ?? '') === 'test'): ?>
        <div data-field>
          <label for="h-captcha-response">CAPTCHA test token</label>
          <input id="h-captcha-response" name="h-captcha-response" autocomplete="off">
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <button type="submit"><?= e(t('login')) ?></button>
  </form>
</section>
