/* Every page of the portal, and the actions their buttons trigger.
 * Each page renders into #content. Every form is built with Form.field() and checked by Form.attach(),
 * using the same rules the server enforces. */
'use strict';

const render = (c, html) => { c.innerHTML = `<div class="page">${html}</div>`; return c.firstElementChild; };
const isAdmin = () => App.user?.role === 'ADMIN';
const cache = {};

const Pages = {
  /* =========================================================== ADMIN / STAFF */
  async dashboard(c) {
    const from = new Date(Date.now() - 180 * 864e5).toISOString().slice(0, 10);
    const [d, s, a] = await Promise.all([api('api/dashboard'), api('api/complaints/stats'), api('api/analytics?date_from=' + from)]);
    const day = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Karachi' });
    const el = render(c, `<section class="welcome"><h2>Welcome back, ${esc((App.user.name || App.user.username).split(' ')[0])}</h2><p>${day} · Mess services overview for all hostels</p><img src="static/assets/images/campus_building.svg" alt=""></section>
      <div class="stats">
        ${stat('Resident students', d.students, 'cap', '', '', 'students')}
        ${stat('Available beds', d.available_beds, 'bed', 'green', `${d.occupancy_pct}% occupancy`, 'rooms')}
        ${stat('Meals today', a.meals_today, 'meal', 'gold', 'chargeable', 'attendance')}
        ${stat('Open complaints', s.open, 'chat', s.urgent ? 'red' : '', `${s.urgent} urgent · avg ${s.avg_hours} h`, 'complaints')}
        ${a.revenue_total !== null ? stat('Collected (real)', rupees(a.revenue_total), 'card', 'green', 'last 6 months', 'payments') + stat('Outstanding dues', rupees(a.outstanding), 'alert', a.outstanding ? 'red' : 'green', 'after real payments', 'payments') : ''}
      </div>
      <div class="charts">${a.collections ? barChart('Mess collections by month (Rs.)', a.collections, rupees) : ''}${barChart('Daily chargeable meals (last 14 days)', a.daily_meals)}${barChart('Students by room type', a.occupancy)}${barChart('Complaints by status', a.complaint_status)}</div>
      <div class="card"><div class="card-head"><div><h3>Recent activity</h3><p>Latest actions recorded in the audit log.</p></div></div><div id="recent"></div></div>`);
    table($('#recent', el), { rows: d.recent, search: false, page: 8, empty: 'No activity yet.',
      cols: [{ key: 'actor', label: 'Who', render: r => esc(r.actor || 'self-service') }, { key: 'action', label: 'Action', render: r => esc(title(r.action)) }, { key: 'target', label: 'Details' }, { key: 'ts', label: 'When', render: r => fmtTime(r.ts) }] });
  },

  async staff(c) {
    const [d, inv] = await Promise.all([api('api/staff'), api('api/invites')]); cache.staffRoles = d.staff_roles;
    const el = render(c, pageHead('Staff management', 'Create staff accounts, send password links and manage access. Only administrators see this page.',
      `<button type="button" class="btn" data-act="invite">${icon('key')}Registration invitation</button><button type="button" class="btn primary" data-act="staff-add">${icon('plus')}Add staff member</button>`) +
      `<div class="card"><div id="staff-t"></div></div><div class="card"><div class="card-head"><div><h3>Invitations</h3><p>Single-use codes, bound to one email, valid for 48 hours. Codes are never stored in readable form.</p></div></div><div id="inv-t"></div></div>`);
    table($('#staff-t', el), { rows: d.rows, empty: 'No staff yet.',
      cols: [{ key: 'full_name', label: 'Name', render: r => `<b>${esc(r.full_name || r.username)}</b><span class="sub">${esc(r.username)}</span>` },
        { key: 'email', label: 'Email' }, { key: 'staff_role', label: 'Role', text: r => r.staff_role || r.role, render: r => esc(r.staff_role || title(r.role.toLowerCase())) },
        { key: 'status', label: 'Status', render: r => badge(r.status) }, { key: 'last_login', label: 'Last sign-in', render: r => r.last_login ? fmtTime(r.last_login) : '<span class="sub">Never</span>' },
        { key: 'id', label: 'Actions', nosort: true, cls: 'actions', render: r => r.role !== 'STAFF' ? '<span class="sub">Administrator</span>' :
          `${r.status !== 'inactive' ? `<button type="button" class="btn sm" data-act="staff-reset" data-id="${r.id}" data-name="${esc(r.username)}">${icon('mail')}Send link</button>` : ''}<button type="button" class="btn sm ${r.status === 'inactive' ? '' : 'danger'}" data-act="staff-status" data-id="${r.id}" data-name="${esc(r.username)}" data-to="${r.status === 'inactive' ? 'active' : 'inactive'}">${r.status === 'inactive' ? 'Activate' : 'Deactivate'}</button>` }] });
    table($('#inv-t', el), { rows: inv, search: false, page: 5, empty: 'No invitations created yet.',
      cols: [{ key: 'email', label: 'Email' }, { key: 'role', label: 'Account', render: r => esc(title(r.role.toLowerCase())) + (r.staff_role ? `<span class="sub">${esc(r.staff_role)}</span>` : '') },
        { key: 'expires', label: 'Expires', render: r => fmtTime(r.expires.slice(0, 19).replace('T', ' ')) },
        { key: 'used', label: 'Status', render: r => r.used ? badge('Used', 'grey') : new Date(r.expires) < new Date() ? badge('Expired', 'red') : badge('Open', 'amber') }, { key: 'created_by', label: 'Created by' }] });
  },

  async rooms(c) {
    const rows = await api('api/rooms'); cache.rooms = rows;
    const sum = k => rows.reduce((t, r) => t + (r[k] || 0), 0);
    const el = render(c, pageHead('Rooms', 'Occupancy is calculated from live allocations – it can never exceed a room\'s capacity.', isAdmin() ? `<button type="button" class="btn primary" data-act="room-form">${icon('plus')}Add room</button>` : '') +
      `<div class="stats">${stat('Rooms', rows.length, 'bed')}${stat('Total beds', sum('capacity'), 'bed', '')}${stat('Occupied beds', sum('occupied'), 'users', 'gold')}${stat('Free beds', rows.filter(r => !r.maintenance).reduce((t, r) => t + r.available, 0), 'check', 'green')}</div>
      <div class="card"><div id="rooms-t"></div></div>`);
    table($('#rooms-t', el), { rows, empty: 'No rooms yet.', emptyHint: isAdmin() ? 'Use "Add room" to create the first one.' : '',
      filter: { label: 'Filter by status', all: 'All statuses', options: ['Available', 'Partially Occupied', 'Full', 'Maintenance'], test: (r, v) => r.status === v },
      cols: [{ key: 'code', label: 'Room', render: r => `<b>${esc(r.code)}</b>${r.notes ? `<span class="sub">${esc(r.notes)}</span>` : ''}` },
        { key: 'building', label: 'Block / floor', render: r => `${esc(r.building || '—')}${r.floor != null ? ` · Floor ${esc(r.floor)}` : ''}` }, { key: 'type', label: 'Type' },
        { key: 'occupied', label: 'Occupancy', sortVal: r => r.occupied / r.capacity, render: r => `${r.occupied} / ${r.capacity}<div class="bar ${r.occupied >= r.capacity ? 'full' : ''}"><i style="width:${100 * r.occupied / r.capacity}%"></i></div>` },
        { key: 'available', label: 'Free', num: true }, { key: 'status', label: 'Status', render: r => badge(r.status) },
        { key: 'id', label: '', nosort: true, cls: 'actions', render: r => `<button type="button" class="btn sm" data-act="room-view" data-id="${r.id}">View</button>${isAdmin() ? `<button type="button" class="btn sm" data-act="room-form" data-id="${r.id}">Edit</button><button type="button" class="btn sm danger" data-act="room-del" data-id="${r.id}" data-name="${esc(r.code)}">Delete</button>` : ''}` }] });
  },

  async students(c) {
    const d = await api('api/students?per_page=500'); const rows = d.rows; cache.students = rows; const adm = isAdmin();
    const el = render(c, pageHead('Students', adm ? 'Admit, edit, allocate rooms and check out residents. Records are never deleted.' : 'Resident list and room allocation. Contact details are visible to administrators only.',
      adm ? `<a class="btn" href="api/students.csv" download>${icon('download')}Export CSV</a><button type="button" class="btn" data-act="stu-import">${icon('upload')}Import CSV</button><button type="button" class="btn primary" data-act="stu-form">${icon('plus')}Add student</button>` : '') +
      `<div class="stats">${stat('Active', rows.filter(r => r.status === 'active').length, 'cap', 'green')}${stat('Invited (not activated)', rows.filter(r => r.status === 'invited').length, 'mail', 'gold')}${stat('Without a room', rows.filter(r => !r.room && r.status !== 'checked_out').length, 'bed', 'red')}${stat('Checked out', rows.filter(r => r.status === 'checked_out').length, 'logout', '')}</div>
      <div class="card"><div id="stu-t"></div></div>`);
    table($('#stu-t', el), { rows, empty: 'No students yet.', emptyHint: adm ? 'Add a student or import a CSV file.' : '',
      filter: { label: 'Filter by status', all: 'All statuses', options: [['active', 'Active'], ['invited', 'Invited'], ['checked_out', 'Checked out']], test: (r, v) => r.status === v },
      cols: [{ key: 'roll_no', label: 'Roll no.' }, { key: 'full_name', label: 'Name', render: r => `<b>${esc(r.full_name)}</b><span class="sub">${esc(r.username)}${adm && r.email ? ' · ' + esc(r.email) : ''}</span>` },
        ...(adm ? [{ key: 'phone', label: 'Contact', render: r => esc(r.phone || '—') }] : []),
        { key: 'room', label: 'Room', render: r => r.room ? `<b>${esc(r.room)}</b>` : '<span class="sub">Not assigned</span>' }, { key: 'status', label: 'Status', render: r => badge(r.status) },
        { key: 'id', label: '', nosort: true, cls: 'actions', render: r => r.status === 'checked_out' ? '<span class="sub">Record kept</span>' :
          `<button type="button" class="btn sm" data-act="stu-room" data-id="${r.id}" data-name="${esc(r.full_name)}">${r.room ? 'Transfer' : 'Assign room'}</button>` + (adm ? `<button type="button" class="btn sm" data-act="stu-form" data-id="${r.id}">Edit</button>${r.status === 'invited' ? `<button type="button" class="btn sm" data-act="stu-invite" data-id="${r.id}" data-name="${esc(r.full_name)}">Send link</button>` : ''}<button type="button" class="btn sm danger" data-act="stu-out" data-id="${r.id}" data-name="${esc(r.full_name)}">Check out</button>` : '') }] });
  },

  async attendance(c) {
    const el = render(c, pageHead('Meal attendance', 'Only <b>present</b> meals are billed. Changing a saved entry needs a reason and is written to the audit log.') +
      `<form class="card" id="att-pick"><div class="form-grid" style="align-items:end">
        ${Form.field({ name: 'date', label: 'Date', notFuture: true, value: todayPK() })}
        ${Form.field({ name: 'meal', label: 'Meal', kind: 'choice', options: [['breakfast', 'Breakfast'], ['lunch', 'Lunch'], ['dinner', 'Dinner']], value: cache.meal || 'breakfast', placeholderOption: false })}
        <div class="field"><label>&nbsp;</label><button type="submit" class="btn primary">Load students</button><div class="field-error"></div></div></div></form><div id="att-body"></div>`);
    Form.attach($('#att-pick', el), { submit: v => { cache.meal = v.meal; return loadAttendance(v.date, v.meal); } });
    await loadAttendance(todayPK(), cache.meal || 'breakfast');
  },

  async flags(c) {
    const rows = await api('api/attendance/flags');
    const el = render(c, pageHead('Attendance flags', 'Students report attendance mistakes here. Accepting a report can correct the entry in the same step (logged with the report number).') +
      `<div class="stats">${stat('Open reports', rows.filter(r => r.status === 'open').length, 'flag', 'gold')}${stat('Accepted', rows.filter(r => r.status === 'accepted').length, 'check', 'green')}${stat('Rejected', rows.filter(r => r.status === 'rejected').length, 'x', 'red')}</div><div class="card"><div id="flag-t"></div></div>`);
    cache.flags = rows;
    table($('#flag-t', el), { rows, empty: 'No reports from students.', emptyHint: 'When a student reports a wrong entry, it appears here.',
      cols: [{ key: 'full_name', label: 'Student', render: r => `<b>${esc(r.full_name)}</b><span class="sub">${esc(r.roll_no)}</span>` },
        { key: 'date', label: 'Entry', render: r => `${fmtDate(r.date)}<span class="sub">${esc(title(r.meal))}</span>` }, { key: 'current', label: 'Recorded as', render: r => r.current ? badge(r.current) : '—' },
        { key: 'note', label: "Student's note" }, { key: 'status', label: 'Status', render: r => badge(r.status) + (r.resolution ? `<span class="sub">${esc(r.resolution)}</span>` : '') },
        { key: 'id', label: '', nosort: true, cls: 'actions', render: r => r.status === 'open' ? `<button type="button" class="btn sm primary" data-act="flag-resolve" data-id="${r.id}">Review</button>` : '' }] });
  },

  async payments(c) {
    const cfg = await api('api/rates'), r = cfg.rates || {}, adm = isAdmin(); cache.periods = cfg.periods;
    const el = render(c, pageHead('Billing & payments', 'Mess charges only (no room rent). Amounts in Pakistani Rupees. Bill = chargeable meals × the rate frozen when the bill is issued + adjustments.',
      adm ? `<button type="button" class="btn" data-act="reminders">${icon('bell')}Send due reminders</button>` : '') +
      (adm ? `<div class="cols"><form class="card" id="rates-f"><div class="card-head"><div><h3>Mess rates per meal</h3><p>New rates apply to bills issued from now on. Issued bills keep their rates.</p></div></div>
          <div class="form-grid three">${['breakfast', 'lunch', 'dinner'].map(m => Form.field({ name: m, rule: 'rate', label: title(m) + ' (Rs.)', value: (r[m] || 0) / 100 })).join('')}</div>
          <div class="form-actions"><button type="submit" class="btn primary">Save rates</button></div></form>
        <form class="card" id="period-f"><div class="card-head"><div><h3>New billing period</h3><p>Periods cannot overlap and can be at most 62 days long.</p></div></div>
          <div class="form-grid">${Form.field({ name: 'name', rule: 'period_name', placeholder: 'e.g. November 2026', wide: true })}${Form.field({ name: 'start_date', label: 'Start date', rule: 'date' })}${Form.field({ name: 'end_date', label: 'End date', rule: 'date', after: 'start_date' })}${Form.field({ name: 'due_date', label: 'Payment due date', rule: 'date', after: 'end_date' })}</div>
          <div class="form-actions"><button type="submit" class="btn primary">Create period</button></div></form></div>` : '') +
      `<div class="card"><div class="card-head"><div><h3>Billing periods</h3><p>Issuing a period freezes the rates into each bill and locks attendance for those dates.</p></div></div><div id="per-t"></div></div>
       <div class="card"><div class="card-head"><div><h3>Student bills</h3><p>Paid and balance count real payments only. Demo (sandbox) payments are listed separately and never settle a bill.</p></div></div><div id="bill-t"></div></div>`);
    table($('#per-t', el), { rows: cfg.periods, search: false, page: 6, empty: 'No billing periods yet.',
      cols: [{ key: 'name', label: 'Period', render: p => `<b>${esc(p.name)}</b>` }, { key: 'start_date', label: 'Dates', render: p => `${fmtDate(p.start_date)} – ${fmtDate(p.end_date)}` },
        { key: 'due_date', label: 'Due', render: p => fmtDate(p.due_date) }, { key: 'status', label: 'Status', render: p => badge(p.status) },
        { key: 'id', label: '', nosort: true, cls: 'actions', render: p => adm && p.status === 'open' ? (p.end_date < todayPK() ? `<button type="button" class="btn sm primary" data-act="issue" data-id="${p.id}" data-name="${esc(p.name)}">Issue bills</button>` : `<span class="sub">Can be issued after ${fmtDate(p.end_date)}</span>`) : '' }] });
    if (adm) {
      Form.attach($('#rates-f', el), { submit: async v => { await post('api/rates', v); toast('New rates saved. Already-issued bills are unchanged.'); } });
      Form.attach($('#period-f', el), {
        check: v => {
          const e = {}; if (v.start_date && v.end_date && (new Date(v.end_date) - new Date(v.start_date)) / 864e5 + 1 > 62) e.end_date = 'A billing period can be at most 62 days.';
          if (v.end_date && v.due_date && (new Date(v.due_date) - new Date(v.end_date)) / 864e5 > 60) e.due_date = 'Due date must be within 60 days after the end date.';
          const ov = cfg.periods.find(p => v.start_date && v.end_date && p.start_date <= v.end_date && p.end_date >= v.start_date); if (ov) e.start_date = `Overlaps the period "${ov.name}".`;
          if (cfg.periods.some(p => p.name.toLowerCase() === v.name.toLowerCase())) e.name = 'This name is already used.'; return e;
        },
        submit: async v => { await post('api/periods', v); toast(`Billing period "${v.name}" created.`); App.reload(); },
      });
    }
    await loadBills(el);
  },

  async reports(c) {
    const R = await api('api/reports'); cache.reports = R;
    const el = render(c, pageHead('Reports & analytics', 'Every figure comes straight from the database. Revenue counts real payments only. Exports are logged.') +
      `<form class="card" id="range-f"><div class="card-head"><div><h3>Analytics</h3><p>Choose a date range for the charts.</p></div></div><div class="form-grid" style="align-items:end">
        ${Form.field({ name: 'date_from', label: 'From', rule: 'date', optional: true })}${Form.field({ name: 'date_to', label: 'To', rule: 'date', optional: true, after: 'date_from' })}
        <div class="field"><label>&nbsp;</label><button type="submit" class="btn primary">Update charts</button><div class="field-error"></div></div></div></form>
      <div id="charts" class="charts"></div>
      <div class="card" style="margin-top:18px"><div class="card-head"><div><h3>Reports</h3><p>Pick a report, set filters and run it. Export to CSV (opens in Excel).</p></div></div>
        <div class="field" style="max-width:420px"><label for="rep-key">Report</label><select id="rep-key">${R.reports.map(r => `<option value="${r.key}">${esc(r.title)}</option>`).join('')}</select></div>
        <form id="rep-f"></form><div id="rep-out"></div></div>`);
    Form.attach($('#range-f', el), { submit: v => drawCharts(v) });
    $('#rep-key', el).addEventListener('change', () => reportForm());
    drawCharts({}); reportForm();
  },

  async complaints(c) {
    if (App.user.role === 'STUDENT') return myComplaints(c);
    const [d, s] = await Promise.all([api('api/complaints'), api('api/complaints/stats')]);
    const el = render(c, pageHead('Complaints', 'Track, assign and resolve student complaints. Internal notes are never shown to students.') +
      `<div class="stats">${stat('Open', s.open, 'chat', 'gold')}${stat('Urgent & open', s.urgent, 'alert', s.urgent ? 'red' : 'green')}${stat('Average resolution', s.avg_hours + ' h', 'check', '')}${stat('Total', d.rows.length, 'doc')}</div><div class="card"><div id="cmp-t"></div></div>`);
    table($('#cmp-t', el), { rows: d.rows, empty: 'No complaints yet.',
      filter: { label: 'Filter by status', all: 'All statuses', options: d.statuses, test: (r, v) => r.status === v },
      cols: [{ key: 'id', label: '#', num: true, sortVal: r => r.id }, { key: 'subject', label: 'Subject', render: r => `<b>${esc(r.subject)}</b><span class="sub">${esc(r.category)} · Room ${esc(r.room || '—')}</span>` },
        { key: 'student', label: 'Student', render: r => `${esc(r.student)}<span class="sub">${esc(r.roll_no)}</span>` }, { key: 'urgency', label: 'Urgency', render: r => badge(r.urgency) },
        { key: 'status', label: 'Status', render: r => badge(r.status) }, { key: 'assignee', label: 'Assigned to', render: r => esc(r.assignee || '—') },
        { key: 'created_at', label: 'Created', render: r => fmtDate(r.created_at) }, { key: 'x', label: '', nosort: true, cls: 'actions', render: r => `<button type="button" class="btn sm primary" data-act="cmp-view" data-id="${r.id}">Manage</button>` }] });
  },

  async audit(c) {
    const rows = await api('api/audit');
    const el = render(c, pageHead('Audit log', 'The last 200 recorded actions. Entries cannot be edited or deleted from the portal.') + `<div class="card"><div id="aud-t"></div></div>`);
    table($('#aud-t', el), { rows, page: 15, empty: 'Nothing recorded yet.', cols: [{ key: 'ts', label: 'Time (PKT)', render: r => fmtTime(r.ts) }, { key: 'actor', label: 'Who', render: r => esc(r.actor || 'system') }, { key: 'action', label: 'Action', render: r => esc(title(r.action)) }, { key: 'target', label: 'Details' }] });
  },

  /* =========================================================== STUDENT */
  async home(c) {
    const [p, b, a, n, cm] = await Promise.all([api('api/my/profile'), api('api/my/bills'), api('api/my/attendance'), api('api/notifications'), api('api/my/complaints')]);
    const due = b.reduce((t, x) => t + Math.max(x.balance, 0), 0), open = cm.rows.filter(x => !['Resolved', 'Closed'].includes(x.status)).length;
    const pays = b.flatMap(x => x.payments.map(y => ({ ...y, period: x.period }))).sort((x, y) => y.id - x.id).slice(0, 5);
    const el = render(c, `<section class="welcome"><h2>Hello, ${esc(p.full_name.split(' ')[0])}!</h2><p>${esc(p.roll_no)} · ${p.room ? 'Room ' + esc(p.room) : 'No room assigned yet'}</p><img src="static/assets/images/students_studying.svg" alt=""></section>
      ${!p.phone || !p.emergency_phone ? `<div class="notice warn">${icon('alert')}<div><b>Complete your profile.</b> Add your contact number and an emergency contact so the hostel office can reach you. <button type="button" class="link" data-go="profile">Open My Profile</button></div></div>` : ''}
      <div class="stats">${stat('My room', esc(p.room || '—'), 'bed', '', p.room ? 'current allocation' : 'ask the hostel office', 'profile')}${stat('Chargeable meals', a.chargeable, 'meal', 'gold', `of ${a.total} entries this month`, 'my-attendance')}
        ${stat('Outstanding', money(due), 'card', due ? 'red' : 'green', due ? 'mess bills' : 'all paid', 'bills')}${stat('Open complaints', open, 'chat', '', '', 'complaints')}</div>
      <div class="card"><div class="card-head"><div><h3>Recent payments</h3></div><button type="button" class="btn sm" data-go="bills">View bills</button></div><div id="pay-t"></div></div>`);
    table($('#pay-t', el), { rows: pays, search: false, empty: 'No payments yet.', cols: [{ key: 'created_at', label: 'Date', render: r => fmtDate(r.created_at) }, { key: 'period', label: 'Bill' },
      { key: 'amount', label: 'Amount', num: true, render: r => money(r.amount) }, { key: 'demo', label: 'Type', render: r => r.demo ? badge('Demo') : badge('Real') }, { key: 'id', label: '', nosort: true, cls: 'actions', render: r => `<button type="button" class="btn sm" data-act="receipt" data-id="${r.id}">Receipt</button>` }] });
  },

  async profile(c) {
    const p = await api('api/my/profile'); cache.profile = p;
    render(c, pageHead('My profile', 'Your name, roll number, email and room are managed by the hostel office. You can update your contact details.') +
      `<div class="card profile"><div class="left">${p.has_photo ? `<img class="photo" src="api/photo/${p.student_id}?t=${Date.now()}" alt="Your profile photo">` : `<div class="photo" role="img" aria-label="No photo yet">${esc(initials(p.full_name))}</div>`}
        <form id="photo-f">${Form.field({ name: 'photo', rule: 'photo', label: 'Profile photo', kind: 'file', optional: true, hint: 'JPG, PNG or WebP, max 2 MB.' })}<button type="submit" class="btn sm">${icon('upload')}Upload photo</button></form></div>
        <div><dl class="kv"><dt>Full name</dt><dd>${esc(p.full_name)}</dd><dt>Roll number</dt><dd>${esc(p.roll_no)}</dd><dt>Email</dt><dd>${esc(p.email)}</dd><dt>Room</dt><dd>${esc(p.room || 'Not assigned yet')}</dd>
          <dt>Admission date</dt><dd>${fmtDate(p.admission_date)}</dd><dt>Department</dt><dd>${esc(p.department || '—')}</dd><dt>Contact number</dt><dd>${esc(p.phone || '—')}</dd>
          <dt>Emergency contact</dt><dd>${p.emergency_name ? esc(p.emergency_name) + ' · ' + esc(p.emergency_phone) : '—'}</dd><dt>Status</dt><dd>${badge(p.status)}</dd></dl>
          <div class="form-actions" style="justify-content:flex-start;margin-top:18px"><button type="button" class="btn primary" data-act="profile-edit">Edit contact details</button></div></div></div>`);
    const f = $('#photo-f');
    Form.attach(f, { check: () => (f.photo.files.length ? {} : { photo: 'Choose a photo first.' }), submit: async () => {
      const fd = new FormData(); fd.append('photo', f.photo.files[0]); await api('api/my/photo', { method: 'POST', form: fd }); toast('Profile photo updated.'); App.reload(); } });
  },

  async bills(c) {
    const b = await api('api/my/bills'); cache.myBills = b;
    const demo = b[0]?.demo_enabled;
    render(c, pageHead('My mess bills', 'Your bill is the number of meals marked <b>present</b> × the rate for that meal. Absent and excused meals are free.') +
      (demo ? `<div class="notice warn">${icon('alert')}<div><b>Demo mode.</b> Online payment is not connected to a bank. "Pay (demo)" records a clearly labelled test payment – it does not reduce your real balance. Pay at the hostel office or by bank transfer.</div></div>` : '') +
      (b.length ? b.map(x => `<article class="bill"><div class="bill-top"><div><small>${esc(x.period)} · due ${fmtDate(x.due_date)}</small><span class="amt">${money(x.balance)}</span><small>balance due</small></div><div style="text-align:right">${badge(x.status)}
          ${x.balance > 0 && x.demo_enabled && x.demo_paid < x.balance ? `<div style="margin-top:10px"><button type="button" class="btn gold sm" data-act="pay-demo" data-id="${x.id}">Pay (demo)</button></div>` : ''}</div></div>
        <div class="bill-body"><table class="bill-lines"><tbody>
          <tr><td>Breakfast · ${x.units_b} × ${money(x.rate_b)}</td><td class="num">${money(x.units_b * x.rate_b)}</td></tr><tr><td>Lunch · ${x.units_l} × ${money(x.rate_l)}</td><td class="num">${money(x.units_l * x.rate_l)}</td></tr>
          <tr><td>Dinner · ${x.units_d} × ${money(x.rate_d)}</td><td class="num">${money(x.units_d * x.rate_d)}</td></tr>${x.adj ? `<tr><td>Adjustments / credits</td><td class="num">${money(x.adj)}</td></tr>` : ''}
          <tr><td><b>Bill total</b></td><td class="num"><b>${money(x.total)}</b></td></tr><tr><td>Paid (real payments)</td><td class="num">− ${money(x.paid)}</td></tr>${x.demo_paid ? `<tr><td>Demo payments (not counted)</td><td class="num">${money(x.demo_paid)}</td></tr>` : ''}
          <tr><td><b>Balance due</b></td><td class="num"><b>${money(x.balance)}</b></td></tr></tbody></table>
          ${x.payments.length ? `<p style="margin:14px 0 6px"><b>Payments</b></p>${x.payments.map(p => `<button type="button" class="btn sm" data-act="receipt" data-id="${p.id}" style="margin:0 6px 6px 0">${icon('doc')}${fmtDate(p.created_at)} · ${money(p.amount)}${p.demo ? ' (demo)' : ''}</button>`).join('')}` : ''}</div></article>`).join('')
        : `<div class="card">${emptyState('No bills yet', 'Bills appear here after the hostel office issues a billing period.', 'payment_success')}</div>`));
  },

  async 'my-attendance'(c) {
    const m = cache.month || todayPK().slice(0, 7);
    const [d, fl] = await Promise.all([api('api/my/attendance?month=' + m), api('api/my/attendance/flags')]);
    const fm = Object.fromEntries(fl.map(f => [f.date + f.meal, f])); const limit = new Date(Date.now() + 5 * 36e5 - 45 * 864e5).toISOString().slice(0, 10);
    const el = render(c, pageHead('My attendance', 'Only meals marked <b>present</b> are billed. See a mistake? Report it within 45 days.') +
      `<div class="stats">${stat('Entries this month', d.total, 'doc')}${stat('Chargeable (present)', d.chargeable, 'meal', 'gold')}${stat('Not charged', d.total - d.chargeable, 'check', 'green')}${stat('Open reports', fl.filter(f => f.status === 'open').length, 'flag')}</div>
       <div class="card"><div class="table-tools"><label>Month <input type="month" id="month" value="${m}" max="${todayPK().slice(0, 7)}" min="2020-01" style="width:auto"></label></div><div id="att-t"></div></div>`);
    $('#month', el).addEventListener('change', e => { if (/^\d{4}-\d{2}$/.test(e.target.value) && e.target.value <= todayPK().slice(0, 7)) { cache.month = e.target.value; App.reload(); } else toast('Choose a month that is not in the future.', 'warn'); });
    table($('#att-t', el), { rows: d.rows, page: 15, empty: 'No attendance recorded for this month.',
      cols: [{ key: 'date', label: 'Date', render: r => fmtDate(r.date) }, { key: 'meal', label: 'Meal', render: r => esc(title(r.meal)) }, { key: 'status', label: 'Status', render: r => badge(r.status) },
        { key: 'chargeable', label: 'Billed?', render: r => r.chargeable ? 'Yes' : 'No' },
        { key: 'x', label: '', nosort: true, cls: 'actions', render: r => { const f = fm[r.date + r.meal]; return f ? badge('Reported: ' + f.status, TONE[f.status]) + (f.resolution ? `<span class="sub">${esc(f.resolution)}</span>` : '') : r.date >= limit ? `<button type="button" class="btn sm" data-act="flag" data-date="${r.date}" data-meal="${r.meal}">Report a mistake</button>` : ''; } }] });
  },

  /* =========================================================== EVERYONE */
  async assistant(c) {
    let s = { enabled: false }; try { s = await api('api/assistant/status'); } catch (e) { }
    const el = render(c, pageHead('Help assistant', 'Answers questions about how the hostel portal works, using only the approved hostel guide.') +
      `<div class="notice info">${icon('bot')}<div>The assistant <b>cannot see</b> your bills, room or any personal record, and cannot change anything. ${s.model_online ? badge('AI model online', 'green') : badge(s.enabled ? 'Answers from the guide' : 'Assistant off', 'grey')}</div></div>
      <div class="card"><div class="chips">${['How is my mess bill calculated?', 'How do I report a wrong attendance entry?', 'How do I make a complaint?', 'How do I reset my password?'].map(q => `<button type="button" class="chip" data-ask>${q}</button>`).join('')}</div>
        <div class="chat" id="chat" role="log" aria-live="polite" aria-label="Conversation"><div class="msg bot">Hello! Ask me anything about using the hostel portal.</div></div>
        <form id="ask-f" style="margin-top:12px"><div class="form-grid" style="grid-template-columns:1fr auto;align-items:start">${Form.field({ name: 'question', label: 'Your question', placeholder: 'Type your question…', disabled: !s.enabled })}
        <div class="field"><label>&nbsp;</label><button type="submit" class="btn primary" ${s.enabled ? '' : 'disabled'}>Ask</button></div></div></form></div>`);
    const f = $('#ask-f', el);
    const ask = async q => {
      const chat = $('#chat'); if (!chat) return;
      chat.insertAdjacentHTML('beforeend', `<div class="msg me">${esc(q)}</div>`);
      const typing = document.createElement('div'); typing.className = 'msg bot'; typing.innerHTML = '<span class="dots"><span></span><span></span><span></span></span>';
      chat.append(typing); chat.scrollTop = chat.scrollHeight;
      try {
        const r = await post('api/assistant', { question: q });
        if (!typing.isConnected) return;
        typing.innerHTML = `${esc(r.answer)}${r.sources?.length ? `<small>Sources: ${r.sources.map(esc).join(', ')}</small>` : ''}${r.label ? `<small>${esc(r.label)}</small>` : ''}`;
      } catch (e) { if (typing.isConnected) typing.textContent = `Sorry – ${e.message}`; }
      chat.scrollTop = chat.scrollHeight;
    };
    Form.attach(f, { submit: async v => { f.reset(); f.question.closest('.field').classList.remove('valid'); await ask(v.question); } });
    el.addEventListener('click', e => { const b = e.target.closest('[data-ask]'); if (b && s.enabled) ask(b.textContent); });
  },

  async password(c) {
    render(c, pageHead('Change password', 'Changing your password signs you out on every other device.') +
      `<form class="card" id="pw-f" style="max-width:560px"><input type="hidden" name="username" value="${esc(App.user.username)}">
        ${Form.field({ name: 'current', rule: 'login_password', label: 'Current password', kind: 'password', autocomplete: 'current-password' })}
        ${Form.field({ name: 'password', label: 'New password', autocomplete: 'new-password', meter: true })}
        ${Form.field({ name: 'confirm', rule: 'confirm_password', label: 'Confirm new password', kind: 'password', match: 'password', autocomplete: 'new-password' })}
        <div class="form-actions"><button type="submit" class="btn primary">Update password</button></div></form>`);
    const f = $('#pw-f');
    Form.attach(f, { check: v => (v.current && v.current === v.password ? { password: 'The new password must be different from the current one.' } : {}),
      submit: async v => { await post('api/change-password', { current: v.current, password: v.password, confirm: v.confirm }); f.reset(); $$('.field', f).forEach(x => x.classList.remove('valid')); Form.alertBox(f, 'Password updated. Other devices have been signed out.', 'success'); toast('Password changed.'); } });
  },
};

