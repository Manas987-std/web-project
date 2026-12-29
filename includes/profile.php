<?php // Course Term Project version 16122026
/*
 * Student profile and photo, "this attendance entry is wrong" reports (flags), and bill due reminders.
 */

function api_profile(): void
{
    need('STUDENT');
    $r = one("SELECT s.id AS student_id, u.full_name, u.email, s.roll_no, s.phone, s.gender, s.admission_date, u.status, p.department,
                p.emergency_name, p.emergency_phone, CASE WHEN p.photo_name IS NULL THEN 0 ELSE 1 END AS has_photo,
                (SELECT r.code FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.student_id = s.id AND a.end_date IS NULL) AS room
              FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN student_profiles p ON p.student_id = s.id WHERE u.id = ?", [uid()]);
    $r['has_photo'] = (int) $r['has_photo'];
    send_json($r);
}

/** Make sure the student has a row in student_profiles (instead of a database-specific "upsert"). */
function ensure_profile_row(int $sid): void
{
    if (!one('SELECT 1 AS x FROM student_profiles WHERE student_id = ?', [$sid])) run('INSERT INTO student_profiles (student_id) VALUES (?)', [$sid]);
}

/** Students may edit only these fields. Name, roll number, email and room stay admin-controlled. */
function api_profile_edit(): void
{
    need('STUDENT');
    $v = new V(body());
    $phone = $v->phone() ?: null;
    $dept = $v->text('department', null, false) ?: null;
    $en = $v->text('emergency_name', 'full_name', false) ?: null;
    $ep = $v->phone('emergency_phone') ?: null;
    if ($en && !$ep) $v->err('emergency_phone', 'Add a number for the emergency contact.');
    if ($ep && !$en) $v->err('emergency_name', "Add the emergency contact's name.");
    if ($ep && $phone && str_replace('-', '', $ep) === str_replace('-', '', $phone)) $v->err('emergency_phone', 'Use a different number from your own.');
    $v->done();
    $sid = my_sid();
    begin();
    run('UPDATE students SET phone = ? WHERE id = ?', [$phone, $sid]);
    ensure_profile_row($sid);
    run('UPDATE student_profiles SET department = ?, emergency_name = ?, emergency_phone = ? WHERE student_id = ?', [$dept, $en, $ep, $sid]);
    audit('profile_edit', (string) $sid);
    commit();
    send_json(['ok' => true]);
}

function api_photo_upload(): void
{
    need('STUDENT');
    $f = $_FILES['photo'] ?? null;
    if (!$f || is_array($f['name']) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new ApiError('Choose a photo first.');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > MAX_PHOTO_BYTES) throw new ApiError('Photo must be under 2 MB.');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new ApiError('The photo could not be uploaded. Try again.');
    $bytes = file_get_contents($f['tmp_name']);
    $kind = image_kind($bytes);
    if (!$kind) throw new ApiError('Only real JPG, PNG or WebP images are accepted.');
    $sid = my_sid();
    $old = one('SELECT photo_name FROM student_profiles WHERE student_id = ?', [$sid]);
    $name = bin2hex(random_bytes(16)) . $kind[1];
    file_put_contents(UPLOAD_DIR . '/profiles/' . $name, $bytes);
    ensure_profile_row($sid);
    run('UPDATE student_profiles SET photo_name = ? WHERE student_id = ?', [$name, $sid]);
    if ($old && $old['photo_name']) @unlink(UPLOAD_DIR . '/profiles/' . basename($old['photo_name']));
    audit('photo_upload', (string) $sid);
    send_json(['ok' => true]);
}

function api_photo_get(int $sid): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    if (role() === 'STUDENT' && $sid !== my_sid()) throw new ApiError('Not found', 404);
    $r = one('SELECT photo_name FROM student_profiles WHERE student_id = ?', [$sid]);
    if (!$r || !$r['photo_name']) throw new ApiError('Not found', 404);
    $path = UPLOAD_DIR . '/profiles/' . basename($r['photo_name']);
    if (!is_file($path)) throw new ApiError('Not found', 404);
    $kind = image_kind((string) file_get_contents($path, false, null, 0, 16));
    if (!$kind) throw new ApiError('Not found', 404);
    send_file_safely($path, $kind[0]);
}

/* ------------------------------------------------------------------ attendance flags */

function api_flag_add(): void
{
    need('STUDENT');
    $v = new V(body());
    $note = $v->text('note');
    $date = $v->date('date', null, true, true);
    $meal = $v->choice('meal', null, true, MEALS);
    $v->done();
    $sid = my_sid();
    if (days_between($date, today_pk()) > 45) throw new ApiError('Entries older than 45 days cannot be reported. Contact the hostel office.', 409);
    if (!one('SELECT 1 AS x FROM meal_attendance WHERE student_id = ? AND date = ? AND meal = ?', [$sid, $date, $meal])) throw new ApiError('No attendance entry for that meal.', 404);
    if (one('SELECT 1 AS x FROM attendance_flags WHERE student_id = ? AND date = ? AND meal = ?', [$sid, $date, $meal])) throw new ApiError('You have already reported this entry.', 409);
    begin();
    run('INSERT INTO attendance_flags (student_id, date, meal, note, created_at) VALUES (?, ?, ?, ?, ?)', [$sid, $date, $meal, $note, now_utc()]);
    foreach (q("SELECT id FROM users WHERE role IN ('ADMIN', 'STAFF') AND status = 'active'") as $a) {
        notify((int) $a['id'], 'Attendance reported', "A student reported a $meal entry on $date.", 'Attendance Flags');
    }
    audit('attendance_flag', "$sid $date $meal");
    commit();
    send_json(['ok' => true], 201);
}

