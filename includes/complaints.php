<?php // Course Term Project version 16122026
/*
 * Complaints with photo uploads (file type checked from the bytes), public notes (the student sees them)
 * and internal notes (staff only), plus in-app notifications.
 */

const CATS = ['Room cleanliness', 'Washroom cleanliness', 'Water supply', 'Electricity', 'Furniture / fixtures', 'Pest issue', 'Internet', 'Mess / food quality', 'Security concern', 'Other'];
const CMP_STATUS = ['Submitted', 'Acknowledged', 'In Progress', 'Waiting for Student', 'Resolved', 'Closed', 'Reopened'];
const URGENCY = ['Low', 'Normal', 'Urgent'];
const CONTACT = ['In-app', 'Email', 'Phone'];
const REOPEN_DAYS = 7;

const CMP_LIST = 'SELECT c.id, c.category, c.room, c.subject, c.urgency, c.status, c.created_at, c.resolved_at, u.full_name AS student, s.roll_no, a.full_name AS assignee
    FROM complaints c JOIN students s ON s.id = c.student_id JOIN users u ON u.id = s.user_id LEFT JOIN users a ON a.id = c.assigned_to';

function room_of(?int $sid): string
{
    $r = one('SELECT r.code FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.student_id = ? AND a.end_date IS NULL', [$sid]);
    return $r ? $r['code'] : '';
}

/** The uploaded files of one form field as a simple list (works for name="files[]" and name="files"). */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) return [];
    $out = [];
    if (is_array($f['name'])) {
        foreach ($f['name'] as $i => $name) $out[] = ['name' => $name, 'tmp' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    } else {
        $out[] = ['name' => $f['name'], 'tmp' => $f['tmp_name'], 'error' => $f['error'], 'size' => $f['size']];
    }
    return array_values(array_filter($out, fn($x) => $x['error'] !== UPLOAD_ERR_NO_FILE && $x['name'] !== ''));
}

function can_respond(int $cid): bool
{
    return one("SELECT 1 AS x FROM complaints WHERE id = ? AND status = 'Resolved' AND resolved_at >= ?", [$cid, now_utc('-' . REOPEN_DAYS . ' days')]) !== null;
}