/* ---------------- helpers used by several pages ---------------- */
async function loadAttendance(date, meal) {
  const box = $('#att-body'); box.innerHTML = '<div class="skel" style="height:240px"></div>';
  const d = await api(`api/attendance?date=${date}&meal=${meal}`);
  const draft = new Map();
  const orig = new Map(d.rows.map(r => [r.student_id, r.status || '']));
  cache.att = { date, meal, ...d, draft, orig };
  box.innerHTML = `<div class="card"><div class="card-head"><div><h3>${esc(title(meal))} · ${fmtDate(date)}</h3><p>${d.expected} students · ${d.marked} marked · <b>${d.unmarked} unmarked</b></p></div>
      ${d.locked ? badge('Locked – bill issued', 'grey') : `<div class="actions"><button type="button" class="btn sm" data-act="att-all" data-v="present">Mark all unmarked present</button></div>`}</div>
    ${d.locked ? `<div class="notice info">${icon('lock')}<div>Bills for this date are already issued, so attendance is locked. Fix mistakes with a bill adjustment on Billing & Payments.</div></div>` : ''}
    <form id="att-f"><div id="att-t"></div>${d.locked ? '' : `<div class="form-grid" style="margin-top:14px">${Form.field({ name: 'reason', optional: true, placeholder: 'Required only when changing an entry that was already saved', hint: 'Corrections are written to the audit log with this reason.', wide: true })}</div>
      <div class="form-actions"><span class="sub" id="att-changes" style="margin-right:auto;align-self:center;color:var(--muted)">No changes yet</span><button type="submit" class="btn primary">Save attendance</button></div>`}</form></div>`;
  table($('#att-t'), { rows: d.rows, page: 50, empty: 'No active students to mark.',
    cols: [{ key: 'roll_no', label: 'Roll no.' }, { key: 'full_name', label: 'Name' },
      { key: 'status', label: 'Status', nosort: true, render: r => {
        const val = draft.has(r.student_id) ? draft.get(r.student_id) : (r.status || '');
        const chg = val !== (r.status || '');
        return `<select class="status-sel${chg ? ' changed' : ''}" data-sid="${r.student_id}" data-old="${r.status || ''}" data-v="${val}" aria-label="Attendance for ${esc(r.full_name)}" ${d.locked ? 'disabled' : ''}><option value="">Not marked</option>${['present', 'absent', 'excused'].map(s => `<option value="${s}" ${val === s ? 'selected' : ''}>${title(s)}</option>`).join('')}</select>`;
      } }] });
  if (d.locked) return;
  const f = $('#att-f'), count = () => { const ch = changes(); const corr = ch.filter(x => x.old).length; $('#att-changes').textContent = ch.length ? `${ch.length} change(s)${corr ? `, ${corr} correction(s) – reason required` : ''}` : 'No changes yet'; f.reason.required = !!corr; };
  cache.att.count = count;
  f.addEventListener('change', e => {
    if (e.target.matches('.status-sel')) {
      const sid = +e.target.dataset.sid, val = e.target.value, old = e.target.dataset.old;
      if (val && val !== old) draft.set(sid, val); else draft.delete(sid);
      e.target.dataset.v = val; e.target.classList.toggle('changed', val !== old); count();
    }
  });
  Form.attach(f, {
    check: v => { const ch = changes(); if (!ch.length) return { reason: 'Nothing has changed yet – choose a status for at least one student.' }; return ch.some(x => x.old) && !v.reason ? { reason: 'A reason is required because you are changing entries that were already saved.' } : {}; },
    submit: async v => {
      const ch = changes();
      if (!await confirmBox('Save attendance?', `Save ${ch.length} change(s) for ${esc(title(meal))} on ${fmtDate(date)}?`, { ok: 'Save' })) return;
      const r = await post('api/attendance', { date, meal, reason: v.reason, entries: ch.map(x => ({ student_id: x.sid, status: x.status })) });
      toast(`Saved ${r.saved} change(s).`); await loadAttendance(date, meal);
    },
  });
}
const changes = () => cache.att?.draft ? [...cache.att.draft.entries()].map(([sid, status]) => ({ sid, status, old: cache.att.orig.get(sid) || '' })) : [];

