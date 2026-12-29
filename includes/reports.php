<?php // Course Term Project version 16122026
/*
 * 12 database reports (view on screen or export as CSV) and the dashboard charts (analytics).
 * Revenue and dues count REAL payments only; demo payments are shown separately.
 */

const REPORT_CAP = 5000;
const FILTER_LABELS = ['date_from' => 'From date', 'date_to' => 'To date', 'period_id' => 'Billing period', 'meal' => 'Meal', 'status' => 'Status',
    'q' => 'Student / roll no.', 'building' => 'Building', 'room_type' => 'Room type', 'category' => 'Category'];
const REPORTS = [   // key => [title, staff allowed, filters]
    'students'       => ['Student directory / admissions', true, ['q', 'status', 'date_from', 'date_to']],
    'rooms'          => ['Room inventory and occupancy', true, ['building', 'room_type', 'status']],
    'available_beds' => ['Available beds', true, ['building', 'room_type']],
    'attendance'     => ['Mess attendance', true, ['date_from', 'date_to', 'meal', 'q']],
    'consumption'    => ['Student-wise mess consumption', true, ['date_from', 'date_to', 'q']],
    'billing'        => ['Mess billing by period', true, ['period_id', 'q']],
    'payments'       => ['Payments received', true, ['date_from', 'date_to', 'q']],
    'dues'           => ['Outstanding / overdue mess dues', true, ['period_id', 'status', 'q']],
    'revenue'        => ['Mess revenue collection summary', false, ['date_from', 'date_to']],
    'complaints'     => ['Complaint status and resolution', true, ['category', 'status', 'date_from', 'date_to']],
    'staff_activity' => ['Staff activity', false, ['date_from', 'date_to']],
    'audit'          => ['Audit log', false, ['date_from', 'date_to', 'q']],
];
const ROOM_OF_STUDENT = '(SELECT r.code FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.student_id = s.id AND a.end_date IS NULL)';
const REPORT_BILL_SQL = 'SELECT p.name, p.due_date, s.roll_no, u.full_name, ' . ROOM_OF_STUDENT . ', b.units_b, b.units_l, b.units_d, b.meals_total,
    (SELECT COALESCE(SUM(amount), 0) FROM bill_adjustments WHERE bill_id = b.id),
    (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = b.id AND status = \'confirmed\' AND demo = 0),
    (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = b.id AND status = \'confirmed\' AND demo = 1)
    FROM student_bills b JOIN billing_periods p ON p.id = b.period_id JOIN students s ON s.id = b.student_id JOIN users u ON u.id = s.user_id';

/** Rows as plain lists (column order), for report tables. */
function qrows(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_NUM);
}

function rs($paisa): string { return number_format(((int) $paisa) / 100, 2, '.', ''); }

function with_where(string $base, array $conds): string
{
    return $base . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '');
}

/** Date filters. $datetime = true for DATETIME columns (created_at, ts), false for DATE columns. */
function date_filters(string $col, array &$c, array &$p, bool $datetime): void
{
    if (arg('date_from') !== '') { $c[] = "$col >= ?"; $p[] = arg('date_from') . ($datetime ? ' 00:00:00' : ''); }
    if (arg('date_to') !== '') { $c[] = "$col <= ?"; $p[] = arg('date_to') . ($datetime ? ' 23:59:59' : ''); }
}

function who_filter(array &$c, array &$p): void
{
    if (arg('q') !== '') { $c[] = '(LOWER(u.full_name) LIKE LOWER(?) OR LOWER(s.roll_no) LIKE LOWER(?))'; $p[] = '%' . arg('q') . '%'; $p[] = '%' . arg('q') . '%'; }
}

