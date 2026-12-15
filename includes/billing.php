<?php
/**
 * Billing engine: monthly bills per Ethiopian month, reminders, payment allocation.
 * Pagume (13th month) is not billed.
 */

function bill_label(array $b): string { return eth_month_name((int)$b['eth_month']) . ' ' . $b['eth_year']; }

/** Status shown to people: paid | partial | pending | overdue | due | upcoming */
function bill_state(array $b): string {
    if ($b['status'] === 'paid') return 'paid';
    if (!empty($b['has_pending'])) return 'pending';
    $today = date('Y-m-d');
    if ($b['due_date'] < $today) return 'overdue';
    if ($b['status'] === 'partial') return 'partial';
    $days = (strtotime($b['due_date']) - strtotime($today)) / 86400;
    return $days <= (int)setting('reminder_days', 3) ? 'due' : 'upcoming';
}
function bill_balance(array $b): float { return round((float)$b['amount'] - (float)$b['paid_amount'], 2); }

/** SQL fragment: adds has_pending column to bill queries (alias b) */
const PENDING_SQL = "(SELECT COUNT(*) FROM payment_bills pb JOIN payments p ON p.id = pb.payment_id WHERE pb.bill_id = b.id AND p.status = 'pending') AS has_pending";

function eth_cmp(int $y1, int $m1, int $y2, int $m2): int { return ($y1 * 100 + $m1) <=> ($y2 * 100 + $m2); }

/** Create (if missing) the bill for one lease & Ethiopian month. Returns bill id or null if outside lease. */
function ensure_bill(array $lease, int $y, int $m): ?int {
    if ($m < 1 || $m > 12) return null;
    [$sy, $sm] = to_eth($lease['start_date']);
    if (eth_cmp($y, $m, $sy, $sm) < 0) return null;
    if (!empty($lease['end_date'])) {
        [$ey, $em] = to_eth($lease['end_date']);
        if (eth_cmp($y, $m, $ey, $em) > 0) return null;
    }
    $existing = val('SELECT id FROM bills WHERE lease_id = ? AND eth_year = ? AND eth_month = ?', [$lease['id'], $y, $m]);
    if ($existing) return (int)$existing;

    $due = from_eth($y, $m, max(1, min(30, (int)$lease['due_day'])));
    if ($due < $lease['start_date']) $due = $lease['start_date'];
    q('INSERT INTO bills (lease_id, eth_year, eth_month, amount, due_date) VALUES (?,?,?,?,?)',
        [$lease['id'], $y, $m, $lease['monthly_rent'], $due]);
    $id = (int)db()->lastInsertId();

    // use any stored credit (overpayment) on the new bill
    $credit = (float)val('SELECT credit FROM leases WHERE id = ?', [$lease['id']]);
    if ($credit > 0) {
        $use = min($credit, (float)$lease['monthly_rent']);
        q('UPDATE bills SET paid_amount = ?, status = ? WHERE id = ?', [$use, $use >= (float)$lease['monthly_rent'] ? 'paid' : 'partial', $id]);
        q('UPDATE leases SET credit = credit - ? WHERE id = ?', [$use, $lease['id']]);
    }
    return $id;
}

/** Generate all bills up to the current month (and next month when its due date is close). */
function generate_bills(?int $lease_id = null): int {
    $count = 0;
    $leases = $lease_id ? all("SELECT * FROM leases WHERE id = ? AND status = 'active'", [$lease_id])
                        : all("SELECT * FROM leases WHERE status = 'active'");
    [$cy, $cm] = to_eth(date('Y-m-d'));
    if ($cm === 13) [$cy, $cm] = [$cy, 12];
    [$ny, $nm] = eth_next_month($cy, $cm);
    foreach ($leases as $l) {
        [$y, $m] = to_eth($l['start_date']);
        if ($m === 13) [$y, $m] = [$y + 1, 1];
        $guard = 0;
        while (eth_cmp($y, $m, $cy, $cm) <= 0 && $guard++ < 240) {
            $before = (int)val('SELECT COUNT(*) FROM bills WHERE lease_id = ?', [$l['id']]);
            ensure_bill($l, $y, $m);
            $count += (int)val('SELECT COUNT(*) FROM bills WHERE lease_id = ?', [$l['id']]) - $before;
            [$y, $m] = eth_next_month($y, $m);
        }
        // next month's bill appears 10 days before it is due
        $nextDue = from_eth($ny, $nm, max(1, min(30, (int)$l['due_day'])));
        if ((strtotime($nextDue) - time()) / 86400 <= 10) ensure_bill($l, $ny, $nm);
    }
    return $count;
}