async function loadBills(el) {
  const box = $('#bill-t', el || document), adm = isAdmin();
  const bills = await api('api/bills'); cache.bills = bills;
  table(box, { rows: bills, empty: 'No bills yet.', emptyHint: 'Issue a billing period after it ends to create bills.',
    filter: { label: 'Filter by status', all: 'All statuses', options: ['due', 'partial', 'overdue', 'paid'], test: (b, v) => b.status === v },
    cols: [{ key: 'full_name', label: 'Student', render: b => `<b>${esc(b.full_name)}</b><span class="sub">${esc(b.roll_no)} · ${esc(b.room || 'no room')}</span>` }, { key: 'period', label: 'Period' },
      { key: 'total', label: 'Bill', num: true, render: b => money(b.total) }, { key: 'paid', label: 'Paid', num: true, render: b => money(b.paid) + (b.demo_paid ? `<span class="sub">+ ${money(b.demo_paid)} demo</span>` : '') },
      { key: 'balance', label: 'Balance', num: true, render: b => `<b>${money(b.balance)}</b>` }, { key: 'due_date', label: 'Due', render: b => fmtDate(b.due_date) }, { key: 'status', label: 'Status', render: b => badge(b.status) },
      ...(adm ? [{ key: 'id', label: '', nosort: true, cls: 'actions', render: b => `<button type="button" class="btn sm" data-act="bill-adjust" data-id="${b.id}">Adjust</button>${b.balance > 0 ? `<button type="button" class="btn sm primary" data-act="bill-pay" data-id="${b.id}">Record payment</button>` : ''}` }] : [])] });
}

