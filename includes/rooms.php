<?php // Course Term Project version 16122026
/*
 * Rooms (list, add, edit, delete, detail, assign a student) and the student lifecycle
 * (list with search + paging, CSV export, add, CSV import, edit, check-out, re-send activation link).
 */

const ROOMS_SQL = 'SELECT r.*, (SELECT COUNT(*) FROM room_assignments a WHERE a.room_id = r.id AND a.end_date IS NULL) AS occupied FROM rooms r';

/** Status is always computed from the data, never typed by a user. */
function room_status(array $r): string
{
    if ((int) $r['maintenance']) return 'Maintenance';
    if ((int) $r['occupied'] >= (int) $r['capacity']) return 'Full';
    return (int) $r['occupied'] ? 'Partially Occupied' : 'Available';
}

function room_row(array $r): array
{
    $r['occupied'] = (int) $r['occupied'];
    $r['available'] = max((int) $r['capacity'] - $r['occupied'], 0);
    $r['status'] = room_status($r);
    return $r;
}

/** Validated room data, shared by add and edit. */
function room_fields(array $d, ?string $currentCode = null): array
{
    $v = new V($d);
    $out = [
        'code'     => ($currentCode === null || array_key_exists('code', $d)) ? $v->text('code', 'room_code', true, true) : $currentCode,
        'building' => $v->text('building', null, false) ?: null,
        'floor'    => $v->integer('floor', null, false),
        'type'     => $v->choice('type', 'room_type', false),
        'capacity' => $v->integer('capacity'),
        'notes'    => $v->text('notes', null, false) ?: null,
    ];
    $v->done();
    return $out;
}

function api_rooms(): void
{
    need('ADMIN', 'STAFF');
    send_json(array_map('room_row', q(ROOMS_SQL . ' ORDER BY r.code')));
}

function api_room_add(): void
{
    need('ADMIN');
    $f = room_fields(body());
    try {
        run('INSERT INTO rooms (code, building, floor, type, capacity, notes) VALUES (?, ?, ?, ?, ?, ?)',
            [$f['code'], $f['building'], $f['floor'], $f['type'], $f['capacity'], $f['notes']]);
    } catch (PDOException $e) {
        throw new ApiError('A room with this code already exists.', 409, ['code' => 'This room code is already used.']);
    }
    audit('room_add', $f['code']);
    send_json(['ok' => true], 201);
}

