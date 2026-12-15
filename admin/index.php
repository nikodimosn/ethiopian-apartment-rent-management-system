<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

[$ey, $em, $ed] = to_eth(date('Y-m-d'));
if ($em === 13) $em = 12;
$month = one("SELECT COALESCE(SUM(b.amount),0) AS expected, COALESCE(SUM(b.paid_amount),0) AS collected, COUNT(*) AS n,
              SUM(b.status = 'paid') AS paid_n
              FROM bills b JOIN leases l ON l.id = b.lease_id WHERE b.eth_year = ? AND b.eth_month = ?", [$ey, $em]);
$overdue = one("SELECT COUNT(DISTINCT l.tenant_id) AS tenants, COALESCE(SUM(b.amount - b.paid_amount),0) AS total
                FROM bills b JOIN leases l ON l.id = b.lease_id WHERE b.status <> 'paid' AND b.due_date < CURDATE() AND l.status = 'active'
                  AND NOT EXISTS (SELECT 1 FROM payment_bills pb JOIN payments p ON p.id = pb.payment_id WHERE pb.bill_id = b.id AND p.status = 'pending')");
$pendingN = (int)val("SELECT COUNT(*) FROM payments WHERE status = 'pending'");
$units = (int)val('SELECT COUNT(*) FROM units');
$occupied = (int)val("SELECT COUNT(DISTINCT unit_id) FROM leases WHERE status = 'active'");
$pct = $month['expected'] > 0 ? min(100, round($month['collected'] / $month['expected'] * 100)) : 0;

$pending = all("SELECT p.*, us.name AS tenant, un.name AS unit FROM payments p JOIN users us ON us.id = p.tenant_id
                JOIN leases l ON l.id = p.lease_id JOIN units un ON un.id = l.unit_id WHERE p.status = 'pending' ORDER BY p.id LIMIT 6");
$late = all("SELECT us.id, us.name, us.phone, un.name AS unit, SUM(b.amount - b.paid_amount) AS owed, MIN(b.due_date) AS since, COUNT(*) AS months
             FROM bills b JOIN leases l ON l.id = b.lease_id JOIN users us ON us.id = l.tenant_id JOIN units un ON un.id = l.unit_id
             WHERE b.status <> 'paid' AND b.due_date < CURDATE() AND l.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM payment_bills pb JOIN payments p ON p.id = pb.payment_id WHERE pb.bill_id = b.id AND p.status = 'pending')
             GROUP BY us.id, us.name, us.phone, un.name ORDER BY since LIMIT 8");

$actions = '<a class="btn btn-ghost" href="' . url('admin/properties.php') . '">' . icon('plus') . ' Unit</a><a class="btn" href="' . url('admin/tenant_form.php') . '">' . icon('plus') . ' New tenant</a>';
page('Dashboard', 'dashboard', ['actions' => $actions]);
?>
<div class="muted small mob-only" style="margin:2px 2px 10px"><?= eth_month_name($em) ?> <?= $ed ?>, <?= $ey ?> · <?= date('D, M j') ?></div>

<div class="hero">
  <div class="label">Collected for <?= eth_month_name($em) ?> <?= $ey ?></div>
  <div class="big"><?= money_short($month['collected']) ?><small>/ <?= money_short($month['expected']) ?> ETB</small></div>
  <div class="progress" style="background:rgba(255,255,255,.15)"><span style="width:<?= $pct ?>%;background:var(--accent)"></span></div>
  <div class="sub" style="margin-top:10px"><span class="pill"><?= $pct ?>% collected</span><span class="pill"><?= (int)$month['paid_n'] ?> of <?= (int)$month['n'] ?> units paid</span></div>
</div>

<div class="stats">
  <a class="stat blue" href="<?= url('admin/payments.php') ?>" style="color:inherit"><div class="k"><?= icon('clock') ?> To review</div><div class="v"><?= $pendingN ?></div></a>
  <a class="stat red" href="<?= url('admin/tenants.php?f=late') ?>" style="color:inherit"><div class="k"><?= icon('alert') ?> Overdue</div><div class="v"><?= money_short($overdue['total']) ?> <small>ETB</small></div></a>
  <div class="stat green"><div class="k"><?= icon('door') ?> Occupied</div><div class="v"><?= $occupied ?><small> / <?= $units ?></small></div></div>
  <div class="stat amber"><div class="k"><?= icon('users') ?> Late tenants</div><div class="v"><?= (int)$overdue['tenants'] ?></div></div>
</div>

<div class="cols">
<div>
  <div class="card-title" style="margin:18px 4px 10px"><h2>Waiting for approval</h2><a href="<?= url('admin/payments.php') ?>">See all</a></div>
  <div class="list">
    <?php foreach ($pending as $p): ?>
      <a class="list-item" href="<?= url('admin/payment_view.php?id=' . $p['id']) ?>">
        <span class="avatar"><?= e(initials($p['tenant'])) ?></span>
        <div class="grow"><div class="t"><?= e($p['tenant']) ?></div><div class="s"><?= e($p['unit']) ?> · <?= time_ago($p['created_at']) ?></div></div>
        <div class="right"><div class="amt"><?= money_short($p['amount']) ?></div><?= badge('pending') ?></div>
      </a>
    <?php endforeach; ?>
    <?php if (!$pending) echo empty_state('check', 'All caught up', 'No payments waiting for review.'); ?>
  </div>
</div>
<div>
  <div class="card-title" style="margin:18px 4px 10px"><h2>Late payments</h2></div>
  <div class="list">
    <?php foreach ($late as $l): ?>
      <a class="list-item" href="<?= url('admin/tenant_view.php?id=' . $l['id']) ?>">
        <span class="avatar red"><?= e(initials($l['name'])) ?></span>
        <div class="grow"><div class="t"><?= e($l['name']) ?></div><div class="s"><?= e($l['unit']) ?> · <?= (int)$l['months'] ?> month<?= $l['months'] > 1 ? 's' : '' ?> · since <?= eth_date_label($l['since']) ?></div></div>
        <div class="amt" style="color:var(--red)"><?= money_short($l['owed']) ?></div>
      </a>
    <?php endforeach; ?>
    <?php if (!$late) echo empty_state('shield', 'Nobody is late', 'Every tenant is up to date.'); ?>
  </div>
</div>
</div>
<?php layout_end(); ?>