async function drawCharts(v) {
  const box = $('#charts'); box.innerHTML = '<div class="skel" style="height:220px"></div>'.repeat(2);
  const qs = new URLSearchParams(Object.entries(v).filter(([, x]) => x)).toString();
  const a = await api('api/analytics?' + qs);
  box.innerHTML = (a.revenue_total !== null ? `<div class="stats" style="grid-column:1/-1;margin:0">${stat('Revenue received (real)', rupees(a.revenue_total), 'card', 'green')}${stat('Outstanding dues', rupees(a.outstanding), 'alert', a.outstanding ? 'red' : 'green')}${stat('Meals today', a.meals_today, 'meal', 'gold')}</div>` : '') +
    (a.collections ? barChart('Mess collections by month (Rs.)', a.collections, rupees) : '') + barChart('Daily chargeable meals', a.daily_meals) + barChart('Students by room type', a.occupancy) + barChart('Complaints by status', a.complaint_status);
}

function reportForm() {
  const R = cache.reports, key = $('#rep-key').value, rep = R.reports.find(r => r.key === key), f = $('#rep-f');
  const fieldFor = x => {
    if (x.name === 'date_from') return Form.field({ name: 'date_from', label: x.label, rule: 'date', optional: true });
    if (x.name === 'date_to') return Form.field({ name: 'date_to', label: x.label, rule: 'date', optional: true, after: 'date_from' });
    if (x.name === 'meal') return Form.field({ name: 'meal', label: x.label, kind: 'choice', optional: true, options: [['breakfast', 'Breakfast'], ['lunch', 'Lunch'], ['dinner', 'Dinner']], placeholderOption: 'All meals' });
    if (x.name === 'period_id') return Form.field({ name: 'period_id', label: x.label, kind: 'choice', optional: true, options: R.periods.map(p => [p.id, p.name]), placeholderOption: 'All periods' });
    if (x.name === 'status') {
      const opts = { dues: ['due', 'overdue'], rooms: ['Available', 'Partially Occupied', 'Full', 'Maintenance'], students: ['active', 'invited', 'checked_out'], complaints: ['Submitted', 'Acknowledged', 'In Progress', 'Waiting for Student', 'Resolved', 'Closed', 'Reopened'] }[key] || [];
      return Form.field({ name: 'status', label: x.label, kind: 'choice', optional: true, options: opts.map(o => [o, title(o)]), placeholderOption: 'All' });
    }
    if (x.name === 'room_type') return Form.field({ name: 'room_type', label: x.label, optional: true, options: Rules.get('room_type').choices, placeholderOption: 'All types' });
    if (x.name === 'category') return Form.field({ name: 'category', label: x.label, rule: 'search', optional: true, placeholder: 'e.g. Internet' });
    return Form.field({ name: x.name, label: x.label, rule: 'search', optional: true });
  };
  const clone = f.cloneNode(false); f.replaceWith(clone);
  clone.innerHTML = `<div class="form-grid" style="align-items:end">${rep.filters.map(fieldFor).join('')}<div class="field"><label>&nbsp;</label><div style="display:flex;gap:8px"><button type="submit" class="btn primary">Run report</button><button type="reset" class="btn">Clear</button></div><div class="field-error"></div></div></div>`;
  Form.attach(clone, { submit: v => runReport(key, v) });
  clone.addEventListener('reset', () => setTimeout(() => { $$('.field', clone).forEach(x => x.classList.remove('valid', 'invalid')); $$('.field-error', clone).forEach(x => x.textContent = ''); runReport(key, {}); }));
  runReport(key, {});
}