function api_complaint_add(): void
{
    need('STUDENT');
    $sid = my_sid();
    $v = new V($_POST);
    $cat = $v->choice('category', null, true, CATS);
    $urg = $v->choice('urgency', null, true, URGENCY);
    $subject = $v->text('subject');
    $desc = $v->text('description');
    $pref = $v->choice('contact_pref', null, false, CONTACT) ?: 'In-app';
    $files = uploaded_files('files');
    if (count($files) > MAX_PHOTOS) $v->err('files', 'Attach at most ' . MAX_PHOTOS . ' photos.');
    $saved = [];
    foreach (array_slice($files, 0, MAX_PHOTOS) as $x) {
        $label = "'" . mb_substr(basename($x['name']), 0, 40) . "'";
        if (in_array($x['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $x['size'] > MAX_PHOTO_BYTES) { $v->err('files', "$label is larger than 2 MB."); continue; }
        if ($x['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($x['tmp'])) { $v->err('files', "$label could not be uploaded. Try again."); continue; }
        $bytes = file_get_contents($x['tmp']);
        $kind = image_kind($bytes);
        if (!$kind) { $v->err('files', "$label is not a real JPG, PNG or WebP image."); continue; }
        $saved[] = [$bytes, $kind[0], $kind[1]];
    }
    $v->done();
    $recent = one('SELECT COUNT(*) AS n FROM complaints WHERE student_id = ? AND created_at >= ?', [$sid, now_utc('-1 hour')]);
    if ((int) $recent['n'] >= 5) throw new ApiError('You have submitted 5 complaints in the last hour. Please wait before sending more.', 429);
    begin();
    run('INSERT INTO complaints (student_id, category, room, subject, description, urgency, contact_pref, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$sid, $cat, room_of($sid), $subject, $desc, $urg, $pref, now_utc()]);
    $cid = last_id();
    foreach ($saved as [$bytes, $mime, $ext]) {
        $name = bin2hex(random_bytes(16)) . $ext;            // random name, stored outside the public folders
        file_put_contents(UPLOAD_DIR . '/' . $name, $bytes);
        run('INSERT INTO complaint_attachments (complaint_id, stored_name, mime) VALUES (?, ?, ?)', [$cid, $name, $mime]);
    }
    run('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?, ?, ?, 1, ?, ?)',
        [$cid, 'Submitted', 'Complaint submitted', $_SESSION['username'], now_utc()]);
    foreach (q("SELECT id FROM users WHERE role = 'ADMIN'") as $a) notify((int) $a['id'], 'New complaint', "$cat complaint submitted.", 'Complaints');
    audit('complaint_add', (string) $cid);
    commit();
    send_json(['id' => $cid], 201);
}

function api_my_complaints(): void
{
    need('STUDENT');
    $sid = my_sid();
    send_json(['rows' => q(CMP_LIST . ' WHERE c.student_id = ? ORDER BY c.id DESC', [$sid]), 'room' => room_of($sid), 'categories' => CATS]);
}

function api_complaints(): void
{
    need('ADMIN', 'STAFF');
    $w = [];
    $p = [];
    foreach (['c.status' => 'status', 'c.category' => 'category'] as $col => $k) {
        if (arg($k) !== '') { $w[] = "$col = ?"; $p[] = arg($k); }
    }
    send_json(['rows' => q(CMP_LIST . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.id DESC', $p), 'categories' => CATS, 'statuses' => CMP_STATUS]);
}

/** The complaint, or null when it does not exist or belongs to another student (IDOR guard: answers 404). */
function owned_complaint(int $cid): ?array
{
    $r = one('SELECT * FROM complaints WHERE id = ?', [$cid]);
    if (!$r || (role() === 'STUDENT' && (int) $r['student_id'] !== my_sid())) return null;
    return $r;
}

function api_complaint_get(int $cid): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $c = owned_complaint($cid);
    if (!$c) throw new ApiError('Not found', 404);
    $hist = q('SELECT status, note, is_public AS public, actor, created_at FROM complaint_history WHERE complaint_id = ? ORDER BY id', [$cid]);
    foreach ($hist as &$h) $h['public'] = (int) $h['public'];
    unset($h);
    if (role() === 'STUDENT') {        // internal notes never leave the server
        $hist = array_values(array_map(function ($h) { unset($h['public']); return $h; }, array_filter($hist, fn($h) => $h['public'])));
    }
    $c['history'] = $hist;
    $c['attachments'] = q('SELECT id FROM complaint_attachments WHERE complaint_id = ?', [$cid]);
    $c['can_respond'] = can_respond($cid);
    if (role() !== 'STUDENT') $c['assignees'] = q("SELECT id, full_name FROM users WHERE role IN ('STAFF', 'ADMIN') AND status = 'active'");
    send_json($c);
}

function api_complaint_file(int $cid, int $aid): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $a = one('SELECT * FROM complaint_attachments WHERE id = ? AND complaint_id = ?', [$aid, $cid]);
    if (!$a || !owned_complaint($cid)) throw new ApiError('Not found', 404);
    send_file_safely(UPLOAD_DIR . '/' . basename($a['stored_name']), $a['mime']);
}

function api_complaint_update(int $cid): void
{
    need('ADMIN', 'STAFF');
    $d = body();
    $c = one('SELECT * FROM complaints WHERE id = ?', [$cid]);
    if (!$c) throw new ApiError('Complaint not found.', 404);
    $v = new V($d);
    $st = is_string($d['status'] ?? null) && $d['status'] !== '' ? $d['status'] : $c['status'];
    if (!in_array($st, CMP_STATUS, true) || ($st === 'Reopened' && $c['status'] !== 'Reopened')) $v->err('status', 'Choose a valid status.');
    $pub = $v->text('public_note', 'long_note', false);
    $internal = $v->text('internal_note', 'long_note', false);
    if (in_array($st, ['Resolved', 'Waiting for Student'], true) && $st !== $c['status'] && !$pub) $v->err('public_note', 'Tell the student what was done (visible to the student).');
    $assignee = $c['assigned_to'];
    if (array_key_exists('assigned_to', $d)) {
        $raw = $d['assigned_to'];
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            $assignee = null;                 // "Unassigned" (an empty choice is stored as NULL, never as '')
        } else {
            $assignee = to_id($raw) ?? -1;
            if (!one("SELECT 1 AS x FROM users WHERE id = ? AND role IN ('STAFF', 'ADMIN') AND status = 'active'", [$assignee])) $v->err('assigned_to', 'Choose an active staff member.');
        }
    }
    $v->done();
    $resolvedAt = ($st === 'Resolved' && $c['status'] !== 'Resolved') ? now_utc() : $c['resolved_at'];
    begin();
    run('UPDATE complaints SET status = ?, assigned_to = ?, resolved_at = ? WHERE id = ?', [$st, $assignee, $resolvedAt, $cid]);
    $changed = $st !== $c['status'] || $pub;
    if ($changed) {
        run('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?, ?, ?, 1, ?, ?)',
            [$cid, $st, $pub ?: "Status changed to $st", $_SESSION['username'], now_utc()]);
    }
    if ($internal) {
        run('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?, ?, ?, 0, ?, ?)',
            [$cid, $st, $internal, $_SESSION['username'], now_utc()]);
    }
    if ($changed) notify_student((int) $c['student_id'], 'Complaint update', "Your complaint #$cid is now: $st. Sign in to view details.", 'Complaints');
    audit('complaint_update', "$cid -> $st");
    commit();
    send_json(['ok' => true]);
}

function api_complaint_respond(int $cid): void
{
    need('STUDENT');
    $c = owned_complaint($cid);
    $act = body()['action'] ?? null;
    if (!$c) throw new ApiError('Complaint not found.', 404);
    if (!in_array($act, ['confirm', 'reopen'], true) || !can_respond($cid)) {
        throw new ApiError('You can respond only to a resolved complaint within ' . REOPEN_DAYS . ' days.', 409);
    }
    $st = $act === 'confirm' ? 'Closed' : 'Reopened';
    run('UPDATE complaints SET status = ? WHERE id = ?', [$st, $cid]);
    run('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?, ?, ?, 1, ?, ?)',
        [$cid, $st, $act === 'confirm' ? 'Student confirmed resolution' : 'Student reopened the complaint', $_SESSION['username'], now_utc()]);
    audit('complaint_' . $act, (string) $cid);
    send_json(['status' => $st]);
}

function api_complaint_stats(): void
{
    need('ADMIN', 'STAFF');
    $open = one("SELECT COUNT(*) AS v FROM complaints WHERE status NOT IN ('Resolved', 'Closed')");
    $urgent = one("SELECT COUNT(*) AS v FROM complaints WHERE urgency = 'Urgent' AND status NOT IN ('Resolved', 'Closed')");
    $hours = [];   // average time to resolve, worked out in PHP so it is the same on every database
    foreach (q('SELECT created_at, resolved_at FROM complaints WHERE resolved_at IS NOT NULL') as $r) {
        $hours[] = (strtotime($r['resolved_at'] . ' UTC') - strtotime($r['created_at'] . ' UTC')) / 3600;
    }
    $cats = q('SELECT category, COUNT(*) AS n FROM complaints GROUP BY category ORDER BY n DESC');
    foreach ($cats as &$x) $x['n'] = (int) $x['n'];
    unset($x);
    send_json(['open' => (int) $open['v'], 'urgent' => (int) $urgent['v'],
               'avg_hours' => $hours ? round(array_sum($hours) / count($hours), 1) : 0, 'by_category' => $cats]);
}

function api_notifications(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $rows = q('SELECT id, title, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30', [uid()]);
    foreach ($rows as &$r) $r['is_read'] = (int) $r['is_read'];
    unset($r);
    send_json(['rows' => $rows, 'unread' => count(array_filter($rows, fn($r) => !$r['is_read']))]);
}

function api_notifications_read(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    run('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [uid()]);
    send_json(['ok' => true]);
}
