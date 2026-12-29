<?php // Course Term Project version 16122026
/*
 * Accounts: sign-in / sign-out, registration (STUDENTS ONLY), forgotten password, reset links,
 * change password and staff management. Staff and admin accounts are never self-registered:
 * only an administrator creates them (Staff page -> Add staff member), and the person sets a password from a link.
 * Passwords are stored only as password_hash() (bcrypt) and checked with password_verify().
 */

const STAFF_ROLES = ['Hostel Warden', 'Mess Supervisor', 'Accountant', 'Attendance Officer', 'Maintenance Staff'];

/** Create a single-use password link (only its SHA-256 hash is stored). Older links stop working. */
function token_for(int $uid, int $hours): array
{
    $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    run('UPDATE reset_tokens SET used = 1 WHERE user_id = ?', [$uid]);
    $exp = now_utc("+$hours hours");
    run('INSERT INTO reset_tokens (user_id, token_hash, expires) VALUES (?, ?, ?)', [$uid, hash('sha256', $raw), $exp]);
    return [$raw, $exp];
}

/**
 * E-mails a password link. Without SMTP (development) the link is written to logs/outbox.log and returned
 * to the ADMIN who created the account. It is never returned to an anonymous visitor.
 */
function mail_link(array $user, string $raw, string $expires, string $subject = 'Action required: set your hostel portal password', bool $showToAdmin = true): array
{
    $url = base_url() . '/#reset=' . $raw;
    $pkt = (new DateTime($expires, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Karachi'))->format('d M Y H:i');
    $text = "Dear " . ($user['full_name'] ?: $user['username']) . ",\n\nUse the secure link below to set a new password. It expires at $pkt (PKT) and can be used once.\n\n$url\n\n"
          . "If you did not expect this message, contact the hostel office. Do not share this link.\n\nRegards,\nUniversity Hostel Management System";
    $status = send_mail($user['email'], $subject, $text);
    if ($status === 'not_configured' && !PRODUCTION) {
        @file_put_contents(LOG_DIR . '/outbox.log', '[' . now_utc() . "] To {$user['email']}: $url\n", FILE_APPEND | LOCK_EX);
    }
    return [$status, ($status === 'not_configured' && !PRODUCTION && $showToAdmin) ? $url : null];
}

/* ------------------------------------------------------------------ sign in / out */

function api_login(): void
{
    start_session();
    $d = body();
    $ident = mb_substr(trim((string) ($d['username'] ?? '')), 0, 120);
    $pw = (string) ($d['password'] ?? '');
    $portal = strtoupper(trim((string) ($d['portal'] ?? '')));
    $v = new V($d);
    if ($ident === '') $v->err('username', 'Enter your username or email.');
    if ($pw === '') $v->err('password', 'Enter your password.');
    if ($portal !== '' && !in_array($portal, ['ADMIN', 'STAFF', 'STUDENT'], true)) $v->err('portal', 'Choose Student, Staff or Admin.');
    $v->done();

    $key = 'fail:' . strtolower($ident) . '|' . client_ip();
    if (limited($key, LOGIN_FAILS, 900, false)) {   // only FAILED attempts count, per account + IP
        throw new ApiError('Too many failed attempts for this account. Wait 15 minutes or reset your password.', 429);
    }
    $u = one('SELECT * FROM users WHERE username = ? OR email = ?', [$ident, strtolower($ident)]);
    $ok = $u && password_verify($pw, $u['pw_hash']);
    if (!$u) password_verify($pw, '$2y$10$DrJq/9zWO2o97iDXUVzoE.PRGqCiq5Wwy3BAbuOKaeCLnhbV8sv3G'); // same timing for unknown users
    if (!$ok || $u['status'] !== 'active') {
        limited($key, LOGIN_FAILS, 900);              // record the failure
        if ($ok && in_array($u['status'], ['inactive', 'checked_out'], true)) throw new ApiError('This account is disabled. Contact the hostel office.', 403);
        if ($ok && $u['status'] === 'invited') throw new ApiError('This account is not activated yet. Use the link sent to your email to set a password.', 403);
        throw new ApiError('Incorrect username/email or password.', 401, ['password' => 'Incorrect username/email or password.']);
    }
    if ($portal !== '' && $portal !== $u['role']) {
        throw new ApiError('This is not a ' . ucfirst(strtolower($portal)) . ' account. Choose the ' . ucfirst(strtolower($u['role'])) . ' portal.', 403, ['portal' => 'Wrong portal for this account.']);
    }
    session_regenerate_id(true);                      // new session id after login (prevents session fixation)
    $_SESSION = ['uid' => (int) $u['id'], 'role' => $u['role'], 'username' => $u['username'], 'ver' => get_ver((int) $u['id']),
                 'started' => time(), 'last_seen' => time()];   // the role comes from the database, never from the browser
    run('UPDATE users SET last_login = ? WHERE id = ?', [now_utc(), $u['id']]);
    audit('login', $u['username']);
    send_json(['role' => $u['role'], 'name' => $u['full_name'], 'must_change' => (bool) $u['must_change']]);
}

function api_logout(): void
{
    start_session();
    $_SESSION = [];
    session_destroy();
    send_json(['ok' => true]);
}

function api_me(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $u = one('SELECT full_name FROM users WHERE id = ?', [uid()]);
    $out = ['username' => $_SESSION['username'], 'role' => role(), 'name' => $u['full_name'], 'idle_minutes' => SESSION_IDLE_MINUTES];
    if (role() === 'STUDENT') {        // lets the sidebar / top bar show the student's own photo
        $s = one('SELECT s.id, p.photo_name FROM students s LEFT JOIN student_profiles p ON p.student_id = s.id WHERE s.user_id = ?', [uid()]);
        $out['student_id'] = $s ? (int) $s['id'] : null;
        $out['has_photo'] = $s && $s['photo_name'] ? 1 : 0;
    }
    send_json($out);
}

/* ------------------------------------------------------------------ registration */

function api_register(): void
{
    if (limited('register' . client_ip(), 20, 900)) throw new ApiError('Too many attempts. Please wait a few minutes and try again.', 429);
    $d = body();
    if (strtoupper((string) ($d['role'] ?? 'STUDENT')) !== 'STUDENT') {   // staff and admins cannot sign themselves up
        throw new ApiError('Only students can create an account. Staff and admin accounts are created by the hostel administrator.', 403);
    }
    $v = new V($d);
    $full = $v->text('full_name');
    $username = $v->text('username');
    $email = $v->email();
    $roll = $v->text('roll_no', null, true, true);
    $phone = $v->phone();
    $gender = $v->choice('gender', null, false);
    $pw = $v->password('password', $username ?: null, 'confirm');
    $v->done();

    $errs = [];
    foreach (q('SELECT username, email FROM users WHERE username = ? OR email = ?', [$username, $email]) as $u) {
        if (strtolower($u['username']) === strtolower($username)) $errs['username'] = 'This username is taken.';
        if ($u['email'] === $email) $errs['email'] = 'This email is already registered.';
    }
    if (one('SELECT 1 AS x FROM students WHERE roll_no = ?', [$roll])) $errs['roll_no'] = 'This roll number is already registered.';
    if ($errs) throw new ApiError('Username, email or roll number is already registered.', 409, $errs);

    begin();
    try {
        run("INSERT INTO users (username, email, pw_hash, role, full_name, created_at) VALUES (?, ?, ?, 'STUDENT', ?, ?)",
            [$username, $email, password_hash($pw, PASSWORD_DEFAULT), $full, now_utc()]);
        run('INSERT INTO students (user_id, roll_no, phone, gender, admission_date) VALUES (?, ?, ?, ?, ?)', [last_id(), $roll, $phone ?: null, $gender, today_pk()]);
    } catch (PDOException $e) {
        rollback();
        throw new ApiError('Username, email or roll number is already registered.', 409);
    }
    audit('student_register', $username);
    commit();
    send_json(['ok' => true, 'role' => 'STUDENT'], 201);
}

/** Live "is this username / email / roll number free?" check while the user types. */
function api_check(): void
{
    if (limited('check' . client_ip(), 60, 60)) throw new ApiError('Too many checks.', 429);
    $field = arg('field');
    $value = arg('value');
    $sql = ['username' => 'SELECT 1 AS x FROM users WHERE username = ?', 'email' => 'SELECT 1 AS x FROM users WHERE email = ?',
            'roll_no' => 'SELECT 1 AS x FROM students WHERE roll_no = ?'][$field] ?? null;
    if (!$sql || $value === '' || mb_strlen($value) > 120) throw new ApiError('Unknown field.');
    $value = $field === 'email' ? strtolower($value) : ($field === 'roll_no' ? strtoupper($value) : $value);
    send_json(['available' => one($sql, [$value]) === null]);
}

/* ------------------------------------------------------------------ passwords */

function api_forgot(): void
{
    if (limited('forgot' . client_ip(), 5, 900)) throw new ApiError('Too many attempts. Please wait a few minutes and try again.', 429);
    $v = new V(body());
    $e = $v->email();
    $v->done();
    $u = one("SELECT * FROM users WHERE email = ? AND status IN ('active', 'invited')", [$e]);
    $dev = null;
    if ($u) {
        [$raw, $exp] = token_for((int) $u['id'], 1);
        mail_link($u, $raw, $exp, 'Password reset – Hostel Portal', false);
        audit('password_reset_requested', $u['username']);
        if (DEV_SHOW_LINKS && !PRODUCTION) $dev = base_url() . '/#reset=' . $raw;   // automated tests only
    }
    // the same reply whether or not the email exists (no account guessing)
    send_json(['message' => 'If that email is registered, a reset link has been sent. It expires in 1 hour.', 'dev_preview_link' => $dev]);
}

function api_reset(): void
{
    if (limited('reset' . client_ip(), 10, 900)) throw new ApiError('Too many attempts. Please wait a few minutes and try again.', 429);
    $d = body();
    $t = one('SELECT t.*, u.status, u.username FROM reset_tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.used = 0',
             [hash('sha256', (string) ($d['token'] ?? ''))]);
    if (!$t || $t['expires'] < now_utc()) throw new ApiError('This link is invalid or has expired. Request a new one.');
    if (!in_array($t['status'], ['active', 'invited'], true)) throw new ApiError('This account is disabled. Contact the hostel office.', 403);
    $v = new V($d);
    $pw = $v->password('password', $t['username'], array_key_exists('confirm', $d) ? 'confirm' : null);
    $v->done();
    run('UPDATE reset_tokens SET used = 1 WHERE id = ?', [$t['id']]);
    run("UPDATE users SET pw_hash = ?, must_change = 0, status = CASE WHEN status = 'invited' THEN 'active' ELSE status END WHERE id = ?",
        [password_hash($pw, PASSWORD_DEFAULT), $t['user_id']]);     // never re-enables a disabled account
    bump((int) $t['user_id']);
    audit('password_reset_done', (string) $t['user_id']);
    send_json(['ok' => true]);
}

function api_change_password(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    $d = body();
    $u = one('SELECT * FROM users WHERE id = ?', [uid()]);
    $v = new V($d);
    $current = (string) ($d['current'] ?? '');
    if ($current === '') $v->err('current', 'Enter your current password.');
    elseif (!password_verify($current, $u['pw_hash'])) $v->err('current', 'Current password is wrong.');
    $pw = $v->password('password', $u['username'], array_key_exists('confirm', $d) ? 'confirm' : null);
    if ($pw && $current !== '' && $pw === $current) $v->err('password', 'The new password must be different from the current one.');
    $v->done();
    run('UPDATE users SET pw_hash = ?, must_change = 0 WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
    bump((int) $u['id']);
    $_SESSION['ver'] = get_ver((int) $u['id']);     // stay signed in here, signed out everywhere else
    audit('password_change', $u['username']);
    send_json(['ok' => true]);
}

/* ------------------------------------------------------------------ staff management (ADMIN only) */

function api_staff_list(): void
{
    need('ADMIN');
    send_json(['rows' => q("SELECT u.id, u.username, u.email, u.full_name, u.status, u.created_at, u.last_login, u.role, p.staff_role
                            FROM users u LEFT JOIN staff_profiles p ON p.user_id = u.id WHERE u.role IN ('STAFF', 'ADMIN') ORDER BY u.id"),
               'staff_roles' => STAFF_ROLES]);
}

function api_staff_add(): void
{
    need('ADMIN');
    $v = new V(body());
    $account = $v->choice('account', null, false, ['STAFF', 'ADMIN']) ?: 'STAFF';   // Staff (e.g. a warden) or Administrator
    $username = $v->text('username');
    $email = $v->email();
    $full = $v->text('full_name', null, false) ?: null;
    $staffRole = $account === 'STAFF' ? $v->choice('staff_role', null, true, STAFF_ROLES) : null;
    $v->done();
    if (one('SELECT 1 AS x FROM users WHERE username = ? OR email = ?', [$username, $email])) throw new ApiError('Username or email already exists.', 409);
    run("INSERT INTO users (username, email, pw_hash, role, full_name, status, must_change, created_at) VALUES (?, ?, ?, ?, ?, 'invited', 1, ?)",
        [$username, $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $account, $full ?: $username, now_utc()]);
    $id = last_id();
    if ($account === 'STAFF') run('INSERT INTO staff_profiles (user_id, staff_role) VALUES (?, ?)', [$id, $staffRole]);
    [$raw, $exp] = token_for($id, 24);
    [$status, $dev] = mail_link(one('SELECT * FROM users WHERE id = ?', [$id]), $raw, $exp);
    audit(strtolower($account) . '_create', $username);
    send_json(['id' => $id, 'email_status' => $status, 'dev_preview_link' => $dev], 201);   // no password is ever generated or emailed
}

function api_staff_reset(int $id): void
{
    need('ADMIN');
    $u = one("SELECT * FROM users WHERE id = ? AND role IN ('STAFF', 'ADMIN')", [$id]);
    if (!$u) throw new ApiError('Staff member not found.', 404);
    if ($u['status'] === 'inactive') throw new ApiError('Activate this account before sending a reset link.', 409);
    [$raw, $exp] = token_for($id, 24);
    [$status, $dev] = mail_link($u, $raw, $exp);
    audit('staff_reset', $u['username']);
    send_json(['email_status' => $status, 'dev_preview_link' => $dev]);
}

function api_staff_status(int $id): void
{
    need('ADMIN');
    $st = body()['status'] ?? null;
    if (!in_array($st, ['active', 'inactive'], true)) throw new ApiError('Status must be active or inactive.');
    if ($id === uid()) throw new ApiError('You cannot deactivate your own account.');
    if (!one("SELECT 1 AS x FROM users WHERE id = ? AND role = 'STAFF'", [$id])) throw new ApiError('Staff member not found.', 404);
    run("UPDATE users SET status = ? WHERE id = ? AND role = 'STAFF'", [$st, $id]);
    if ($st === 'inactive') run('UPDATE reset_tokens SET used = 1 WHERE user_id = ?', [$id]);   // old links stop working
    audit('staff_' . $st, (string) $id);
    send_json(['ok' => true]);
}