async function runReport(key, v) {
  const out = $('#rep-out'); out.innerHTML = '<div class="skel" style="height:200px"></div>';
  const qs = new URLSearchParams(Object.entries(v).filter(([, x]) => x)).toString();
  const d = await api(`api/reports/${key}?${qs}`);
  out.innerHTML = `<div class="card-head" style="margin-top:14px"><div><h3>${esc(d.title)}</h3><p>${d.count} row(s)${d.truncated ? ' – first 5,000 shown' : ''}${qs ? ' · filtered' : ''}</p></div><a class="btn" href="api/reports/${key}/csv?${qs}" download>${icon('download')}Export CSV</a></div><div id="rep-t"></div>`;
  const cols = d.columns.map((label, i) => ({ key: i, label, num: /PKR|Count|Units|Beds|Capacity|Hours|Meals|%|Payments$/.test(label), render: r => esc(r[i] ?? '—') }));
  table($('#rep-t'), { rows: d.rows, cols, page: 15, empty: 'No records match these filters.', emptyHint: 'Clear the filters or widen the date range.' });
}

async function myComplaints(c) {
  const d = await api('api/my/complaints'); cache.myCmp = d;
  const el = render(c, pageHead('My complaints', 'Report a problem with your room, washroom, water, electricity, internet or the mess. You will be notified of every update.', `<button type="button" class="btn primary" data-act="cmp-new">${icon('plus')}New complaint</button>`) + `<div class="card"><div id="cmp-t"></div></div>`);
  table($('#cmp-t', el), { rows: d.rows, empty: 'No complaints yet.', emptyHint: 'Use "New complaint" to report an issue.',
    cols: [{ key: 'id', label: '#', num: true, sortVal: r => r.id }, { key: 'subject', label: 'Subject', render: r => `<b>${esc(r.subject)}</b><span class="sub">${esc(r.category)}</span>` }, { key: 'urgency', label: 'Urgency', render: r => badge(r.urgency) },
      { key: 'status', label: 'Status', render: r => badge(r.status) }, { key: 'created_at', label: 'Submitted', render: r => fmtDate(r.created_at) }, { key: 'x', label: '', nosort: true, cls: 'actions', render: r => `<button type="button" class="btn sm" data-act="cmp-view" data-id="${r.id}">View</button>` }] });
}

