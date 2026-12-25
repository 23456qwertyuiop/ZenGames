import { ZenRuntime } from './engine.js';

const cfgEl = document.getElementById('zg-play-config');
const host = document.getElementById('play-canvas-host');

if (cfgEl && host) {
  const config = JSON.parse(cfgEl.value || '{}');
  const scoreEl = document.getElementById('hud-score');
  const coinsEl = document.getElementById('hud-coins');
  const timeEl = document.getElementById('hud-time');
  const camLabelEl = document.getElementById('play-cam-label');
  const dialogBox = document.getElementById('game-dialog');
  const dialogText = document.getElementById('game-dialog-text');
  const dialogClose = document.getElementById('game-dialog-close');

  const camLabels = {
    third_person: '第三人称',
    first_person: '第一人称',
    top_down: '俯视视角',
    side_2d: '2D 横版',
    fixed: '固定机位',
  };

  function updateCamLabel(mode) {
    if (camLabelEl) camLabelEl.textContent = camLabels[mode] || mode;
  }

  async function refreshLeaderboard() {
    const lbRoot = document.getElementById('leaderboard-list');
    if (!lbRoot || !config.slug) return;
    try {
      const res = await fetch('/api/db/' + encodeURIComponent(config.slug) + '/leaderboard/main');
      const data = await res.json();
      if (!data.ok) return;
      lbRoot.innerHTML = '';
      if (!data.items || data.items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'muted-note';
        empty.textContent = '暂无成绩记录，通关或收集得分即可上榜。';
        lbRoot.appendChild(empty);
        return;
      }
      data.items.forEach((row) => {
        const item = document.createElement('div');
        item.className = 'lb-row';
        const r = document.createElement('span');
        r.className = 'lb-rank';
        r.textContent = String(row.rank);
        const n = document.createElement('span');
        n.className = 'lb-name';
        n.textContent = row.player_name;
        const s = document.createElement('strong');
        s.className = 'lb-score';
        s.textContent = String(Math.round(row.score * 10) / 10);
        item.append(r, n, s);
        lbRoot.appendChild(item);
      });
    } catch (_) {}
  }

  const runtime = new ZenRuntime(host, config, {
    onHud(h) {
      if (scoreEl) scoreEl.textContent = String(h.score);
      if (coinsEl) coinsEl.textContent = String(h.coins);
      if (timeEl) timeEl.textContent = h.elapsed.toFixed(1) + 's';
    },
    onCameraChange(m) {
      updateCamLabel(m);
    },
    onDialog(msg) {
      if (dialogBox && dialogText) {
        dialogText.textContent = String(msg || '');
        dialogBox.hidden = false;
      }
    },
    onLeaderboardUpdated() {
      refreshLeaderboard();
    },
  });

  updateCamLabel(runtime.cameraMode);

  if (dialogClose && dialogBox) {
    dialogClose.addEventListener('click', () => {
      dialogBox.hidden = true;
    });
  }

  // 记录本次游玩
  if (config.slug) {
    fetch('/api/games/' + encodeURIComponent(config.slug) + '/play', {
      method: 'POST',
      headers: { 'X-CSRF-Token': config.csrf || '' },
    })
      .then((r) => r.json())
      .then((res) => {
        const pc = document.getElementById('play-count-val');
        if (res && res.ok && pc) pc.textContent = String(res.play_count);
      })
      .catch(() => {});
  }

  const camBtn = document.getElementById('play-cam-btn');
  if (camBtn) {
    camBtn.addEventListener('click', () => runtime.cycleCameraMode());
  }

  let muted = false;
  const muteBtn = document.getElementById('play-mute-btn');
  const muteLabel = document.getElementById('play-mute-label');
  if (muteBtn) {
    muteBtn.addEventListener('click', () => {
      muted = !muted;
      runtime.setMuted(muted);
      if (muteLabel) muteLabel.textContent = muted ? '已静音' : '声音开';
    });
  }

  const resetBtn = document.getElementById('play-reset-btn');
  if (resetBtn) {
    resetBtn.addEventListener('click', () => runtime.reset());
  }

  const fsBtn = document.getElementById('play-fs-btn');
  const vpWrap = document.getElementById('play-viewport-wrap');
  if (fsBtn && vpWrap) {
    fsBtn.addEventListener('click', () => {
      if (!document.fullscreenElement) {
        vpWrap.requestFullscreen?.().catch(() => {});
      } else {
        document.exitFullscreen?.().catch(() => {});
      }
    });
  }

  // 移动端/平板虚拟手柄（自动检测触控设备，也允许手动开关）
  const touchRoot = document.getElementById('touch-controls');
  const touchToggle = document.getElementById('play-touch-toggle');
  const isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0 || window.matchMedia('(pointer: coarse)').matches;
  if (touchRoot) {
    touchRoot.hidden = !isTouch;
    if (touchToggle) {
      touchToggle.addEventListener('click', () => {
        touchRoot.hidden = !touchRoot.hidden;
      });
    }
    touchRoot.querySelectorAll('[data-key]').forEach((btn) => {
      const k = btn.getAttribute('data-key');
      const down = (ev) => {
        ev.preventDefault();
        btn.classList.add('is-pressed');
        runtime.setVirtualKey(k, true);
      };
      const up = (ev) => {
        ev.preventDefault();
        btn.classList.remove('is-pressed');
        runtime.setVirtualKey(k, false);
      };
      btn.addEventListener('pointerdown', down);
      btn.addEventListener('pointerup', up);
      btn.addEventListener('pointercancel', up);
      btn.addEventListener('pointerleave', up);
    });
    const touchCam = touchRoot.querySelector('[data-action="cam"]');
    if (touchCam) {
      touchCam.addEventListener('click', () => runtime.cycleCameraMode());
    }
  }

  // 点赞
  const likeBtn = document.getElementById('play-like-btn');
  const likeCount = document.getElementById('play-like-count');
  if (likeBtn) {
    likeBtn.addEventListener('click', async () => {
      const slug = likeBtn.getAttribute('data-slug');
      const res = await fetch('/api/games/' + encodeURIComponent(slug) + '/like', {
        method: 'POST',
        headers: { 'X-CSRF-Token': config.csrf || '' },
      });
      const data = await res.json();
      if (!data.ok) {
        window.ZenGamesUI?.toast(data.error || '请先登录再点赞', true);
        return;
      }
      likeBtn.classList.toggle('btn-primary', !!data.liked);
      likeBtn.classList.toggle('btn-tonal', !data.liked);
      if (likeCount) likeCount.textContent = String(data.like_count);
    });
  }

  // 评论
  const cmForm = document.getElementById('comment-form');
  const cmInput = document.getElementById('comment-input');
  const cmList = document.getElementById('comment-list');
  if (cmForm && cmInput && cmList) {
    cmForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const body = cmInput.value.trim();
      if (!body) return;
      const slug = cmForm.getAttribute('data-slug');
      const res = await fetch('/api/games/' + encodeURIComponent(slug) + '/comments', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': config.csrf || '',
        },
        body: JSON.stringify({ body }),
      });
      const data = await res.json();
      if (!data.ok) {
        window.ZenGamesUI?.toast(data.error || '发表失败', true);
        return;
      }
      cmInput.value = '';
      const empty = document.getElementById('comment-empty');
      if (empty) empty.remove();
      const item = document.createElement('div');
      item.className = 'comment-item';
      const head = document.createElement('div');
      head.className = 'comment-head';
      const strong = document.createElement('strong');
      strong.textContent = data.comment.author_name;
      const tm = document.createElement('span');
      tm.textContent = data.comment.created_at;
      head.append(strong, tm);
      const bd = document.createElement('div');
      bd.className = 'comment-body';
      bd.textContent = data.comment.body;
      item.append(head, bd);
      cmList.prepend(item);
      window.ZenGamesUI?.toast('评论已发布');
    });
  }

  const lbRefresh = document.getElementById('lb-refresh-btn');
  if (lbRefresh) {
    lbRefresh.addEventListener('click', () => refreshLeaderboard());
  }
}
