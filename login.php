<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');
check_csrf();

$error = '';
$phone = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = normalize_phone(post('phone'));
    $pass = (string)post('password');
    // simple brute-force protection
    $_SESSION['login_fails'] = $_SESSION['login_fails'] ?? 0;
    if ($_SESSION['login_fails'] >= 5 && time() - ($_SESSION['login_last'] ?? 0) < 300) {
        $error = 'Too many attempts. Please wait 5 minutes.';
    } else {
        $u = one('SELECT * FROM users WHERE phone = ? AND is_active = 1', [$phone]);
        if ($u && password_verify($pass, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            $_SESSION['login_fails'] = 0;
            redirect($u['role'] === 'admin' ? 'admin/' : 'tenant/');
        }
        $_SESSION['login_fails']++;
        $_SESSION['login_last'] = time();
        $error = 'Wrong phone number or password.';
    }
}
layout_start('Log in');
?>
<div class="auth">
  <div class="auth-top">
    <span class="brand-mark"><?= icon('building') ?></span>
    <h1>Esru Apartment<br>&amp; Building Rent</h1>
    <p>Pay your rent, upload your receipt and see your history, all from your phone.</p>
  </div>
  <div class="auth-card">
    <div class="auth-inner">
      <h2>Welcome back</h2>
      <p class="muted small mt0" style="margin-bottom:20px">Log in with the phone number registered by your landlord.</p>
      <?php if ($error): ?><div class="alert alert-error"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php foreach (take_flash() as [$t, $m]): ?><div class="alert alert-<?= e($t) ?>"><?= icon('check') ?><span><?= $m ?></span></div><?php endforeach; ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <div class="field">
          <label for="phone">Phone number</label>
          <div class="input-group">
            <span class="addon">+251</span>
            <input class="input" id="phone" name="phone" type="tel" inputmode="tel" placeholder="09XX XXX XXX" value="<?= e($phone) ?>" required autofocus>
          </div>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input class="input" id="password" name="password" type="password" placeholder="••••••••" required>
        </div>
        <button class="btn btn-block" type="submit">Log in <?= icon('chevron') ?></button>
      </form>
      <p class="muted small" style="text-align:center;margin-top:22px">Forgot your password? Ask the owner to reset it<?php if (setting('business_phone')): ?> · <a href="tel:<?= e(setting('business_phone')) ?>"><?= e(setting('business_phone')) ?></a><?php endif; ?></p>
    </div>
  </div>
</div>
<?php layout_end(); ?>