/** Upcoming months a tenant can pay in advance (not yet billed). */
function advance_months(array $lease, int $howMany = 6): array {
    $out = [];
    $last = one('SELECT eth_year, eth_month FROM bills WHERE lease_id = ? ORDER BY eth_year DESC, eth_month DESC LIMIT 1', [$lease['id']]);
    [$y, $m] = $last ? [(int)$last['eth_year'], (int)$last['eth_month']] : to_eth($lease['start_date']);
    if ($last) [$y, $m] = eth_next_month($y, $m);
    for ($i = 0; $i < $howMany; $i++) {
        if (!empty($lease['end_date'])) { [$ey, $em] = to_eth($lease['end_date']); if (eth_cmp($y, $m, $ey, $em) > 0) break; }
        $out[] = ['y' => $y, 'm' => $m, 'label' => eth_month_name($m) . " $y", 'amount' => (float)$lease['monthly_rent']];
        [$y, $m] = eth_next_month($y, $m);
    }
    return $out;
}

/** Apply an approved payment to bills: selected bills first, then oldest unpaid; leftover becomes credit. */
function apply_payment(int $payment_id): float {
    $p = one('SELECT * FROM payments WHERE id = ?', [$payment_id]);
    $remaining = (float)$p['amount'];
    $linked = all('SELECT b.* FROM payment_bills pb JOIN bills b ON b.id = pb.bill_id WHERE pb.payment_id = ? ORDER BY b.eth_year, b.eth_month', [$payment_id]);
    $others = all("SELECT * FROM bills WHERE lease_id = ? AND status <> 'paid' ORDER BY eth_year, eth_month", [$p['lease_id']]);
    $seen = [];
    foreach (array_merge($linked, $others) as $b) {
        if (isset($seen[$b['id']]) || $remaining <= 0) continue;
        $seen[$b['id']] = true;
        $b = one('SELECT * FROM bills WHERE id = ?', [$b['id']]); // fresh
        $bal = bill_balance($b);
        if ($bal <= 0) continue;
        $use = min($bal, $remaining);
        $newPaid = (float)$b['paid_amount'] + $use;
        q('UPDATE bills SET paid_amount = ?, status = ? WHERE id = ?', [$newPaid, $newPaid >= (float)$b['amount'] - 0.009 ? 'paid' : 'partial', $b['id']]);
        q('INSERT INTO payment_bills (payment_id, bill_id, applied_amount) VALUES (?,?,?) ON DUPLICATE KEY UPDATE applied_amount = VALUES(applied_amount)', [$payment_id, $b['id'], $use]);
        $remaining = round($remaining - $use, 2);
    }
    if ($remaining > 0) q('UPDATE leases SET credit = credit + ? WHERE id = ?', [$remaining, $p['lease_id']]);
    return $remaining;
}

/** Runs once per day on the first page load (or from cron/daily.php). */
function daily_tasks(bool $force = false): void {
    $today = date('Y-m-d');
    if (!$force && setting('last_daily_run') === $today) return;
    set_setting('last_daily_run', $today);
    generate_bills();

    $remind = (int)setting('reminder_days', 3);
    $bills = all("SELECT b.*, l.tenant_id, u.name AS unit_name, " . PENDING_SQL . "
                  FROM bills b JOIN leases l ON l.id = b.lease_id JOIN units u ON u.id = l.unit_id
                  WHERE b.status <> 'paid' AND l.status = 'active'");
    foreach ($bills as $b) {
        if ($b['has_pending']) continue;
        $days = (int)round((strtotime($b['due_date']) - strtotime($today)) / 86400);
        $label = bill_label($b); $amt = money(bill_balance($b));
        if ($days === $remind) {
            notify((int)$b['tenant_id'], "Rent for $label is due in $days days", "$amt for {$b['unit_name']}, due " . eth_date_label($b['due_date']) . '.', 'tenant/pay.php', "soon-{$b['id']}", true);
        } elseif ($days === 0) {
            notify((int)$b['tenant_id'], "Rent for $label is due today", "$amt for {$b['unit_name']}. Pay and upload your receipt in the app.", 'tenant/pay.php', "today-{$b['id']}", true);
        } elseif ($days < 0 && in_array(-$days, [1, 7, 14, 30], true)) {
            notify((int)$b['tenant_id'], "Rent for $label is overdue", "$amt is " . (-$days) . " day(s) late. Please pay as soon as possible.", 'tenant/pay.php', "late{$days}-{$b['id']}", true);
        }
    }
    // leases ending within 30 days -> tell owner once
    foreach (all("SELECT l.id, l.tenant_id, l.end_date, us.name AS tenant, u.name AS unit FROM leases l JOIN users us ON us.id = l.tenant_id JOIN units u ON u.id = l.unit_id
                  WHERE l.status = 'active' AND l.end_date IS NOT NULL AND l.end_date BETWEEN ? AND DATE_ADD(?, INTERVAL 30 DAY)", [$today, $today]) as $l) {
        foreach (all("SELECT id FROM users WHERE role='admin'") as $a)
            notify((int)$a['id'], "Lease ending soon: {$l['unit']}", "{$l['tenant']}'s lease ends " . eth_date_label($l['end_date']) . '.', 'admin/tenant_view.php?id=' . $l['tenant_id'], "leaseend-{$l['id']}");
    }
}