/** Puts a student in a room. The caller holds the transaction. Returns an error message or null. History is kept. */
function assign_core(int $sid, int $rid): ?string
{
    $s = one('SELECT u.status FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$sid]);
    if (!$s) return 'Student not found.';
    if (in_array($s['status'], ['checked_out', 'inactive'], true)) return 'This student is checked out. Re-admit them before assigning a room.';
    $r = one(ROOMS_SQL . ' WHERE r.id = ?', [$rid]);
    if (!$r || (int) $r['maintenance']) return 'Room not found or under maintenance.';
    if (one('SELECT 1 AS x FROM room_assignments WHERE student_id = ? AND room_id = ? AND end_date IS NULL', [$sid, $rid])) return 'Student is already in this room.';
    if ((int) $r['occupied'] >= (int) $r['capacity']) return 'Room is full.';
    run('UPDATE room_assignments SET end_date = ? WHERE student_id = ? AND end_date IS NULL', [today_pk(), $sid]);
    run('INSERT INTO room_assignments (student_id, room_id, start_date) VALUES (?, ?, ?)', [$sid, $rid, today_pk()]);
    audit('room_assign', "student $sid -> room {$r['code']}");
    return null;
}

function api_room_assign(int $rid): void
{
    need('ADMIN', 'STAFF');
    $sid = to_id(body()['student_id'] ?? null);
    if (!$sid) throw new ApiError('Choose a student.', 400, ['student_id' => 'Choose a student.']);
    if (!one('SELECT 1 AS x FROM students WHERE id = ?', [$sid])) throw new ApiError('Student not found.', 404);
    begin();
    $err = assign_core($sid, $rid);
    if ($err) { rollback(); throw new ApiError($err, 409, ['room' => $err]); }
    commit();
    send_json(['ok' => true]);
}

function api_room_detail(int $rid): void
{
    need('ADMIN', 'STAFF');
    $r = one(ROOMS_SQL . ' WHERE r.id = ?', [$rid]);
    if (!$r) throw new ApiError('Room not found.', 404);
    $r = room_row($r);
    $r['history'] = q('SELECT a.start_date, a.end_date, u.full_name, s.roll_no FROM room_assignments a JOIN students s ON s.id = a.student_id
                       JOIN users u ON u.id = s.user_id WHERE a.room_id = ? ORDER BY a.id DESC', [$rid]);
    send_json($r);
}

function api_room_edit(int $rid): void
{
    need('ADMIN');
    $d = body();
    $r = one(ROOMS_SQL . ' WHERE r.id = ?', [$rid]);
    if (!$r) throw new ApiError('Room not found.', 404);
    $f = room_fields($d, $r['code']);
    $occ = (int) $r['occupied'];
    if ($f['capacity'] < $occ) throw new ApiError("Capacity cannot be below current occupancy ($occ).", 409, ['capacity' => "At least $occ (current occupants)."]);
    $maint = in_array($d['maintenance'] ?? null, [true, 1, '1', 'true', 'on'], true) ? 1 : 0;
    if ($maint && $occ && !(int) $r['maintenance']) {
        throw new ApiError('Move the occupants to another room before marking this room under maintenance.', 409, ['maintenance' => 'Room still has occupants.']);
    }
    try {
        run('UPDATE rooms SET code = ?, building = ?, floor = ?, type = ?, capacity = ?, maintenance = ?, notes = ? WHERE id = ?',
            [$f['code'], $f['building'], $f['floor'], $f['type'], $f['capacity'], $maint, $f['notes'], $rid]);
    } catch (PDOException $e) {
        throw new ApiError('A room with this code already exists.', 409, ['code' => 'This room code is already used.']);
    }
    audit('room_edit', $r['code']);
    send_json(['ok' => true]);
}

function api_room_delete(int $rid): void
{
    need('ADMIN');
    $r = one('SELECT code FROM rooms WHERE id = ?', [$rid]);
    if (!$r) throw new ApiError('Room not found.', 404);
    if (one('SELECT 1 AS x FROM room_assignments WHERE room_id = ? LIMIT 1', [$rid])) {
        throw new ApiError('This room has occupants or allocation history. Mark it as under maintenance instead.', 409);
    }
    run('DELETE FROM rooms WHERE id = ?', [$rid]);
    audit('room_delete', $r['code']);
    send_json(['ok' => true]);
}

/* ------------------------------------------------------------------ students */

const STUDENTS_SQL = "SELECT s.id, s.roll_no, u.full_name, u.username, u.email, s.phone, s.gender, s.admission_date, u.status,
    (SELECT r.code FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.student_id = s.id AND a.end_date IS NULL) AS room,
    (SELECT CASE WHEN p.photo_name IS NULL THEN 0 ELSE 1 END FROM student_profiles p WHERE p.student_id = s.id) AS has_photo
    FROM students s JOIN users u ON u.id = s.user_id";

/** Search + status filter from the query string. Returns [sql, params]. */
function students_filtered(): array
{
    $w = [];
    $p = [];
    $v = new V($_GET);
    $s = $v->text('q', 'search', false);
    $v->done();
    if ($s) {
        $w[] = '(LOWER(u.full_name) LIKE LOWER(?) OR LOWER(s.roll_no) LIKE LOWER(?) OR LOWER(u.username) LIKE LOWER(?))';
        array_push($p, "%$s%", "%$s%", "%$s%");
    }
    $st = arg('status');
    if ($st !== '') {
        if (!in_array($st, ['active', 'invited', 'checked_out', 'inactive'], true)) throw new ApiError('Unknown status filter.');
        $w[] = 'u.status = ?';
        $p[] = $st;
    }
    return [STUDENTS_SQL . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY s.roll_no', $p];
}

function api_students(): void
{
    need('ADMIN', 'STAFF');
    [$sql, $p] = students_filtered();
    $rows = q($sql, $p);
    if (role() === 'STAFF') {           // staff see limited fields only
        foreach ($rows as &$r) unset($r['phone'], $r['email']);
        unset($r);
    }
    $n = int_arg('per_page', 10, 1, 500);
    $page = int_arg('page', 1, 1, 1000000);
    $pages = max(1, (int) ceil(count($rows) / $n));
    $page = min($page, $pages);
    send_json(['rows' => array_slice($rows, ($page - 1) * $n, $n), 'total' => count($rows), 'page' => $page, 'pages' => $pages]);
}

function api_students_csv(): void
{
    need('ADMIN');
    [$sql, $p] = students_filtered();
    $cols = ['roll_no', 'full_name', 'username', 'email', 'phone', 'gender', 'room', 'admission_date', 'status'];
    $rows = array_map(fn($r) => array_map(fn($c) => $r[$c], $cols), q($sql, $p));
    audit('export_students_csv');
    send_csv('students_' . today_pk() . '.csv', ['Roll Number', 'Name', 'Username', 'Email', 'Contact', 'Gender', 'Room', 'Admission Date', 'Status'], $rows);
}

function student_fields(array $d, bool $new = true): array
{
    $v = new V($d);
    $f = ['full_name' => $v->text('full_name'), 'email' => $v->email(), 'phone' => $v->phone() ?: null, 'gender' => $v->choice('gender', null, false)];
    if ($new) {
        $f['roll_no'] = $v->text('roll_no', null, true, true);
        $f['username'] = $v->text('username');
        $f['admission_date'] = $v->date('admission_date', null, false) ?: today_pk();
    }
    return [$v, $f];
}

/** Returns [student_id, null] or [null, [field => message]]. */
function create_student(array $d): array
{
    [$v, $f] = student_fields($d);
    if ($v->errors) return [null, $v->errors];
    $errs = [];
    if (one('SELECT 1 AS x FROM users WHERE username = ?', [$f['username']])) $errs['username'] = 'This username is taken.';
    if (one('SELECT 1 AS x FROM users WHERE email = ?', [$f['email']])) $errs['email'] = 'This email is already registered.';
    if (one('SELECT 1 AS x FROM students WHERE roll_no = ?', [$f['roll_no']])) $errs['roll_no'] = 'This roll number already exists.';
    if ($errs) return [null, $errs];
    run("INSERT INTO users (username, email, pw_hash, role, full_name, status, must_change, created_at) VALUES (?, ?, ?, 'STUDENT', ?, 'invited', 1, ?)",
        [$f['username'], $f['email'], password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $f['full_name'], now_utc()]);
    $uid = last_id();
    run('INSERT INTO students (user_id, roll_no, phone, gender, admission_date) VALUES (?, ?, ?, ?, ?)',
        [$uid, $f['roll_no'], $f['phone'], $f['gender'], $f['admission_date']]);
    return [last_id(), null];
}

function api_student_add(): void
{
    need('ADMIN');
    $d = body();
    begin();
    [$sid, $errs] = create_student($d);
    if ($errs) {
        rollback();
        $dup = false;
        foreach ($errs as $m) if (strpos($m, 'taken') !== false || strpos($m, 'already') !== false) $dup = true;
        throw new ApiError(count($errs) === 1 ? reset($errs) : 'Please correct ' . count($errs) . ' fields.', $dup ? 409 : 400, $errs);
    }
    if (!empty($d['room_id'])) {
        $rid = to_id($d['room_id']);
        if (!$rid) { rollback(); throw new ApiError('Choose a valid room.', 400, ['room_id' => 'Choose a valid room.']); }
        $err = assign_core($sid, $rid);
        if ($err) { rollback(); throw new ApiError($err, 409, ['room_id' => $err]); }
    }
    $u = one('SELECT u.* FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$sid]);
    [$raw, $exp] = token_for((int) $u['id'], 24);
    [$status, $dev] = mail_link($u, $raw, $exp);
    audit('student_add', strtoupper((string) ($d['roll_no'] ?? '')));
    commit();
    send_json(['id' => $sid, 'email_status' => $status, 'dev_preview_link' => $dev], 201);
}

function api_student_import(): void
{
    need('ADMIN');
    $csv = body()['csv'] ?? '';
    $text = is_string($csv) ? preg_replace('/^\xEF\xBB\xBF/', '', $csv) : '';
    if (trim($text) === '') throw new ApiError('The CSV file is empty.');
    if (strlen($text) > 1000000) throw new ApiError('The CSV file is too large (max 1 MB).');
    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $text);
    rewind($fh);
    $head = fgetcsv($fh, 0, ',', '"', '');
    $head = $head ? array_map(fn($c) => trim((string) $c), $head) : [];
    if (array_diff(['full_name', 'roll_no', 'username', 'email'], $head)) {
        throw new ApiError('The CSV must have the columns: full_name, roll_no, username, email (optional: phone, gender, admission_date).');
    }
    $ok = 0;
    $errors = [];
    $i = 1;
    begin();
    while (($cells = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $i++;
        if ($cells === [null]) continue;                       // blank line
        if ($i > 2001) { $errors[] = ['row' => $i, 'error' => 'Stopped: max 2,000 rows per import.']; break; }
        $row = [];
        foreach ($head as $k => $name) $row[$name] = $cells[$k] ?? '';
        db()->exec('SAVEPOINT sp_row');                         // one bad row does not undo the good ones
        [$sid, $errs] = create_student($row);
        if ($errs) {
            db()->exec('ROLLBACK TO SAVEPOINT sp_row');
            $parts = [];
            foreach ($errs as $k => $m) $parts[] = "$k: $m";
            $errors[] = ['row' => $i, 'error' => implode('; ', $parts)];
        } else {
            db()->exec('RELEASE SAVEPOINT sp_row');
            $ok++;
        }
    }
    fclose($fh);
    audit('student_import', "$ok ok, " . count($errors) . ' rejected');
    commit();
    send_json(['imported' => $ok, 'errors' => $errors]);
}

function api_student_edit(int $sid): void
{
    need('ADMIN');
    $s = one('SELECT user_id FROM students WHERE id = ?', [$sid]);
    if (!$s) throw new ApiError('Student not found.', 404);
    [$v, $f] = student_fields(body(), false);
    $v->done();
    if (one('SELECT 1 AS x FROM users WHERE email = ? AND id <> ?', [$f['email'], $s['user_id']])) {
        throw new ApiError('Email already in use.', 409, ['email' => 'This email belongs to another account.']);
    }
    run('UPDATE users SET full_name = ?, email = ? WHERE id = ?', [$f['full_name'], $f['email'], $s['user_id']]);
    run('UPDATE students SET phone = ?, gender = ? WHERE id = ?', [$f['phone'], $f['gender'], $sid]);
    audit('student_edit', (string) $sid);
    send_json(['ok' => true]);
}

function api_student_checkout(int $sid): void
{
    need('ADMIN');
    $s = one('SELECT s.user_id, u.status FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$sid]);
    if (!$s) throw new ApiError('Student not found.', 404);
    if ($s['status'] === 'checked_out') throw new ApiError('This student is already checked out.', 409);
    begin();
    run('UPDATE room_assignments SET end_date = ? WHERE student_id = ? AND end_date IS NULL', [today_pk(), $sid]);
    run("UPDATE users SET status = 'checked_out' WHERE id = ?", [$s['user_id']]);   // records are kept
    run('UPDATE reset_tokens SET used = 1 WHERE user_id = ?', [$s['user_id']]);
    audit('student_checkout', (string) $sid);
    commit();
    send_json(['ok' => true]);
}

function api_student_invite(int $sid): void
{
    need('ADMIN');
    $u = one("SELECT u.* FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND u.status IN ('invited', 'active')", [$sid]);
    if (!$u) throw new ApiError('Student not found or checked out.', 404);
    [$raw, $exp] = token_for((int) $u['id'], 24);
    [$status, $dev] = mail_link($u, $raw, $exp);
    audit('student_invite', (string) $sid);
    send_json(['email_status' => $status, 'dev_preview_link' => $dev]);
}
