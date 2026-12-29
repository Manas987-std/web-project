<?php // Course Term Project version 16122026
/*
 * FRONT CONTROLLER for the JSON API. Every request to api/... arrives here
 * (Apache: see .htaccess; PHP built-in server: see router.php).
 *
 *   1. read the route, e.g. "rooms/5/assign"
 *   2. find the matching function in the table below
 *   3. that function checks access (need()), validates input (V class), uses PDO prepared statements,
 *      and replies with send_json() (every string passes through htmlspecialchars()).
 *   Any ApiError becomes a clean JSON error; any other crash is written to logs/error.log and the user
 *   sees a friendly message (no stack traces are ever shown).
 */

require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/validator.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/rooms.php';
require __DIR__ . '/includes/finance.php';
require __DIR__ . '/includes/complaints.php';
require __DIR__ . '/includes/profile.php';
require __DIR__ . '/includes/reports.php';
require __DIR__ . '/includes/assistant.php';

// security headers on every API reply
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
if (PRODUCTION) header('Strict-Transport-Security: max-age=31536000');

/* ------------------------------------------------------------------ small endpoints */

function api_rules(): void
{
    // public: the browser validates with exactly the same rules (sent without htmlspecialchars, they are fixed server data)
    send_json(['rules' => RULES, 'strong' => array_column(STRONG, 1),
               'upload' => ['max_bytes' => MAX_PHOTO_BYTES, 'max_files' => MAX_PHOTOS, 'types' => ['image/jpeg', 'image/png', 'image/webp']],
               'today' => today_pk()], 200, false);
}

function api_dashboard(): void
{
    need('ADMIN', 'STAFF');
    $n = fn(string $sql) => (int) array_values(one($sql))[0];
    $cap = $n('SELECT COALESCE(SUM(capacity), 0) AS v FROM rooms WHERE maintenance = 0');
    $occ = $n('SELECT COUNT(*) AS v FROM room_assignments a JOIN rooms r ON r.id = a.room_id WHERE a.end_date IS NULL AND r.maintenance = 0');
    send_json([
        'students'       => $n("SELECT COUNT(*) AS v FROM students s JOIN users u ON u.id = s.user_id WHERE u.status <> 'checked_out'"),
        'staff'          => $n("SELECT COUNT(*) AS v FROM users WHERE role = 'STAFF' AND status <> 'inactive'"),
        'rooms'          => $n('SELECT COUNT(*) AS v FROM rooms'),
        'occupied_rooms' => $n('SELECT COUNT(DISTINCT room_id) AS v FROM room_assignments WHERE end_date IS NULL'),
        'available_beds' => max($cap - $occ, 0),
        'occupancy_pct'  => $cap ? round(100 * $occ / $cap, 1) : 0,
        'recent'         => q('SELECT actor, action, target, ts FROM audit_logs ORDER BY id DESC LIMIT 8'),
    ]);
}

function api_audit(): void
{
    need('ADMIN');
    send_json(q('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 200'));
}

/* ------------------------------------------------------------------ route table: [method, pattern, function] */

