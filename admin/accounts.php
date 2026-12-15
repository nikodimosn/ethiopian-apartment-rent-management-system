<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action'); $id = (int)post('id');
    if ($a === 'save') {
        $method = in_array(post('method'), ['bank', 'telebirr', 'cbebirr', 'mpesa', 'other'], true) ? post('method') : 'bank';
        $link = post('app_link');
        if ($link && !preg_match('#^(https?://|[a-z][a-z0-9+.-]*:)#i', $link)) $link = '';
        if ($link && preg_match('#^\s*javascript:#i', $link)) $link = '';
        $data = [$method, post('provider'), post('account_name'), preg_replace('/\s+/', '', (string)post('account_number')), $link ?: null, post('ussd') ?: null, (int)post('sort_order'), post('is_active') ? 1 : 0];
        if (!$data[1] || !$data[2] || !$data[3]) flash('error', 'Provider, account name and number are required.');
        elseif ($id) { q('UPDATE payment_accounts SET method=?, provider=?, account_name=?, account_number=?, app_link=?, ussd=?, sort_order=?, is_active=? WHERE id=?', [...$data, $id]); flash('success', 'Account saved.'); }
        else { q('INSERT INTO payment_accounts (method, provider, account_name, account_number, app_link, ussd, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?)', $data); flash('success', 'Account added.'); }
    } elseif ($a === 'delete') {
        q('DELETE FROM payment_accounts WHERE id = ?', [$id]); flash('success', 'Account removed.');
    }
    redirect('admin/accounts.php');
}
$rows = all('SELECT * FROM payment_accounts ORDER BY sort_order, id');
page('Payment accounts', 'accounts', ['back' => 'admin/more.php', 'actions' => '<button class="btn" data-open="a0">' . icon('plus') . ' Add account</button>']);
?>
<div class="narrow">
<p class="muted small" style="margin:0 4px 12px">These accounts are shown to tenants on the Pay page with a copy button.</p>
<?php foreach ($rows as $a): ?>
  <div class="acct" style="<?= $a['is_active'] ? '' : 'opacity:.55' ?>">
    <div class="acct-head">
      <span class="acct-logo <?= e($a['method']) ?>"><?= e(['bank' => 'BANK', 'telebirr' => 'tele', 'cbebirr' => 'CBE', 'mpesa' => 'M-P', 'other' => '•••'][$a['method']]) ?></span>
      <div class="grow"><div class="bold"><?= e($a['provider']) ?></div><div class="tiny muted"><?= e($a['account_name']) ?> · <?= method_label($a['method']) ?><?= $a['is_active'] ? '' : ' · hidden' ?></div></div>
      <button class="icon-btn" data-open="a<?= $a['id'] ?>"><?= icon('edit') ?></button>
    </div>
    <div class="acct-num"><code><?= e($a['account_number']) ?></code><button class="btn btn-sm" data-copy="<?= e($a['account_number']) ?>"><?= icon('copy') ?></button></div>
  </div>
<?php endforeach; ?>
<?php if (!$rows) echo '<div class="card">' . empty_state('wallet', 'No accounts yet', 'Add your CBE account, telebirr number and other banks.') . '</div>'; ?>
<button class="btn btn-block mob-only" data-open="a0" style="margin-top:6px"><?= icon('plus') ?> Add account</button>
</div>

<?php foreach (array_merge([null], $rows) as $a): ?>
<div class="modal" id="a<?= $a['id'] ?? 0 ?>">
  <div class="modal-box">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $a['id'] ?? '' ?>">
    <h3><?= $a ? 'Edit account' : 'Add payment account' ?></h3>
    <div class="field"><label>Type</label><select class="input" name="method">
      <?php foreach (['bank', 'telebirr', 'cbebirr', 'mpesa', 'other'] as $mth): ?><option value="<?= $mth ?>" <?= ($a['method'] ?? '') === $mth ? 'selected' : '' ?>><?= method_label($mth) ?></option><?php endforeach; ?>
    </select></div>
    <div class="field"><label>Bank / provider name</label><input class="input" name="provider" value="<?= e($a['provider'] ?? '') ?>" placeholder="Commercial Bank of Ethiopia (CBE)" required></div>
    <div class="field"><label>Account holder name</label><input class="input" name="account_name" value="<?= e($a['account_name'] ?? '') ?>" required></div>
    <div class="field"><label>Account / phone number</label><input class="input" name="account_number" value="<?= e($a['account_number'] ?? '') ?>" inputmode="numeric" required style="font-family:ui-monospace,monospace"></div>
    <div class="form-row">
      <div class="field"><label>USSD code</label><input class="input" name="ussd" value="<?= e($a['ussd'] ?? '') ?>" placeholder="*127#"></div>
      <div class="field"><label>Order</label><input class="input" name="sort_order" inputmode="numeric" value="<?= e($a['sort_order'] ?? '0') ?>"></div>
    </div>
    <div class="field"><label>App link (optional)</label><input class="input" name="app_link" value="<?= e($a['app_link'] ?? '') ?>" placeholder="Link that opens the bank app or website"><div class="hint">Tenants get an “Open app” button. Leave empty if you don't have one.</div></div>
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= ($a['is_active'] ?? 1) ? 'checked' : '' ?>><div class="grow">Show to tenants</div></label>
    <button class="btn btn-block" type="submit">Save</button>
    <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
  </form>
  <?php if ($a): ?><form method="post" data-confirm="Remove this account?" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-soft-red btn-block" type="submit"><?= icon('trash') ?> Remove</button></form><?php endif; ?>
  </div>
</div>
<?php endforeach; ?>
<?php layout_end(); ?>
