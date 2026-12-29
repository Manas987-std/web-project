<?php // Course Term Project version 16122026
/*
 * Database access with PDO. Every query that uses a value goes through a PREPARED STATEMENT:
 * the SQL has ? placeholders and the values are sent separately, so user input can never change the SQL.
 * On the first run the database, the tables and some demo data are created automatically.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions (caught in api.php)
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements on the server
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];
    if (DB_DRIVER === 'sqlite') {                                 // used only by the automated tests
        $pdo = new PDO('sqlite:' . DB_FILE, null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } elseif (DB_DRIVER === 'pgsql') {
        $safeDb = str_replace('"', '', DB_NAME);
        $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . $safeDb;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $e) {
            // Database doesn't exist yet (SQLSTATE 3D000): connect to default 'postgres' DB and create it.
            if ($e->getCode() !== '3D000' && stripos($e->getMessage(), 'does not exist') === false) {
                throw $e;
            }
            $admin = new PDO('pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=postgres', DB_USER, DB_PASS, $opts);
            $admin->exec('CREATE DATABASE "' . $safeDb . '" ENCODING \'UTF8\'');
            $admin = null;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        }
        $pdo->exec("SET TIME ZONE 'UTC'");                        // store times in UTC
    } else {
        $server = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
        $pdo = new PDO($server, DB_USER, DB_PASS, $opts);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . str_replace('`', '', DB_NAME) . '`');
        $pdo->exec("SET time_zone = '+00:00'");                   // store times in UTC
    }
    install_if_needed($pdo);
    $GLOBALS['db_connected'] = true;
    return $pdo;
}

/** Run a SELECT and return all rows. */
function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Run a SELECT and return the first row (or null). */
function one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

