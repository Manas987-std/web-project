<?php // Course Term Project version 16122026
/*
 * Meal attendance, mess billing (mess charges only, no room rent) and payments. Money is stored as whole paisa (Rs. 1 = 100).
 * A bill's `paid` and `balance` count REAL payments only. DEMO payments are shown separately as `demo_paid`
 * and can never mark a bill as paid. They are switched off when PRODUCTION=1 (or DEMO_PAYMENTS=0).
 */

const MEALS = ['breakfast', 'lunch', 'dinner'];
const MEAL_STATUSES = ['present', 'absent', 'excused'];
const MAX_PERIOD_DAYS = 62;

const BILLS_SQL = "SELECT b.*, p.name AS \"period\", p.due_date, u.full_name, u.email, s.roll_no,
    (SELECT r.code FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.student_id = s.id AND a.end_date IS NULL) AS room,
    (SELECT COALESCE(SUM(amount), 0) FROM bill_adjustments WHERE bill_id = b.id) AS adj,
    (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = b.id AND status = 'confirmed' AND demo = 0) AS paid,
    (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = b.id AND status = 'confirmed' AND demo = 1) AS demo_paid
    FROM student_bills b JOIN billing_periods p ON p.id = b.period_id JOIN students s ON s.id = b.student_id JOIN users u ON u.id = s.user_id";

function bills_sql(): string
{
    return DB_DRIVER === 'mysql' ? str_replace('"period"', '`period`', BILLS_SQL) : BILLS_SQL;
}

/** True when the date is inside a period whose bills are already issued (attendance can no longer change). */
function attendance_locked(string $date): bool
{
    return one("SELECT 1 AS x FROM billing_periods WHERE status = 'issued' AND ? BETWEEN start_date AND end_date", [$date]) !== null;
}

function current_rates(): ?array
{
    $r = one('SELECT * FROM rate_plans ORDER BY id DESC LIMIT 1');
    if ($r) foreach (['id', 'breakfast', 'lunch', 'dinner'] as $k) $r[$k] = (int) $r[$k];
    return $r;
}

/** Adds the computed fields: total, balance and status. (MySQL returns SUM() as text, so numbers are cast.) */
function bill_view(array $b): array
{
    foreach (['id', 'period_id', 'student_id', 'rate_b', 'rate_l', 'rate_d', 'units_b', 'units_l', 'units_d', 'meals_total', 'adj', 'paid', 'demo_paid'] as $k) {
        $b[$k] = (int) $b[$k];
    }
    $b['total'] = $b['meals_total'] + $b['adj'];
    $b['balance'] = $b['total'] - $b['paid'];
    $b['status'] = $b['balance'] <= 0 ? 'paid' : ($b['due_date'] < today_pk() ? 'overdue' : ($b['paid'] ? 'partial' : 'due'));
    return $b;
}

function one_bill(int $bid): ?array
{
    $r = one(bills_sql() . ' WHERE b.id = ?', [$bid]);
    return $r ? bill_view($r) : null;
}

/* ------------------------------------------------------------------ attendance */

function api_attendance_get(): void
{
    need('ADMIN', 'STAFF');
    $v = new V($_GET);
    $date = $v->date('date', null, false, true) ?: today_pk();
    $meal = arg('meal') ?: 'breakfast';
    if (!in_array($meal, MEALS, true)) $v->err('meal', 'Choose breakfast, lunch or dinner.');
    $v->done();
    $rows = q("SELECT s.id AS student_id, s.roll_no, u.full_name, m.status FROM students s JOIN users u ON u.id = s.user_id
               LEFT JOIN meal_attendance m ON m.student_id = s.id AND m.date = ? AND m.meal = ? WHERE u.status <> 'checked_out' ORDER BY s.roll_no",
              [$date, $meal]);
    $marked = count(array_filter($rows, fn($r) => $r['status'] !== null));
    send_json(['rows' => $rows, 'expected' => count($rows), 'marked' => $marked, 'unmarked' => count($rows) - $marked, 'locked' => attendance_locked($date)]);
}

