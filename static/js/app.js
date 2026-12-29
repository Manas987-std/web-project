/* Application shell.
   Sign-in / registration screen, sidebar navigation, top bar, command palette (Ctrl+K),
   notifications, light / dark theme, count-up numbers and the live clock.
   Each portal has its own colour: Student #8CB31D, Admin #012DB2, Staff #483432 (see app.css). */
'use strict';

/* Navigation. An entry is either a page [slug, label, icon, description] or a group [name, [pages…]]. */
const NAV = {
  ADMIN: [['dashboard', 'Dashboard', 'grid', 'Live overview of the hostels'],
          ['Hostel', [['rooms', 'Rooms', 'bed', 'Beds, occupancy & maintenance'], ['students', 'Students', 'cap', 'Admit, allocate & check out'], ['staff', 'Staff', 'users', 'Staff & admin accounts']]],
          ['Mess', [['attendance', 'Attendance', 'check', 'Mark today’s meals'], ['flags', 'Attendance Flags', 'flag', 'Reports from students'], ['payments', 'Billing & Payments', 'card', 'Rates, bills & receipts']]],
          ['Service', [['complaints', 'Complaints', 'chat', 'Track & resolve issues'], ['reports', 'Reports', 'chart', 'Analytics & CSV exports'], ['audit', 'Audit Log', 'doc', 'Every action, recorded']]],
          ['assistant', 'Assistant', 'bot', 'Ask how the portal works']],
  STAFF: [['dashboard', 'Dashboard', 'grid', 'Live overview of the hostels'],
          ['Hostel', [['rooms', 'Rooms', 'bed', 'Beds & occupancy'], ['students', 'Students', 'cap', 'Residents & room allocation']]],
          ['Mess', [['attendance', 'Attendance', 'check', 'Mark today’s meals'], ['flags', 'Attendance Flags', 'flag', 'Reports from students'], ['payments', 'Billing & Payments', 'card', 'Bills & periods']]],
          ['Service', [['complaints', 'Complaints', 'chat', 'Track & resolve issues'], ['reports', 'Reports', 'chart', 'Analytics & CSV exports']]],
          ['assistant', 'Assistant', 'bot', 'Ask how the portal works']],
  STUDENT: [['home', 'Home', 'home', 'Your hostel at a glance'], ['bills', 'My Bills', 'card', 'Mess bills & receipts'], ['my-attendance', 'Attendance', 'check', 'Your meals, day by day'],
            ['complaints', 'Complaints', 'chat', 'Report & follow issues'], ['profile', 'Profile', 'user', 'Contact & emergency details'], ['assistant', 'Assistant', 'bot', 'Ask how the portal works']],
};
const HIDDEN_PAGES = [['password', 'Change Password', 'lock', 'Update your password']];
const LINK_TO_PAGE = { 'My Bills': 'bills', 'My Attendance': 'my-attendance', Complaints: 'complaints', 'Attendance Flags': 'flags', Home: 'home' };
const ROLE_INFO = {
  Student: ['cap', 'Bills · Attendance · Complaints'],
  Staff: ['users', 'Attendance · Rooms · Service'],
  Admin: ['key', 'Full control of the hostels'],
};
const LOGO = 'static/assets/University_Logo_transparent.png';
const scene = () => `<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <linearGradient id="hms-bar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="currentColor" stop-opacity=".95"/><stop offset="1" stop-color="currentColor" stop-opacity=".45"/></linearGradient>
    <linearGradient id="hms-bar-hot" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="currentColor"/><stop offset="1" stop-color="currentColor" stop-opacity=".8"/></linearGradient></defs></svg>`;

