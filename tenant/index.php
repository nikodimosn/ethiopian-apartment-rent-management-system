<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('tenant');

$lease = one("SELECT l.*, un.name AS unit, un.type, b.name AS building FROM leases l JOIN units un ON un.id = l.unit_id JOIN buildings b ON b.id = un.building_id
              WHERE l.tenant_id = ? AND l.status = 'active' ORDER BY l.id DESC LIMIT 1", [$u['id']]);
page('Home', 'dashboard');

$first = explode(' ', $u['name'])[0];
[$ey, $em, $ed] = to_eth(date('Y-m-d'));
?>
<div class="row between" style="margin:6px 2px 14px">
  <div>
    <div class="muted small"><?= eth_month_name($em) ?> <?= $ed ?>, <?= $ey ?> · <?= date('M j') ?></div>
    <h2 style="font-size:22px">Selam, <?= e($first) ?> 👋</h2>
  </div>
</div>
<?php if (!$lease): ?>
  <div class="card"><?= empty_state('home', 'No active rental yet', 'When the owner assigns a house to you, your rent details will appear here.') ?></div>
<?php layout_end(); exit; endif;

$bills = all('SELECT b.*, ' . PENDING_SQL . ' FROM bills b WHERE b.lease_id = ? ORDER BY b.eth_year DESC, b.eth_month DESC', [$lease['id']]);
$open = array_values(array_filter($bills, fn($b) => $b['status'] !== 'paid' && !$b['has_pending']));
usort($open, fn($a, $b) => strcmp($a['due_date'], $b['due_date']));
$balance = array_sum(array_map('bill_balance', $open));
$next = $open[0] ?? null;
$pending = all("SELECT * FROM payments WHERE tenant_id = ? AND status = 'pending' ORDER BY id DESC", [$u['id']]);
$rejected = one("SELECT * FROM payments WHERE tenant_id = ? AND status = 'rejected' AND created_at > DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY id DESC LIMIT 1", [$u['id']]);
$state = $next ? bill_state($next) : 'paid';
?>

<?php if ($rejected && !$pending): ?>
  <div class="alert alert-error"><?= icon('alert') ?><span>Your payment <b><?= e($rejected['reference_no']) ?></b> was rejected<?= $rejected['reject_reason'] ? ': ' . e($rejected['reject_reason']) : '' ?>. Please upload again.</span></div>
<?php endif; ?>

<?php if ($next): ?>
  <div class="hero <?= $state === 'overdue' ? 'overdue' : '' ?>">
    <div class="label"><?= $state === 'overdue' ? 'Overdue — please pay now' : 'Amount to pay' ?></div>
    <div class="big"><?= money_short($balance) ?><small>ETB</small></div>
    <div class="sub">
      <span class="pill"><?= icon('calendar', 'ic') ?> <?= e(bill_label($next)) ?></span>
      <span class="pill"><?= icon('clock', 'ic') ?> Due <?= eth_date_label($next['due_date']) ?></span>
    </div>
    <a class="btn btn-accent btn-block" href="<?= url('tenant/pay.php') ?>"><?= icon('wallet') ?> Pay &amp; upload receipt</a>
  </div>
<?php else: ?>
  <div class="hero paid">
    <div class="label">Rent status</div>
    <div class="big" style="font-size:26px">You're all paid up ✓</div>
    <div class="sub">
      <?php if ($pending): ?>Your last upload is waiting for the owner's approval.<?php else: ?>Thank you! We'll remind you before the next rent is due.<?php endif; ?>
    </div>
    <a class="btn btn-white btn-block" href="<?= url('tenant/pay.php') ?>"><?= icon('calendar') ?> Pay months in advance</a>
  </div>
<?php endif; ?>

<?php foreach ($pending as $p): ?>
  <div class="alert alert-info"><?= icon('clock') ?><span>Payment of <b><?= money($p['amount']) ?></b> (ref <?= e($p['reference_no']) ?>) is waiting for approval.</span></div>
<?php endforeach; ?>

<div class="cols">
<div>
  <div class="section-title">Monthly rent</div>
  <div class="list">
    <?php foreach (array_slice($bills, 0, 8) as $b): $st = bill_state($b); ?>
      <div class="list-item">
        <span class="avatar ic-box <?= ['paid' => 'green', 'overdue' => 'red', 'pending' => 'blue', 'due' => 'amber', 'partial' => 'amber'][$st] ?? 'gray' ?>"><?= icon($st === 'paid' ? 'check' : ($st === 'overdue' ? 'alert' : 'calendar')) ?></span>
        <div class="grow">
          <div class="t"><?= e(bill_label($b)) ?></div>
          <div class="s">Due <?= eth_date_label($b['due_date']) ?></div>
        </div>
        <div class="right">
          <div class="amt"><?= money_short($b['amount']) ?> <small class="muted">ETB</small></div>
          <?= badge($st) ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$bills): ?><?= empty_state('calendar', 'No bills yet', 'Your first bill will appear here.') ?><?php endif; ?>
  </div>
  <?php if (count($bills) > 8): ?><a class="btn btn-ghost btn-block" href="<?= url('tenant/history.php?tab=bills') ?>">See all months</a><?php endif; ?>
</div>
<div>
  <div class="section-title">My home</div>
  <div class="card">
    <div class="row" style="margin-bottom:10px">
      <span class="avatar ic-box"><?= icon('door') ?></span>
      <div class="grow"><div class="bold"><?= e($lease['unit']) ?></div><div class="muted small"><?= e($lease['building']) ?> · <?= e($lease['type']) ?></div></div>
    </div>
    <div class="kv"><span>Monthly rent</span><span><?= money($lease['monthly_rent']) ?></span></div>
    <div class="kv"><span>Due every month</span><span>Day <?= (int)$lease['due_day'] ?></span></div>
    <?php if ((float)$lease['credit'] > 0): ?><div class="kv"><span>Advance credit</span><span style="color:var(--green)"><?= money($lease['credit']) ?></span></div><?php endif; ?>
    <?php if ($lease['end_date']): ?><div class="kv"><span>Lease ends</span><span><?= eth_date_label($lease['end_date']) ?></span></div><?php endif; ?>
  </div>
  <?php if (setting('business_phone')): ?>
  <a class="card row" href="tel:<?= e(setting('business_phone')) ?>" style="color:inherit">
    <span class="avatar ic-box green"><?= icon('phone') ?></span>
    <div class="grow"><div class="bold">Call the owner</div><div class="muted small"><?= e(setting('business_phone')) ?></div></div>
    <?= icon('chevron', 'ic chev') ?>
  </a>
  <?php endif; ?>
</div>
</div>
<?php layout_end(); ?>