const ROUTES = [
    ['GET',    'rules',                              'api_rules'],
    ['POST',   'login',                              'api_login'],
    ['POST',   'logout',                             'api_logout'],
    ['GET',    'me',                                 'api_me'],
    ['POST',   'register',                           'api_register'],
    ['GET',    'check',                              'api_check'],
    ['POST',   'forgot',                             'api_forgot'],
    ['POST',   'reset',                              'api_reset'],
    ['POST',   'change-password',                    'api_change_password'],
    ['GET',    'staff',                              'api_staff_list'],
    ['POST',   'staff',                              'api_staff_add'],
    ['POST',   'staff/(\d+)/reset',                  'api_staff_reset'],
    ['POST',   'staff/(\d+)/status',                 'api_staff_status'],
    ['GET',    'invites',                            'api_invite_list'],
    ['POST',   'invites',                            'api_invite_add'],
    ['GET',    'dashboard',                          'api_dashboard'],
    ['GET',    'audit',                              'api_audit'],
    ['GET',    'rooms',                              'api_rooms'],
    ['POST',   'rooms',                              'api_room_add'],
    ['GET',    'rooms/(\d+)',                        'api_room_detail'],
    ['PUT',    'rooms/(\d+)',                        'api_room_edit'],
    ['DELETE', 'rooms/(\d+)',                        'api_room_delete'],
    ['POST',   'rooms/(\d+)/assign',                 'api_room_assign'],
    ['GET',    'students',                           'api_students'],
    ['POST',   'students',                           'api_student_add'],
    ['GET',    'students\.csv',                      'api_students_csv'],
    ['POST',   'students/import',                    'api_student_import'],
    ['PUT',    'students/(\d+)',                     'api_student_edit'],
    ['POST',   'students/(\d+)/checkout',            'api_student_checkout'],
    ['POST',   'students/(\d+)/invite',              'api_student_invite'],
    ['GET',    'attendance',                         'api_attendance_get'],
    ['POST',   'attendance',                         'api_attendance_save'],
    ['GET',    'attendance/flags',                   'api_flags'],
    ['POST',   'attendance/flags/(\d+)/resolve',     'api_flag_resolve'],
    ['GET',    'rates',                              'api_rates_get'],
    ['POST',   'rates',                              'api_rates_set'],
    ['POST',   'periods',                            'api_period_add'],
    ['POST',   'periods/(\d+)/issue',                'api_period_issue'],
    ['GET',    'bills',                              'api_bills'],
    ['POST',   'bills/(\d+)/adjust',                 'api_bill_adjust'],
    ['POST',   'bills/(\d+)/pay-demo',               'api_pay_demo'],
    ['POST',   'bills/(\d+)/payments',               'api_pay_manual'],
    ['POST',   'webhook/payments',                   'api_webhook'],
    ['GET',    'payments/(\d+)',                     'api_receipt'],
    ['GET',    'my/bills',                           'api_my_bills'],
    ['GET',    'my/attendance',                      'api_my_attendance'],
    ['POST',   'my/attendance/flag',                 'api_flag_add'],
    ['GET',    'my/attendance/flags',                'api_my_flags'],
    ['GET',    'my/profile',                         'api_profile'],
    ['PUT',    'my/profile',                         'api_profile_edit'],
    ['POST',   'my/photo',                           'api_photo_upload'],
    ['GET',    'photo/(\d+)',                        'api_photo_get'],
    ['GET',    'my/complaints',                      'api_my_complaints'],
    ['GET',    'complaints',                         'api_complaints'],
    ['POST',   'complaints',                         'api_complaint_add'],
    ['GET',    'complaints/stats',                   'api_complaint_stats'],
    ['GET',    'complaints/(\d+)',                   'api_complaint_get'],
    ['GET',    'complaints/(\d+)/file/(\d+)',        'api_complaint_file'],
    ['POST',   'complaints/(\d+)/update',            'api_complaint_update'],
    ['POST',   'complaints/(\d+)/respond',           'api_complaint_respond'],
    ['GET',    'notifications',                      'api_notifications'],
    ['POST',   'notifications/read',                 'api_notifications_read'],
    ['POST',   'reminders/run',                      'api_reminders'],
    ['GET',    'reports',                            'api_reports'],
    ['GET',    'reports/([a-z_]{1,30})',             'api_report_view'],
    ['GET',    'reports/([a-z_]{1,30})/csv',         'api_report_csv'],
    ['GET',    'analytics',                          'api_analytics'],
    ['GET',    'assistant/status',                   'api_assistant_status'],
    ['POST',   'assistant',                          'api_assistant'],
];

function api_report_view(string $key): void { api_report($key, false); }
function api_report_csv(string $key): void { api_report($key, true); }

/* ------------------------------------------------------------------ dispatch */

try {
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8 * 1024 * 1024) {
        throw new ApiError('The upload is too large (max 8 MB per request, 2 MB per photo).', 413);
    }
    $route = trim((string) ($_GET['route'] ?? ''), '/');
    $method = $_SERVER['REQUEST_METHOD'];
    $pathMatched = false;
    foreach (ROUTES as [$m, $pattern, $fn]) {
        if (!preg_match('#^' . $pattern . '$#', $route, $args)) continue;
        $pathMatched = true;
        if ($m !== $method) continue;
        array_shift($args);
        $fn(...array_map(fn($a) => ctype_digit($a) ? (int) $a : $a, $args));
        exit;   // every handler replies with send_json() / send_csv(); this is only a safety net
    }
    throw new ApiError($pathMatched ? 'Method not allowed.' : 'Not found.', $pathMatched ? 405 : 404);
} catch (ApiError $e) {
    try { rollback(); } catch (Throwable $ignored) { }      // undo a half-finished change
    $out = ['error' => $e->getMessage()];
    if ($e->errors) $out['errors'] = $e->errors;
    send_json($out, $e->status);
} catch (Throwable $e) {
    try { rollback(); } catch (Throwable $ignored) { }
    @file_put_contents(LOG_DIR . '/error.log', '[' . date('Y-m-d H:i:s') . '] ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_GET['route'] ?? '')
        . ' - ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
    send_json(['error' => 'Something went wrong on the server. Please try again; if it keeps happening contact the hostel office.'], 500);
}
