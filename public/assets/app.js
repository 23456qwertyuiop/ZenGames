/* ZenGames — app.js (Global UI helpers, CSP script-src 'self') */
(function () {
  'use strict';

  function getCsrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function showToast(message, isError) {
    const root = document.getElementById('zg-toast-root');
    if (!root) return;
    const el = document.createElement('div');
    el.className = 'zg-toast' + (isError ? ' is-error' : '');
    el.textContent = String(message || '');
    root.appendChild(el);
    window.setTimeout(function () {
      el.remove();
    }, 3200);
  }

  window.ZenGamesUI = {
    csrf: getCsrf,
    toast: showToast,
  };

  function applyDataBackgrounds() {
    document.querySelectorAll('[data-bg]').forEach(function (el) {
      const c = el.getAttribute('data-bg');
      if (c && /^#[0-9a-fA-F]{6}$/.test(c)) {
        el.style.backgroundColor = c;
      }
    });
  }

  function initThemePicker() {
    const picker = document.querySelector('[data-theme-picker]');
    if (!picker) return;
    const toggle = picker.querySelector('[data-theme-toggle]');
    const popover = picker.querySelector('.theme-popover');
    if (!toggle || !popover) return;

    toggle.addEventListener('click', function (ev) {
      ev.stopPropagation();
      popover.hidden = !popover.hidden;
    });

    document.addEventListener('click', function (ev) {
      if (!picker.contains(ev.target)) {
        popover.hidden = true;
      }
    });

    picker.querySelectorAll('[data-set-theme]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const theme = btn.getAttribute('data-set-theme') || 'sky';
        document.documentElement.setAttribute('data-theme', theme);
        picker.querySelectorAll('[data-set-theme]').forEach(function (b) {
          b.classList.toggle('is-active', b === btn);
        });
        popover.hidden = true;
        fetch('/api/theme', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': getCsrf(),
          },
          body: JSON.stringify({ theme: theme }),
        }).catch(function () {});
      });
    });
  }

  function initDeleteGameButtons() {
    document.querySelectorAll('[data-delete-game]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const id = btn.getAttribute('data-delete-game');
        const title = btn.getAttribute('data-game-title') || '该作品';
        if (!window.confirm('确定删除《' + title + '》及其全部场景和云数据吗？此操作不可撤销。')) {
          return;
        }
        fetch('/api/studio/games/' + encodeURIComponent(id) + '/delete', {
          method: 'POST',
          headers: { 'X-CSRF-Token': getCsrf() },
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res && res.ok) {
              showToast('已删除作品');
              const row = btn.closest('.project-row');
              if (row) row.remove();
            } else {
              showToast((res && res.error) || '删除失败', true);
            }
          })
          .catch(function () {
            showToast('网络错误，删除失败', true);
          });
      });
    });
  }

  function initConfirmButtons() {
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        const msg = el.getAttribute('data-confirm') || '确定执行此操作？';
        if (!window.confirm(msg)) {
          ev.preventDefault();
        }
      });
    });
  }

  function initAvatarLivePreview() {
    const form = document.getElementById('avatar-form');
    if (!form) return;
    form.querySelectorAll('[data-av-bind]').forEach(function (input) {
      input.addEventListener('input', function () {
        const part = input.getAttribute('data-av-bind');
        const val = input.value;
        if (part === 'head') {
          const n = document.getElementById('av-prev-head');
          if (n) n.style.backgroundColor = val;
        } else if (part === 'torso') {
          const n = document.getElementById('av-prev-torso');
          if (n) n.style.backgroundColor = val;
        } else if (part === 'arm') {
          const l = document.getElementById('av-prev-arm-l');
          const r = document.getElementById('av-prev-arm-r');
          if (l) l.style.backgroundColor = val;
          if (r) r.style.backgroundColor = val;
        } else if (part === 'leg') {
          const l = document.getElementById('av-prev-leg-l');
          const r = document.getElementById('av-prev-leg-r');
          if (l) l.style.backgroundColor = val;
          if (r) r.style.backgroundColor = val;
        } else if (part === 'visor') {
          const n = document.getElementById('av-prev-visor');
          if (n) n.style.backgroundColor = val;
        } else if (part === 'accessory') {
          const acc = document.getElementById('av-prev-acc');
          if (acc) acc.className = 'av-accessory av-acc-' + val;
        }
      });
    });
  }

  function initAutoZipSubmit() {
    const zipInput = document.getElementById('hub-zip-input');
    const zipForm = document.getElementById('hub-zip-form');
    if (zipInput && zipForm) {
      zipInput.addEventListener('change', function () {
        if (zipInput.files && zipInput.files.length > 0) {
          zipForm.submit();
        }
      });
    }
  }

  function initCopyButtons() {
    document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const txt = btn.getAttribute('data-copy-text') || '';
        if (navigator.clipboard && txt) {
          navigator.clipboard.writeText(txt).then(function () {
            showToast('已复制');
          });
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    applyDataBackgrounds();
    initThemePicker();
    initDeleteGameButtons();
    initConfirmButtons();
    initAvatarLivePreview();
    initAutoZipSubmit();
    initCopyButtons();
  });
})();
