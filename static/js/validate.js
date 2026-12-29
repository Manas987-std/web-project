/* Client-side validation.
 *
 * The rules are NOT duplicated here: they are downloaded from the server (GET /api/rules), so the
 * browser checks exactly what the server checks. Client-side checks give instant feedback; the
 * server still re-checks everything, because anything in the browser can be bypassed.
 *
 * Usage:
 *   Form.field({name:'email', rule:'email', required:true})      -> HTML for a labelled, validated field
 *   Form.attach(formEl, {submit: async values => {...}, check: values => ({field: 'message'})})
 */
'use strict';

const Rules = {
  all: {}, strong: [], upload: { max_bytes: 2097152, max_files: 3, types: [] }, today: '',
  async load() {
    const r = await fetch('api/rules', { headers: { 'X-Requested-With': 'hms' } });
    const j = await r.json();
    Object.assign(this, { all: j.rules, strong: j.strong, upload: j.upload, today: j.today });
  },
  get(key) { return this.all[key] || { label: key.charAt(0).toUpperCase() + key.slice(1).replace(/_/g, ' '), kind: 'text' }; },
};

const esc = s => String(s ?? '').replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');

const Form = (() => {
  let uid = 0;

  /* ---------- building fields ---------- */
  function field(o) {
    const r = Rules.get(o.rule || o.name);
    const id = 'f' + (++uid);
    const label = o.label || r.label;
    const kind = o.kind || r.kind || 'text';
    const req = o.required !== false && !o.optional;
    const hint = o.hint ?? (o.showRuleHint && r.msg ? r.msg : '');
    const a = [`id="${id}"`, `name="${esc(o.name)}"`, `data-rule="${esc(o.rule || o.name)}"`, `aria-describedby="${id}-e ${hint ? id + '-h' : ''}"`];
    if (req) a.push('required', 'aria-required="true"');
    if (o.match) a.push(`data-match="${esc(o.match)}"`);
    if (o.after) a.push(`data-after="${esc(o.after)}"`);
    if (o.unique) a.push(`data-unique="${esc(o.unique)}"`);
    if (o.notFuture || r.no_future) a.push('data-not-future', `max="${Rules.today}"`);
    if (o.disabled) a.push('disabled');
    if (o.autocomplete) a.push(`autocomplete="${o.autocomplete}"`);
    if (o.placeholder) a.push(`placeholder="${esc(o.placeholder)}"`);
    if (o.attrs) a.push(o.attrs);
    if (r.max && kind !== 'choice') a.push(`maxlength="${r.max}"`);
    if (r.min && ['text', 'password', 'textarea', 'email'].includes(kind)) a.push(`minlength="${r.min}"`);
    const val = o.value ?? '';
    let control;
    if (kind === 'choice' || o.options) {
      const opts = o.options || r.choices || [];
      control = `<select ${a.join(' ')}>${o.placeholderOption !== false ? `<option value="">${esc(o.placeholderOption || 'Select…')}</option>` : ''}` +
        opts.map(x => { const [v, t] = Array.isArray(x) ? x : [x, x]; return `<option value="${esc(v)}" ${String(v) === String(val) ? 'selected' : ''}>${esc(t)}</option>`; }).join('') + '</select>';
    } else if (kind === 'textarea') {
      control = `<textarea ${a.join(' ')} rows="${o.rows || 3}">${esc(val)}</textarea>`;
    } else if (kind === 'file') {
      control = `<input type="file" ${a.join(' ')} data-files accept="${Rules.upload.types.join(',')}" ${o.multiple ? 'multiple' : ''}>`;
    } else {
      const type = { email: 'email', password: 'password', date: 'date', int: 'number', money: 'number', tel: 'tel', month: 'month' }[kind] || 'text';
      if (kind === 'int') a.push(`step="1" inputmode="numeric"`, r.minv != null ? `min="${r.minv}"` : '', r.maxv != null ? `max="${r.maxv}"` : '');
      if (kind === 'money') a.push(`step="0.01" inputmode="decimal"`, r.minv != null ? `min="${r.minv}"` : '', r.maxv != null ? `max="${r.maxv}"` : '');
      if (kind === 'tel') a.push('inputmode="tel"');
      control = `<input type="${type}" ${a.join(' ')} value="${esc(val)}">`;
      if (kind === 'password') control = `<div class="pw-wrap">${control}<button type="button" class="pw-eye" data-eye aria-label="Show password" aria-pressed="false">Show</button></div>`;
    }
    const counter = (kind === 'textarea' && r.max) ? `<span class="count" aria-hidden="true">0 / ${r.max}</span>` : '';
    const meter = o.meter ? `<div class="meter" data-meter aria-hidden="true"><i></i></div><ul class="reqs" data-reqs>${
      [`${r.min || 10}+ characters`, ...Rules.strong].map((t, i) => `<li data-req="${i}">${esc(t)}</li>`).join('')}</ul>` : '';
    return `<div class="field ${o.wide ? 'wide' : ''}" data-field="${esc(o.name)}">
      <label for="${id}">${esc(label)}${req ? '<span class="req" aria-hidden="true">*</span>' : '<span class="opt">optional</span>'}</label>
      ${control}${meter}
      <div class="field-foot">${hint ? `<span class="hint" id="${id}-h">${esc(hint)}</span>` : '<span></span>'}${counter}</div>
      <div class="field-error" id="${id}-e" role="alert"></div></div>`;
  }

  /* ---------- checking one field ---------- */
  const FILE_SIG = [[[0xff, 0xd8, 0xff], 'image/jpeg'], [[0x89, 0x50, 0x4e, 0x47], 'image/png']];
  async function realImage(file) { // look at the file's first bytes, like the server does
    const b = new Uint8Array(await file.slice(0, 12).arrayBuffer());
    if (FILE_SIG.some(([sig]) => sig.every((x, i) => b[i] === x))) return true;
    return String.fromCharCode(...b.slice(0, 4)) === 'RIFF' && String.fromCharCode(...b.slice(8, 12)) === 'WEBP';
  }

  function message(el, form) {
    const r = Rules.get(el.dataset.rule), label = (el.labels?.[0]?.firstChild?.textContent || r.label).trim();
    const v = el.type === 'file' ? '' : (el.value ?? '').trim();
    if (el.type === 'file') {
      const files = [...el.files], U = Rules.upload;
      if (el.required && !files.length) return `${label} is required.`;
      if (files.length > U.max_files) return `Attach at most ${U.max_files} photos.`;
      const big = files.find(f => f.size > U.max_bytes); if (big) return `"${big.name}" is larger than ${U.max_bytes / 1048576} MB.`;
      const bad = files.find(f => !U.types.includes(f.type)); if (bad) return `"${bad.name}" is not a JPG, PNG or WebP image.`;
      return el.dataset.badmsg || '';  // set after reading the file's real bytes
    }
    if (!v) return el.required ? `${label} is required.` : '';
    const kind = r.kind;
    if (kind === 'password') {
      if (v.length < (r.min || 10) || v.length > (r.max || 128)) return r.msg;
      const miss = [[/[a-z]/, 'a lower-case letter'], [/[A-Z]/, 'an upper-case letter'], [/[0-9]/, 'a digit']].filter(([p]) => !p.test(v)).map(x => x[1]);
      if (miss.length) return 'Password needs ' + miss.join(', ') + '.';
      const user = form?.querySelector('[name=username]')?.value.trim();
      if (user && user.length >= 3 && v.toLowerCase().includes(user.toLowerCase())) return 'Password must not contain your username.';
    } else if (kind === 'int' || kind === 'money') {
      const ok = kind === 'int' ? /^-?\d+$/.test(v) : /^-?\d+(\.\d{1,2})?$/.test(v);
      const n = Number(v);
      if (!ok || (r.minv != null && n < r.minv) || (r.maxv != null && n > r.maxv) || (r.nonzero && n === 0)) return r.msg;
    } else if (kind === 'date') {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(v) || isNaN(new Date(v + 'T00:00:00'))) return `${label} must be a valid date.`;
      if (el.hasAttribute('data-not-future') && v > Rules.today) return `${label} cannot be in the future.`;
      if (r.after && v < r.after) return r.msg;
    } else if (kind === 'choice' || el.tagName === 'SELECT') {
      if (r.choices && !r.choices.includes(v) && el.tagName === 'SELECT' && !el.querySelector(`option[value="${CSS.escape(v)}"]`)) return `Choose a valid ${label.toLowerCase()}.`;
    } else {
      if ((r.min && v.length < r.min) || (r.max && v.length > r.max)) return r.msg || `${label} must be ${r.min}–${r.max} characters.`;
      if (r.pattern && !new RegExp(r.pattern).test(v)) return r.msg;
    }
    if (el.dataset.match) { const o = form?.querySelector(`[name="${el.dataset.match}"]`); if (o && o.value !== el.value) return 'Passwords do not match.'; }
    if (el.dataset.after) {
      const o = form?.querySelector(`[name="${el.dataset.after}"]`);
      if (o?.value && v < o.value) return `${label} must be on or after ${(o.labels?.[0]?.firstChild?.textContent || o.name).trim().toLowerCase()}.`;
    }
    if (el.dataset.taken === v) return `This ${label.toLowerCase()} is already registered.`;
    return '';
  }

  function show(el, msg) {
    const box = el.closest('.field'); if (!box) return;
    box.classList.toggle('invalid', !!msg);
    box.classList.toggle('valid', !msg && !!(el.value || el.files?.length) && el.dataset.touched === '1');
    el.setAttribute('aria-invalid', msg ? 'true' : 'false');
    box.querySelector('.field-error').textContent = msg || '';
  }

  function check(el, form) { const m = message(el, form); show(el, m); return m; }

  /* ---------- live extras: counters, password meter, show/hide, availability ---------- */
  function live(el, form) {
    const box = el.closest('.field'); if (!box) return;
    const c = box.querySelector('.count'); if (c) { const max = el.maxLength; c.textContent = `${el.value.length} / ${max}`; c.classList.toggle('near', el.value.length > max * 0.9); }
    const m = box.querySelector('[data-meter]');
    if (m) {
      const v = el.value, tests = [v.length >= 10, /[a-z]/.test(v), /[A-Z]/.test(v), /\d/.test(v)];
      tests.forEach((ok, i) => box.querySelector(`[data-req="${i}"]`)?.classList.toggle('ok', ok));
      const score = tests.filter(Boolean).length + (v.length >= 14) + (/[^A-Za-z0-9]/.test(v));
      m.dataset.level = !v ? '' : score <= 2 ? 'weak' : score <= 4 ? 'fair' : 'strong';
      m.querySelector('i').style.width = Math.min(100, score / 6 * 100) + '%';
    }
    const confirm = form?.querySelector(`[data-match="${el.name}"]`);
    if (confirm?.dataset.touched === '1') check(confirm, form);
    const dependent = form?.querySelector(`[data-after="${el.name}"]`);
    if (dependent?.dataset.touched === '1') check(dependent, form);
  }

  const timers = new WeakMap();
  function unique(el) {
    if (!el.dataset.unique) return;
    clearTimeout(timers.get(el));
    timers.set(el, setTimeout(async () => {
      const v = el.value.trim(); if (!v || message(el, el.form)) return;
      try {
        const j = await fetch(`api/check?field=${el.dataset.unique}&value=${encodeURIComponent(v)}`).then(r => r.json());
        if (j.available === false) { el.dataset.taken = v; check(el, el.form); }
        else if (j.available) { delete el.dataset.taken; const box = el.closest('.field'); if (!message(el, el.form)) { show(el, ''); box.classList.add('valid'); } }
      } catch (e) { /* the server checks again on submit */ }
    }, 450));
  }

  /* ---------- attaching to a form ---------- */
  function values(form) {
    const out = {};
    for (const el of form.elements) {
      if (!el.name || el.disabled || el.type === 'file' || el.type === 'button' || el.type === 'submit') continue;
      out[el.name] = el.type === 'checkbox' ? el.checked : el.value.trim();
    }
    return out;
  }

  function serverErrors(form, err) {
    const map = err?.errors || {}; let first = null;
    for (const [name, msg] of Object.entries(map)) {
      const el = form.querySelector(`[name="${name}"]`);
      if (el) { el.dataset.touched = '1'; show(el, msg); first = first || el; }
    }
    const unplaced = Object.entries(map).filter(([n]) => !form.querySelector(`[name="${n}"]`)).map(x => x[1]);
    alertBox(form, first && !unplaced.length ? (Object.keys(map).length > 1 ? `Please correct the ${Object.keys(map).length} highlighted fields.` : '') : (unplaced[0] || err?.message || 'Something went wrong.'));
    first?.focus();
  }

  function alertBox(form, msg, type = 'error') {
    let a = form.querySelector('.form-alert');
    if (!a) { a = document.createElement('div'); a.className = 'form-alert'; a.setAttribute('role', 'alert'); const act = form.querySelector('.form-actions'); if (act) act.before(a); else form.append(a); }
    a.className = 'form-alert ' + type; a.textContent = msg || ''; a.hidden = !msg;
  }

  function attach(form, { submit, check: extra } = {}) {
    form.noValidate = true; // we show our own, consistent messages
    form.addEventListener('focusout', e => { const el = e.target; if (el.dataset?.rule) { el.dataset.touched = '1'; check(el, form); } });
    form.addEventListener('input', e => {
      const el = e.target; if (!el.dataset?.rule) return;
      if (el.dataset.taken && el.dataset.taken !== el.value.trim()) delete el.dataset.taken;
      live(el, form); if (el.dataset.touched === '1') check(el, form); unique(el);
      const al = form.querySelector('.form-alert.error'); if (al && !form.querySelector('.field.invalid')) al.hidden = true;
    });
    form.addEventListener('change', async e => {
      const el = e.target;
      if (el.type === 'file') {
        el.dataset.touched = '1'; el.dataset.badmsg = ''; let m = check(el, form);
        if (!m) for (const f of el.files) if (!(await realImage(f))) { m = `"${f.name}" is not a real image file.`; el.dataset.badmsg = m; show(el, m); break; }
        el.dataset.bad = m ? '1' : ''; form.dispatchEvent(new CustomEvent('files', { detail: el }));
      } else if (el.dataset?.rule && el.tagName === 'SELECT') { el.dataset.touched = '1'; check(el, form); }
    });
    form.addEventListener('click', e => {
      const b = e.target.closest('[data-eye]'); if (!b) return;
      const i = b.previousElementSibling, s = i.type === 'password'; i.type = s ? 'text' : 'password';
      b.textContent = s ? 'Hide' : 'Show'; b.setAttribute('aria-pressed', s); b.setAttribute('aria-label', (s ? 'Hide' : 'Show') + ' password');
    });
    form.addEventListener('submit', async e => {
      e.preventDefault(); alertBox(form, '');
      const els = [...form.elements].filter(el => el.dataset?.rule && !el.disabled);
      let bad = els.filter(el => { el.dataset.touched = '1'; return check(el, form) || el.dataset.bad === '1'; });
      const v = values(form);
      if (extra) for (const [n, msg] of Object.entries(extra(v) || {})) { const el = form.querySelector(`[name="${n}"]`); if (el && msg) { show(el, msg); bad.push(el); } }
      if (bad.length) {
        alertBox(form, bad.length > 1 ? `Please correct the ${bad.length} highlighted fields.` : 'Please correct the highlighted field.');
        bad[0].focus(); bad[0].closest('.field')?.scrollIntoView({ block: 'center', behavior: 'smooth' }); return;
      }
      const btn = form.querySelector('[type=submit]'); btn?.setAttribute('aria-busy', 'true'); if (btn) btn.disabled = true;
      try { await submit(v, form); } catch (err) { serverErrors(form, err); }
      finally { btn?.removeAttribute('aria-busy'); if (btn) btn.disabled = false; }
    });
    form.querySelectorAll('[data-rule]').forEach(el => live(el, form));
    return form;
  }

  return { field, attach, values, alertBox, serverErrors, check };
})();
