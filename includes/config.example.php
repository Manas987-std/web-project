<?php // Course Term Project version 16122026
/*
 * Settings template for the Hostel Portal.
 * Copy this file to includes/config.php and set your database credentials.
 * Every value can also be set as an environment variable with the same name.
 */

function setting(string $name, $default)
{
    $v = getenv($name);
    return ($v === false || $v === '') ? $default : $v;
}

// ---- database (PostgreSQL 15 through PDO) ----
define('DB_DRIVER', setting('DB_DRIVER', 'pgsql'));         // 'pgsql' for PostgreSQL, 'mysql' for MySQL/MariaDB, 'sqlite' for tests
define('DB_HOST',   setting('DB_HOST', '127.0.0.1'));
define('DB_PORT',   setting('DB_PORT', '5432'));            // 5432 for PostgreSQL, 3306 for MySQL
define('DB_NAME',   setting('DB_NAME', 'hostel_portal'));   // created automatically on first run
define('DB_USER',   setting('DB_USER', 'postgres'));        // 'postgres' for PostgreSQL, 'root' for MySQL
define('DB_PASS',   setting('DB_PASS', ''));                // set your database password here (or via DB_PASS env var)
define('DB_FILE',   setting('DB_FILE', __DIR__ . '/../logs/hostel_portal.sqlite'));

// ---- application ----
define('PRODUCTION',     setting('PRODUCTION', '0') === '1');  // 1 on a real server: secure cookies, no demo payments, no dev links
define('DEMO_PAYMENTS',  setting('DEMO_PAYMENTS', PRODUCTION ? '0' : '1') === '1');
define('SESSION_IDLE_MINUTES', (int) setting('SESSION_IDLE_MINUTES', 30));  // sign out after 30 minutes without activity
define('SESSION_MAX_HOURS',    (int) setting('SESSION_MAX_HOURS', 8));      // and after 8 hours in any case
define('LOGIN_FAILS',    8);          // failed logins allowed per account + IP in 15 minutes
define('MAX_PHOTO_BYTES', 2 * 1024 * 1024);
define('MAX_PHOTOS',     3);
define('APP_ROOT',       dirname(__DIR__));
define('UPLOAD_DIR',     APP_ROOT . '/uploads');
define('LOG_DIR',        APP_ROOT . '/logs');
define('DEV_SHOW_LINKS', setting('DEV_SHOW_LINKS', '0') === '1');  // tests only: lets /api/forgot return the reset link

// ---- e-mail (optional). Without SMTP, links are written to logs/outbox.log in development ----
define('SMTP_HOST',   setting('SMTP_HOST', ''));
define('SMTP_PORT',   (int) setting('SMTP_PORT', 587));
define('SMTP_USER',   setting('SMTP_USER', ''));
define('SMTP_PASS',   setting('SMTP_PASS', ''));
define('MAIL_FROM',   setting('MAIL_FROM_ADDRESS', ''));
define('MAIL_NAME',   setting('MAIL_FROM_NAME', 'Hostel Portal'));

// ---- online payment gateway webhook (optional) ----
define('PAYMENT_WEBHOOK_SECRET', setting('PAYMENT_WEBHOOK_SECRET', ''));

date_default_timezone_set('UTC');   // the database stores UTC; Pakistan time is used for "today"
