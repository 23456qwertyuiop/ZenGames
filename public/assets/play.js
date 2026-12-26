import { ZenRuntime, ZenMultiplayerClient, bindFloatingJoystick } from './engine.js?v=11';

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
        empty.className = 'empty-inline';
        empty.textContent = '暂无记录';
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
      if (muteLabel) muteLabel.textContent = muted ? '静音' : '声音';
    });
  }

  const resetBtn = document.getElementById('play-reset-btn');
  if (resetBtn) {
    resetBtn.addEventListener('click', () => runtime.reset());
  }

  // 移动端/iOS/WebView 全兼容双模式全屏（原生 Fullscreen API + CSS 沉浸式全屏回退）
  const fsBtn = document.getElementById('play-fs-btn');
  const exitFsBtn = document.getElementById('hud-exit-fs-btn');
  const vpWrap = document.getElementById('play-viewport-wrap');
  let pseudoFs = false;

  function syncFsState() {
    const nativeFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
    const active = nativeFs || pseudoFs;
    document.body.classList.toggle('zg-pseudo-fs', pseudoFs);
    if (vpWrap) vpWrap.classList.toggle('is-pseudo-fs', pseudoFs);
    if (exitFsBtn) exitFsBtn.hidden = !active;
    if (fsBtn) {
      const sp = fsBtn.querySelector('span');
      if (sp) sp.textContent = active ? '退出' : '全屏';
    }
    try {
      window.ZenAppBridge?.postMessage(JSON.stringify({ type: 'fullscreen', active }));
    } catch (_) {}
    window.setTimeout(() => window.dispatchEvent(new Event('resize')), 60);
  }

  function enterFullscreen() {
    if (!vpWrap) return;
    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isEmbeddedApp = navigator.userAgent.includes('ZenGamesApp');
    const req = vpWrap.requestFullscreen || vpWrap.webkitRequestFullscreen;
    if (!isIOS && !isEmbeddedApp && typeof req === 'function') {
      Promise.resolve(req.call(vpWrap))
        .then(() => {
          screen.orientation?.lock?.('landscape').catch(() => {});
          syncFsState();
        })
        .catch(() => {
          pseudoFs = true;
          syncFsState();
        });
    } else {
      pseudoFs = true;
      syncFsState();
    }
  }

  function exitFullscreen() {
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      const ex = document.exitFullscreen || document.webkitExitFullscreen;
      Promise.resolve(ex?.call(document)).catch(() => {});
    }
    pseudoFs = false;
    syncFsState();
  }

  if (fsBtn) {
    fsBtn.addEventListener('click', () => {
      if (pseudoFs || document.fullscreenElement || document.webkitFullscreenElement) {
        exitFullscreen();
      } else {
        enterFullscreen();
      }
    });
  }
  if (exitFsBtn) {
    exitFsBtn.addEventListener('click', exitFullscreen);
  }
  document.addEventListener('fullscreenchange', syncFsState);
  document.addEventListener('webkitfullscreenchange', syncFsState);
  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && pseudoFs) exitFullscreen();
  });

  // 移动端/平板 360° 模拟摇杆 + 跳跃/视角多点触控
  const touchRoot = document.getElementById('touch-controls');
  const touchToggle = document.getElementById('play-touch-toggle');
  const joyBase = document.getElementById('joy-base');
  const joyKnob = document.getElementById('joy-knob');
  const isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0 || window.matchMedia('(pointer: coarse)').matches;
  if (touchRoot) {
    touchRoot.hidden = !isTouch;
    if (touchToggle) {
      touchToggle.addEventListener('click', () => {
        touchRoot.hidden = !touchRoot.hidden;
      });
    }

    const joyZone = touchRoot.querySelector('.touch-pad-left');
    bindFloatingJoystick(joyZone, joyBase, joyKnob, (vx, vy) => {
      runtime.setJoystick(vx, vy);
    });

    touchRoot.querySelectorAll('[data-key]').forEach((btn) => {
      const k = btn.getAttribute('data-key');
      const down = (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        btn.classList.add('is-pressed');
        runtime.setVirtualKey(k, true);
      };
      const up = (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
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
      touchCam.addEventListener('click', (ev) => {
        ev.stopPropagation();
        runtime.cycleCameraMode();
      });
    }
  }

  // 1-5 星评分
  const rateBox = document.getElementById('play-rate-box');
  const rateSummary = document.getElementById('play-rate-summary');
  const wkSep = document.getElementById('play-wk-sep');
  const wkStat = document.getElementById('play-wk-stat');
  const wkVal = document.getElementById('play-wk-val');
  if (rateBox) {
    const starBtns = Array.from(rateBox.querySelectorAll('[data-rate-star]'));
    let userStars = Number(rateBox.getAttribute('data-user-stars') || 0);
    let hoverStars = 0;

    function paintStars() {
      const active = hoverStars > 0 ? hoverStars : userStars;
      starBtns.forEach((btn) => {
        const val = Number(btn.getAttribute('data-rate-star') || 0);
        btn.classList.toggle('is-filled', val <= active);
        btn.classList.toggle('is-hover', hoverStars > 0 && val <= hoverStars);
      });
    }

    paintStars();

    starBtns.forEach((btn) => {
      const val = Number(btn.getAttribute('data-rate-star') || 0);
      btn.addEventListener('mouseenter', () => {
        hoverStars = val;
        paintStars();
      });
      btn.addEventListener('click', async () => {
        const slug = rateBox.getAttribute('data-slug') || config.slug;
        try {
          const res = await fetch('/api/games/' + encodeURIComponent(slug) + '/rate', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': config.csrf || '',
            },
            body: JSON.stringify({ stars: val }),
          });
          const data = await res.json();
          if (!data.ok) {
            window.ZenGamesUI?.toast(data.error || '请先登录后打分', true);
            return;
          }
          userStars = Number(data.user_stars || val);
          hoverStars = 0;
          rateBox.setAttribute('data-user-stars', String(userStars));
          paintStars();
          if (rateSummary) {
            rateSummary.textContent = data.rating_count > 0
              ? `${Number(data.rating_avg).toFixed(1)} (${data.rating_count})`
              : '未评分';
          }
          if (wkStat && wkVal && data.weekly_rating_count > 0) {
            if (wkSep) wkSep.hidden = false;
            wkStat.hidden = false;
            wkVal.textContent = `${Number(data.weekly_rating_avg).toFixed(1)}★`;
            wkVal.className = Number(data.weekly_rating_avg) < 2.0 ? 'rating-low' : 'rating-val';
          }
          if (data.auto_takedown) {
            window.ZenGamesUI?.toast('近一周评分低于 2 星，该作品已自动下架', true);
          } else {
            window.ZenGamesUI?.toast(`已打 ${userStars} 星`);
          }
        } catch (_) {
          window.ZenGamesUI?.toast('网络错误，打分失败', true);
        }
      });
    });

    rateBox.addEventListener('mouseleave', () => {
      hoverStars = 0;
      paintStars();
    });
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

  // -------------------- ZenNet 联机房间与实时聊天 --------------------
  const mpCfg = config.multiplayer || {};
  const mpToggleBtn = document.getElementById('mp-toggle-btn');
  const mpToggleLabel = document.getElementById('mp-toggle-label');
  const mpLiveDot = document.getElementById('mp-live-dot');
  const mpPanel = document.getElementById('mp-panel');
  const mpLobbyView = document.getElementById('mp-lobby-view');
  const mpActiveView = document.getElementById('mp-active-view');
  const mpRoomsList = document.getElementById('mp-rooms-list');
  const mpRoster = document.getElementById('mp-roster');
  const mpChatLog = document.getElementById('mp-chat-log');
  const mpChatForm = document.getElementById('mp-chat-form');
  const mpChatInput = document.getElementById('mp-chat-input');
  const hudMpPill = document.getElementById('hud-mp-pill');
  const hudMpRoom = document.getElementById('hud-mp-room');

  if (mpCfg.enabled !== false && mpPanel) {
    const mp = new ZenMultiplayerClient(runtime, config, {
      onJoined(data) {
        if (mpLobbyView) mpLobbyView.hidden = true;
        if (mpActiveView) mpActiveView.hidden = false;
        if (mpLiveDot) mpLiveDot.hidden = false;
        if (mpToggleBtn) {
          mpToggleBtn.classList.remove('btn-tonal');
          mpToggleBtn.classList.add('btn-primary');
        }
        const rn = document.getElementById('mp-room-name');
        const rc = document.getElementById('mp-room-code');
        if (rn) rn.textContent = data.room.name;
        if (rc) rc.textContent = data.room.room_code;
        if (hudMpPill) hudMpPill.hidden = false;
        updateRoomCount((data.players || []).length, data.room.max_players, data.room.room_code);
        window.ZenGamesUI?.toast('已加入联机房间 ' + data.room.room_code);
      },
      onPlayers(players, selfKey) {
        if (mp.room) {
          updateRoomCount(players.length, mp.room.max_players, mp.room.room_code);
        }
        if (!mpRoster) return;
        mpRoster.innerHTML = '';
        players.forEach((p) => {
          const row = document.createElement('div');
          row.className = 'mp-player-row' + (p.player_key === selfKey ? ' is-self' : '');
          const dot = document.createElement('span');
          dot.className = 'mp-av-dot';
          if (p.avatar && p.avatar.torsoColor && /^#[0-9a-fA-F]{6}$/.test(p.avatar.torsoColor)) {
            dot.style.backgroundColor = p.avatar.torsoColor;
          }
          const name = document.createElement('span');
          name.className = 'mp-player-name';
          name.textContent = p.display_name + (p.player_key === selfKey ? '（我）' : '');
          const sc = document.createElement('strong');
          sc.className = 'mp-player-score';
          sc.textContent = String(Math.round(p.score || 0));
          row.append(dot, name, sc);
          mpRoster.appendChild(row);
        });
      },
      onMessages(msgs, replace) {
        if (!mpChatLog) return;
        if (replace) mpChatLog.innerHTML = '';
        msgs.forEach((m) => {
          const line = document.createElement('div');
          line.className = 'mp-chat-line';
          const who = document.createElement('strong');
          who.textContent = m.sender_name + '：';
          const txt = document.createElement('span');
          txt.textContent = m.body;
          line.append(who, txt);
          mpChatLog.appendChild(line);
        });
        mpChatLog.scrollTop = mpChatLog.scrollHeight;
      },
      onLeft() {
        if (mpLobbyView) mpLobbyView.hidden = false;
        if (mpActiveView) mpActiveView.hidden = true;
        if (mpLiveDot) mpLiveDot.hidden = true;
        if (mpToggleBtn) {
          mpToggleBtn.classList.remove('btn-primary');
          mpToggleBtn.classList.add('btn-tonal');
        }
        if (mpToggleLabel) mpToggleLabel.textContent = '联机';
        if (hudMpPill) hudMpPill.hidden = true;
        loadRooms();
      },
    });

    function updateRoomCount(cnt, maxP, code) {
      const cntEl = document.getElementById('mp-room-count');
      if (cntEl) cntEl.textContent = `${cnt}/${maxP}`;
      if (mpToggleLabel) mpToggleLabel.textContent = `${code} · ${cnt}人`;
      if (hudMpRoom) hudMpRoom.textContent = `${code} · ${cnt}人`;
    }

    async function loadRooms() {
      if (!mpRoomsList) return;
      try {
        const data = await mp.listRooms();
        mpRoomsList.innerHTML = '';
        if (!data.ok || !data.rooms || data.rooms.length === 0) {
          const empty = document.createElement('div');
          empty.className = 'empty-inline';
          empty.textContent = '暂无公开房间';
          mpRoomsList.appendChild(empty);
          return;
        }
        data.rooms.forEach((r) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'mp-room-chip';
          btn.textContent = `${r.name} (${r.room_code}) · ${r.online}/${r.max_players}`;
          btn.addEventListener('click', () => joinRoom({ roomCode: r.room_code }));
          mpRoomsList.appendChild(btn);
        });
      } catch (_) {}
    }

    async function joinRoom(opts) {
      const res = await mp.join(opts);
      if (!res.ok) {
        window.ZenGamesUI?.toast(res.error || '加入房间失败', true);
      }
    }

    if (mpToggleBtn) {
      mpToggleBtn.addEventListener('click', () => {
        mpPanel.hidden = !mpPanel.hidden;
        if (!mpPanel.hidden && !mp.connected) {
          loadRooms();
        }
      });
    }

    document.getElementById('mp-quick-join-btn')?.addEventListener('click', () => joinRoom({}));
    document.getElementById('mp-create-private-btn')?.addEventListener('click', () => joinRoom({ create: true, isPrivate: true }));
    document.getElementById('mp-refresh-rooms-btn')?.addEventListener('click', loadRooms);
    document.getElementById('mp-leave-btn')?.addEventListener('click', () => {
      mp.leave();
      window.ZenGamesUI?.toast('已断开联机');
    });

    document.getElementById('mp-code-form')?.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const code = document.getElementById('mp-code-input')?.value.trim() || '';
      if (!code) return;
      joinRoom({ roomCode: code });
    });

    document.getElementById('mp-copy-invite-btn')?.addEventListener('click', () => {
      if (!mp.room) return;
      const url = `${window.location.origin}/play/${encodeURIComponent(config.slug)}?room=${encodeURIComponent(mp.room.room_code)}`;
      navigator.clipboard?.writeText(url).then(() => window.ZenGamesUI?.toast('已复制房间邀请链接'));
    });

    if (mpChatForm && mpChatInput) {
      mpChatForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const text = mpChatInput.value.trim();
        if (!text) return;
        mpChatInput.value = '';
        const res = await mp.sendChat(text);
        if (!res.ok) window.ZenGamesUI?.toast(res.error || '发送失败', true);
      });
    }

    // 带 ?room=CODE 邀请链接进入时自动连接对应房间
    if (mpCfg.initialRoom) {
      mpPanel.hidden = false;
      joinRoom({ roomCode: mpCfg.initialRoom });
    }
  }
}
