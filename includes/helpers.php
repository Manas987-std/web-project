<?php // Course Term Project version 16122026
/*
 * Small helper functions used by every API file:
 * errors, JSON replies, htmlspecialchars() output cleaning, request body, sessions and access checks,
 * audit log, notifications, rate limiting and e-mail.
 */

/** Thrown anywhere to send a clean JSON error (with optional field errors) instead of a crash. */
class ApiError extends Exception
{
    public int $status;
    public array $errors;

    public function __construct(string $message, int $status = 400, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}

/** Sanitise everything sent to the browser with htmlspecialchars() (strings only, numbers stay numbers). */
function clean_out($value)
{
    if (is_string($value)) {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = clean_out($v);
        }
    }
    return $value;
}

/** Send a JSON reply and stop. $clean = false only for fixed server data (the validation rules). */
function send_json($data, int $status = 200, bool $clean = true): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($clean ? clean_out($data) : $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/** The JSON request body as an array. Anything that is not a JSON object is a 400 error, never a crash. */
function body(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return $cache = [];
    }
    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new ApiError('The request body is not valid JSON.');
    }
    if (!is_array($data) || array_is_list($data) && $data !== []) {
        throw new ApiError('The request body must be a JSON object.');
    }
    return $cache = $data;
}

/** A database id from user input: a positive whole number, or null. */
function to_id($v): ?int
{
    if (is_bool($v)) return null;
    if (is_int($v)) return ($v > 0 && $v < 10 ** 12) ? $v : null;
    if (is_string($v) && preg_match('/^\s*\d{1,12}\s*$/', $v)) {
        $n = (int) $v;
        return $n > 0 ? $n : null;
    }
    return null;
}

/** A safe whole-number query-string parameter (?page=abc gives a clear error instead of a crash). */
function int_arg(string $name, int $default, int $lo, int $hi): int
{
    $v = $_GET[$name] ?? $default;
    if (is_array($v) || !preg_match('/^-?\d{1,9}$/', (string) $v)) {
        throw new ApiError("'$name' must be a whole number.", 400, [$name => 'Must be a whole number.']);
    }
    return min(max((int) $v, $lo), $hi);
}

/** A query-string value as text (never an array). */
function arg(string $name): string
{
    $v = $_GET[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}

function today_pk(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
}

function now_utc(string $modify = ''): string
{
    $d = new DateTime('now', new DateTimeZone('UTC'));
    if ($modify !== '') $d->modify($modify);
    return $d->format('Y-m-d H:i:s');
}

function rupees(int $paisa): string
{
    return number_format($paisa / 100, 2);
}

/* ------------------------------------------------------------------ sessions & access control */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('hms_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,           // JavaScript cannot read the session cookie
        'samesite' => 'Lax',
        'secure'   => PRODUCTION,
    ]);
    session_start();
}

/** Every user id has a version number; changing it signs that user out everywhere. */
function get_ver(int $uid): int
{
    $r = one('SELECT ver FROM user_ver WHERE user_id = ?', [$uid]);
    return $r ? (int) $r['ver'] : 0;
}

function bump(int $uid): void
{
    if (one('SELECT 1 AS x FROM user_ver WHERE user_id = ?', [$uid])) {
        run('UPDATE user_ver SET ver = ver + 1 WHERE user_id = ?', [$uid]);
    } else {
        run('INSERT INTO user_ver (user_id, ver) VALUES (?, 1)', [$uid]);
    }
}

/**
 * Server-side access control for a route. Checks: signed in, account still active, session not timed out,
 * password not changed elsewhere, role allowed, and the CSRF header on every change.
 */
function need(string ...$roles): void
{
    start_session();
    if (empty($_SESSION['uid'])) {
        throw new ApiError('Please sign in.', 401);
    }
    $now = time();
    $idle = $now - ($_SESSION['last_seen'] ?? 0) > SESSION_IDLE_MINUTES * 60;
    $old  = $now - ($_SESSION['started'] ?? 0) > SESSION_MAX_HOURS * 3600;
    $u = one('SELECT status FROM users WHERE id = ?', [$_SESSION['uid']]);
    if ($idle || $old || !$u || $u['status'] !== 'active' || ($_SESSION['ver'] ?? -1) !== get_ver((int) $_SESSION['uid'])) {
        $_SESSION = [];
        session_destroy();
        throw new ApiError($idle ? 'You were signed out after ' . SESSION_IDLE_MINUTES . ' minutes without activity. Please sign in again.'
                                 : 'Your session has expired. Please sign in again.', 401);
    }
    $_SESSION['last_seen'] = $now;
    if (!in_array($_SESSION['role'], $roles, true)) {
        throw new ApiError('You do not have permission to do this.', 403);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'hms') {
        throw new ApiError('Security check failed (CSRF). Reload the page and try again.', 403);
    }
}

function role(): string { return $_SESSION['role'] ?? ''; }
function uid(): int { return (int) ($_SESSION['uid'] ?? 0); }