function api_my_flags(): void
{
    need('STUDENT');
    send_json(q('SELECT date, meal, status, resolution FROM attendance_flags WHERE student_id = ?', [my_sid()]));
}

function api_flags(): void
{
    need('ADMIN', 'STAFF');
    $st = arg('status');
    $cur = sql_ident('current');
    send_json(q('SELECT f.id, f.date, f.meal, f.note, f.status, f.resolution, f.created_at, s.roll_no, u.full_name,
                   (SELECT status FROM meal_attendance m WHERE m.student_id = f.student_id AND m.date = f.date AND m.meal = f.meal) AS ' . $cur . '
                 FROM attendance_flags f JOIN students s ON s.id = f.student_id JOIN users u ON u.id = s.user_id'
                . ($st !== '' ? ' WHERE f.status = ?' : '') . ' ORDER BY f.id DESC', $st !== '' ? [$st] : []));
}

function api_flag_resolve(int $fid): void
{
    need('ADMIN', 'STAFF');
    $f = one("SELECT * FROM attendance_flags WHERE id = ? AND status = 'open'", [$fid]);
    if (!$f) throw new ApiError('This report is not open any more.', 400);
    $v = new V(body());
    $act = $v->choice('action', null, true, ['accept', 'reject']);
    $note = $v->text('note');
    $new = $act === 'accept' ? $v->choice('correct_to', null, false, MEAL_STATUSES) : null;
    $v->done();
    $st = $act === 'accept' ? 'accepted' : 'rejected';
    $extra = '';
    begin();
    if ($new) {   // accepting can correct the attendance entry in the same step (logged), unless the bill is already issued
        if (attendance_locked($f['date'])) {
            $extra = ' The bill for this date is already issued; the office will add a bill adjustment.';
        } else {
            $old = one('SELECT status FROM meal_attendance WHERE student_id = ? AND date = ? AND meal = ?', [$f['student_id'], $f['date'], $f['meal']]);
            if ($old && $old['status'] !== $new) {
                run('UPDATE meal_attendance SET status = ?, chargeable = ?, marked_by = ? WHERE student_id = ? AND date = ? AND meal = ?',
                    [$new, $new === 'present' ? 1 : 0, $_SESSION['username'], $f['student_id'], $f['date'], $f['meal']]);
                audit('attendance_correction', "student {$f['student_id']} {$f['date']} {$f['meal']}: {$old['status']}->$new; reason: student report #$fid");
                $extra = " Your entry was corrected to $new.";
            }
        }
    }
    $note .= $extra;
    run('UPDATE attendance_flags SET status = ?, resolution = ?, resolved_by = ? WHERE id = ?', [$st, $note, $_SESSION['username'], $fid]);
    notify_student((int) $f['student_id'], 'Attendance report ' . $st, "Your report for {$f['meal']} on {$f['date']} was $st. $note", 'My Attendance');
    audit('flag_' . $st, (string) $fid);
    commit();
    send_json(['status' => $st]);
}

/* ------------------------------------------------------------------ due reminders (in-app always, e-mail when SMTP is set up) */

function api_reminders(): void
{
    need('ADMIN', 'STAFF');
    $soon = (new DateTime(today_pk()))->modify('+3 days')->format('Y-m-d');
    $todayStart = substr(now_utc(), 0, 10) . ' 00:00:00';
    $n = ['notified' => 0, 'skipped_today' => 0, 'email_sent' => 0, 'email_failed' => 0, 'email_not_configured' => 0];
    $rows = q("SELECT s.user_id, u.email, u.full_name, p.name, p.due_date,
                 b.meals_total + (SELECT COALESCE(SUM(amount), 0) FROM bill_adjustments WHERE bill_id = b.id)
                 - (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = b.id AND status = 'confirmed' AND demo = 0) AS bal
               FROM student_bills b JOIN billing_periods p ON p.id = b.period_id JOIN students s ON s.id = b.student_id JOIN users u ON u.id = s.user_id
               WHERE u.status = 'active' AND p.due_date <= ?", [$soon]);
    foreach ($rows as $b) {
        $bal = (int) $b['bal'];
        if ($bal <= 0) continue;
        if (one("SELECT 1 AS x FROM notifications WHERE user_id = ? AND title = 'Payment reminder' AND LOWER(message) LIKE LOWER(?) AND created_at >= ?",
                [$b['user_id'], '%' . $b['name'] . '%', $todayStart])) { $n['skipped_today']++; continue; }
        $msg = "Your {$b['name']} mess bill has Rs. " . rupees($bal) . " outstanding (due {$b['due_date']}). Open My Bills to view it.";
        notify((int) $b['user_id'], 'Payment reminder', $msg, 'My Bills');
        $n['notified']++;
        $n['email_' . send_mail($b['email'], 'Mess bill payment reminder', "Dear {$b['full_name']},\n\n$msg\n\nUniversity Hostel Management System")]++;
    }
    audit('reminders_run', json_encode($n));
    send_json($n);
}