function api_attendance_save(): void
{
    need('ADMIN', 'STAFF');
    $d = body();
    $v = new V($d);
    $date = $v->date('date', null, true, true, '2020-01-01');
    $meal = $v->choice('meal', null, true, MEALS);
    $reason = $v->text('reason', null, false);
    $entries = $d['entries'] ?? [];
    if (!is_array($entries) || !array_is_list($entries) || count($entries) > 2000) $v->err('entries', 'Attendance entries are missing or too many.');
    $v->done();
    if (attendance_locked($date)) throw new ApiError('This date belongs to an issued bill period and is locked.', 409);
    $clean = [];
    foreach ($entries as $e) {
        if (!is_array($e) || !in_array($e['status'] ?? null, MEAL_STATUSES, true)) throw new ApiError('Each entry needs a status of present, absent or excused.');
        $sid = to_id($e['student_id'] ?? null);
        if (!$sid) throw new ApiError('Each entry needs a valid student.');
        $clean[] = [$sid, $e['status']];
    }
    if (count(array_unique(array_column($clean, 0))) !== count($clean)) throw new ApiError('A student appears twice in the list.');
    begin();
    $saved = 0;
    foreach ($clean as [$sid, $st]) {
        if (!one("SELECT 1 AS x FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND u.status <> 'checked_out'", [$sid])) {
            rollback();
            throw new ApiError('Unknown or checked-out student in the list.');
        }
        $old = one('SELECT status FROM meal_attendance WHERE student_id = ? AND date = ? AND meal = ?', [$sid, $date, $meal]);
        if ($old) {
            if ($old['status'] === $st) continue;
            if (!$reason) {
                rollback();
                throw new ApiError('A reason (5–200 characters) is required to correct existing attendance.', 400, ['reason' => 'Required when correcting existing entries.']);
            }
            run('UPDATE meal_attendance SET status = ?, chargeable = ?, marked_by = ? WHERE student_id = ? AND date = ? AND meal = ?',
                [$st, $st === 'present' ? 1 : 0, $_SESSION['username'], $sid, $date, $meal]);
            audit('attendance_correction', "student $sid $date $meal: {$old['status']}->$st; reason: $reason");
        } else {
            run('INSERT INTO meal_attendance (student_id, date, meal, status, chargeable, marked_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$sid, $date, $meal, $st, $st === 'present' ? 1 : 0, $_SESSION['username']]);
        }
        $saved++;
    }
    audit('attendance_save', "$date $meal: $saved changes");
    commit();
    send_json(['saved' => $saved]);
}

/* ------------------------------------------------------------------ rates, periods, bills */

function api_rates_get(): void
{
    need('ADMIN', 'STAFF');
    send_json(['rates' => current_rates(), 'periods' => q('SELECT * FROM billing_periods ORDER BY start_date DESC'), 'demo_payments' => DEMO_PAYMENTS]);
}

function api_rates_set(): void
{
    need('ADMIN');
    $v = new V(body());
    $vals = array_map(fn($m) => $v->money($m, 'rate'), MEALS);
    $v->done();
    run('INSERT INTO rate_plans (breakfast, lunch, dinner, actor, created_at) VALUES (?, ?, ?, ?, ?)', [...$vals, $_SESSION['username'], now_utc()]);
    audit('rates_change', '[' . implode(', ', $vals) . ']');
    send_json(['ok' => true]);
}

function api_period_add(): void
{
    need('ADMIN');
    $v = new V(body());
    $name = $v->text('name', 'period_name');
    $s = $v->date('start_date', null, true, false, '2020-01-01', 'Start date');
    $e = $v->date('end_date', null, true, false, null, 'End date');
    $due = $v->date('due_date', null, true, false, null, 'Due date');
    if ($s && $e && $e < $s) $v->err('end_date', 'End date must be on or after the start date.');
    elseif ($s && $e && days_between($s, $e) + 1 > MAX_PERIOD_DAYS) $v->err('end_date', 'A billing period can be at most ' . MAX_PERIOD_DAYS . ' days.');
    if ($e && $due && $due < $e) $v->err('due_date', 'Due date must be on or after the end date.');
    if ($e && $due && days_between($e, $due) > 60) $v->err('due_date', 'Due date must be within 60 days after the end date.');
    $v->done();
    if (one('SELECT 1 AS x FROM billing_periods WHERE LOWER(name) = LOWER(?)', [$name])) throw new ApiError('A period with this name already exists.', 409, ['name' => 'Name already used.']);
    $ov = one('SELECT name FROM billing_periods WHERE start_date <= ? AND end_date >= ?', [$e, $s]);
    if ($ov) throw new ApiError("These dates overlap the period '{$ov['name']}'. Meals would be billed twice.", 409, ['start_date' => "Overlaps '{$ov['name']}'."]);
    run('INSERT INTO billing_periods (name, start_date, end_date, due_date) VALUES (?, ?, ?, ?)', [$name, $s, $e, $due]);
    audit('period_add', $name);
    send_json(['ok' => true], 201);
}

function api_period_issue(int $pid): void
{
    need('ADMIN');
    begin();
    $p = one('SELECT * FROM billing_periods WHERE id = ?', [$pid]);
    $r = current_rates();
    if (!$p) { rollback(); throw new ApiError('Billing period not found.', 404); }
    if ($p['status'] === 'issued') { rollback(); throw new ApiError('Bills for this period are already issued.', 409); }
    if ($p['end_date'] >= today_pk()) { rollback(); throw new ApiError("This period ends on {$p['end_date']}. Issue bills after it has ended, so every meal is counted.", 409); }
    if (!$r) { rollback(); throw new ApiError('Set mess rates first.'); }
    $rows = q("SELECT student_id,
                 SUM(CASE WHEN meal = 'breakfast' THEN 1 ELSE 0 END) AS b,
                 SUM(CASE WHEN meal = 'lunch' THEN 1 ELSE 0 END) AS l,
                 SUM(CASE WHEN meal = 'dinner' THEN 1 ELSE 0 END) AS d
               FROM meal_attendance WHERE chargeable = 1 AND date BETWEEN ? AND ? GROUP BY student_id", [$p['start_date'], $p['end_date']]);
    foreach ($rows as $x) {   // bill = chargeable meals x rate (snapshot); adjustments and payments are added later
        [$b, $l, $dn] = [(int) $x['b'], (int) $x['l'], (int) $x['d']];
        run('INSERT INTO student_bills (period_id, student_id, rate_b, rate_l, rate_d, units_b, units_l, units_d, meals_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$pid, $x['student_id'], $r['breakfast'], $r['lunch'], $r['dinner'], $b, $l, $dn, $b * $r['breakfast'] + $l * $r['lunch'] + $dn * $r['dinner']]);
        notify_student((int) $x['student_id'], 'New mess bill', "Your {$p['name']} mess bill is ready (due {$p['due_date']}). Open My Bills to view it.");
    }
    run("UPDATE billing_periods SET status = 'issued' WHERE id = ?", [$pid]);
    audit('bills_issued', "{$p['name']}: " . count($rows) . ' bills');
    commit();
    send_json(['issued' => count($rows)]);
}

function api_bills(): void
{
    need('ADMIN', 'STAFF');
    $status = arg('status');
    if ($status !== '' && !in_array($status, ['due', 'partial', 'overdue', 'paid'], true)) throw new ApiError('Unknown status filter.');
    $pid = arg('period_id');
    if ($pid !== '' && !ctype_digit($pid)) throw new ApiError('Unknown billing period.');
    $out = array_map('bill_view', q(bills_sql() . ($pid !== '' ? ' WHERE b.period_id = ?' : '') . ' ORDER BY u.full_name', $pid !== '' ? [(int) $pid] : []));
    if ($status !== '') $out = array_values(array_filter($out, fn($b) => $b['status'] === $status));
    if (role() === 'STAFF') foreach ($out as &$b) unset($b['email']);
    unset($b);
    send_json($out);
}

function api_bill_adjust(int $bid): void
{
    need('ADMIN');
    $v = new V(body());
    $amt = $v->money('amount', 'adjustment');
    $reason = $v->text('reason');
    $v->done();
    $b = one_bill($bid);
    if (!$b) throw new ApiError('Bill not found.', 404);
    if ($b['total'] + $amt < 0) throw new ApiError('A credit cannot make the bill total negative.', 400, ['amount' => 'The largest credit allowed is Rs. ' . rupees($b['total']) . '.']);
    run('INSERT INTO bill_adjustments (bill_id, amount, reason, actor, created_at) VALUES (?, ?, ?, ?, ?)', [$bid, $amt, $reason, $_SESSION['username'], now_utc()]);
    audit('bill_adjust', "bill $bid: $amt paisa; $reason");
    send_json(['ok' => true]);
}

/* ------------------------------------------------------------------ payments */

/** Returns an error message or null. */
function add_payment(array $b, int $amount, string $method, string $reference, int $demo, ?string $idem, string $actor): ?string
{
    $limit = $b['balance'] - ($demo ? $b['demo_paid'] : 0);
    if ($amount <= 0 || $amount > $limit) return 'Amount must be above zero and not more than the balance due.';
    if ($idem !== null && one('SELECT 1 AS x FROM payments WHERE idem = ?', [$idem])) return 'Duplicate payment request ignored.';
    $inTx = db()->inTransaction();
    if ($inTx) db()->exec('SAVEPOINT sp_pay');
    try {
        run('INSERT INTO payments (bill_id, amount, method, reference, demo, idem, actor, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$b['id'], $amount, $method, $reference, $demo, $idem, $actor, now_utc()]);
        if ($inTx) db()->exec('RELEASE SAVEPOINT sp_pay');
    } catch (PDOException $e) {
        if ($inTx) db()->exec('ROLLBACK TO SAVEPOINT sp_pay');
        return 'Duplicate payment request ignored.';
    }
    return null;
}

function api_pay_demo(int $bid): void
{
    need('STUDENT');
    if (!DEMO_PAYMENTS) throw new ApiError('Online payment is not available. Pay at the hostel office or by bank transfer.', 403);
    begin();
    $b = one_bill($bid);
    if (!$b || $b['student_id'] !== my_sid()) { rollback(); throw new ApiError('Bill not found.', 404); }   // ownership check
    $d = body();
    $v = new V($d);
    $amt = $v->money('amount', null, false);
    if ($v->errors) { rollback(); $v->done(); }
    if ($amt === null) $amt = $b['balance'] - $b['demo_paid'];
    $key = mb_substr(is_scalar($d['key'] ?? null) && (string) $d['key'] !== '' ? (string) $d['key'] : bin2hex(random_bytes(8)), 0, 64);
    $err = add_payment($b, $amt, 'DEMO - no real money moved', 'DEMO-' . strtoupper(bin2hex(random_bytes(4))), 1, $key, $_SESSION['username']);
    if ($err) { rollback(); throw new ApiError($err, 400, ['amount' => $err]); }
    notify_student($b['student_id'], 'Payment recorded (demo)', 'A DEMO payment of ' . number_format($amt / 100, 2, '.', '') . " PKR was recorded on your {$b['period']} bill. No real money moved and your balance is unchanged.");
    audit('payment_demo', "bill $bid $amt");
    commit();
    send_json(['ok' => true, 'demo' => true]);
}

function api_pay_manual(int $bid): void
{
    need('ADMIN', 'STAFF');            // the warden / accountant records cash and bank payments made at the office
    $v = new V(body());
    $amt = $v->money('amount');
    $method = $v->choice('method');
    $ref = $v->text('reference', null, true, true);
    $v->done();
    begin();
    $b = one_bill($bid);
    if (!$b) { rollback(); throw new ApiError('Bill not found.', 404); }
    if ($amt > $b['balance']) {
        rollback();
        throw new ApiError('The balance due is Rs. ' . rupees($b['balance']) . '. The payment cannot be more than that.', 400, ['amount' => 'Max Rs. ' . rupees($b['balance']) . '.']);
    }
    if (one('SELECT 1 AS x FROM payments WHERE reference = ? AND demo = 0', [$ref])) { rollback(); throw new ApiError('This reference is already recorded on another payment.', 409, ['reference' => 'Already used.']); }
    $err = add_payment($b, $amt, $method, $ref, 0, null, $_SESSION['username']);
    if ($err) { rollback(); throw new ApiError($err, 400, ['amount' => $err]); }
    notify_student($b['student_id'], 'Payment received', 'A payment of ' . number_format($amt / 100, 2, '.', '') . " PKR was recorded on your {$b['period']} bill.");
    audit('payment_manual', "bill $bid $amt ref $ref");
    commit();
    send_json(['ok' => true]);
}

/** A bill is only marked paid by a signed server-to-server call from the payment gateway, never by a browser redirect. */
function api_webhook(): void
{
    if (PAYMENT_WEBHOOK_SECRET === '') throw new ApiError('Online payments are not configured.', 503);
    $raw = (string) file_get_contents('php://input');
    if (!hash_equals(hash_hmac('sha256', $raw, PAYMENT_WEBHOOK_SECRET), (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''))) throw new ApiError('Bad signature', 401);
    $d = json_decode($raw, true);
    if (!is_array($d)) throw new ApiError('Body is not JSON.');
    $ev = is_scalar($d['event_id'] ?? null) ? (string) $d['event_id'] : '';
    if (strlen($ev) < 1 || strlen($ev) > 100) throw new ApiError('event_id is required.');
    $provider = mb_substr(is_scalar($d['provider'] ?? null) ? (string) $d['provider'] : 'gateway', 0, 40);
    begin();
    if (one('SELECT 1 AS x FROM payment_events WHERE event_id = ?', [$ev])) { rollback(); send_json(['duplicate' => true]); }   // idempotent
    if (($d['status'] ?? null) !== 'succeeded') {
        run('INSERT INTO payment_events (event_id, provider, created_at) VALUES (?, ?, ?)', [$ev, $provider, now_utc()]);
        commit();
        send_json(['ok' => true, 'ignored' => true]);
    }
    $amount = to_id($d['amount'] ?? null);
    $bid = to_id($d['bill_id'] ?? null);
    if (!$amount || !$bid) { rollback(); throw new ApiError('amount (paisa) and bill_id must be positive integers.'); }
    $b = one_bill($bid);
    if (!$b) { rollback(); throw new ApiError('Unknown bill.', 404); }
    $err = add_payment($b, $amount, 'Gateway', $ev, 0, $ev, 'webhook');
    if ($err) {   // not recorded: the gateway sees the failure and can retry
        audit('payment_webhook_rejected', "bill $bid $amount: $err");
        commit();
        throw new ApiError($err, 409);
    }
    run('INSERT INTO payment_events (event_id, provider, created_at) VALUES (?, ?, ?)', [$ev, $provider, now_utc()]);
    notify_student($b['student_id'], 'Payment received', 'An online payment of ' . number_format($amount / 100, 2, '.', '') . " PKR was received for your {$b['period']} bill.");
    audit('payment_webhook', "bill {$b['id']}");
    commit();
    send_json(['ok' => true]);
}

function api_receipt(int $pid): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $p = one('SELECT * FROM payments WHERE id = ?', [$pid]);
    $b = $p ? one_bill((int) $p['bill_id']) : null;
    if (!$b || (role() === 'STUDENT' && $b['student_id'] !== my_sid())) throw new ApiError('Receipt not found.', 404);
    foreach (['id', 'bill_id', 'amount', 'demo'] as $k) $p[$k] = (int) $p[$k];
    $keep = array_intersect_key($b, array_flip(['id', 'period', 'full_name', 'roll_no', 'total', 'paid', 'balance']));
    send_json(['payment' => $p, 'bill' => $keep, 'currency' => 'PKR']);
}

/* ------------------------------------------------------------------ the student's own data */

function api_my_bills(): void
{
    need('STUDENT');
    $out = array_map('bill_view', q(bills_sql() . ' WHERE b.student_id = ? ORDER BY p.start_date DESC', [my_sid()]));
    foreach ($out as &$b) {
        $b['payments'] = array_map(function ($p) { $p['amount'] = (int) $p['amount']; $p['demo'] = (int) $p['demo']; return $p; },
            q("SELECT id, amount, method, reference, demo, created_at FROM payments WHERE bill_id = ? AND status = 'confirmed' ORDER BY id DESC", [$b['id']]));
        unset($b['email']);
        $b['demo_enabled'] = DEMO_PAYMENTS;
    }
    unset($b);
    send_json($out);
}

function api_my_attendance(): void
{
    need('STUDENT');
    $m = arg('month') ?: substr(today_pk(), 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) throw new ApiError('Month must look like 2026-11.', 400, ['month' => 'Use YYYY-MM.']);
    $first = "$m-01";
    $last = (new DateTime($first))->format('Y-m-t');
    $rows = q("SELECT date, meal, status, chargeable FROM meal_attendance WHERE student_id = ? AND date BETWEEN ? AND ?
               ORDER BY date DESC, CASE meal WHEN 'breakfast' THEN 1 WHEN 'lunch' THEN 2 ELSE 3 END", [my_sid(), $first, $last]);
    foreach ($rows as &$r) $r['chargeable'] = (int) $r['chargeable'];
    unset($r);
    send_json(['rows' => $rows, 'chargeable' => array_sum(array_column($rows, 'chargeable')), 'total' => count($rows)]);
}
