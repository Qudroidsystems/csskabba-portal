/* Online admissions: steps, state → LGA, photo shrinking, and sending without losing what was typed. */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  $$('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  // ── State → local government ──────────────────────────────────────────
  const lgas = $('#adm-lgas') ? JSON.parse($('#adm-lgas').textContent) : null;
  const lgaBox = $('[data-lga]');
  const stateBox = $('[data-state]');
  const fillLgas = () => {
    const cur = $('[data-lga]');
    if (!cur || !lgas || !stateBox) return;
    const list = lgas[stateBox.value] || [];
    const sel = document.createElement('select');
    ['id', 'name', 'aria-describedby'].forEach((a) => sel.setAttribute(a, cur.getAttribute(a) || ''));
    sel.required = cur.required;
    sel.dataset.lga = '';
    sel.append(new Option(stateBox.value ? 'Choose…' : 'Choose the state first', ''));
    list.forEach((l) => sel.append(new Option(l, l, false, l === cur.value)));
    cur.replaceWith(sel);
  };

  // ── Photos: phone pictures are often larger than the limit, so shrink them here ──
  const shrink = async (file) => {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 1.2 * 1048576 || !window.createImageBitmap || !window.DataTransfer) return file;
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const k = Math.min(1, 1800 / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
      const g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
      g.drawImage(bmp, 0, 0, c.width, c.height);
      const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.85));
      return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) { return file; }
  };
  const working = new Set();
  $$('.adm-file').forEach((input) => input.addEventListener('change', () => {
    const job = (async () => {
      const q = input.closest('.adm-q');
      input.setCustomValidity('');
      const file = input.files[0];
      const pre = q && $('.adm-preview', q);
      if (pre) pre.hidden = true;
      if (!file) return;
      const small = await shrink(file);
      if (small !== file) { const dt = new DataTransfer(); dt.items.add(small); input.files = dt.files; }
      const max = Number(input.dataset.max || 5);
      if (small.size > max * 1048576) input.setCustomValidity(`This file is too large. The limit is ${max} MB.`);
      if (pre && small.type.startsWith('image/')) { pre.src = URL.createObjectURL(small); pre.hidden = false; }
      if (q) mark(q, input.validationMessage);
    })();
    working.add(job);
    job.finally(() => working.delete(job));
  }));

  // ── Messages under each question ──────────────────────────────────────
  const mark = (q, text) => {
    q.classList.toggle('bad', !!text);
    const e = $('.err', q);
    if (e) e.textContent = text || '';
  };
  const checkStep = (root) => {
    let first = null;
    $$('[data-one]', root).forEach((b) => {
      const all = $$('[data-one]', b.closest('.adm-q'));
      b.setCustomValidity(all.some((x) => x.checked) ? '' : 'Choose at least one.');
    });
    $$('.adm-q', root).forEach((q) => {
      const bad = $$('input, select, textarea', q).find((i) => !i.checkValidity());
      mark(q, bad ? (bad.validity.valueMissing ? 'This is compulsory.' : bad.validationMessage) : '');
      if (bad && !first) first = bad;
    });
    if (first) first.focus();
    return !first;
  };

  $$('.adm-form').forEach((form) => {
    const steps = 'steps' in form.dataset ? $$('.adm-step', form) : [];
    const alertBox = $('.adm-alert', form);
    const back = $('[data-back]', form);
    const next = $('[data-next]', form);
    const send = $('[data-send]', form);
    let at = 0;
    form.noValidate = true;

    // Text typed so far, kept in this tab only, so a refresh doesn't lose it.
    const draft = form.dataset.draft;
    const saveDraft = () => {
      if (!draft) return;
      const d = {};
      new FormData(form).forEach((v, k) => { if (typeof v === 'string' && k.startsWith('f[')) (d[k] = d[k] || []).push(v); });
      try { sessionStorage.setItem(draft, JSON.stringify(d)); } catch (e) {}
    };
    if (draft) {
      let d = {};
      try { d = JSON.parse(sessionStorage.getItem(draft) || '{}'); } catch (e) {}
      const put = (el) => {
        const v = d[el.name];
        if (!v || el.type === 'file') return;
        if (el.type === 'radio' || el.type === 'checkbox') el.checked = v.includes(el.value);
        else if (!el.value) el.value = v[0];
      };
      $$('input, select, textarea', form).forEach(put);
      form.addEventListener('input', saveDraft);
      form.addEventListener('change', saveDraft);
    }

    const say = (text, info) => {
      alertBox.textContent = text || '';
      alertBox.hidden = !text;
      alertBox.classList.toggle('info', !!info);
      if (text && !info) { alertBox.focus({ preventScroll: true }); alertBox.scrollIntoView({ block: 'center' }); }
    };
    const show = (n, move) => {
      if (steps.length < 2) return;
      at = n;
      steps.forEach((s, i) => { s.hidden = i !== n; });
      $$('.adm-steps li', form).forEach((l, i) => {
        l.classList.toggle('on', i === n); l.classList.toggle('done', i < n);
        if (i === n) l.setAttribute('aria-current', 'step'); else l.removeAttribute('aria-current');
      });
      back.hidden = n === 0;
      next.hidden = n === steps.length - 1;
      send.hidden = n !== steps.length - 1;
      if (move) { $('h3', steps[n]).focus({ preventScroll: true }); form.scrollIntoView({ block: 'start' }); window.scrollBy(0, -100); }
    };
    if (steps.length > 1) {
      $('.adm-steps', form).hidden = false;
      const firstBad = steps.findIndex((s) => $('.adm-q.bad', s));
      show(Math.max(0, firstBad), false);
      next.addEventListener('click', async () => { await Promise.all(working); if (checkStep(steps[at])) { say(''); show(at + 1, true); } });
      back.addEventListener('click', () => { say(''); show(at - 1, true); });
      // Enter in a text box continues instead of sending a half-filled form.
      form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.matches('input:not([type=file])') && at < steps.length - 1) { e.preventDefault(); next.click(); }
      });
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (send.disabled) return;
      await Promise.all(working);
      const parts = steps.length ? steps : [form];
      const bad = parts.findIndex((p) => { const hidden = p.hidden; p.hidden = false; const ok = checkStep(p); p.hidden = hidden; return !ok; });
      if (bad >= 0) { if (steps.length > 1 && bad !== at) { show(bad, true); checkStep(steps[bad]); } return; }

      send.disabled = true;
      say('Sending… please keep this page open.', true);
      try {
        const res = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.redirect) {
          if (draft) { try { sessionStorage.removeItem(draft); } catch (err) {} }
          const same = data.redirect.split('#')[0] === location.href.split('#')[0];
          if (same) location.reload(); else location.href = data.redirect;
          return;
        }
        if (res.status === 422 && data.errors) {
          let first = null;
          Object.entries(data.errors).forEach(([k, m]) => {
            const key = k.replace(/^f\./, '').replace(/\..*$/, '');
            const q = $$('.adm-q', form).find((x) => x.dataset.key === key);
            if (q) { mark(q, m[0]); first = first || q; }
          });
          const step = first ? steps.findIndex((s) => s.contains(first)) : -1;
          if (step >= 0) show(step, false);
          say(first ? 'Please correct the items marked in red.' : Object.values(data.errors)[0][0]);
        } else if (res.status === 413) say('The files are too large to send together. Please use smaller photos or scans.');
        else if (res.status === 429) say('Too many tries. Please wait a few minutes and send again. What you typed is still here.');
        else if (res.status === 419) say('This page was open for too long. Refresh it and send again. Your answers are kept, but choose the files again.');
        else say(data.message && res.status < 500 ? data.message : 'Something went wrong on our side. Please try again in a moment. What you typed is still here.');
      } catch (err) {
        say('No connection. Check your internet and send again. What you typed is still here.');
      }
      send.disabled = false;
    });
  });

  // LGA list last, so a restored state is used.
  if (lgaBox && stateBox) { fillLgas(); stateBox.addEventListener('change', fillLgas); }
})();