/** Run an INSERT / UPDATE / DELETE. Returns the number of changed rows. */
function run(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

function last_id(): int { return (int) db()->lastInsertId(); }

function begin(): void { if (!db()->inTransaction()) db()->beginTransaction(); }
function commit(): void { if (db()->inTransaction()) db()->commit(); }
function rollback(): void { if (!empty($GLOBALS['db_connected']) && db()->inTransaction()) db()->rollBack(); }

/** True when a PDO error is a duplicate-key error (PostgreSQL 23505 / MySQL 1062 / SQLite UNIQUE). */
function is_duplicate(PDOException $e): bool
{
    return ($e->getCode() === '23505')
        || (($e->errorInfo[0] ?? '') === '23505')
        || (($e->errorInfo[1] ?? 0) == 1062)
        || stripos($e->getMessage(), 'UNIQUE') !== false
        || stripos($e->getMessage(), 'duplicate key') !== false;
}

/** Portable quoted identifier (double quotes for PostgreSQL/SQLite, backticks for MySQL). */
function sql_ident(string $name): string
{
    return DB_DRIVER === 'mysql' ? '`' . $name . '`' : '"' . $name . '"';
}

/** Portable YYYY-MM expression for a timestamp/datetime column. */
function sql_month(string $col): string
{
    return DB_DRIVER === 'pgsql' ? "TO_CHAR($col, 'YYYY-MM')" : "SUBSTR($col, 1, 7)";
}

/* ================================================================== schema */

function schema_sql(): array
{
    // Written for MySQL / MariaDB (the same as database.sql). Converted for SQLite in the tests.
    return [
        "CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(30) NOT NULL UNIQUE, email VARCHAR(120) NOT NULL UNIQUE,
            pw_hash VARCHAR(255) NOT NULL, role VARCHAR(10) NOT NULL, full_name VARCHAR(80), status VARCHAR(20) NOT NULL DEFAULT 'active',
            must_change TINYINT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, last_login DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE students (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL UNIQUE, roll_no VARCHAR(30) NOT NULL UNIQUE, phone VARCHAR(20),
            gender VARCHAR(10), admission_date DATE, FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE staff_profiles (user_id INT PRIMARY KEY, staff_role VARCHAR(40), FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE rooms (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(10) NOT NULL UNIQUE, building VARCHAR(30), floor INT, type VARCHAR(20),
            capacity INT NOT NULL, maintenance TINYINT NOT NULL DEFAULT 0, notes VARCHAR(300)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE room_assignments (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT NOT NULL, room_id INT NOT NULL, start_date DATE, end_date DATE NULL,
            FOREIGN KEY (student_id) REFERENCES students(id), FOREIGN KEY (room_id) REFERENCES rooms(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE user_ver (user_id INT PRIMARY KEY, ver INT NOT NULL DEFAULT 0) ENGINE=InnoDB",
        "CREATE TABLE audit_logs (id INT AUTO_INCREMENT PRIMARY KEY, actor VARCHAR(30), action VARCHAR(60), target VARCHAR(500), ts DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE reset_tokens (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expires DATETIME NOT NULL,
            used TINYINT NOT NULL DEFAULT 0, FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB",
        "CREATE TABLE invites (id INT AUTO_INCREMENT PRIMARY KEY, code_hash CHAR(64) NOT NULL UNIQUE, role VARCHAR(10), email VARCHAR(120), staff_role VARCHAR(40),
            expires DATETIME, used TINYINT NOT NULL DEFAULT 0, created_by VARCHAR(30), created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE rate_hits (id INT AUTO_INCREMENT PRIMARY KEY, k VARCHAR(190) NOT NULL, ts INT NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE meal_attendance (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT NOT NULL, date DATE NOT NULL, meal VARCHAR(10) NOT NULL,
            status VARCHAR(10) NOT NULL, chargeable TINYINT NOT NULL, marked_by VARCHAR(30), UNIQUE (student_id, date, meal),
            FOREIGN KEY (student_id) REFERENCES students(id)) ENGINE=InnoDB",
        "CREATE TABLE rate_plans (id INT AUTO_INCREMENT PRIMARY KEY, breakfast INT NOT NULL, lunch INT NOT NULL, dinner INT NOT NULL, actor VARCHAR(30),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
        "CREATE TABLE billing_periods (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(40) NOT NULL UNIQUE, start_date DATE NOT NULL, end_date DATE NOT NULL,
            due_date DATE NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'open') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE student_bills (id INT AUTO_INCREMENT PRIMARY KEY, period_id INT NOT NULL, student_id INT NOT NULL, rate_b INT, rate_l INT, rate_d INT,
            units_b INT, units_l INT, units_d INT, meals_total INT NOT NULL, UNIQUE (period_id, student_id),
            FOREIGN KEY (period_id) REFERENCES billing_periods(id), FOREIGN KEY (student_id) REFERENCES students(id)) ENGINE=InnoDB",
        "CREATE TABLE bill_adjustments (id INT AUTO_INCREMENT PRIMARY KEY, bill_id INT NOT NULL, amount INT NOT NULL, reason VARCHAR(200), actor VARCHAR(30),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (bill_id) REFERENCES student_bills(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE payments (id INT AUTO_INCREMENT PRIMARY KEY, bill_id INT NOT NULL, amount INT NOT NULL, method VARCHAR(40), reference VARCHAR(100),
            status VARCHAR(12) NOT NULL DEFAULT 'confirmed', demo TINYINT NOT NULL DEFAULT 0, idem VARCHAR(100) NULL UNIQUE, actor VARCHAR(30),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (bill_id) REFERENCES student_bills(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE payment_events (id INT AUTO_INCREMENT PRIMARY KEY, event_id VARCHAR(100) NOT NULL UNIQUE, provider VARCHAR(40),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
        "CREATE TABLE complaints (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT NOT NULL, category VARCHAR(40), room VARCHAR(10), subject VARCHAR(150),
            description TEXT, urgency VARCHAR(10), contact_pref VARCHAR(10), status VARCHAR(25) NOT NULL DEFAULT 'Submitted', assigned_to INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP, resolved_at DATETIME NULL,
            FOREIGN KEY (student_id) REFERENCES students(id), FOREIGN KEY (assigned_to) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE complaint_attachments (id INT AUTO_INCREMENT PRIMARY KEY, complaint_id INT NOT NULL, stored_name VARCHAR(64), mime VARCHAR(20),
            FOREIGN KEY (complaint_id) REFERENCES complaints(id)) ENGINE=InnoDB",
        "CREATE TABLE complaint_history (id INT AUTO_INCREMENT PRIMARY KEY, complaint_id INT NOT NULL, status VARCHAR(25), note TEXT, is_public TINYINT NOT NULL DEFAULT 1,
            actor VARCHAR(30), created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (complaint_id) REFERENCES complaints(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE notifications (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(80), message VARCHAR(500), link VARCHAR(40),
            is_read TINYINT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE student_profiles (student_id INT PRIMARY KEY, department VARCHAR(80), emergency_name VARCHAR(80), emergency_phone VARCHAR(20),
            photo_name VARCHAR(64), FOREIGN KEY (student_id) REFERENCES students(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE attendance_flags (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT NOT NULL, date DATE NOT NULL, meal VARCHAR(10) NOT NULL, note VARCHAR(300),
            status VARCHAR(10) NOT NULL DEFAULT 'open', resolution VARCHAR(400), resolved_by VARCHAR(30), created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (student_id, date, meal), FOREIGN KEY (student_id) REFERENCES students(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE INDEX ix_att_date ON meal_attendance (date, meal)",
        "CREATE INDEX ix_rate_k ON rate_hits (k, ts)",
        "CREATE INDEX ix_assign_room ON room_assignments (room_id, end_date)",
        "CREATE INDEX ix_notes_user ON notifications (user_id, id)",
    ];
}

function to_sqlite(string $sql): string
{
    $sql = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
    return preg_replace('/\)\s*ENGINE=InnoDB.*$/s', ')', $sql);
}

function to_pgsql(string $sql): string
{
    $sql = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'SERIAL PRIMARY KEY', $sql);
    $sql = str_replace('DATETIME', 'TIMESTAMP', $sql);
    $sql = str_replace('TINYINT', 'SMALLINT', $sql);
    return preg_replace('/\)\s*ENGINE=InnoDB.*$/s', ')', $sql);
}

function install_if_needed(PDO $pdo): void
{
    if (DB_DRIVER === 'pgsql') {
        $exists = (bool) $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'users'")->fetchColumn();
        $users = $exists ? (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() : -1;
    } else {
        try {
            $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        } catch (PDOException $e) {
            $users = -1;                              // tables missing: create everything
        }
    }
    if ($users === -1) {
        foreach (schema_sql() as $sql) {
            $ddl = DB_DRIVER === 'sqlite' ? to_sqlite($sql) : (DB_DRIVER === 'pgsql' ? to_pgsql($sql) : $sql);
            $pdo->exec($ddl);
        }
    }
    if ($users <= 0) {
        seed_demo_data($pdo);                     // empty database (e.g. database.sql was imported): add the demo accounts
    }
}

/* ================================================================== demo data (fictional) */

function seed_demo_data(PDO $pdo): void
{
    $pdo->beginTransaction();
    $ins = fn(string $sql, array $p) => $pdo->prepare($sql)->execute($p);
    $now = now_utc();
    $ins('INSERT INTO users (username, email, pw_hash, role, full_name, created_at) VALUES (?,?,?,?,?,?)',
        ['admin', 'admin@demo.local', password_hash('Admin@12345', PASSWORD_DEFAULT), 'ADMIN', 'Demo Admin', $now]);
    $ins('INSERT INTO users (username, email, pw_hash, role, full_name, created_at) VALUES (?,?,?,?,?,?)',
        ['warden', 'warden@demo.local', password_hash('Staff@12345', PASSWORD_DEFAULT), 'STAFF', 'Demo Warden', $now]);
    $wardenId = (int) $pdo->lastInsertId();
    $ins('INSERT INTO staff_profiles (user_id, staff_role) VALUES (?, ?)', [$wardenId, 'Hostel Warden']);

    $studentPw = password_hash('Student@12345', PASSWORD_DEFAULT);
    $sids = [];
    for ($i = 1; $i <= 5; $i++) {
        $ins('INSERT INTO users (username, email, pw_hash, role, full_name, created_at) VALUES (?,?,?,?,?,?)',
            ["student$i", "student$i@demo.local", $studentPw, 'STUDENT', "Demo Student $i", $now]);
        $uid = (int) $pdo->lastInsertId();
        $ins('INSERT INTO students (user_id, roll_no, phone, gender, admission_date) VALUES (?,?,?,?,?)',
            [$uid, sprintf('DEMO-2026-%03d', $i), '0300-0000000', 'Male', '2026-09-01']);
        $sids[] = (int) $pdo->lastInsertId();
    }
    foreach ([['A-101', 'Single', 1], ['A-102', 'Double', 2], ['A-103', 'Triple', 3], ['B-201', 'Double', 2]] as [$code, $type, $cap]) {
        $ins('INSERT INTO rooms (code, building, floor, type, capacity) VALUES (?,?,?,?,?)', [$code, $code[0], (int) $code[2], $type, $cap]);
    }
    // mess rates (Rs. 150 / 250 / 250 stored as paisa) and one billing period
    $ins('INSERT INTO rate_plans (breakfast, lunch, dinner, actor, created_at) VALUES (15000, 25000, 25000, ?, ?)', ['seed', $now]);
    $ins('INSERT INTO billing_periods (name, start_date, end_date, due_date) VALUES (?,?,?,?)', ['October 2026', '2026-10-01', '2026-10-31', '2026-11-10']);

    // attendance from 1 October until today
    $att = $pdo->prepare('INSERT INTO meal_attendance (student_id, date, meal, status, chargeable, marked_by) VALUES (?,?,?,?,?,?)');
    $day = new DateTime('2026-10-01');
    $end = new DateTime(today_pk());
    for ($n = 0; $day <= $end; $n++, $day->modify('+1 day')) {
        foreach ($sids as $sid) {
            foreach (['breakfast', 'lunch', 'dinner'] as $i => $meal) {
                $k = $sid * 3 + $n + $i;
                $st = $k % 7 === 0 ? 'absent' : ($k % 11 === 0 ? 'excused' : 'present');
                $att->execute([$sid, $day->format('Y-m-d'), $meal, $st, $st === 'present' ? 1 : 0, 'seed']);
            }
        }
    }
    // four example complaints
    $demo = [['Water supply', 'No water on 2nd floor', 'Urgent', 'In Progress'], ['Internet', 'Wi-Fi drops every evening', 'Normal', 'Submitted'],
             ['Mess / food quality', 'Rice undercooked at dinner', 'Normal', 'Resolved'], ['Furniture / fixtures', 'Broken chair', 'Low', 'Closed']];
    foreach ($demo as $i => [$cat, $sub, $urg, $st]) {
        $ins('INSERT INTO complaints (student_id, category, room, subject, description, urgency, contact_pref, status, assigned_to, resolved_at, created_at)
              VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$sids[$i], $cat, 'A-10' . ($i + 1), $sub, 'Fictional demo complaint: ' . $sub, $urg, 'In-app', $st,
             $st === 'Submitted' ? null : $wardenId, in_array($st, ['Resolved', 'Closed']) ? '2026-11-20 10:00:00' : null, '2026-11-18 09:00:00']);
        $cid = (int) $pdo->lastInsertId();
        $ins('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?,?,?,1,?,?)', [$cid, 'Submitted', 'Complaint submitted', 'student', '2026-11-18 09:00:00']);
        if ($st !== 'Submitted') {
            $ins('INSERT INTO complaint_history (complaint_id, status, note, is_public, actor, created_at) VALUES (?,?,?,1,?,?)', [$cid, $st, 'We are looking into this.', 'warden', '2026-11-19 09:00:00']);
        }
    }
    $pdo->commit();
}
