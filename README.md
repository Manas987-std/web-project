# Hostel Management Portal – University of Sargodha
Course Term Project version 16122026

A web portal for hostel mess attendance, mess bills, rooms and complaints, with three roles: **Student**, **Staff** and **Admin**.
Written in plain **HTML5, CSS, JavaScript, PHP and MySQL (PDO)**. No frameworks and no libraries.

---

## 1. How to run it (XAMPP on Windows)

1. Install **XAMPP** (it includes Apache, PHP 8 and MySQL/MariaDB).
2. Copy the whole `hostel_portal` folder into `C:\xampp\htdocs\`, so you have `C:\xampp\htdocs\hostel_portal\index.php`.
3. Open the **XAMPP Control Panel** and press **Start** next to **Apache** and **MySQL**.
4. Open your browser at **http://localhost/hostel_portal/**

That's all. On the first visit, the portal creates the `hostel_portal` database, all tables and some demo data by itself.
(If you prefer, you can import `database.sql` in phpMyAdmin first. It works the same way.)

**Demo accounts**

| Portal  | Username   | Password        |
|---------|------------|-----------------|
| Admin   | `admin`    | `Admin@12345`   |
| Staff   | `warden`   | `Staff@12345`   |
| Student | `student1` … `student5` | `Student@12345` |

**If MySQL has a password** (by default XAMPP's `root` user has none), open `includes/config.php` and change `DB_PASS`.

**Start again with fresh demo data:** in phpMyAdmin, drop the `hostel_portal` database, then reload the site.

---

## 2. Folder structure

```
hostel_portal/
├── index.php            main page (HTML5 shell) + writes the visit log on every load
├── api.php              front controller: every api/... request is routed to one PHP function
├── .htaccess            sends api/... to api.php, blocks private folders
├── database.sql         the MySQL tables (optional import)
├── includes/            PHP code (not reachable from the browser)
│   ├── config.php       settings (database login, session timeout, upload limits)
│   ├── db.php           PDO connection, prepared-statement helpers, table creation, demo data
│   ├── helpers.php      JSON replies + htmlspecialchars(), sessions, access checks, rate limits, e-mail, CSV
│   ├── validator.php    server-side validation rules (the same rules the browser uses)
│   ├── auth.php         login, logout, register, forgot/reset/change password, staff and admin accounts
│   ├── rooms.php        rooms and students (add, edit, import CSV, export CSV, check-out)
│   ├── finance.php      meal attendance, mess rates, billing periods, bills, payments
│   ├── complaints.php   complaints with photo uploads, notes, notifications
│   ├── profile.php      student profile + photo, attendance reports, reminders
│   ├── reports.php      12 reports + CSV export, dashboard charts
│   └── assistant.php    help assistant (searches the hostel guide)
├── static/
│   ├── css/app.css      our own stylesheet
│   ├── js/              validate.js (client validation), ui.js, pages.js, app.js
│   ├── media/           HTML5 video (mp4 + webm + captions) and audio chime (ogg + m4a)
│   ├── fonts/, assets/  fonts, logo and pictures
├── kb/hostel_guide.md   text the help assistant answers from
├── logs/                visits.log (visit log), error.log, outbox.log (private)
└── uploads/             complaint photos and profile photos (private)
```

---

## 3. How a request works (simple version)

1. The browser opens `index.php`. It sends the HTML5 page and writes one line to `logs/visits.log`.
2. JavaScript (`static/js/app.js`) draws the screens and calls the server **asynchronously** with `fetch('api/rooms')`.
3. Apache sends `api/rooms` to `api.php?route=rooms` (see `.htaccess`).
4. `api.php` finds the function for that route, for example `api_rooms()` in `includes/rooms.php`.
5. That function:
   - checks who is signed in and their role (`need('ADMIN', 'STAFF')`);
   - validates the input (`new V($data)`);
   - runs SQL with **PDO prepared statements** (`q('SELECT ... WHERE id = ?', [$id])`);
   - replies with `send_json()`, which passes every text through **`htmlspecialchars()`**.
6. JavaScript receives the JSON and updates the page (DOM manipulation) without reloading it.

---

## 4. Assignment requirement checklist

| Requirement | Where it is |
|---|---|
| **HTML5** valid structure | `index.php` (`<!DOCTYPE html>`, `lang`, `meta charset/viewport`, landmarks `header`/`main`/`nav`/`footer`, `dialog`, labels on every field) |
| User-friendly **HTML forms** | built by `Form.field()` in `static/js/validate.js`: labels, hints, required marks, live error messages, password strength meter, show/hide password |
| At least one **HTML5 multimedia** feature | `<video>` with mp4 + webm sources, poster and `<track>` captions behind the sign-in screen, with a play/pause button (`static/js/app.js` → `auth()` and `tourVideo()`); `<audio>` chime in `index.php`, played after sign-in and when a new notification arrives (`App.chime()`) |
| **Own external CSS** | `static/css/app.css` (no CSS framework) |
| **Async JavaScript + DOM manipulation** | `api()` in `static/js/ui.js` uses `fetch` with `async/await`; pages are built and updated in the DOM in `pages.js` / `app.js` (tables, dialogs, charts, notifications polling) |
| **Client-side validation (JS + regex)** | `static/js/validate.js`: rules downloaded from `api/rules`, checked with `RegExp` on input/blur/submit, e.g. phone `^(03[0-9]{2}-?[0-9]{7}|\+923[0-9]{9})$` |
| **PHP** handles database, file uploads, validation, logic | `includes/*.php`; uploads in `complaints.php` (`api_complaint_add`) and `profile.php` (`api_photo_upload`): size limit, real type checked from the file's first bytes, random file names |
| **MySQL CRUD with PDO** | Create: add room/student/complaint · Read: lists and reports · Update: edit room, edit student, complaint status · Delete: `api_room_delete()` in `rooms.php` |
| **Prepared statements** for user input | every query goes through `q()`, `one()`, `run()` in `includes/db.php` (`prepare()` + `execute()`), `ATTR_EMULATE_PREPARES = false` |
| **`htmlspecialchars()`** on output | `clean_out()` / `send_json()` in `includes/helpers.php`; all input is validated by `includes/validator.php` |
| Bonus: **registration** | `api_register()` in `auth.php` (students only; staff and admin accounts are created by an administrator) |
| Bonus: **login / logout** | `api_login()`, `api_logout()` in `auth.php` |
| Bonus: **password hashing** | `password_hash()` / `password_verify()` in `auth.php` and `rooms.php` |
| Bonus: **session timeout** | `need()` in `helpers.php`: signed out after 30 minutes without activity and after 8 hours in any case (`config.php`) |
| First line of every PHP file | `<?php // Course Term Project version 16122026` |
| Log file when the main page loads | `index.php` appends `timestamp | username | user agent` to `logs/visits.log` (plain text). The username is `guest` when nobody is signed in |

**Extra security:** CSRF header check on every change, login rate limiting, session ID regenerated at login, httpOnly + SameSite cookies,
private folders blocked by `.htaccess`, a Content-Security-Policy, and CSV formula-injection protection.

---

## 5. Testing

The PHP code was tested automatically: 52 API tests (validation, roles, billing, payments, uploads, reports, sessions, escaping,
SQL injection, visit log) and browser tests of every page for all three roles, with the site running inside a sub-folder like XAMPP's `htdocs/hostel_portal`.
