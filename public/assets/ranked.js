import { ZenRuntime, ZenAvatarShowcase3D } from './engine.js';

const bootEl = document.getElementById('zg-ranked-bootstrap');
if (bootEl) {
  const boot = JSON.parse(bootEl.value || '{}');
  const csrf = boot.csrf || '';

  const lobbyShell = document.getElementById('rk-lobby-shell');
  const arenaShell = document.getElementById('rk-arena-shell');
  const canvasHost = document.getElementById('rk-canvas-host');
  const vpWrap = document.getElementById('rk-viewport-wrap');
  const waitOverlay = document.getElementById('rk-wait-overlay');
  const resultOverlay = document.getElementById('rk-result-overlay');
  const cdBanner = document.getElementById('rk-countdown-banner');
  const cdNum = document.getElementById('rk-countdown-num');
  const touchRoot = document.getElementById('rk-touch-controls');
  const rollBtn = document.getElementById('rk-roll-btn');
  const showcaseHost = document.getElementById('rk-3d-showcase');
  const specBar = document.getElementById('rk-spectate-bar');
  const specNameEl = document.getElementById('rk-spec-name');

  const isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0 || window.matchMedia('(pointer: coarse)').matches;
  const isMobileLike = isTouch || window.innerWidth <= 900 || navigator.userAgent.includes('ZenGamesApp');

  let showcase = null;
  let runtime = null;
  let matchCode = '';
  let selfKey = '';
  let syncTimer = 0;
  let syncInFlight = false;
  let lastStatus = '';
  let finishedLocal = false;
  let pseudoFs = false;
  let autoFsDone = false;
  let spectateKey = null;
  let latestPlayers = [];

  function mountShowcase() {
    if (!showcaseHost || showcase) return;
    showcase = new ZenAvatarShowcase3D(showcaseHost, boot.playerAvatar);
  }
  function unmountShowcase() {
    if (!showcase) return;
    showcase.destroy();
    showcase = null;
  }
  mountShowcase();

  async function apiPost(url, body = {}) {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: JSON.stringify(body),
    });
    return res.json();
  }

  async function refreshOverview() {
    try {
      const res = await fetch('/api/ranked/overview');
      const data = await res.json();
      if (!data.ok) return;
      if (data.profile) {
        const setT = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = String(v); };
        setT('rk-my-points', data.profile.points);
        setT('rk-my-rank', data.profile.rank ? '#' + data.profile.rank : '—');
        setT('rk-my-wins', data.profile.wins);
        setT('rk-my-played', data.profile.matches_played);
        setT('rk-my-streak', data.profile.streak);
      }
      const lb = document.getElementById('rk-lb-list');
      if (lb && Array.isArray(data.leaderboard)) {
        lb.innerHTML = '';
        if (data.leaderboard.length === 0) {
          lb.innerHTML = '<div class="empty-inline">暂无上榜选手</div>';
        } else {
          data.leaderboard.forEach((row) => {
            const item = document.createElement('div');
            item.className = 'lb-row';
            const r = document.createElement('span');
            r.className = 'lb-rank';
            r.textContent = String(row.rank);
            const dot = document.createElement('span');
            dot.className = 'mp-av-dot';
            dot.style.backgroundColor = row.torso_color || '#1873d3';
            const n = document.createElement('span');
            n.className = 'lb-name';
            n.textContent = row.display_name;
            const tr = document.createElement('span');
            tr.className = 'rk-mini-tier';
            tr.style.backgroundColor = row.tier.color;
            tr.textContent = row.tier.label;
            const s = document.createElement('strong');
            s.className = 'lb-score';
            s.textContent = String(row.points);
            item.append(r, dot, n, tr, s);
            lb.appendChild(item);
          });
        }
      }
    } catch (_) {}
  }

  // ---------- 个人冲线后的观战视角管理 ----------
  function getSpectateCandidates() {
    const others = latestPlayers.filter((p) => p.player_key !== selfKey);
    const active = others.filter((p) => !(p.finished_at_ms > 0));
    return active.length > 0 ? active : others;
  }

  function updateSpectate(step = 0) {
    if (!runtime || !finishedLocal) return;
    const cands = getSpectateCandidates();
    if (cands.length === 0) {
      spectateKey = null;
      runtime.setSpectateTarget(null);
      if (specBar) specBar.hidden = true;
      return;
    }
    let idx = cands.findIndex((p) => p.player_key === spectateKey);
    if (idx === -1) idx = 0;
    else if (step !== 0) idx = (idx + step + cands.length) % cands.length;

    const target = cands[idx];
    spectateKey = target.player_key;
    runtime.setSpectateTarget(spectateKey);
    if (specBar) specBar.hidden = false;
    if (specNameEl) {
      const pct = target.finished_at_ms > 0 ? '已冲线' : `${Math.round((target.progress || 0) * 100)}%`;
      specNameEl.textContent = `观战：${target.display_name}（${pct}）`;
    }
  }

  function stopArena(leaveServer = true) {
    if (syncTimer) {
      window.clearInterval(syncTimer);
      syncTimer = 0;
    }
    if (leaveServer && matchCode) {
      apiPost('/api/ranked/leave', { match_code: matchCode }).catch(() => {});
    }
    if (runtime) {
      runtime.destroy();
      runtime = null;
    }
    if (pseudoFs || document.fullscreenElement) exitFs();
    matchCode = '';
    lastStatus = '';
    finishedLocal = false;
    autoFsDone = false;
    spectateKey = null;
    latestPlayers = [];
    if (waitOverlay) waitOverlay.hidden = true;
    if (resultOverlay) resultOverlay.hidden = true;
    if (cdBanner) cdBanner.hidden = true;
    if (specBar) specBar.hidden = true;
    if (arenaShell) arenaShell.hidden = true;
    if (lobbyShell) lobbyShell.hidden = false;
    mountShowcase();
    refreshOverview();
  }

  async function enterQueue() {
    const res = await apiPost('/api/ranked/queue', {});
    if (!res.ok) {
      window.ZenGamesUI?.toast(res.error || '进入失败', true);
      return;
    }
    matchCode = res.state.match_code;
    selfKey = res.self_key;
    finishedLocal = false;
    autoFsDone = false;
    spectateKey = null;
    lastStatus = '';

    unmountShowcase();
    if (lobbyShell) lobbyShell.hidden = true;
    if (arenaShell) arenaShell.hidden = false;
    if (resultOverlay) resultOverlay.hidden = true;
    if (specBar) specBar.hidden = true;
    if (touchRoot) touchRoot.hidden = !isTouch;

    const trName = document.getElementById('rk-arena-track');
    if (trName) trName.textContent = res.track.name;

    if (runtime) runtime.destroy();
    runtime = new ZenRuntime(canvasHost, {
      slug: '',
      csrf,
      engineMode: '3d',
      scene: res.scene,
      playerAvatar: boot.playerAvatar,
      playerName: boot.playerName,
      lockStart: true,
    }, {
      onHud(h) {
        if (rollBtn) {
          if (h.rollCooldown > 0.05) {
            rollBtn.textContent = h.rollCooldown.toFixed(1) + 's';
            rollBtn.classList.add('is-cooling');
          } else {
            rollBtn.textContent = '翻滚';
            rollBtn.classList.remove('is-cooling');
          }
        }
      },
      onGoal() {
        finishedLocal = true;
        runtime?.setMovementLocked(true);
        if (touchRoot) touchRoot.hidden = true;
        updateSpectate(0);
        window.ZenGamesUI?.toast('已冲线，切换观战视角');
      },
    });

    const startX = ((res.slot_idx || 0) - 2) * 2.4;
    runtime.setSpawnOffset(startX, 0.9, 0);

    applyState(res.state);
    if (syncTimer) window.clearInterval(syncTimer);
    syncTimer = window.setInterval(syncTick, 75);
  }

  async function syncTick() {
    if (!matchCode || !runtime || syncInFlight) return;
    syncInFlight = true;
    try {
      const st = runtime.getLocalPlayerState();
      const res = await apiPost('/api/ranked/sync', {
        match_code: matchCode,
        x: st.x,
        y: st.y,
        z: st.z,
        vx: st.vx,
        vz: st.vz,
        yaw: st.yaw,
        anim: st.anim,
        finished: finishedLocal,
      });
      if (res.ok && res.state) {
        applyState(res.state);
      }
    } catch (_) {
    } finally {
      syncInFlight = false;
    }
  }

  function applyState(state) {
    if (!runtime) return;
    const players = state.players || [];
    latestPlayers = players;
    runtime.syncRemotePlayers(players, selfKey);

    const me = players.find((p) => p.player_key === selfKey);
    if (me && me.finished_at_ms > 0 && !finishedLocal && state.status === 'racing') {
      finishedLocal = true;
      runtime.setMovementLocked(true);
      if (touchRoot) touchRoot.hidden = true;
    }

    const rankEl = document.getElementById('rk-hud-rank');
    const progEl = document.getElementById('rk-hud-prog');
    const timerEl = document.getElementById('rk-hud-timer');
    if (rankEl && me) rankEl.textContent = `${me.live_rank}/${players.length}`;
    if (progEl && me) progEl.textContent = `${Math.round((me.progress || 0) * 100)}%`;

    if (state.status === 'waiting') {
      runtime.setMovementLocked(true);
      runtime.syncWorldClock(0);
      if (waitOverlay) waitOverlay.hidden = false;
      if (cdBanner) cdBanner.hidden = true;
      if (resultOverlay) resultOverlay.hidden = true;
      if (specBar) specBar.hidden = true;

      const wt = document.getElementById('rk-wait-title');
      const ws = document.getElementById('rk-wait-sec');
      if (wt) wt.textContent = `${players.length} / ${state.max_players}`;
      if (ws) {
        const left = state.auto_start_left_ms !== null ? Math.max(1, Math.ceil(state.auto_start_left_ms / 1000)) : 5;
        ws.textContent = `${left}s`;
      }

      const slots = document.getElementById('rk-slots-grid');
      if (slots) {
        slots.innerHTML = '';
        for (let i = 0; i < state.max_players; i++) {
          const p = players[i];
          const card = document.createElement('div');
          card.className = 'rk-slot' + (p ? ' is-filled' : '');
          if (p) {
            const dot = document.createElement('span');
            dot.className = 'mp-av-dot';
            dot.style.backgroundColor = (p.avatar && p.avatar.torsoColor) || '#1873d3';
            const nm = document.createElement('span');
            nm.textContent = p.display_name;
            card.append(dot, nm);
          } else {
            card.textContent = '—';
          }
          slots.appendChild(card);
        }
      }
      if (timerEl) timerEl.textContent = '--';
    } else if (state.status === 'countdown') {
      runtime.setMovementLocked(true);
      runtime.syncWorldClock(0);
      if (waitOverlay) waitOverlay.hidden = true;
      // 手机端开赛自动全屏
      if (isMobileLike && !autoFsDone) {
        autoFsDone = true;
        enterFs();
      }
      if (cdBanner && cdNum) {
        cdBanner.hidden = false;
        const sec = Math.max(1, Math.ceil((state.countdown_left_ms || 0) / 1000));
        cdNum.textContent = String(sec);
      }
      if (timerEl) timerEl.textContent = '发令';
    } else if (state.status === 'racing') {
      runtime.syncWorldClock((state.race_elapsed_ms || 0) / 1000);
      if (isMobileLike && !autoFsDone) {
        autoFsDone = true;
        enterFs();
      }
      if (lastStatus !== 'racing') {
        if (!finishedLocal) runtime.setMovementLocked(false);
        runtime.audio.play('checkpoint');
        if (cdBanner && cdNum) {
          cdBanner.hidden = false;
          cdNum.textContent = 'GO!';
          window.setTimeout(() => { if (cdBanner) cdBanner.hidden = true; }, 750);
        }
      }
      if (waitOverlay) waitOverlay.hidden = true;
      if (finishedLocal) {
        updateSpectate(0);
      }
      if (timerEl) timerEl.textContent = Math.max(0, Math.ceil((state.race_left_ms || 0) / 1000)) + 's';
    } else if (state.status === 'finished') {
      runtime.setMovementLocked(true);
      runtime.setSpectateTarget(null);
      runtime.releasePointerLock();
      if (syncTimer) {
        window.clearInterval(syncTimer);
        syncTimer = 0;
      }
      if (waitOverlay) waitOverlay.hidden = true;
      if (cdBanner) cdBanner.hidden = true;
      if (specBar) specBar.hidden = true;
      if (touchRoot) touchRoot.hidden = true;
      if (resultOverlay) resultOverlay.hidden = false;
      const rt = document.getElementById('rk-result-track');
      if (rt) rt.textContent = state.track_name;

      const list = document.getElementById('rk-result-list');
      if (list) {
        list.innerHTML = '';
        players.forEach((p, idx) => {
          const row = document.createElement('div');
          row.className = 'rk-res-row' + (p.player_key === selfKey ? ' is-self' : '');
          const rk = document.createElement('span');
          rk.className = 'lb-rank';
          rk.textContent = String(p.finish_rank || (idx + 1));
          const dot = document.createElement('span');
          dot.className = 'mp-av-dot';
          dot.style.backgroundColor = (p.avatar && p.avatar.torsoColor) || '#1873d3';
          const nm = document.createElement('span');
          nm.className = 'lb-name';
          nm.textContent = p.display_name + (p.player_key === selfKey ? '（我）' : '');
          const stTxt = document.createElement('span');
          stTxt.className = 'muted-inline';
          stTxt.textContent = p.finished_at_ms > 0 ? '已冲线' : `${Math.round((p.progress || 0) * 100)}%`;
          const delta = document.createElement('strong');
          const d = Number(p.points_delta || 0);
          delta.className = d >= 0 ? 'delta-pos' : 'delta-neg';
          delta.textContent = p.is_bot ? '—' : ((d >= 0 ? '+' : '') + d + '分');
          row.append(rk, dot, nm, stTxt, delta);
          list.appendChild(row);
        });
      }
      refreshOverview();
    }
    lastStatus = state.status;
  }

  // 双模式全屏（iOS/Android/桌面全兼容）
  const fsBtn = document.getElementById('rk-fs-btn');
  const exitFsBtn = document.getElementById('rk-hud-exit-fs');
  function syncFs() {
    const nativeFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
    const active = nativeFs || pseudoFs;
    document.body.classList.toggle('zg-pseudo-fs', pseudoFs);
    if (vpWrap) vpWrap.classList.toggle('is-pseudo-fs', pseudoFs);
    if (exitFsBtn) exitFsBtn.hidden = !active;
    window.setTimeout(() => window.dispatchEvent(new Event('resize')), 60);
  }
  function enterFs() {
    if (!vpWrap) return;
    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isApp = navigator.userAgent.includes('ZenGamesApp');
    const req = vpWrap.requestFullscreen || vpWrap.webkitRequestFullscreen;
    if (!isIOS && !isApp && typeof req === 'function') {
      Promise.resolve(req.call(vpWrap)).then(syncFs).catch(() => { pseudoFs = true; syncFs(); });
    } else {
      pseudoFs = true;
      syncFs();
    }
  }
  function exitFs() {
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
    }
    pseudoFs = false;
    syncFs();
  }
  fsBtn?.addEventListener('click', () => (pseudoFs || document.fullscreenElement ? exitFs() : enterFs()));
  exitFsBtn?.addEventListener('click', exitFs);
  document.addEventListener('fullscreenchange', syncFs);

  // 观战视角切换（按钮 + 键盘 A/D/方向键）
  document.getElementById('rk-spec-prev')?.addEventListener('click', () => updateSpectate(-1));
  document.getElementById('rk-spec-next')?.addEventListener('click', () => updateSpectate(1));
  window.addEventListener('keydown', (e) => {
    if (!finishedLocal || lastStatus !== 'racing') return;
    if (e.code === 'ArrowLeft' || e.code === 'KeyA') updateSpectate(-1);
    else if (e.code === 'ArrowRight' || e.code === 'KeyD') updateSpectate(1);
  });

  // 虚拟摇杆 + 翻滚 + 跳跃
  if (touchRoot) {
    touchRoot.hidden = !isTouch;
    document.getElementById('rk-touch-btn')?.addEventListener('click', () => {
      if (!finishedLocal) touchRoot.hidden = !touchRoot.hidden;
    });
    const joyBase = document.getElementById('rk-joy-base');
    const joyKnob = document.getElementById('rk-joy-knob');
    if (joyBase && joyKnob) {
      let ptrId = null;
      const maxR = 42;
      const moveJoy = (cx, cy) => {
        const rect = joyBase.getBoundingClientRect();
        let dx = cx - (rect.left + rect.width * 0.5);
        let dy = cy - (rect.top + rect.height * 0.5);
        const dist = Math.hypot(dx, dy);
        if (dist > maxR) { dx = (dx / dist) * maxR; dy = (dy / dist) * maxR; }
        joyKnob.style.transform = `translate(${dx.toFixed(1)}px, ${dy.toFixed(1)}px)`;
        const nx = dx / maxR;
        const ny = dy / maxR;
        runtime?.setJoystick(Math.hypot(nx, ny) < 0.14 ? 0 : nx, Math.hypot(nx, ny) < 0.14 ? 0 : ny);
      };
      const resetJoy = () => {
        ptrId = null;
        joyBase.classList.remove('is-active');
        joyKnob.style.transform = 'translate(0px, 0px)';
        runtime?.setJoystick(0, 0);
      };
      joyBase.addEventListener('pointerdown', (e) => {
        e.preventDefault(); e.stopPropagation();
        ptrId = e.pointerId;
        joyBase.setPointerCapture?.(e.pointerId);
        joyBase.classList.add('is-active');
        moveJoy(e.clientX, e.clientY);
      });
      joyBase.addEventListener('pointermove', (e) => {
        if (e.pointerId !== ptrId) return;
        e.preventDefault(); e.stopPropagation();
        moveJoy(e.clientX, e.clientY);
      });
      joyBase.addEventListener('pointerup', (e) => { if (e.pointerId === ptrId) resetJoy(); });
      joyBase.addEventListener('pointercancel', (e) => { if (e.pointerId === ptrId) resetJoy(); });
    }
    touchRoot.querySelectorAll('[data-key]').forEach((btn) => {
      const k = btn.getAttribute('data-key');
      btn.addEventListener('pointerdown', (e) => { e.preventDefault(); e.stopPropagation(); btn.classList.add('is-pressed'); runtime?.setVirtualKey(k, true); });
      const up = (e) => { e.preventDefault(); e.stopPropagation(); btn.classList.remove('is-pressed'); runtime?.setVirtualKey(k, false); };
      btn.addEventListener('pointerup', up);
      btn.addEventListener('pointercancel', up);
      btn.addEventListener('pointerleave', up);
    });
  }

  // 按钮事件绑定
  document.getElementById('rk-queue-btn')?.addEventListener('click', () => enterQueue());
  document.getElementById('rk-lb-refresh')?.addEventListener('click', refreshOverview);
  document.getElementById('rk-cancel-queue-btn')?.addEventListener('click', () => stopArena(true));
  document.getElementById('rk-exit-btn')?.addEventListener('click', () => stopArena(true));
  document.getElementById('rk-rematch-btn')?.addEventListener('click', () => { stopArena(false); enterQueue(); });
  document.getElementById('rk-back-lobby-btn')?.addEventListener('click', () => stopArena(false));
  document.getElementById('rk-cam-btn')?.addEventListener('click', () => {
    const m = runtime?.cycleCameraMode();
    const lbl = document.getElementById('rk-cam-label');
    if (lbl && m) lbl.textContent = ({ third_person: '第三人称', first_person: '第一人称', top_down: '俯视' }[m] || m);
  });

  window.addEventListener('pagehide', () => {
    if (matchCode) {
      fetch('/api/ranked/leave', {
        method: 'POST',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ match_code: matchCode, _token: csrf }),
      }).catch(() => {});
    }
  });
}