const linkNote = r => r.email_status === 'sent' ? 'An email with a secure link was sent.' : r.email_status === 'failed' ? 'The email could not be delivered. Check the SMTP settings.' :
  `Email is not configured, so nothing was sent.${r.dev_preview_link ? ' Development link (copy it to the user):' : ''}`;
function linkResult(ttl, r) {
  modal({ title: ttl, body: `<p>${esc(linkNote(r))}</p>${r.dev_preview_link ? `<input readonly value="${esc(r.dev_preview_link)}" aria-label="Password link" data-select>` : ''}`, cancelLabel: 'Done',
    onOpen: d => d.querySelector('[data-select]')?.addEventListener('focus', e => e.target.select()) });
}

/* =========================================================== button actions */
const Actions = {
  /* staff */
  'staff-add': () => modal({ title: 'Add staff member', sub: 'The person receives a secure link to set their own password. No password is ever emailed.',
    body: `<p class="legend">Fields marked <span class="req">*</span> are required.</p><div class="form-grid">${Form.field({ name: 'full_name', optional: true })}${Form.field({ name: 'username', unique: 'username' })}${Form.field({ name: 'email', unique: 'email', wide: true })}${Form.field({ name: 'staff_role', label: 'Staff role', kind: 'choice', options: cache.staffRoles, wide: true })}</div>`,
    submitLabel: 'Create account', submit: async v => { const r = await post('api/staff', v); App.reload(); toast(`${v.username} was created.`); linkResult('Staff account created', r); } }),
  invite: () => modal({ title: 'Registration invitation', sub: 'Lets one person register a Staff or Admin account themselves.',
    body: `<div class="form-grid">${Form.field({ name: 'role', label: 'Account type', kind: 'choice', options: [['STAFF', 'Staff'], ['ADMIN', 'Administrator']] })}${Form.field({ name: 'staff_role', label: 'Staff role', kind: 'choice', options: cache.staffRoles, optional: true, hint: 'Required for staff accounts.' })}${Form.field({ name: 'email', label: 'Invitee email', wide: true })}</div>`,
    check: v => (v.role === 'STAFF' && !v.staff_role ? { staff_role: 'Choose a role for this staff member.' } : {}),
    submitLabel: 'Create invitation', submit: async v => { const r = await post('api/invites', v); App.reload();
      modal({ title: 'Invitation created', body: `<p>Give this code to <b>${esc(v.email)}</b>. It is shown only once, works once and expires in 48 hours.</p><div class="code-big">${esc(r.code)}</div><p class="hint">${r.email_status === 'sent' ? 'It was also emailed.' : 'Email is not configured, so it was not emailed.'}</p>`, cancelLabel: 'Done' }); } }),
  'staff-reset': async d => { if (await confirmBox('Send password link?', `Send a password link to <b>${esc(d.name)}</b>? Older links stop working.`, { ok: 'Send link' })) linkResult('Password link', await post(`api/staff/${d.id}/reset`)); },
  'staff-status': async d => {
    const off = d.to === 'inactive';
    if (!await confirmBox(off ? 'Deactivate account?' : 'Activate account?', off ? `<b>${esc(d.name)}</b> will be signed out immediately and cannot sign in until reactivated. History is kept.` : `<b>${esc(d.name)}</b> will be able to sign in again.`, { ok: off ? 'Deactivate' : 'Activate', danger: off })) return;
    await post(`api/staff/${d.id}/status`, { status: d.to }); toast(`${d.name} is now ${d.to}.`); App.reload();
  },

  /* rooms */
  'room-form': d => {
    const r = d.id ? cache.rooms.find(x => x.id === +d.id) : {};
    modal({ title: d.id ? `Edit room ${r.code}` : 'Add room', sub: d.id ? `${r.occupied} bed(s) currently occupied – capacity cannot go below that.` : '',
      body: `<div class="form-grid">${Form.field({ name: 'code', rule: 'room_code', value: r.code, placeholder: 'e.g. A-101' })}${Form.field({ name: 'type', rule: 'room_type', value: r.type, optional: true })}
        ${Form.field({ name: 'building', optional: true, value: r.building, placeholder: 'e.g. A' })}${Form.field({ name: 'floor', optional: true, value: r.floor })}
        ${Form.field({ name: 'capacity', value: r.capacity })}${Form.field({ name: 'notes', optional: true, value: r.notes, wide: true, placeholder: 'e.g. attached washroom' })}</div>
        ${d.id ? `<label class="check"><input type="checkbox" name="maintenance" ${r.maintenance ? 'checked' : ''} ${r.occupied && !r.maintenance ? 'disabled' : ''}> Under maintenance${r.occupied && !r.maintenance ? ' (move occupants first)' : ''}</label>` : ''}`,
      check: v => (d.id && v.capacity && +v.capacity < r.occupied ? { capacity: `At least ${r.occupied} (current occupants).` } : {}),
      submit: async v => { await (d.id ? post('api/rooms/' + d.id, v, 'PUT') : post('api/rooms', v)); toast(d.id ? 'Room updated.' : `Room ${v.code.toUpperCase()} added.`); App.reload(); } });
  },
  'room-del': async d => { if (await confirmBox('Delete room?', `Delete room <b>${esc(d.name)}</b>? Rooms with occupants or history cannot be deleted – mark them under maintenance instead.`, { ok: 'Delete', danger: true })) { await post('api/rooms/' + d.id, {}, 'DELETE'); toast('Room deleted.'); App.reload(); } },
  'room-view': async d => {
    const r = await api('api/rooms/' + d.id);
    modal({ title: `Room ${r.code}`, sub: `${esc(r.type || '')} · ${r.occupied}/${r.capacity} beds used · ${badge(r.status)}`, cancelLabel: 'Close', wide: true,
      body: `<h3 style="font-size:15px;margin-bottom:8px">Allocation history</h3><div class="table-wrap"><table><thead><tr><th>Student</th><th>From</th><th>To</th></tr></thead><tbody>${r.history.map(h => `<tr><td><b>${esc(h.full_name)}</b><span class="sub">${esc(h.roll_no)}</span></td><td>${fmtDate(h.start_date)}</td><td>${h.end_date ? fmtDate(h.end_date) : badge('Current', 'green')}</td></tr>`).join('') || `<tr><td colspan="3">${emptyState('No allocations yet', 'Assign a student from the Students page.')}</td></tr>`}</tbody></table></div>` });
  },

  /* students */
  'stu-form': async d => {
    const s = d.id ? cache.students.find(x => x.id === +d.id) : {};
    const rooms = d.id ? [] : (await api('api/rooms')).filter(r => r.available > 0 && !r.maintenance);
    modal({ title: d.id ? `Edit ${s.full_name}` : 'Add student', sub: d.id ? 'Roll number and username cannot be changed.' : 'The student gets a link to set their own password.', wide: true,
      body: `<p class="legend">Fields marked <span class="req">*</span> are required.</p><div class="form-grid">${Form.field({ name: 'full_name', value: s.full_name, wide: true })}
        ${d.id ? '' : Form.field({ name: 'roll_no', unique: 'roll_no', placeholder: 'e.g. BSCS-2023-045' }) + Form.field({ name: 'username', unique: 'username' })}
        ${Form.field({ name: 'email', value: s.email, unique: d.id ? '' : 'email' })}${Form.field({ name: 'phone', optional: true, value: s.phone, placeholder: '03XX-XXXXXXX' })}
        ${Form.field({ name: 'gender', optional: true, value: s.gender })}${d.id ? '' : Form.field({ name: 'admission_date', optional: true, value: todayPK() }) + Form.field({ name: 'room_id', label: 'Room (optional)', kind: 'choice', optional: true, options: rooms.map(r => [r.id, `${r.code} – ${r.available} free`]), placeholderOption: 'Assign later' })}</div>`,
      submitLabel: d.id ? 'Save changes' : 'Add student',
      submit: async v => { if (d.id) { await post('api/students/' + d.id, v, 'PUT'); toast('Student updated.'); App.reload(); } else { const r = await post('api/students', v); toast(`${v.full_name} added.`); App.reload(); linkResult('Activation link', r); } } });
  },
  'stu-room': async d => {
    const rooms = (await api('api/rooms')).filter(r => r.available > 0 && !r.maintenance);
    if (!rooms.length) return toast('Every room is full or under maintenance.', 'warn');
    modal({ title: `Room for ${d.name}`, sub: 'Any current allocation is closed and kept in the history.',
      body: Form.field({ name: 'room', label: 'Room', rule: 'room_pick', kind: 'choice', options: rooms.map(r => [r.id, `${r.code} · ${r.type || ''} · ${r.available} bed(s) free`]) }),
      submitLabel: 'Assign', submit: async v => { await post(`api/rooms/${v.room}/assign`, { student_id: +d.id }); toast(`${d.name} assigned to ${rooms.find(r => r.id === +v.room).code}.`); App.reload(); } });
  },
  'stu-out': async d => { if (await confirmBox('Check out student?', `<b>${esc(d.name)}</b>'s bed is released and their sign-in is disabled. Bills, payments and history are kept.`, { ok: 'Check out', danger: true })) { await post(`api/students/${d.id}/checkout`); toast(`${d.name} checked out.`); App.reload(); } },
  'stu-invite': async d => { if (await confirmBox('Send activation link?', `Send <b>${esc(d.name)}</b> a link to set their password? Older links stop working.`, { ok: 'Send link' })) linkResult('Activation link', await post(`api/students/${d.id}/invite`)); },
  'stu-import': () => modal({ title: 'Import students from CSV', sub: 'Columns: <code>full_name, roll_no, username, email</code> and optionally <code>phone, gender, admission_date</code>. Max 2,000 rows, 1 MB.', wide: true,
    body: `<div class="field"><label for="csv-file">CSV file<span class="req">*</span></label><input type="file" id="csv-file" accept=".csv,text/csv"><div class="field-error" id="csv-err" role="alert"></div></div><div id="csv-out"></div>`,
    submitLabel: 'Import', submit: async (v, f) => {
      const file = $('#csv-file', f), err = $('#csv-err', f); err.textContent = '';
      if (!file.files.length) { err.textContent = 'Choose a CSV file.'; return false; }
      const fl = file.files[0]; if (!/\.csv$/i.test(fl.name)) { err.textContent = 'The file must be a .csv file.'; return false; }
      if (fl.size > 1048576) { err.textContent = 'The file is larger than 1 MB.'; return false; }
      const text = await fl.text(); const head = text.replace(/^﻿/, '').split(/\r?\n/)[0].split(',').map(s => s.trim());
      const miss = ['full_name', 'roll_no', 'username', 'email'].filter(h => !head.includes(h)); if (miss.length) { err.textContent = 'Missing column(s): ' + miss.join(', '); return false; }
      const r = await post('api/students/import', { csv: text });
      $('#csv-out', f).innerHTML = `<div class="notice ${r.errors.length ? 'warn' : 'ok'}"><div><b>Imported ${r.imported} student(s).</b> ${r.errors.length ? `${r.errors.length} row(s) were rejected:` : 'No errors.'}</div></div>` +
        (r.errors.length ? `<div class="table-wrap"><table><thead><tr><th>Row</th><th>Problem</th></tr></thead><tbody>${r.errors.map(e => `<tr><td>${e.row}</td><td>${esc(e.error)}</td></tr>`).join('')}</tbody></table></div>` : '');
      if (r.imported) toast(`Imported ${r.imported} student(s).`); f.querySelector('[type=submit]').hidden = true; f.closest('dialog').addEventListener('close', () => App.reload()); return false;
    } }),

  /* attendance */
  'att-all': () => {
    if (!cache.att?.draft) return;
    cache.att.rows.forEach(r => { if (!r.status && !cache.att.draft.has(r.student_id)) cache.att.draft.set(r.student_id, 'present'); });
    $$('#att-f .status-sel').filter(s => !s.value).forEach(s => { s.value = 'present'; s.dataset.v = 'present'; s.classList.add('changed'); });
    cache.att.count?.();
  },
  'flag-resolve': d => {
    const f = cache.flags.find(x => x.id === +d.id);
    modal({ title: 'Review attendance report', sub: `${esc(f.full_name)} · ${esc(title(f.meal))} on ${fmtDate(f.date)} · recorded as ${badge(f.current || 'none')}`,
      body: `<div class="notice info"><div><b>Student says:</b> ${esc(f.note)}</div></div><div class="form-grid">${Form.field({ name: 'action', label: 'Decision', kind: 'choice', options: [['accept', 'Accept – the entry is wrong'], ['reject', 'Reject – the entry is correct']] })}
        ${Form.field({ name: 'correct_to', label: 'Correct the entry to', kind: 'choice', optional: true, options: ['present', 'absent', 'excused'].filter(s => s !== f.current).map(s => [s, title(s)]), hint: 'Only when accepting. Locked (billed) dates get a note instead.' })}
        ${Form.field({ name: 'note', label: 'Note to the student', wide: true })}</div>`,
      check: v => (v.action === 'reject' && v.correct_to ? { correct_to: 'Leave this empty when rejecting.' } : {}),
      submitLabel: 'Send decision', submit: async v => { await post(`api/attendance/flags/${d.id}/resolve`, v); toast('Decision sent to the student.'); App.reload(); } });
  },
  flag: d => modal({ title: 'Report an attendance mistake', sub: `${title(d.meal)} on ${fmtDate(d.date)}`,
    body: Form.field({ name: 'note', label: 'What is wrong?', placeholder: 'e.g. I was on leave at home that day (leave form #123).' }),
    submitLabel: 'Send report', submit: async v => { await post('api/my/attendance/flag', { date: d.date, meal: d.meal, note: v.note }); toast('Report sent. The hostel office will review it.'); App.reload(); } }),

  /* billing */
  issue: async d => { if (await confirmBox('Issue bills?', `Issue bills for <b>${esc(d.name)}</b>? Current rates are frozen into every bill and attendance for these dates is locked. This cannot be undone.`, { ok: 'Issue bills' })) { const r = await post(`api/periods/${d.id}/issue`); toast(`${r.issued} bills issued. Students have been notified.`); App.reload(); } },
  reminders: async () => { if (!await confirmBox('Send reminders?', 'Students with bills due within 3 days or overdue get an in-app reminder (once per day). Emails are sent only if SMTP is configured.', { ok: 'Send reminders' })) return;
    const r = await post('api/reminders/run'); toast(`${r.notified} reminded, ${r.skipped_today} already reminded today. Email: ${r.email_sent} sent, ${r.email_failed} failed, ${r.email_not_configured} not configured.`, 'ok', 'Reminders sent'); },
  'bill-adjust': d => { const b = cache.bills.find(x => x.id === +d.id);
    modal({ title: 'Adjustment or credit', sub: `${esc(b.full_name)} · ${esc(b.period)} · bill total ${money(b.total)}`,
      body: `<div class="form-grid">${Form.field({ name: 'amount', rule: 'adjustment', hint: 'Positive adds a charge; negative is a credit.' })}${Form.field({ name: 'reason', wide: true, placeholder: 'e.g. Credit for mess closed on 12 Nov' })}</div>`,
      check: v => (+v.amount < 0 && Math.round(-v.amount * 100) > b.total ? { amount: `The largest credit allowed is ${money(b.total)}.` } : {}),
      submit: async v => { await post(`api/bills/${d.id}/adjust`, v); toast('Adjustment saved.'); loadBills(); } }); },
  'bill-pay': d => { const b = cache.bills.find(x => x.id === +d.id);
    modal({ title: 'Record a confirmed payment', sub: `${esc(b.full_name)} · ${esc(b.period)} · balance ${money(b.balance)}`,
      body: `<div class="form-grid">${Form.field({ name: 'amount', value: b.balance / 100, hint: `Up to ${money(b.balance)}.` })}${Form.field({ name: 'method' })}${Form.field({ name: 'reference', wide: true, placeholder: 'e.g. HBL-0045821 or receipt #1182' })}</div>`,
      check: v => (Math.round(+v.amount * 100) > b.balance ? { amount: `The balance is ${money(b.balance)} – the payment cannot be more.` } : {}),
      submit: async v => { await post(`api/bills/${d.id}/payments`, v); toast(`Payment of Rs. ${(+v.amount).toLocaleString()} recorded. The student has been notified.`); loadBills(); } }); },
  'pay-demo': d => { const b = cache.myBills.find(x => x.id === +d.id), max = b.balance - b.demo_paid;
    modal({ title: 'Pay mess bill (demo)', sub: 'This is a test payment. No real money moves and your balance does not change.',
      body: `<div class="notice warn">${icon('alert')}<div>Demo / sandbox only. Pay real bills at the hostel office or by bank transfer.</div></div>${Form.field({ name: 'amount', value: max / 100, hint: `Up to ${money(max)}.` })}`,
      check: v => (Math.round(+v.amount * 100) > max ? { amount: `The most you can record is ${money(max)}.` } : {}),
      submitLabel: 'Record demo payment', submit: async v => { await post(`api/bills/${d.id}/pay-demo`, { amount: v.amount, key: crypto.randomUUID?.() || String(Date.now()) }); toast('Demo payment recorded. No real money moved.', 'warn'); App.reload(); } }); },
  receipt: async d => {
    const r = await api('api/payments/' + d.id), p = r.payment;
    const dlg = modal({ title: 'Payment receipt', cancelLabel: 'Close', body: `<div class="receipt">${p.demo ? `<div class="notice warn"><b>DEMO / SANDBOX</b> – no real money was moved.</div>` : ''}
      <dl class="kv"><dt>Student</dt><dd>${esc(r.bill.full_name)} (${esc(r.bill.roll_no)})</dd><dt>Bill</dt><dd>${esc(r.bill.period)} mess bill</dd><dt>Amount</dt><dd>${money(p.amount)} (PKR)</dd>
      <dt>Method</dt><dd>${esc(p.method)}</dd><dt>Reference</dt><dd>${esc(p.reference)}</dd><dt>Date</dt><dd>${fmtTime(p.created_at)} PKT</dd><dt>Balance after</dt><dd>${money(r.bill.balance)}</dd></dl></div>
      <div class="form-actions" style="justify-content:flex-start"><button type="button" class="btn" data-print>${icon('print')}Print</button></div>` });
    dlg.querySelector('[data-print]').addEventListener('click', () => { document.body.classList.add('printing'); print(); document.body.classList.remove('printing'); });
  },

  /* profile */
  'profile-edit': () => { const p = cache.profile;
    modal({ title: 'Edit contact details', body: `<div class="form-grid">${Form.field({ name: 'phone', label: 'Your contact number', optional: true, value: p.phone, placeholder: '03XX-XXXXXXX' })}${Form.field({ name: 'department', optional: true, value: p.department, placeholder: 'e.g. Computer Science' })}
      ${Form.field({ name: 'emergency_name', rule: 'full_name', label: 'Emergency contact name', optional: true, value: p.emergency_name })}${Form.field({ name: 'emergency_phone', rule: 'phone', label: 'Emergency contact number', optional: true, value: p.emergency_phone })}</div>`,
      check: v => { const e = {}; if (v.emergency_name && !v.emergency_phone) e.emergency_phone = 'Add a number for the emergency contact.'; if (v.emergency_phone && !v.emergency_name) e.emergency_name = "Add the emergency contact's name.";
        if (v.phone && v.emergency_phone && v.phone.replace(/-/g, '') === v.emergency_phone.replace(/-/g, '')) e.emergency_phone = 'Use a different number from your own.'; return e; },
      submit: async v => { await post('api/my/profile', v, 'PUT'); toast('Contact details saved.'); App.reload(); } }); },

  /* complaints */
  'cmp-new': () => { const d = cache.myCmp;
    modal({ title: 'New complaint', sub: `Room: ${esc(d.room || 'not assigned')}. You will be notified when the status changes.`, wide: true,
      body: `<p class="legend">Fields marked <span class="req">*</span> are required.</p><div class="form-grid">${Form.field({ name: 'category', kind: 'choice', options: d.categories })}${Form.field({ name: 'urgency', kind: 'choice', options: ['Low', 'Normal', 'Urgent'], value: 'Normal', placeholderOption: false })}
        ${Form.field({ name: 'subject', wide: true, placeholder: 'e.g. No water on the 2nd floor' })}${Form.field({ name: 'description', wide: true, rows: 4, placeholder: 'What is wrong, where, and since when?' })}
        ${Form.field({ name: 'contact_pref', label: 'Preferred contact', kind: 'choice', options: ['In-app', 'Email', 'Phone'], value: 'In-app', placeholderOption: false })}${Form.field({ name: 'files', rule: 'photos', label: 'Photos', kind: 'file', multiple: true, optional: true, hint: 'Up to 3 JPG, PNG or WebP images, 2 MB each.' })}</div><div class="thumbs" id="pv"></div>`,
      onOpen: (dl, f) => f.addEventListener('files', e => { $('#pv', f).innerHTML = e.detail.dataset.bad ? '' : [...e.detail.files].map(x => `<img src="${URL.createObjectURL(x)}" alt="Preview of ${esc(x.name)}">`).join(''); }),
      submitLabel: 'Submit complaint', submit: async (v, f) => {
        const fd = new FormData(); Object.entries(v).forEach(([k, x]) => fd.append(k, x)); [...f.files.files].forEach(x => fd.append('files[]', x));
        const r = await api('api/complaints', { method: 'POST', form: fd }); toast(`Complaint #${r.id} submitted.`); App.reload(); } }); },
  'cmp-view': async d => {
    const c = await api('api/complaints/' + d.id), stu = App.user.role === 'STUDENT';
    const details = `<p style="margin-top:0">${badge(c.status)} ${badge(c.urgency)} <span class="sub" style="display:inline">${esc(c.category)} · Room ${esc(c.room || '—')} · ${fmtDate(c.created_at)}</span></p>
      <p>${esc(c.description)}</p>${c.attachments.length ? `<div class="thumbs">${c.attachments.map(a => `<a href="api/complaints/${c.id}/file/${a.id}" target="_blank" rel="noopener"><img src="api/complaints/${c.id}/file/${a.id}" alt="Attached photo"></a>`).join('')}</div>` : ''}
      <h3 style="font-size:15px;margin:16px 0 8px">History</h3><div class="timeline">${c.history.map(h => `<div class="ev ${h.public === 0 ? 'internal' : ''}"><b>${esc(h.status)}</b> ${h.public === 0 ? badge('Internal note', 'gold') : ''}<div>${esc(h.note)}</div><small>${esc(h.actor)} · ${fmtTime(h.created_at)}</small></div>`).join('')}</div>`;
    if (stu) {
      if (!c.can_respond) return modal({ title: `#${c.id} ${c.subject}`, body: details, cancelLabel: 'Close', wide: true });
      return modal({ title: `#${c.id} ${c.subject}`, wide: true, body: details + `<div class="notice info"><div>The office marked this as resolved. Is it fixed? You can respond for 7 days.</div></div>` + Form.field({ name: 'action', label: 'Your response', kind: 'choice', options: [['confirm', 'Yes – it is fixed, close it'], ['reopen', 'No – reopen it']] }),
        submitLabel: 'Send response', submit: async v => { const r = await post(`api/complaints/${c.id}/respond`, v); toast(`Complaint ${r.status.toLowerCase()}.`); App.reload(); } });
    }
    const st = ['Submitted', 'Acknowledged', 'In Progress', 'Waiting for Student', 'Resolved', 'Closed'].concat(c.status === 'Reopened' ? ['Reopened'] : []);
    modal({ title: `#${c.id} ${c.subject}`, wide: true, body: details + `<h3 style="font-size:15px;margin:16px 0 8px">Update</h3><div class="form-grid">
        ${Form.field({ name: 'status', label: 'Status', kind: 'choice', options: st, value: c.status, placeholderOption: false })}${Form.field({ name: 'assigned_to', label: 'Assign to', kind: 'choice', optional: true, options: c.assignees.map(a => [a.id, a.full_name]), value: c.assigned_to, placeholderOption: 'Unassigned' })}
        ${Form.field({ name: 'public_note', rule: 'long_note', label: 'Update for the student', optional: true, wide: true, rows: 2, hint: 'Visible to the student. Required when resolving.' })}${Form.field({ name: 'internal_note', rule: 'long_note', label: 'Internal note (staff only)', optional: true, wide: true, rows: 2 })}</div>`,
      check: v => (['Resolved', 'Waiting for Student'].includes(v.status) && v.status !== c.status && !v.public_note ? { public_note: 'Tell the student what was done (visible to the student).' } : {}),
      submitLabel: 'Save update', submit: async v => { await post(`api/complaints/${c.id}/update`, { ...v, assigned_to: v.assigned_to ? +v.assigned_to : null }); toast('Complaint updated. The student was notified of any visible change.'); App.reload(); } });
  },
};