/** The signed-in student's id in the students table. */
function my_sid(): ?int
{
    $r = one('SELECT id FROM students WHERE user_id = ?', [uid()]);
    return $r ? (int) $r['id'] : null;
}

/* ------------------------------------------------------------------ audit, notifications */

function audit(string $action, string $target = ''): void
{
    run('INSERT INTO audit_logs (actor, action, target, ts) VALUES (?, ?, ?, ?)',
        [$_SESSION['username'] ?? null, $action, mb_substr($target, 0, 500), now_utc()]);
}

function notify(int $userId, string $title, string $message, string $link): void
{
    run('INSERT INTO notifications (user_id, title, message, link, created_at) VALUES (?, ?, ?, ?, ?)',
        [$userId, $title, $message, $link, now_utc()]);
}

function notify_student(int $studentId, string $title, string $message, string $link = 'My Bills'): void
{
    $s = one('SELECT user_id FROM students WHERE id = ?', [$studentId]);
    if ($s) notify((int) $s['user_id'], $title, $message, $link);
}

/* ------------------------------------------------------------------ rate limiting (stored in the database) */

/** True when $key already has $n hits in the last $window seconds. $record = false only checks. */
function limited(string $key, int $n, int $window, bool $record = true): bool
{
    $key = mb_substr($key, 0, 190);
    $since = time() - $window;
    if (random_int(1, 50) === 1) run('DELETE FROM rate_hits WHERE ts < ?', [time() - 86400]);
    $count = (int) one('SELECT COUNT(*) AS n FROM rate_hits WHERE k = ? AND ts > ?', [$key, $since])['n'];
    if ($record) {
        run('INSERT INTO rate_hits (k, ts) VALUES (?, ?)', [$key, time()]);
        return $count + 1 > $n;
    }
    return $count >= $n;
}

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }

/* ------------------------------------------------------------------ e-mail */

/** Sends an e-mail through SMTP (STARTTLS + AUTH LOGIN), written with plain sockets: no libraries.
 *  Returns 'sent', 'failed' or 'not_configured'. */
function send_mail(string $to, string $subject, string $text): string
{
    if (SMTP_HOST === '') return 'not_configured';
    try {
        $s = @stream_socket_client('tcp://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 15);
        if (!$s) return 'failed';
        stream_set_timeout($s, 15);
        $read = function () use ($s) { $out = ''; while (($line = fgets($s, 515)) !== false) { $out .= $line; if (isset($line[3]) && $line[3] === ' ') break; } return $out; };
        $cmd = function (string $c, string $expect) use ($s, $read) { fwrite($s, $c . "\r\n"); $r = $read(); if (strpos($r, $expect) !== 0) throw new RuntimeException('SMTP'); };
        $read();
        $cmd('EHLO hostel-portal', '250');
        $cmd('STARTTLS', '220');
        stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd('EHLO hostel-portal', '250');
        $cmd('AUTH LOGIN', '334');
        $cmd(base64_encode(SMTP_USER), '334');
        $cmd(base64_encode(SMTP_PASS), '235');
        $cmd('MAIL FROM:<' . MAIL_FROM . '>', '250');
        $cmd('RCPT TO:<' . $to . '>', '25');
        $cmd('DATA', '354');
        $headers = "From: " . MAIL_NAME . " <" . MAIL_FROM . ">\r\nTo: <$to>\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n";
        $cmd($headers . "\r\n" . str_replace("\n.", "\n..", $text) . "\r\n.", '250');
        fwrite($s, "QUIT\r\n");
        fclose($s);
        return 'sent';
    } catch (Throwable $e) {
        return 'failed';   // credentials are never logged
    }
}

/** Base address of the site, e.g. http://localhost/hostel_portal (used in e-mailed links). */
function base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir;
}

/* ------------------------------------------------------------------ CSV download */

/** Spreadsheet formula-injection guard for CSV exports. */
function csv_safe($v): string
{
    $v = $v === null ? '' : (string) $v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

/** One CSV line. A value is put in quotes only when it contains a comma, a quote or a line break. */
function csv_line(array $values): string
{
    $out = [];
    foreach ($values as $v) {
        $v = (string) $v;
        $out[] = preg_match('/[",\r\n]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v;
    }
    return implode(',', $out) . "\r\n";
}

function send_csv(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";            // UTF-8 mark so Excel shows Urdu names and symbols correctly
    echo csv_line($header);
    foreach ($rows as $r) {
        echo csv_line(array_map('csv_safe', $r));
    }
    exit;
}

/** Checks the real file type from its first bytes (never trusts the file name or browser). */
function image_kind(string $bytes): ?array
{
    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) return ['image/jpeg', '.jpg'];
    if (strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) return ['image/png', '.png'];
    if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') return ['image/webp', '.webp'];
    return null;
}

function send_file_safely(string $path, string $mime): void
{
    if (!is_file($path)) throw new ApiError('Not found.', 404);
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
}
