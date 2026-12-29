-- Course Term Project version 16122026
-- Hostel Management Portal: PostgreSQL 15+ database (UTF-8).
-- You do NOT have to import this file: the portal creates the database and tables by itself the first time you open it.
-- If you prefer pgAdmin / psql: create database `hostel_portal`, then run this file against it.
-- The demo accounts are added automatically when the site is first opened.

CREATE TABLE IF NOT EXISTS users (
  id SERIAL PRIMARY KEY,
  username VARCHAR(30) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  pw_hash VARCHAR(255) NOT NULL,
  role VARCHAR(10) NOT NULL,
  full_name VARCHAR(80),
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  must_change SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_login TIMESTAMP NULL
);

CREATE TABLE IF NOT EXISTS students (
  id SERIAL PRIMARY KEY,
  user_id INT NOT NULL UNIQUE REFERENCES users(id),
  roll_no VARCHAR(30) NOT NULL UNIQUE,
  phone VARCHAR(20),
  gender VARCHAR(10),
  admission_date DATE
);

CREATE TABLE IF NOT EXISTS staff_profiles (
  user_id INT PRIMARY KEY REFERENCES users(id),
  staff_role VARCHAR(40)
);

CREATE TABLE IF NOT EXISTS rooms (
  id SERIAL PRIMARY KEY,
  code VARCHAR(10) NOT NULL UNIQUE,
  building VARCHAR(30),
  floor INT,
  type VARCHAR(20),
  capacity INT NOT NULL,
  maintenance SMALLINT NOT NULL DEFAULT 0,
  notes VARCHAR(300)
);

CREATE TABLE IF NOT EXISTS room_assignments (
  id SERIAL PRIMARY KEY,
  student_id INT NOT NULL REFERENCES students(id),
  room_id INT NOT NULL REFERENCES rooms(id),
  start_date DATE,
  end_date DATE NULL
);

CREATE TABLE IF NOT EXISTS user_ver (
  user_id INT PRIMARY KEY,
  ver INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id SERIAL PRIMARY KEY,
  actor VARCHAR(30),
  action VARCHAR(60),
  target VARCHAR(500),
  ts TIMESTAMP
);

CREATE TABLE IF NOT EXISTS reset_tokens (
  id SERIAL PRIMARY KEY,
  user_id INT NOT NULL REFERENCES users(id),
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires TIMESTAMP NOT NULL,
  used SMALLINT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS invites (
  id SERIAL PRIMARY KEY,
  code_hash CHAR(64) NOT NULL UNIQUE,
  role VARCHAR(10),
  email VARCHAR(120),
  staff_role VARCHAR(40),
  expires TIMESTAMP,
  used SMALLINT NOT NULL DEFAULT 0,
  created_by VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rate_hits (
  id SERIAL PRIMARY KEY,
  k VARCHAR(190) NOT NULL,
  ts INT NOT NULL
);

CREATE TABLE IF NOT EXISTS meal_attendance (
  id SERIAL PRIMARY KEY,
  student_id INT NOT NULL REFERENCES students(id),
  date DATE NOT NULL,
  meal VARCHAR(10) NOT NULL,
  status VARCHAR(10) NOT NULL,
  chargeable SMALLINT NOT NULL,
  marked_by VARCHAR(30),
  UNIQUE (student_id, date, meal)
);

CREATE TABLE IF NOT EXISTS rate_plans (
  id SERIAL PRIMARY KEY,
  breakfast INT NOT NULL,
  lunch INT NOT NULL,
  dinner INT NOT NULL,
  actor VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS billing_periods (
  id SERIAL PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  due_date DATE NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'open'
);

CREATE TABLE IF NOT EXISTS student_bills (
  id SERIAL PRIMARY KEY,
  period_id INT NOT NULL REFERENCES billing_periods(id),
  student_id INT NOT NULL REFERENCES students(id),
  rate_b INT,
  rate_l INT,
  rate_d INT,
  units_b INT,
  units_l INT,
  units_d INT,
  meals_total INT NOT NULL,
  UNIQUE (period_id, student_id)
);

CREATE TABLE IF NOT EXISTS bill_adjustments (
  id SERIAL PRIMARY KEY,
  bill_id INT NOT NULL REFERENCES student_bills(id),
  amount INT NOT NULL,
  reason VARCHAR(200),
  actor VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS payments (
  id SERIAL PRIMARY KEY,
  bill_id INT NOT NULL REFERENCES student_bills(id),
  amount INT NOT NULL,
  method VARCHAR(40),
  reference VARCHAR(100),
  status VARCHAR(12) NOT NULL DEFAULT 'confirmed',
  demo SMALLINT NOT NULL DEFAULT 0,
  idem VARCHAR(100) NULL UNIQUE,
  actor VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS payment_events (
  id SERIAL PRIMARY KEY,
  event_id VARCHAR(100) NOT NULL UNIQUE,
  provider VARCHAR(40),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS complaints (
  id SERIAL PRIMARY KEY,
  student_id INT NOT NULL REFERENCES students(id),
  category VARCHAR(40),
  room VARCHAR(10),
  subject VARCHAR(150),
  description TEXT,
  urgency VARCHAR(10),
  contact_pref VARCHAR(10),
  status VARCHAR(25) NOT NULL DEFAULT 'Submitted',
  assigned_to INT NULL REFERENCES users(id),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at TIMESTAMP NULL
);

CREATE TABLE IF NOT EXISTS complaint_attachments (
  id SERIAL PRIMARY KEY,
  complaint_id INT NOT NULL REFERENCES complaints(id),
  stored_name VARCHAR(64),
  mime VARCHAR(20)
);

CREATE TABLE IF NOT EXISTS complaint_history (
  id SERIAL PRIMARY KEY,
  complaint_id INT NOT NULL REFERENCES complaints(id),
  status VARCHAR(25),
  note TEXT,
  is_public SMALLINT NOT NULL DEFAULT 1,
  actor VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notifications (
  id SERIAL PRIMARY KEY,
  user_id INT NOT NULL REFERENCES users(id),
  title VARCHAR(80),
  message VARCHAR(500),
  link VARCHAR(40),
  is_read SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS student_profiles (
  student_id INT PRIMARY KEY REFERENCES students(id),
  department VARCHAR(80),
  emergency_name VARCHAR(80),
  emergency_phone VARCHAR(20),
  photo_name VARCHAR(64)
);

CREATE TABLE IF NOT EXISTS attendance_flags (
  id SERIAL PRIMARY KEY,
  student_id INT NOT NULL REFERENCES students(id),
  date DATE NOT NULL,
  meal VARCHAR(10) NOT NULL,
  note VARCHAR(300),
  status VARCHAR(10) NOT NULL DEFAULT 'open',
  resolution VARCHAR(400),
  resolved_by VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (student_id, date, meal)
);

CREATE INDEX IF NOT EXISTS ix_att_date ON meal_attendance (date, meal);
CREATE INDEX IF NOT EXISTS ix_rate_k ON rate_hits (k, ts);
CREATE INDEX IF NOT EXISTS ix_assign_room ON room_assignments (room_id, end_date);
CREATE INDEX IF NOT EXISTS ix_notes_user ON notifications (user_id, id);