/** Returns [column titles, rows]. */
function build_report(string $key): array
{
    $c = [];
    $p = [];
    $adm = role() === 'ADMIN';
    switch ($key) {
        case 'students':
            who_filter($c, $p);
            date_filters('s.admission_date', $c, $p, false);
            if (arg('status') !== '') { $c[] = 'u.status = ?'; $p[] = arg('status'); }
            $cols = array_merge(['Student ID', 'Roll Number', 'Name', 'Username'], $adm ? ['Email', 'Contact', 'Gender'] : [], ['Room', 'Admission Date', 'Status']);
            $sel = 's.id, s.roll_no, u.full_name, u.username, ' . ($adm ? 'u.email, s.phone, s.gender, ' : '') . ROOM_OF_STUDENT . ', s.admission_date, u.status';
            return [$cols, qrows(with_where("SELECT $sel FROM students s JOIN users u ON u.id = s.user_id", $c) . ' ORDER BY s.roll_no', $p)];

        case 'rooms':
        case 'available_beds':
            $out = [];
            foreach (q(ROOMS_SQL . ' ORDER BY r.code') as $r) {
                $r = room_row($r);
                $free = (int) $r['capacity'] - $r['occupied'];
                if ((arg('building') !== '' && $r['building'] !== arg('building')) || (arg('room_type') !== '' && $r['type'] !== arg('room_type'))) continue;
                if ($key === 'rooms' && arg('status') !== '' && $r['status'] !== arg('status')) continue;
                if ($key === 'available_beds' && ($free <= 0 || (int) $r['maintenance'])) continue;
                $out[] = [$r['code'], $r['building'], $r['floor'] === null ? null : (int) $r['floor'], $r['type'], (int) $r['capacity'], $r['occupied'], $free, $r['status']];
            }
            return [['Room', 'Building', 'Floor', 'Type', 'Capacity', 'Occupied Beds', 'Available Beds', 'Status'], $out];

        case 'attendance':
            who_filter($c, $p);
            date_filters('m.date', $c, $p, false);
            if (arg('meal') !== '') { $c[] = 'm.meal = ?'; $p[] = arg('meal'); }
            return [['Date', 'Meal', 'Roll Number', 'Name', 'Status', 'Chargeable'],
                qrows(with_where("SELECT m.date, m.meal, s.roll_no, u.full_name, m.status, CASE m.chargeable WHEN 1 THEN 'Yes' ELSE 'No' END
                    FROM meal_attendance m JOIN students s ON s.id = m.student_id JOIN users u ON u.id = s.user_id", $c) . ' ORDER BY m.date DESC, s.roll_no LIMIT ' . REPORT_CAP, $p)];

        case 'consumption':
            who_filter($c, $p);
            date_filters('m.date', $c, $p, false);
            $rows = qrows(with_where("SELECT s.roll_no, u.full_name,
                    SUM(CASE WHEN m.meal = 'breakfast' AND m.chargeable = 1 THEN 1 ELSE 0 END),
                    SUM(CASE WHEN m.meal = 'lunch' AND m.chargeable = 1 THEN 1 ELSE 0 END),
                    SUM(CASE WHEN m.meal = 'dinner' AND m.chargeable = 1 THEN 1 ELSE 0 END),
                    SUM(m.chargeable), COUNT(*)
                  FROM meal_attendance m JOIN students s ON s.id = m.student_id JOIN users u ON u.id = s.user_id", $c)
                . ' GROUP BY s.id, s.roll_no, u.full_name ORDER BY s.roll_no', $p);
            $rows = array_map(fn($r) => [$r[0], $r[1], (int) $r[2], (int) $r[3], (int) $r[4], (int) $r[5], (int) $r[6],
                                         $r[6] ? round(100 * $r[5] / $r[6], 1) : 0], $rows);
            return [['Roll Number', 'Name', 'Breakfast', 'Lunch', 'Dinner', 'Total Chargeable Meals', 'Entries Marked', 'Present %'], $rows];

        case 'billing':
        case 'dues':
            who_filter($c, $p);
            if (arg('period_id') !== '') { $c[] = 'p.id = ?'; $p[] = (int) arg('period_id'); }
            $today = today_pk();
            $out = [];
            foreach (qrows(with_where(REPORT_BILL_SQL, $c) . ' ORDER BY p.start_date DESC, u.full_name', $p) as $r) {
                $total = (int) $r[8] + (int) $r[9];
                $bal = $total - (int) $r[10];
                $st = $bal <= 0 ? 'paid' : ($r[1] < $today ? 'overdue' : 'due');
                if ($key === 'billing') $out[] = [$r[0], $r[2], $r[3], $r[4], (int) $r[5], (int) $r[6], (int) $r[7], rs($r[8]), rs($r[9]), rs($total)];
                elseif ($bal > 0 && (arg('status') === '' || arg('status') === $st)) $out[] = [$r[2], $r[3], $r[4], $r[0], $r[1], rs($total), rs($r[10]), rs($r[11]), rs($bal), $st];
            }
            return [$key === 'billing'
                ? ['Period', 'Roll Number', 'Name', 'Room', 'Breakfast Units', 'Lunch Units', 'Dinner Units', 'Meal Charges (PKR)', 'Adjustments (PKR)', 'Bill Total (PKR)']
                : ['Roll Number', 'Name', 'Room', 'Period', 'Due Date', 'Bill Total (PKR)', 'Paid - Real (PKR)', 'Demo Payments (PKR)', 'Balance Due (PKR)', 'Status'], $out];

        case 'payments':
            who_filter($c, $p);
            date_filters('pm.created_at', $c, $p, true);
            $c[] = "pm.status = 'confirmed'";
            $rows = qrows(with_where('SELECT pm.created_at, s.roll_no, u.full_name, p.name, pm.amount, pm.method, pm.reference, pm.demo, pm.actor FROM payments pm
                JOIN student_bills b ON b.id = pm.bill_id JOIN billing_periods p ON p.id = b.period_id JOIN students s ON s.id = b.student_id JOIN users u ON u.id = s.user_id', $c)
                . ' ORDER BY pm.id DESC LIMIT ' . REPORT_CAP, $p);
            return [['Date (UTC)', 'Roll Number', 'Name', 'Period', 'Amount (PKR)', 'Method', 'Reference', 'Type', 'Recorded By'],
                array_map(fn($r) => [$r[0], $r[1], $r[2], $r[3], rs($r[4]), $r[5], $r[6], (int) $r[7] ? 'DEMO' : 'Real', $r[8]], $rows)];

        case 'revenue':
            date_filters('created_at', $c, $p, true);
            array_push($c, "status = 'confirmed'", 'demo = 0');
            $ym = sql_month('created_at');
            $rows = qrows(with_where("SELECT $ym AS month, COUNT(*), SUM(amount) FROM payments", $c) . " GROUP BY $ym ORDER BY 1", $p);
            return [['Month', 'Payments', 'Mess Revenue Received (PKR)'], array_map(fn($r) => [$r[0], (int) $r[1], rs($r[2])], $rows)];

        case 'complaints':
            date_filters('c.created_at', $c, $p, true);
            foreach (['category' => 'c.category', 'status' => 'c.status'] as $k => $col) {
                if (arg($k) !== '') { $c[] = "$col = ?"; $p[] = arg($k); }
            }
            $rows = qrows(with_where('SELECT c.id, c.category, c.urgency, c.status, s.roll_no, c.created_at, c.resolved_at FROM complaints c JOIN students s ON s.id = c.student_id', $c) . ' ORDER BY c.id DESC', $p);
            return [['ID', 'Category', 'Urgency', 'Status', 'Roll Number', 'Created (UTC)', 'Resolved (UTC)', 'Resolution Hours'],
                array_map(fn($r) => [...$r, $r[6] === null ? null : round((strtotime($r[6] . ' UTC') - strtotime($r[5] . ' UTC')) / 3600, 1)], $rows)];

        case 'staff_activity':
            date_filters('l.ts', $c, $p, true);
            $c[] = "u.role IN ('ADMIN', 'STAFF')";
            $rows = qrows(with_where('SELECT l.actor, u.role, l.action, COUNT(*), MAX(l.ts) FROM audit_logs l JOIN users u ON u.username = l.actor', $c)
                . ' GROUP BY l.actor, u.role, l.action ORDER BY l.actor, l.action', $p);
            return [['Username', 'Role', 'Action', 'Count', 'Last Activity (UTC)'], array_map(fn($r) => [$r[0], $r[1], $r[2], (int) $r[3], $r[4]], $rows)];

        default:   // audit
            date_filters('ts', $c, $p, true);
            if (arg('q') !== '') { $c[] = '(LOWER(actor) LIKE LOWER(?) OR LOWER(action) LIKE LOWER(?))'; $p[] = '%' . arg('q') . '%'; $p[] = '%' . arg('q') . '%'; }
            return [['Time (UTC)', 'Actor', 'Action', 'Target'], qrows(with_where('SELECT ts, actor, action, target FROM audit_logs', $c) . ' ORDER BY id DESC LIMIT ' . REPORT_CAP, $p)];
    }
}

/** Server-side validation of report filters (dates, ids, choices, text length). */
function check_report_filters(): void
{
    $v = new V($_GET);
    $d1 = $v->date('date_from', null, false, false, null, 'From date');
    $d2 = $v->date('date_to', null, false, false, null, 'To date');
    if ($d1 && $d2 && $d2 < $d1) $v->err('date_to', "'To' date must be on or after the 'From' date.");
    if (arg('period_id') !== '' && !ctype_digit(arg('period_id'))) $v->err('period_id', 'Choose a billing period from the list.');
    if (arg('meal') !== '' && !in_array(arg('meal'), MEALS, true)) $v->err('meal', 'Choose a meal from the list.');
    foreach (['q', 'building', 'room_type', 'category', 'status'] as $k) {
        if (mb_strlen(arg($k)) > 100) $v->err($k, 'Too long (max 100 characters).');
    }
    $v->done();
}

function report_allowed(string $key): bool
{
    return isset(REPORTS[$key]) && (role() === 'ADMIN' || REPORTS[$key][1]);
}

function api_reports(): void
{
    need('ADMIN', 'STAFF');
    $list = [];
    foreach (REPORTS as $k => [$title, , $filters]) {
        if (report_allowed($k)) $list[] = ['key' => $k, 'title' => $title, 'filters' => array_map(fn($f) => ['name' => $f, 'label' => FILTER_LABELS[$f]], $filters)];
    }
    send_json(['reports' => $list, 'periods' => q('SELECT id, name FROM billing_periods ORDER BY start_date DESC')]);
}

function api_report(string $key, bool $csv): void
{
    need('ADMIN', 'STAFF');
    if (!report_allowed($key)) throw new ApiError('Not available for your role', isset(REPORTS[$key]) ? 403 : 404);
    check_report_filters();
    [$cols, $data] = build_report($key);
    if ($csv) {
        audit('export_report', "$key (" . count($data) . ' rows)');
        send_csv("{$key}_report_" . today_pk() . '.csv', $cols, array_slice($data, 0, REPORT_CAP));
    }
    send_json(['title' => REPORTS[$key][0], 'columns' => $cols, 'rows' => array_slice($data, 0, REPORT_CAP), 'count' => count($data), 'truncated' => count($data) > REPORT_CAP]);
}

function api_analytics(): void
{
    need('ADMIN', 'STAFF');
    check_report_filters();
    $d1 = arg('date_from') ?: '1970-01-01';
    $d2 = arg('date_to') ?: '9999-12-31';
    $t1 = "$d1 00:00:00";
    $t2 = "$d2 23:59:59";
    $adm = role() === 'ADMIN';
    $out = ['collections' => null, 'revenue_total' => null, 'outstanding' => null];
    if ($adm) {
        $ym = sql_month('created_at');
        $out['collections'] = array_map(fn($r) => ['label' => $r[0], 'value' => (int) $r[1] / 100],
            qrows("SELECT $ym, SUM(amount) FROM payments WHERE status = 'confirmed' AND demo = 0 AND created_at BETWEEN ? AND ?
                   GROUP BY $ym ORDER BY 1", [$t1, $t2]));
        $sum = one("SELECT COALESCE(SUM(amount), 0) AS v FROM payments WHERE status = 'confirmed' AND demo = 0 AND created_at BETWEEN ? AND ?", [$t1, $t2]);
        $out['revenue_total'] = (int) $sum['v'] / 100;
        $owed = 0;
        foreach (qrows(REPORT_BILL_SQL) as $r) $owed += max((int) $r[8] + (int) $r[9] - (int) $r[10], 0);
        $out['outstanding'] = $owed / 100;
    }
    $out['occupancy'] = array_map(fn($r) => ['label' => $r[0], 'value' => (int) $r[1]],
        qrows('SELECT r.type, COUNT(*) FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.end_date IS NULL GROUP BY r.type'));
    $out['daily_meals'] = array_reverse(array_map(fn($r) => ['label' => substr($r[0], 5), 'value' => (int) $r[1]],
        qrows('SELECT date, COUNT(*) FROM meal_attendance WHERE chargeable = 1 AND date BETWEEN ? AND ? GROUP BY date ORDER BY date DESC LIMIT 14', [$d1, $d2])));
    $out['complaint_status'] = array_map(fn($r) => ['label' => $r[0], 'value' => (int) $r[1]],
        qrows('SELECT status, COUNT(*) FROM complaints WHERE created_at BETWEEN ? AND ? GROUP BY status', [$t1, $t2]));
    $out['meals_today'] = (int) one('SELECT COUNT(*) AS n FROM meal_attendance WHERE date = ? AND chargeable = 1', [today_pk()])['n'];
    send_json($out);
}