const App = {
  user: null,

  /* ---------------- theme (light by default, dark on request) ---------------- */
  theme(set) {
    let t = set; try { t = set || localStorage.getItem('hms-theme'); } catch (e) { }
    if (!t) t = 'light';
    document.documentElement.dataset.theme = t;
    try { if (set) localStorage.setItem('hms-theme', t); } catch (e) { }
    $$('[data-act=theme]').forEach(b => { b.innerHTML = icon(t === 'dark' ? 'sun' : 'moon'); b.setAttribute('aria-label', t === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'); });
  },

  /* ---------------- sign-in scene ---------------- */
  auth(mode = 'login', token = '') {
    this.user = null; document.title = 'Hostel Portal – University of Sargodha'; this.closePalette?.();
    $('#root').innerHTML = `<div class="auth" id="auth" data-role="student">${scene()}
      <section class="auth-side">
        <video class="bg-video" id="tour-video" autoplay muted loop playsinline preload="auto" poster="static/media/tour-poster.jpg" aria-label="Background video of Iqbal Hall, University of Sargodha">
          <source src="static/media/hostel-tour.webm" type="video/webm">
          <source src="static/media/hostel-tour.mp4" type="video/mp4">
          <track kind="captions" src="static/media/hostel-tour.vtt" srclang="en" label="English">
          Your browser does not support HTML5 video.
        </video>
        <div class="auth-side-inner">
          <div class="crest-mini"><img src="${LOGO}" alt="University of Sargodha"><span><b>University of Sargodha</b><small>Directorate of Hostels</small></span></div>
          <div class="hero">
            <p class="eyebrow"><span class="pulse"></span> Systems online · ${new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })}</p>
            <h1>Hostel Portal</h1>
            <p class="tag">Meals, bills, rooms and complaints in one place, for every resident, warden and office of the University of Sargodha hostels.</p>
            <ul class="chips-row"><li>${icon('check')}Daily attendance</li><li>${icon('card')}Mess billing</li><li>${icon('bed')}Room allocation</li><li>${icon('chat')}Complaint tracking</li></ul>
          </div>
          <div class="side-foot"><button type="button" class="tour-chip" id="tour-btn"><span class="pulse"></span><span class="tour-lbl">Iqbal Hall · campus view</span><span class="tour-ic"></span></button>
            <span>© University of Sargodha</span></div>
        </div>
      </section>
      <main class="auth-panel" id="content">
        <header class="auth-top"><div class="crest-mini mobile-only"><img src="${LOGO}" alt=""><span><b>Hostel Portal</b><small>University of Sargodha</small></span></div>
          <span class="spacer"></span><button type="button" class="btn ghost icon" data-act="theme"></button></header>
        <section class="console" id="auth-body"></section>
        <footer class="auth-foot-bar">Hostel Management System · University of Sargodha</footer>
      </main></div>`;
    this.theme(); this.tourVideo();
    ({ login: () => this.loginView(), register: () => this.registerView(), forgot: () => this.forgotView(), reset: () => this.resetView(token) })[mode]();
  },

  /* HTML5 video on the sign-in screen: play / pause button, and no motion for people who prefer reduced motion */
  tourVideo() {
    const v = $('#tour-video'), b = $('#tour-btn'); if (!v || !b) return;
    const sync = () => { b.querySelector('.tour-ic').innerHTML = icon(v.paused ? 'play' : 'pause'); b.setAttribute('aria-label', v.paused ? 'Play background video' : 'Pause background video'); b.classList.toggle('paused', v.paused); };
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) { v.removeAttribute('autoplay'); v.pause(); }
    v.addEventListener('play', sync); v.addEventListener('pause', sync); sync();
    b.addEventListener('click', () => (v.paused ? v.play().catch(() => { }) : v.pause()));
  },

  /* HTML5 audio: short chime (index.php holds the <audio> element). Browsers may block sound until the user has clicked. */
  chime() { const a = $('#chime'); if (!a) return; try { a.currentTime = 0; a.volume = 0.6; a.play().catch(() => { }); } catch (e) { } },

  roleKeys(kind, current) {
    const list = ['Student', 'Staff', 'Admin'];
    return `<div class="role-keys" role="radiogroup" aria-label="${kind === 'reg' ? 'Account type' : 'Portal'}">${list.map(r => {
      const name = title(r.toLowerCase()), [ic, sub] = ROLE_INFO[name], on = r === current;
      return `<button type="button" role="radio" class="fx-tilt" ${kind === 'reg' ? `data-reg="${r}"` : `data-portal="${r}"`} aria-checked="${on}" aria-selected="${on}">
        <span class="key-ic">${icon(ic)}</span><b>${name}</b><small>${sub}</small></button>`;
    }).join('')}</div>`;
  },
  tint(role) { $('#auth')?.setAttribute('data-role', String(role).toLowerCase()); },

  loginView() {
    const b = $('#auth-body'); let portal = 'Student';
    try { portal = localStorage.getItem('hms-portal') || 'Student'; } catch (e) { }
    b.innerHTML = `<div class="hud"><i></i><i></i><i></i><i></i></div>
      <p class="console-kicker">Secure sign-in</p><h2>Welcome back.</h2><p class="sub">Choose your portal, then sign in.</p>
      ${this.roleKeys('login', portal)}
      <form id="login-form">
        <input type="hidden" name="portal" value="${portal}">
        ${Form.field({ name: 'username', rule: 'login_id', label: 'Username or email', autocomplete: 'username', placeholder: 'student1 or name@uos.edu.pk' })}
        ${Form.field({ name: 'password', rule: 'login_password', label: 'Password', kind: 'password', autocomplete: 'current-password', placeholder: '••••••••••' })}
        <div class="form-actions"><button type="submit" class="btn primary block">Enter portal <span class="arrow">→</span></button></div>
      </form>
      <div class="auth-foot"><button type="button" class="link" data-auth="forgot">Forgot password?</button><span class="reg-link">New student? <button type="button" class="link" data-auth="register">Create an account</button></span><span class="reg-note" hidden>Staff and admin accounts are created by the hostel administrator.</span></div>
      ${['localhost', '127.0.0.1'].includes(location.hostname) ? `<div class="demo-logins"><b>Dev accounts</b> <code>admin / Admin@12345</code> <code>warden / Staff@12345</code> <code>student1 / Student@12345</code></div>` : ''}`;
    const f = $('#login-form');
    // only students may create their own account; staff and admins get theirs from an administrator
    const regFor = p => { $('.reg-link', b).hidden = p !== 'Student'; $('.reg-note', b).hidden = p === 'Student'; };
    this.tint(portal); regFor(portal);
    b.querySelector('.role-keys').addEventListener('click', e => {
      const t = e.target.closest('[data-portal]'); if (!t) return;
      $$('[data-portal]', b).forEach(x => { x.setAttribute('aria-checked', x === t); x.setAttribute('aria-selected', x === t); });
      f.portal.value = t.dataset.portal; this.tint(t.dataset.portal); regFor(t.dataset.portal);
    });
    Form.attach(f, {
      submit: async v => {
        const r = await post('api/login', v);
        try { localStorage.setItem('hms-portal', v.portal); } catch (e) { }
        document.body.classList.add('warp'); setTimeout(() => document.body.classList.remove('warp'), 900);
        await this.start(); this.chime(); toast(`Signed in as ${r.name || v.username}.`);
        if (r.must_change) { location.hash = '#/password'; toast('Please choose a new password.', 'warn'); }
      },
    });
  },

  /* Registration is for STUDENTS only. Staff and admin accounts are created by an administrator (Staff page). */
  registerView() {
    const b = $('#auth-body');
    const fields = [
      Form.field({ name: 'full_name', autocomplete: 'name', placeholder: 'e.g. Muhammad Ali Raza', wide: true }),
      Form.field({ name: 'roll_no', unique: 'roll_no', placeholder: 'BSCS-2023-045', showRuleHint: false, hint: 'As on your university ID card.' }),
      Form.field({ name: 'username', unique: 'username', autocomplete: 'username', hint: '3–30 letters, digits, . or _' }),
      Form.field({ name: 'email', unique: 'email', autocomplete: 'email', placeholder: 'name@uos.edu.pk', wide: true }),
      Form.field({ name: 'phone', optional: true, autocomplete: 'tel', placeholder: '03XX-XXXXXXX' }),
      Form.field({ name: 'gender', optional: true }),
    ];
    b.innerHTML = `<p class="console-kicker">New student account</p><h2>Join the portal.</h2>
      <p class="sub">Create your student account in under a minute. Staff and admin accounts are created by the hostel administrator.</p>
      <p class="legend">Fields marked <span class="req">*</span> are required.</p>
      <form id="reg-form"><div class="form-grid">${fields.join('')}
        ${Form.field({ name: 'password', autocomplete: 'new-password', meter: true, wide: true })}
        ${Form.field({ name: 'confirm', rule: 'confirm_password', label: 'Confirm password', kind: 'password', match: 'password', autocomplete: 'new-password', wide: true })}</div>
        <div class="form-actions"><button type="submit" class="btn primary block">Create student account <span class="arrow">→</span></button></div></form>
      <div class="auth-foot"><span>Already registered? <button type="button" class="link" data-auth="login">Sign in</button></span></div>`;
    this.tint('student');
    Form.attach($('#reg-form'), {
      submit: async v => {
        await post('api/register', { ...v, role: 'STUDENT' });
        this.auth('login'); toast('Your account is ready. Please sign in.', 'ok', 'Registration complete');
        const u = $('#login-form [name=username]'); if (u) { u.value = v.username; $('#login-form [name=password]').focus(); }
        $$('[data-portal]').forEach(x => { x.setAttribute('aria-checked', x.dataset.portal === 'Student'); x.setAttribute('aria-selected', x.dataset.portal === 'Student'); });
        $('#login-form').portal.value = 'Student'; this.tint('Student');
        $('.reg-link').hidden = false; $('.reg-note').hidden = true;
      },
    });
  },

  forgotView() {
    $('#auth-body').innerHTML = `<div class="hud"><i></i><i></i><i></i><i></i></div>
      <p class="console-kicker">Account recovery</p><h2>Reset password.</h2><p class="sub">Enter your account email. A secure link (valid 1 hour) will be sent.</p>
      <form id="forgot-form">${Form.field({ name: 'email', autocomplete: 'email', placeholder: 'name@uos.edu.pk' })}
      <div class="form-actions"><button type="submit" class="btn primary block">Send reset link <span class="arrow">→</span></button></div></form>
      <div class="auth-foot"><button type="button" class="link" data-auth="login">← Back to sign in</button></div>`;
    const f = $('#forgot-form');
    Form.attach(f, { submit: async v => { const r = await post('api/forgot', v); Form.alertBox(f, r.message, 'success'); f.querySelector('[type=submit]').firstChild.textContent = 'Send again '; } });
  },

  resetView(token) {
    $('#auth-body').innerHTML = `<div class="hud"><i></i><i></i><i></i><i></i></div>
      <p class="console-kicker">Account recovery</p><h2>New password.</h2><p class="sub">You will be signed out on every other device.</p>
      <form id="reset-form"><input type="hidden" name="username" value="">
      ${Form.field({ name: 'password', label: 'New password', autocomplete: 'new-password', meter: true })}
      ${Form.field({ name: 'confirm', rule: 'confirm_password', label: 'Confirm new password', kind: 'password', match: 'password', autocomplete: 'new-password' })}
      <div class="form-actions"><button type="submit" class="btn primary block">Save password <span class="arrow">→</span></button></div></form>
      <div class="auth-foot"><button type="button" class="link" data-auth="login">← Back to sign in</button></div>`;
    Form.attach($('#reset-form'), {
      submit: async v => { await post('api/reset', { token, password: v.password, confirm: v.confirm }); history.replaceState(null, '', location.pathname); this.auth('login'); toast('Password saved. You can now sign in.', 'ok'); },
    });
  },

  /* ---------------- signed-in shell: sidebar + top bar ---------------- */
  async start() {
    this.user = await api('api/me');
    const u = this.user, nav = NAV[u.role];
    const flat = nav.flatMap(e => Array.isArray(e[1]) ? e[1] : [e]);
    this.pages = [...flat, ...HIDDEN_PAGES];
    const link = ([slug, label, ic]) => `<a class="side-link" href="#/${slug}" data-nav="${slug}">${icon(ic)}<span>${esc(label)}</span></a>`;
    const tile = ([slug, label, ic, desc]) => `<a class="tile" href="#/${slug}" data-nav="${slug}"><span class="tile-ic">${icon(ic)}</span><span><b>${esc(label)}</b><small>${esc(desc)}</small></span></a>`;
    // pages without a group go in a first "Overview" section; each group gets its own labelled section
    const loose = nav.filter(e => !Array.isArray(e[1]));
    const groups = nav.filter(e => Array.isArray(e[1]));
    const menu = (u.role === 'STUDENT'
      ? `<p class="side-label">Menu</p>${loose.map(link).join('')}`
      : `<p class="side-label">Overview</p>${loose.slice(0, 1).map(link).join('')}` + groups.map(g => `<p class="side-label">${esc(g[0])}</p>${g[1].map(link).join('')}`).join('') +
        (loose.length > 1 ? `<p class="side-label">Help</p>${loose.slice(1).map(link).join('')}` : ''));
    const role = title(u.role.toLowerCase()), name = u.name || u.username;
    $('#root').innerHTML = `<div class="shell" id="shell" data-role="${u.role.toLowerCase()}">${scene()}
      <aside class="sidebar" id="side" aria-label="Sidebar">
        <div class="side-brand"><a class="brand" href="#/${this.pages[0][0]}" aria-label="Home"><span class="brand-orb"><img src="${LOGO}" alt=""></span><span class="brand-txt"><b>Hostel Portal</b><small>University of Sargodha</small></span></a>
          <button type="button" class="btn ghost icon side-close" data-act="close-nav" aria-label="Close menu">${icon('x')}</button></div>
        <div class="side-role"><span class="role-dot"></span>${esc(role)} portal</div>
        <nav class="side-nav" aria-label="Main navigation">${menu}</nav>
        <div class="side-foot">
          <a class="side-link" href="#/password" data-nav="password">${icon('lock')}<span>Change password</span></a>
          <div class="side-user">${avatar(name, u.student_id, u.has_photo)}<span class="who"><b>${esc(name)}</b><small>@${esc(u.username)}</small></span>
            <button type="button" class="btn ghost icon" data-act="logout" aria-label="Sign out" title="Sign out">${icon('logout')}</button></div>
        </div>
      </aside>
      <div class="scrim" data-act="close-nav"></div>
      <div class="main-col">
        <header class="topbar" id="island">
          <button type="button" class="btn ghost icon menu-btn" data-act="open-nav" aria-label="Open menu" aria-controls="side">${icon('menu')}</button>
          <nav aria-label="Breadcrumb" class="crumb"><span id="crumb"></span><span class="sep" aria-hidden="true">/</span><b id="page-title">Loading…</b></nav>
          <span class="spacer"></span>
          <button type="button" class="kbar" data-act="palette" aria-label="Search and jump (Ctrl+K)">${icon('search')}<span>Search or jump to…</span><kbd>Ctrl K</kbd></button>
          <span class="live"><span class="pulse"></span><span id="live-clock"></span></span>
          <button type="button" class="btn ghost icon" id="theme" data-act="theme"></button>
          <button type="button" class="btn ghost icon" id="bell" data-act="notes" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">${icon('bell')}<span class="badge-dot" id="unread" hidden></span></button>
          <div class="mm me-wrap"><button type="button" class="me-btn" data-act="mm" aria-expanded="false" aria-haspopup="true" aria-label="Account menu">${avatar(name, u.student_id, u.has_photo)}<svg class="chev" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
            <div class="mm-panel me-panel" role="menu"><div class="me-card">${avatar(name, u.student_id, u.has_photo, 'avatar-lg')}<b>${esc(name)}</b><small>${esc(role)} · @${esc(u.username)}</small></div>
              ${tile(HIDDEN_PAGES[0])}<button type="button" class="tile" data-act="logout"><span class="tile-ic danger">${icon('logout')}</span><span><b>Sign out</b><small>End this session</small></span></button></div></div>
        </header>
        <main class="stage"><div id="content" tabindex="-1"></div></main>
      </div></div>`;
    this.theme(); FX.clock();
    if (!location.hash.startsWith('#/') || !this.pages.some(p => '#/' + p[0] === location.hash.split('?')[0])) history.replaceState(null, '', '#/' + this.pages[0][0]);
    this.route(); this.unread(); clearInterval(this.poll); this.poll = setInterval(() => this.unread(), 60000);
  },

  async route() {
    if (!this.user) return;
    const slug = location.hash.slice(2).split('?')[0];
    const item = this.pages.find(p => p[0] === slug) || this.pages[0];
    $$('[data-nav]').forEach(a => a.dataset.nav === item[0] ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
    $$('.mm').forEach(m => m.classList.toggle('has-current', !!m.querySelector('[aria-current]')));
    const grp = NAV[this.user.role].find(e => Array.isArray(e[1]) && e[1].some(p => p[0] === item[0]));
    $('#page-title').textContent = item[1]; $('#crumb').textContent = grp ? grp[0] : `${title(this.user.role.toLowerCase())} portal`;
    document.title = `${item[1]} – Hostel Portal`;
    $('#shell').classList.remove('nav-open'); this.closeNotes(); this.closeMenus();
    const c = $('#content'); c.innerHTML = `<div class="page">${skeleton()}</div>`; window.scrollTo(0, 0);
    const token = this.navToken = Symbol();
    try {
      const html = await Pages[item[0]](c);
      if (token !== this.navToken) return;
      if (typeof html === 'string') c.innerHTML = `<div class="page">${html}</div>`;
      Pages[item[0] + ':after']?.(c);
      const after = this.afterRoute; this.afterRoute = null; if (after) setTimeout(after, 60);
    } catch (e) {
      if (token !== this.navToken) return;
      c.innerHTML = `<div class="page">${emptyState('This page could not load', e.message)}<p style="text-align:center"><button type="button" class="btn" data-act="reload">Try again</button></p></div>`;
    }
    c.focus({ preventScroll: true });
  },

  reload() { this.route(); },
  /* After a student uploads a new photo: show it in the sidebar and top bar straight away. */
  photoChanged() {
    const u = this.user; if (!u) return;
    u.has_photo = 1; photoStamp = Date.now();
    const name = u.name || u.username;
    $$('.side-user .av, .me-btn .av').forEach(el => { el.outerHTML = avatar(name, u.student_id, 1); });
    $$('.me-card .av').forEach(el => { el.outerHTML = avatar(name, u.student_id, 1, 'avatar-lg'); });
  },
  expired() { if (!this.user) return; this.user = null; clearInterval(this.poll); $$('dialog').forEach(d => d.close()); this.auth('login'); toast('Your session ended. Please sign in again.', 'warn'); },
  async logout() { await post('api/logout').catch(() => { }); this.user = null; clearInterval(this.poll); history.replaceState(null, '', location.pathname); this.auth('login'); toast('You have been signed out.'); },

  /* ---------------- menus ---------------- */
  closeMenus(except) { $$('.mm.open').forEach(m => { if (m !== except) { m.classList.remove('open'); m.querySelector('[data-act=mm]')?.setAttribute('aria-expanded', 'false'); } }); },
  toggleMenu(btn) {
    const m = btn.closest('.mm'), open = !m.classList.contains('open'); this.closeMenus(m); this.closeNotes();
    m.classList.toggle('open', open); btn.setAttribute('aria-expanded', open);
    if (open) m.querySelector('.mm-panel a, .mm-panel button')?.focus({ preventScroll: true });
  },

  /* ---------------- notifications ---------------- */
  async unread() { try { const d = await api('api/notifications'); if (this.lastUnread !== undefined && d.unread > this.lastUnread) this.chime(); this.lastUnread = d.unread; const u = $('#unread'); if (u) { u.hidden = !d.unread; u.textContent = d.unread > 9 ? '9+' : d.unread; } return d; } catch (e) { } },
  closeNotes() { $('#notes')?.remove(); $('#bell')?.setAttribute('aria-expanded', 'false'); },
  async notes() {
    if ($('#notes')) return this.closeNotes();
    this.closeMenus();
    const d = await this.unread(); if (!d) return;
    const p = document.createElement('div'); p.className = 'panel'; p.id = 'notes'; p.setAttribute('role', 'dialog'); p.setAttribute('aria-label', 'Notifications');
    p.innerHTML = `<div class="panel-head"><b>Notifications</b>${d.unread ? `<button type="button" class="btn sm" data-act="read-all">Mark all read</button>` : ''}</div>` +
      (d.rows.length ? d.rows.map(n => `<button type="button" class="note ${n.is_read ? '' : 'unread'}" data-note="${esc(LINK_TO_PAGE[n.link] || '')}"><b>${esc(n.title)}</b><div>${esc(n.message)}</div><small>${fmtTime(n.created_at)}</small></button>`).join('')
        : emptyState('You are all caught up', 'New updates about bills and complaints appear here.', 'no_notifications'));
    document.body.append(p); $('#bell').setAttribute('aria-expanded', 'true'); p.querySelector('button')?.focus();
  },

  /* ---------------- command palette (Ctrl+K) ---------------- */
  quick() {
    const r = this.user.role, go = (slug, act) => () => { this.afterRoute = act ? () => $(`[data-act=${act}]`)?.click() : null; if (location.hash === '#/' + slug) { this.afterRoute?.(); this.afterRoute = null; } else location.hash = '#/' + slug; };
    const list = [];
    if (r === 'ADMIN') list.push(['Add a student', 'plus', go('students', 'stu-form')], ['Add a room', 'plus', go('rooms', 'room-form')], ['Add a staff member', 'plus', go('staff', 'staff-add')]);
    if (r !== 'STUDENT') list.push(['Mark today’s attendance', 'check', go('attendance')], ['Review attendance flags', 'flag', go('flags')]);
    if (r === 'STUDENT') list.push(['File a new complaint', 'plus', go('complaints', 'cmp-new')], ['Edit my contact details', 'user', go('profile', 'profile-edit')]);
    list.push(['Switch light / dark', 'moon', () => this.theme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark')], ['Sign out', 'logout', () => this.logout()]);
    return list;
  },
  closePalette() { $('#palette')?.remove(); },
  palette() {
    if (!this.user) return; if ($('#palette')) return this.closePalette();
    this.closeMenus(); this.closeNotes();
    const items = [...this.pages.map(([slug, label, ic, desc]) => ({ label, desc: desc || '', ic, kind: 'Go to', run: () => { location.hash = '#/' + slug; } })),
      ...this.quick().map(([label, ic, run]) => ({ label, desc: '', ic, kind: 'Action', run }))];
    const p = document.createElement('div'); p.id = 'palette'; p.className = 'palette'; p.setAttribute('role', 'dialog'); p.setAttribute('aria-modal', 'true'); p.setAttribute('aria-label', 'Command palette');
    p.innerHTML = `<div class="pal-box"><label class="pal-input">${icon('search')}<input type="text" placeholder="Search pages and actions…" aria-label="Search pages and actions" autocomplete="off" spellcheck="false"><kbd>Esc</kbd></label><div class="pal-list" role="listbox"></div>
      <div class="pal-foot"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></div></div>`;
    document.body.append(p);
    const inp = $('input', p), list = $('.pal-list', p); let sel = 0, shown = items;
    const draw = () => {
      const q = inp.value.trim().toLowerCase();
      shown = items.filter(i => !q || (i.label + ' ' + i.desc + ' ' + i.kind).toLowerCase().includes(q)); sel = Math.min(sel, Math.max(0, shown.length - 1));
      list.innerHTML = shown.length ? shown.map((i, k) => `<button type="button" class="pal-item" role="option" aria-selected="${k === sel}" data-k="${k}"><span class="tile-ic">${icon(i.ic)}</span><span><b>${esc(i.label)}</b>${i.desc ? `<small>${esc(i.desc)}</small>` : ''}</span><em>${i.kind}</em></button>`).join('')
        : `<div class="pal-empty">Nothing matches “${esc(inp.value)}”.</div>`;
      list.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
    };
    const run = k => { const i = shown[k]; if (!i) return; this.closePalette(); i.run(); };
    inp.addEventListener('input', () => { sel = 0; draw(); });
    inp.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') { e.preventDefault(); sel = (sel + 1) % Math.max(1, shown.length); draw(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); sel = (sel - 1 + shown.length) % Math.max(1, shown.length); draw(); }
      else if (e.key === 'Enter') { e.preventDefault(); run(sel); }
    });
    p.addEventListener('click', e => { const b = e.target.closest('[data-k]'); if (b) run(+b.dataset.k); else if (e.target === p) this.closePalette(); });
    draw(); inp.focus();
  },
};

/* ---------------- motion layer: spotlight, 3D tilt, count-up numbers, live clock ---------------- */
const FX = {
  still: matchMedia('(prefers-reduced-motion: reduce)').matches,
  clock() {
    clearInterval(this.ct);
    const tick = () => {
      const now = new Date(), t = now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Karachi' });
      const c = $('#live-clock'); if (c) c.textContent = `${t} PKT`;
      $$('.holo-clock b').forEach(b => { b.textContent = t; });
    };
    tick(); this.ct = setInterval(tick, 15000);
  },
  count(el) {
    if (this.still || el.dataset.counted) return; el.dataset.counted = '1';
    const m = el.textContent.match(/^(\D*?)([\d,]+(?:\.\d+)?)(.*)$/); if (!m) return;
    const end = parseFloat(m[2].replace(/,/g, '')), dec = (m[2].split('.')[1] || '').length, comma = m[2].includes(',') || end >= 1000;
    if (!isFinite(end) || end === 0) return;
    const fmt = v => m[1] + (comma ? v.toLocaleString('en-PK', { minimumFractionDigits: dec, maximumFractionDigits: dec }) : v.toFixed(dec)) + m[3];
    const t0 = performance.now(), dur = 1100;
    const step = t => { const p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(2, -10 * p); el.textContent = fmt(p >= 1 ? end : end * e); if (p < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  },
  enhance(root) {
    $$('.stat b', root).forEach(b => this.count(b));
    $$('.welcome', root).forEach(w => {
      if (w.querySelector('.holo-clock')) return;
      w.insertAdjacentHTML('beforeend', `<div class="holo-clock" aria-hidden="true"><span class="ring"></span><b>--:--</b><small>Sargodha · PKT</small></div>`); this.clock();
    });
  },
};
document.addEventListener('pointermove', e => {
  document.documentElement.style.setProperty('--gx', e.clientX + 'px'); document.documentElement.style.setProperty('--gy', e.clientY + 'px');
  const el = e.target.closest?.('.card, .stat, .tile, .role-keys button, .bill, .console, .pal-box'); if (!el) return;
  const r = el.getBoundingClientRect(); el.style.setProperty('--mx', (e.clientX - r.left) + 'px'); el.style.setProperty('--my', (e.clientY - r.top) + 'px');
  if (!FX.still && el.matches('.stat, .role-keys button, .fx-tilt')) {
    const x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
    el.style.setProperty('--rx', (-y * 9).toFixed(2) + 'deg'); el.style.setProperty('--ry', (x * 11).toFixed(2) + 'deg');
  }
}, { passive: true });
document.addEventListener('pointerout', e => {
  const el = e.target.closest?.('.stat, .role-keys button'); if (el && !el.contains(e.relatedTarget)) { el.style.setProperty('--rx', '0deg'); el.style.setProperty('--ry', '0deg'); }
}, { passive: true });
new MutationObserver(muts => { for (const m of muts) for (const n of m.addedNodes) if (n.nodeType === 1) FX.enhance(n); })
  .observe(document.getElementById('root'), { childList: true, subtree: true });
addEventListener('scroll', () => $('#island')?.classList.toggle('scrolled', scrollY > 8), { passive: true });

/* ---------------- one place for every click (no inline handlers, so a strict CSP can block injected scripts) ---------------- */
document.addEventListener('click', async e => {
  const a = e.target.closest('[data-auth]'); if (a) return App.auth(a.dataset.auth);
  const g = e.target.closest('[data-go]'); if (g) { location.hash = '#/' + g.dataset.go; return; }
  const n = e.target.closest('[data-note]');
  if (n) { App.closeNotes(); if (n.dataset.note && App.pages.some(p => p[0] === n.dataset.note)) location.hash = '#/' + n.dataset.note; return; }
  if ($('#notes') && !e.target.closest('#notes') && !e.target.closest('#bell')) App.closeNotes();
  if (!e.target.closest('.mm')) App.closeMenus();
  if (e.target.closest('.mm-panel [data-nav]')) App.closeMenus();
  const b = e.target.closest('[data-act]'); if (!b) return;
  const act = b.dataset.act;
  try {
    if (act === 'open-nav') $('#shell').classList.add('nav-open');
    else if (act === 'close-nav') $('#shell').classList.remove('nav-open');
    else if (act === 'mm') App.toggleMenu(b);
    else if (act === 'palette') App.palette();
    else if (act === 'theme') App.theme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
    else if (act === 'notes') await App.notes();
    else if (act === 'read-all') { await post('api/notifications/read'); App.closeNotes(); App.unread(); toast('All notifications marked as read.'); }
    else if (act === 'logout') { App.closeMenus(); await App.logout(); }
    else if (act === 'reload') App.reload();
    else if (Actions[act]) await Actions[act](b.dataset, b);
  } catch (err) { toast(err.message, 'err', 'Could not complete that'); }
});
document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && App.user) { e.preventDefault(); App.palette(); return; }
  if (e.key === 'Escape') { App.closeNotes(); App.closeMenus(); App.closePalette(); $('#shell')?.classList.remove('nav-open'); }
});
addEventListener('hashchange', () => {
  if (location.hash.startsWith('#reset=')) return App.auth('reset', location.hash.slice(7));
  App.route();
});

/* ---------------- start ---------------- */
(async () => {
  App.theme();
  try { await Rules.load(); } catch (e) { $('#root').innerHTML = '<div class="boot">Cannot reach the server. Please check that it is running and reload.</div>'; return; }
  if (location.hash.startsWith('#reset=')) return App.auth('reset', location.hash.slice(7));
  try { await App.start(); } catch (e) { App.auth('login'); }
})();
