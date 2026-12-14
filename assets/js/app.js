// assets/js/app.js - small, dependency-free behaviours for the voting portal.
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  /* ---------- mobile navigation ---------- */
  function setNav(open) {
    document.body.classList.toggle('nav-open', open);
    var btn = $('[data-nav-open]');
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  $$('[data-nav-open]').forEach(function (b) { b.addEventListener('click', function () { setNav(true); }); });
  $$('[data-nav-close]').forEach(function (b) { b.addEventListener('click', function () { setNav(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setNav(false); });
  $$('.nav-link').forEach(function (a) { a.addEventListener('click', function () { setNav(false); }); });

  /* ---------- toasts and auto-dismissed alerts ---------- */
  window.showToast = function (message, ms) {
    var region = $('#toast-region');
    if (!region) return;
    var t = document.createElement('div');
    t.className = 'toast';
    t.textContent = message;
    region.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(function () { t.remove(); }, 300); }, ms || 3200);
  };
  $$('.alert[data-auto-dismiss].alert-success, .alert[data-auto-dismiss].alert-info').forEach(function (el) {
    setTimeout(function () { el.style.transition = 'opacity .4s'; el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 400); }, 6000);
  });

  /* ---------- confirmation dialog (replaces window.confirm) ---------- */
  window.confirmDialog = function (opts) {
    return new Promise(function (resolve) {
      var dlg = document.createElement('dialog');
      dlg.className = 'modal';
      var tone = opts.tone === 'danger' ? 'btn-danger' : 'btn-primary';
      dlg.innerHTML =
        '<div class="modal-body"><h2></h2><div class="modal-text muted"></div></div>' +
        '<div class="modal-actions"><button type="button" class="btn" data-no></button>' +
        '<button type="button" class="btn ' + tone + '" data-yes></button></div>';
      $('h2', dlg).textContent = opts.title || 'Are you sure?';
      var text = $('.modal-text', dlg);
      if (opts.html) { text.innerHTML = opts.html; } else { text.textContent = opts.message || ''; }
      $('[data-no]', dlg).textContent = opts.cancelLabel || 'Cancel';
      $('[data-yes]', dlg).textContent = opts.confirmLabel || 'Confirm';
      document.body.appendChild(dlg);
      var done = function (v) { dlg.close(); dlg.remove(); resolve(v); };
      $('[data-no]', dlg).addEventListener('click', function () { done(false); });
      $('[data-yes]', dlg).addEventListener('click', function () { done(true); });
      dlg.addEventListener('cancel', function (e) { e.preventDefault(); done(false); });
      if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
      $('[data-no]', dlg).focus();
    });
  };

  // <form data-confirm="Message" data-confirm-title="Title" data-confirm-label="Do it" data-confirm-tone="danger">
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.matches || !form.matches('form[data-confirm]')) return;
    if (form.dataset.confirmed === '1') return;
    e.preventDefault();
    var submitter = e.submitter;
    window.confirmDialog({
      title: form.dataset.confirmTitle || 'Please confirm',
      message: form.dataset.confirm,
      confirmLabel: form.dataset.confirmLabel || 'Confirm',
      tone: form.dataset.confirmTone || 'primary'
    }).then(function (ok) {
      if (!ok) return;
      form.dataset.confirmed = '1';
      if (form.requestSubmit) { form.requestSubmit(submitter || undefined); } else { form.submit(); }
    });
  });

  /* ---------- prevent double submits ---------- */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || !form.matches || !form.matches('form[data-once]')) return;
    setTimeout(function () {
      $$('button[type=submit]', form).forEach(function (b) { b.disabled = true; });
    }, 0);
  });

  /* ---------- password: show/hide and strength ---------- */
  $$('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });
  $$('[data-strength]').forEach(function (input) {
    var bar = document.getElementById(input.getAttribute('data-strength'));
    if (!bar) return;
    var fill = bar.firstElementChild;
    input.addEventListener('input', function () {
      var v = input.value, score = 0;
      if (v.length >= 8) score++;
      if (/[A-Za-z]/.test(v) && /\d/.test(v)) score++;
      if (v.length >= 12) score++;
      if (/[^A-Za-z0-9]/.test(v)) score++;
      fill.style.width = (score * 25) + '%';
      fill.style.background = ['#c9263a', '#c9263a', '#d19a1a', '#3a9a6e', '#0a6b4a'][score];
    });
  });

  /* ---------- tabs on the sign-in page ---------- */
  var seg = $('[data-seg]');
  if (seg) {
    var buttons = $$('button', seg);
    var show = function (name) {
      buttons.forEach(function (b) { b.setAttribute('aria-selected', b.dataset.tab === name ? 'true' : 'false'); });
      $$('[data-panel]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.panel !== name); });
      var t = $('[data-title]'), s = $('[data-sub]');
      var copy = {
        voter: ['Sign in', 'Welcome back. Pick up where you left off.'],
        register: ['Create your voter account', 'It takes about two minutes. You will confirm your email next.'],
        admin: ['Administrator', 'Restricted to the Election Commission.']
      }[name];
      if (t && copy) { t.textContent = copy[0]; s.textContent = copy[1]; }
    };
    buttons.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });
    show(seg.dataset.start || 'voter');
  }

  /* ---------- OTP boxes ---------- */
  var boxes = $$('.otp input');
  var hidden = $('#otp-hidden');
  if (boxes.length && hidden) {
    var assemble = function () { hidden.value = boxes.map(function (b) { return b.value; }).join(''); };
    boxes.forEach(function (box, i) {
      box.addEventListener('input', function () {
        box.value = box.value.replace(/\D/g, '').slice(-1);
        box.classList.remove('is-bad');
        if (box.value && i < boxes.length - 1) boxes[i + 1].focus();
        assemble();
      });
      box.addEventListener('keydown', function (e) {
        if (e.key === 'Backspace' && !box.value && i > 0) boxes[i - 1].focus();
        if (e.key === 'ArrowLeft' && i > 0) boxes[i - 1].focus();
        if (e.key === 'ArrowRight' && i < boxes.length - 1) boxes[i + 1].focus();
      });
      box.addEventListener('paste', function (e) {
        e.preventDefault();
        var digits = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
        digits.split('').forEach(function (d, j) { if (boxes[j]) boxes[j].value = d; });
        assemble();
        boxes[Math.min(digits.length, 5)].focus();
      });
    });
    var form = $('#otp-verify-form');
    if (form) form.addEventListener('submit', function (e) {
      assemble();
      if (hidden.value.length !== 6) {
        e.preventDefault();
        boxes.forEach(function (b) { b.classList.toggle('is-bad', !b.value); });
        window.showToast('Enter all 6 digits of the code.');
      }
    });
    boxes[0].focus();
  }

  /* ---------- resend countdown ---------- */
  $$('[data-countdown]').forEach(function (el) {
    var left = parseInt(el.dataset.countdown, 10) || 0;
    var btn = el.closest('form') ? $('button[type=submit]', el.closest('form')) : null;
    var tick = function () {
      if (left <= 0) { el.textContent = ''; if (btn) btn.disabled = false; return; }
      el.textContent = 'You can ask for another code in ' + left + 's';
      if (btn) btn.disabled = true;
      left--; setTimeout(tick, 1000);
    };
    tick();
  });

  /* ---------- character counter ---------- */
  $$('[data-counter]').forEach(function (area) {
    var out = document.getElementById(area.getAttribute('data-counter'));
    var min = parseInt(area.getAttribute('data-min') || '0', 10);
    var max = parseInt(area.getAttribute('maxlength') || '0', 10);
    var update = function () {
      var n = area.value.trim().length;
      out.textContent = n + (max ? ' / ' + max : '') + (min && n < min ? '  (at least ' + min + ')' : '');
      out.classList.toggle('is-ok', !min || n >= min);
    };
    area.addEventListener('input', update); update();
  });

  /* ---------- animated bars ---------- */
  requestAnimationFrame(function () {
    $$('[data-w]').forEach(function (el) { el.style.width = el.dataset.w + '%'; });
  });

  /* ---------- copy to clipboard ---------- */
  $$('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      var done = function () { window.showToast('Copied'); };
      if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); }
      else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
    });
  });

  /* ---------- auto-submit filter selects ---------- */
  $$('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });
})();
