import { ZenRuntime, ZenAvatarShowcase3D } from './engine.js?v=10';

const bootEl = document.getElementById('zg-ranked-bootstrap');
if (bootEl) {
  const boot = JSON.parse(bootEl.value || '{}');
  const csrf = boot.csrf || '';

  const lobbyShell = document.getElementById('rk-lobby-shell');
  const arenaShell = document.getElementById('rk-arena-shell');
  const canvasHost = document.getElementById('rk-canvas-host');
  const vpWrap = document.getElementById('rk-viewport-wrap');
  const waitOverlay = document.getElementById('rk-wait-overlay');
  const blindOverlay = document.getElementById('rk-blind-overlay');
  const blindSecEl = document.getElementById('rk-blind-sec');
  const resultOverlay = document.getElementById('rk-result-overlay');
  const touchRoot = document.getElementById('rk-touch-controls');
  const desktopBar = document.getElementById('rk-desktop-bar');
  const deskHider = document.getElementById('rk-desk-hider');
  const deskSeeker = document.getElementById('rk-desk-seeker');
  const showcaseHost = document.getElementById('rk-3d-showcase');
  const specBar = document.getElementById('rk-spectate-bar');
  const specNameEl = document.getElementById('rk-spec-name');

  const morphBtn = document.getElementById('rk-morph-btn');
  const lockBtn = document.getElementById('rk-lock-btn');
  const scanBtn = document.getElementById('rk-scan-btn');
  const catchBtn = document.getElementById('rk-catch-btn');
  const deskMorphBtn = document.getElementById('rk-desk-morph');
  const deskLockBtn = document.getElementById('rk-desk-lock');
  const deskCatchBtn = document.getElementById('rk-desk-catch');
  const deskScanBtn = document.getElementById('rk-desk-scan');

  // 好友系统与开黑私密房控件
  const friendsModal = document.getElementById('rk-friends-modal');
  const friendsBadge = document.getElementById('rk-friends-badge');
  const inviteBanner = document.getElementById('rk-invite-banner');
  const inviteMsgEl = document.getElementById('rk-invite-msg');
  const partyMapsEl = document.getElementById('rk-party-maps');
  const partyInviteBox = document.getElementById('rk-party-invite-box');
  const partyInviteList = document.getElementById('rk-party-invite-list');
  const partyCopyBtn = document.getElementById('rk-party-copy-link');
  const partyStartHumanBtn = document.getElementById('rk-party-start-human');
  const partyStartAiBtn = document.getElementById('rk-party-start-ai');

  const isAppEmbed = navigator.userAgent.includes('ZenGamesApp') || document.body.classList.contains('zg-embed');
  const isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0 || window.matchMedia('(pointer: coarse)').matches;
  const isMobileLike = isAppEmbed || isTouch || window.innerWidth <= 920 || window.innerHeight <= 520;

  let showcase = null;
  let runtime = null;
  let matchCode = '';
  let selfKey = '';
  let selfRole = 'hider';
  let currentTrackId = '';
  let currentTrackMeta = null;
  let isPrivateParty = false;
  let partyHostKey = '';
  let syncTimer = 0;
  let syncInFlight = false;
  let lastStatus = '';
  let lastEventMs = 0;
  let roleSpawnApplied = false;
  let caughtLocal = false;
  let attackSeq = 0;
  let attackCooldownUntil = 0;
  let scanCooldownUntil = 0;
  let pseudoFs = false;
  let autoFsDone = false;
  let spectateKey = null;
  let latestPlayers = [];
  let cachedFriends = [];
  let activeInvite = null;

  function notifyFlutterBridge(payload) {
    try {
      window.ZenAppBridge?.postMessage(JSON.stringify(payload));
    } catch (_) {}
  }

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

  // ---------- 好友系统与实时开黑邀请轮询 ----------
  async function refreshFriends() {
    if (!boot.authenticated) return;
    try {
      const res = await fetch('/api/friends');
      const data = await res.json();
      if (!data.ok || !data.authenticated) return;
      cachedFriends = Array.isArray(data.friends) ? data.friends : [];
      const reqs = Array.isArray(data.incoming_requests) ? data.incoming_requests : [];
      const invs = Array.isArray(data.pending_invites) ? data.pending_invites : [];

      const badgeCount = reqs.length + invs.length;
      if (friendsBadge) {
        friendsBadge.hidden = badgeCount === 0;
        friendsBadge.textContent = String(badgeCount);
      }

      // 展示最新一条开黑邀请横幅（仅在大厅且未进局时显示）
      if (!matchCode && invs.length > 0) {
        activeInvite = invs[0];
        if (inviteMsgEl) {
          inviteMsgEl.textContent = `${activeInvite.from_name} 邀请你玩躲猫猫（${activeInvite.track_name || '好友房'}）`;
        }
        if (inviteBanner) inviteBanner.hidden = false;
      } else {
        activeInvite = null;
        if (inviteBanner) inviteBanner.hidden = true;
      }

      renderFriendsList();
      renderFriendRequests(reqs);
      renderPartyInviteRow();
    } catch (_) {}
  }

  function renderFriendsList() {
    const root = document.getElementById('rk-fr-list');
    if (!root) return;
    root.innerHTML = '';
    if (cachedFriends.length === 0) {
      root.innerHTML = '<div class="empty-inline">暂无好友，切到「添加 / 申请」查找好友</div>';
      return;
    }
    cachedFriends.forEach((f) => {
      const row = document.createElement('div');
      row.className = 'rk-fr-row';
      const dot = document.createElement('span');
      dot.className = 'rk-online-dot' + (f.online ? ' is-on' : '');
      const av = document.createElement('span');
      av.className = 'mp-av-dot';
      av.style.backgroundColor = f.torso_color || '#1873d3';
      const nm = document.createElement('span');
      nm.className = 'lb-name';
      nm.textContent = f.display_name;
      const tier = document.createElement('span');
      tier.className = 'rk-mini-tier';
      tier.style.backgroundColor = f.tier?.color || '#1873d3';
      tier.textContent = f.tier?.label || '青铜';

      const acts = document.createElement('div');
      acts.className = 'rk-fr-acts';
      if (f.waiting_room && !matchCode) {
        const jBtn = document.createElement('button');
        jBtn.type = 'button';
        jBtn.className = 'btn btn-primary btn-xs';
        jBtn.textContent = '加入房间';
        jBtn.addEventListener('click', () => {
          if (friendsModal) friendsModal.hidden = true;
          enterQueue({ invite_code: f.waiting_room.match_code });
        });
        acts.appendChild(jBtn);
      } else if (matchCode && isPrivateParty && lastStatus === 'waiting') {
        const invBtn = document.createElement('button');
        invBtn.type = 'button';
        invBtn.className = 'btn btn-primary btn-xs';
        invBtn.textContent = '邀请';
        invBtn.addEventListener('click', async () => {
          const r = await apiPost('/api/friends/invite', { to_user_id: f.user_id, match_code: matchCode });
          window.ZenGamesUI?.toast(r.ok ? (r.message || '已发送邀请') : (r.error || '邀请失败'), !r.ok);
        });
        acts.appendChild(invBtn);
      } else if (!matchCode) {
        const playBtn = document.createElement('button');
        playBtn.type = 'button';
        playBtn.className = 'btn btn-tonal btn-xs';
        playBtn.textContent = '邀开黑';
        playBtn.addEventListener('click', async () => {
          if (friendsModal) friendsModal.hidden = true;
          const ok = await enterQueue({ party_create: true });
          if (ok && matchCode) {
            const r = await apiPost('/api/friends/invite', { to_user_id: f.user_id, match_code: matchCode });
            window.ZenGamesUI?.toast(r.ok ? `已建房并邀请 ${f.display_name}` : (r.error || '邀请失败'), !r.ok);
          }
        });
        acts.appendChild(playBtn);
      }

      const rmBtn = document.createElement('button');
      rmBtn.type = 'button';
      rmBtn.className = 'btn btn-quiet-danger btn-xs';
      rmBtn.textContent = '移除';
      rmBtn.addEventListener('click', async () => {
        const r = await apiPost('/api/friends/remove', { friend_user_id: f.user_id });
        if (r.ok) {
          window.ZenGamesUI?.toast('已移除好友');
          refreshFriends();
        }
      });
      acts.appendChild(rmBtn);

      row.append(dot, av, nm, tier, acts);
      root.appendChild(row);
    });
  }

  function renderFriendRequests(reqs) {
    const wrap = document.getElementById('rk-fr-requests-wrap');
    const root = document.getElementById('rk-fr-requests');
    if (!wrap || !root) return;
    wrap.hidden = reqs.length === 0;
    root.innerHTML = '';
    reqs.forEach((rq) => {
      const row = document.createElement('div');
      row.className = 'rk-fr-row';
      const av = document.createElement('span');
      av.className = 'mp-av-dot';
      av.style.backgroundColor = rq.torso_color || '#1873d3';
      const nm = document.createElement('span');
      nm.className = 'lb-name';
      nm.textContent = rq.display_name;
      const acts = document.createElement('div');
      acts.className = 'rk-fr-acts';
      const okBtn = document.createElement('button');
      okBtn.type = 'button';
      okBtn.className = 'btn btn-primary btn-xs';
      okBtn.textContent = '同意';
      okBtn.addEventListener('click', async () => {
        const r = await apiPost('/api/friends/respond', { request_id: rq.request_id, action: 'accept' });
        window.ZenGamesUI?.toast(r.message || '已通过', !r.ok);
        refreshFriends();
      });
      const noBtn = document.createElement('button');
      noBtn.type = 'button';
      noBtn.className = 'btn btn-tonal btn-xs';
      noBtn.textContent = '忽略';
      noBtn.addEventListener('click', async () => {
        await apiPost('/api/friends/respond', { request_id: rq.request_id, action: 'decline' });
        refreshFriends();
      });
      acts.append(okBtn, noBtn);
      row.append(av, nm, acts);
      root.appendChild(row);
    });
  }

  async function runFriendSearch(q = '') {
    const root = document.getElementById('rk-fr-search-results');
    if (!root || !boot.authenticated) return;
    try {
      const res = await fetch('/api/friends/search?q=' + encodeURIComponent(q));
      const data = await res.json();
      if (!data.ok) return;
      root.innerHTML = '';
      if (!data.items || data.items.length === 0) {
        root.innerHTML = '<div class="empty-inline">未找到匹配玩家</div>';
        return;
      }
      data.items.forEach((u) => {
        const row = document.createElement('div');
        row.className = 'rk-fr-row';
        const dot = document.createElement('span');
        dot.className = 'rk-online-dot' + (u.online ? ' is-on' : '');
        const av = document.createElement('span');
        av.className = 'mp-av-dot';
        av.style.backgroundColor = u.torso_color || '#1873d3';
        const nm = document.createElement('span');
        nm.className = 'lb-name';
        nm.textContent = u.display_name;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-xs ' + (u.relation === 'none' ? 'btn-primary' : 'btn-tonal');
        if (u.relation === 'friend') {
          btn.textContent = '已是好友';
          btn.disabled = true;
        } else if (u.relation === 'pending_out') {
          btn.textContent = '已申请';
          btn.disabled = true;
        } else {
          btn.textContent = u.relation === 'pending_in' ? '通过申请' : '加好友';
          btn.addEventListener('click', async () => {
            const r = await apiPost('/api/friends/request', { target_user_id: u.user_id });
            window.ZenGamesUI?.toast(r.ok ? (r.message || '已发送') : (r.error || '失败'), !r.ok);
            runFriendSearch(q);
            refreshFriends();
          });
        }
        row.append(dot, av, nm, btn);
        root.appendChild(row);
      });
    } catch (_) {}
  }

  function renderPartyInviteRow() {
    if (!partyInviteBox || !partyInviteList) return;
    if (!isPrivateParty || lastStatus !== 'waiting' || !boot.authenticated) {
      partyInviteBox.hidden = true;
      return;
    }
    partyInviteBox.hidden = false;
    partyInviteList.innerHTML = '';
    if (cachedFriends.length === 0) {
      partyInviteList.innerHTML = '<span class="muted-inline">可复制邀请链接发给好友，或先在大厅添加好友</span>';
      return;
    }
    const inRoomIds = new Set(latestPlayers.map((p) => p.user_id).filter(Boolean));
    cachedFriends.slice(0, 8).forEach((f) => {
      const chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'rk-party-fr-chip';
      const joined = inRoomIds.has(f.user_id);
      chip.disabled = joined;
      chip.textContent = joined ? `${f.display_name}（已入房）` : `${f.online ? '● ' : ''}邀请 ${f.display_name}`;
      if (!joined) {
        chip.addEventListener('click', async () => {
          const r = await apiPost('/api/friends/invite', { to_user_id: f.user_id, match_code: matchCode });
          window.ZenGamesUI?.toast(r.ok ? `已邀请 ${f.display_name}` : (r.error || '邀请失败'), !r.ok);
        });
      }
      partyInviteList.appendChild(chip);
    });
  }

  // ---------- 躲猫猫技能与阵营操作 ----------
  function propLabelFor(propType) {
    const map = currentTrackMeta?.props || {};
    return map[propType] || '道具';
  }

  function syncLockButtonLabels() {
    const locked = !!(runtime && runtime.propLocked);
    if (lockBtn) {
      lockBtn.textContent = locked ? '解锁' : '锁定';
      lockBtn.classList.toggle('is-pressed', locked);
    }
    if (deskLockBtn) {
      deskLockBtn.textContent = locked ? '[F] 解锁' : '[F] 锁定';
    }
  }

  function syncRoleControls(status) {
    const activePlay = (status === 'hiding' || status === 'seeking') && !caughtLocal;
    const seekerReady = (selfRole === 'seeker' && status === 'seeking' && !caughtLocal);
    const hiderReady = (selfRole === 'hider' && activePlay);

    if (morphBtn) morphBtn.hidden = !hiderReady;
    if (lockBtn) lockBtn.hidden = !hiderReady;
    if (catchBtn) catchBtn.hidden = !seekerReady;
    if (scanBtn) scanBtn.hidden = !seekerReady;

    if (touchRoot) {
      touchRoot.hidden = !(isTouch || isAppEmbed) || !activePlay || (selfRole === 'seeker' && status === 'hiding');
    }
    if (desktopBar) {
      desktopBar.hidden = (isTouch || isAppEmbed) || !activePlay || (selfRole === 'seeker' && status === 'hiding');
      if (deskHider) deskHider.hidden = !hiderReady;
      if (deskSeeker) deskSeeker.hidden = !seekerReady;
    }
    syncLockButtonLabels();
  }

  function doHiderMorph() {
    if (!runtime || selfRole !== 'hider' || caughtLocal || (lastStatus !== 'hiding' && lastStatus !== 'seeking')) return;
    const res = runtime.morphNearestOrNextProp();
    if (res.propType) {
      window.ZenGamesUI?.toast(`${res.copied ? '已复制附近' : '已变身'}：${propLabelFor(res.propType)}`);
    }
  }

  function doHiderToggleLock() {
    if (!runtime || selfRole !== 'hider' || caughtLocal || (lastStatus !== 'hiding' && lastStatus !== 'seeking')) return;
    if (!runtime.propDisguise) {
      doHiderMorph();
    }
    const locked = runtime.togglePropLock();
    syncLockButtonLabels();
    window.ZenGamesUI?.toast(locked ? '已锁定伪装，可自由拖动视角观察' : '已解除锁定');
  }

  function doSeekerCatch() {
    if (!runtime || selfRole !== 'seeker' || lastStatus !== 'seeking') return;
    const now = performance.now();
    if (now < attackCooldownUntil) return;
    attackCooldownUntil = now + 720;
    attackSeq += 1;
    const st = runtime.getLocalPlayerState();
    runtime.spawnAttackRing(st.x, st.y, st.z, '#e04f3e');
    runtime.audio.play('hit');
    syncTick();
  }

  function doSeekerScan() {
    if (!runtime || selfRole !== 'seeker' || lastStatus !== 'seeking') return;
    const now = performance.now();
    if (now < scanCooldownUntil) {
      const sec = Math.ceil((scanCooldownUntil - now) / 1000);
      window.ZenGamesUI?.toast(`扫描冷却中（${sec}s）`);
      return;
    }
    scanCooldownUntil = now + 18000;
    const st = runtime.getLocalPlayerState();
    runtime.spawnAttackRing(st.x, st.y, st.z, '#00b4d8');
    runtime.audio.play('checkpoint');
    let nearCount = 0;
    latestPlayers.forEach((p) => {
      if (p.role === 'hider' && !p.caught) {
        const d = Math.hypot((p.x || 0) - st.x, (p.z || 0) - st.z);
        if (d <= 18.0) nearCount++;
      }
    });
    window.ZenGamesUI?.toast(
      nearCount > 0 ? `雷达脉冲：18m 内探测到 ${nearCount} 名躲藏者！` : '雷达脉冲：附近 18m 内无躲藏者信号'
    );
  }

  // ---------- 被抓后自由观战视角切换 ----------
  function getSpectateCandidates() {
    const others = latestPlayers.filter((p) => p.player_key !== selfKey);
    const alive = others.filter((p) => !p.caught);
    return alive.length > 0 ? alive : others;
  }

  function updateSpectate(step = 0) {
    if (!runtime || !caughtLocal) return;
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
      const roleTag = target.role === 'seeker' ? '猎人' : (target.caught ? '已出局' : '存活');
      specNameEl.textContent = `${target.display_name}（${roleTag}）`;
    }
  }

  function mountArenaScene(sceneData, trackMeta) {
    currentTrackId = trackMeta?.id || '';
    currentTrackMeta = trackMeta || null;
    const trName = document.getElementById('rk-arena-track');
    if (trName && trackMeta?.name) trName.textContent = trackMeta.name;
    if (runtime) runtime.destroy();
    runtime = new ZenRuntime(canvasHost, {
      slug: '',
      csrf,
      engineMode: '3d',
      scene: sceneData,
      playerAvatar: boot.playerAvatar,
      playerName: boot.playerName,
      lockStart: true,
    }, {
      onPrimaryAction() {
        if (selfRole === 'seeker' && lastStatus === 'seeking') {
          doSeekerCatch();
        }
      },
      onLockChanged() {
        syncLockButtonLabels();
      },
    });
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
    if (pseudoFs || document.fullscreenElement || isAppEmbed) exitFs();
    matchCode = '';
    isPrivateParty = false;
    partyHostKey = '';
    lastStatus = '';
    lastEventMs = 0;
    roleSpawnApplied = false;
    caughtLocal = false;
    attackSeq = 0;
    autoFsDone = false;
    spectateKey = null;
    latestPlayers = [];
    if (waitOverlay) waitOverlay.hidden = true;
    if (blindOverlay) blindOverlay.hidden = true;
    if (resultOverlay) resultOverlay.hidden = true;
    if (specBar) specBar.hidden = true;
    if (desktopBar) desktopBar.hidden = true;
    if (arenaShell) arenaShell.hidden = true;
    if (lobbyShell) lobbyShell.hidden = false;
    mountShowcase();
    refreshOverview();
    refreshFriends();
  }

  async function enterQueue(opts = {}) {
    const res = await apiPost('/api/ranked/queue', opts);
    if (!res.ok) {
      window.ZenGamesUI?.toast(res.error || '进入失败', true);
      return false;
    }
    matchCode = res.state.match_code;
    selfKey = res.self_key;
    isPrivateParty = !!res.state.is_private;
    partyHostKey = res.state.host_key || '';
    selfRole = 'hider';
    roleSpawnApplied = false;
    caughtLocal = false;
    attackSeq = 0;
    lastEventMs = 0;
    autoFsDone = false;
    spectateKey = null;
    lastStatus = '';

    unmountShowcase();
    if (inviteBanner) inviteBanner.hidden = true;
    if (lobbyShell) lobbyShell.hidden = true;
    if (arenaShell) arenaShell.hidden = false;
    if (resultOverlay) resultOverlay.hidden = true;
    if (blindOverlay) blindOverlay.hidden = true;
    if (specBar) specBar.hidden = true;

    mountArenaScene(res.scene, res.track);

    if (isAppEmbed) {
      autoFsDone = true;
      enterFs();
    }

    if (syncTimer) window.clearInterval(syncTimer);
    syncTimer = window.setInterval(syncTick, 75);
    try {
      applyState(res.state);
    } catch (err) {
      window.ZenGamesUI?.toast('渲染同步异常：' + (err?.message || err), true);
    }
    if (isPrivateParty) refreshFriends();
    return true;
  }

  async function syncTick() {
    if (!matchCode || !runtime || syncInFlight) return;
    syncInFlight = true;
    try {
      const st = runtime.getLocalPlayerState();
      const res = await apiPost('/api/ranked/sync', {
        match_code: matchCode,
        client_track_id: currentTrackId,
        x: st.x,
        y: st.y,
        z: st.z,
        vx: st.vx,
        vz: st.vz,
        yaw: st.yaw,
        anim: st.anim,
        prop_type: runtime.propDisguise || '',
        disguised: !!(runtime.propDisguise && selfRole === 'hider'),
        locked: !!(runtime.propLocked && selfRole === 'hider'),
        attack_seq: attackSeq,
      });
      if (res.ok && res.state) {
        if (res.state.scene_if_changed && res.state.track_id !== currentTrackId) {
          const tMeta = (boot.tracks && boot.tracks[res.state.track_id]) || { id: res.state.track_id, name: res.state.track_name };
          mountArenaScene(res.state.scene_if_changed, tMeta);
        }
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
    isPrivateParty = !!state.is_private;
    partyHostKey = state.host_key || partyHostKey;

    const me = players.find((p) => p.player_key === selfKey);
    if (me && me.role) {
      selfRole = me.role;
      runtime.setPropRole(selfRole);
    }

    if (!roleSpawnApplied && me && (state.status === 'hiding' || state.status === 'seeking')) {
      roleSpawnApplied = true;
      if (selfRole === 'seeker') {
        runtime.setSpawnOffset(0, 0.5, 21.0);
      } else {
        const idx = me.slot_idx || 0;
        const offs = [-3.6, -1.2, 1.2, 3.6, 0.0];
        const zBase = currentTrackId === 'magic_garden' ? 6.5 : 5.5;
        runtime.setSpawnOffset(offs[idx % offs.length], 0.5, zBase);
      }
    }

    runtime.syncRemotePlayers(players, selfKey, state.status === 'finished');

    if (state.last_event && state.last_event.at_ms > lastEventMs) {
      lastEventMs = state.last_event.at_ms;
      if (state.last_event.text) {
        window.ZenGamesUI?.toast(state.last_event.text);
      }
    }

    if (me && me.caught && !caughtLocal && state.status !== 'finished') {
      caughtLocal = true;
      runtime.setPropCaught(true);
      runtime.setMovementLocked(true);
      runtime.audio.play('hit');
      updateSpectate(0);
      window.ZenGamesUI?.toast('你已被猎人识破抓获，进入自由观战');
    }

    if (selfRole === 'seeker') {
      const stunned = (state.seeker_stun_left_ms || 0) > 0;
      runtime.setSpeedScale(stunned ? 0.38 : 1.14);
    } else {
      runtime.setSpeedScale(1.0);
    }

    const roleBadge = document.getElementById('rk-role-badge');
    const hudRole = document.getElementById('rk-hud-role');
    const hudAlive = document.getElementById('rk-hud-alive');
    const hudTimer = document.getElementById('rk-hud-timer');
    if (roleBadge) {
      roleBadge.textContent = state.status === 'waiting'
        ? (isPrivateParty ? '好友房' : '躲猫猫')
        : (selfRole === 'seeker' ? '猎人' : '躲藏者');
    }
    if (hudAlive) {
      hudAlive.textContent = `${state.alive_hiders ?? 4}/${state.total_hiders ?? 4}`;
    }
    if (hudRole) {
      if (state.status === 'waiting') {
        hudRole.textContent = isPrivateParty ? '好友集结' : '集结';
      } else if (selfRole === 'seeker') {
        const hp = Math.max(0, Number(state.seeker_hp ?? 5));
        const maxHp = Math.max(1, Number(state.seeker_max_hp ?? 5));
        const hearts = '♥'.repeat(hp) + '♡'.repeat(Math.max(0, maxHp - hp));
        hudRole.textContent = `猎人 ${hearts}`;
      } else if (caughtLocal) {
        hudRole.textContent = '已被抓 · 观战';
      } else if (runtime.propDisguise) {
        hudRole.textContent = `${propLabelFor(runtime.propDisguise)}${runtime.propLocked ? ' · 锁定' : ''}`;
      } else {
        hudRole.textContent = '躲藏者 · 未变身';
      }
    }

    const scanLeft = Math.max(0, Math.ceil((scanCooldownUntil - performance.now()) / 1000));
    if (scanBtn) {
      scanBtn.textContent = scanLeft > 0 ? `${scanLeft}s` : '扫描';
      scanBtn.classList.toggle('is-cooling', scanLeft > 0);
    }
    if (deskScanBtn) {
      deskScanBtn.textContent = scanLeft > 0 ? `[Q] ${scanLeft}s` : '[Q] 扫描';
    }

    if (state.status === 'waiting') {
      runtime.setMovementLocked(true);
      runtime.syncWorldClock(0);
      if (waitOverlay) waitOverlay.hidden = false;
      if (blindOverlay) blindOverlay.hidden = true;
      if (resultOverlay) resultOverlay.hidden = true;
      if (specBar) specBar.hidden = true;
      syncRoleControls('waiting');

      const wt = document.getElementById('rk-wait-title');
      const ws = document.getElementById('rk-wait-sec');
      const isHost = isPrivateParty && (!partyHostKey || partyHostKey === selfKey);
      if (wt) wt.textContent = isPrivateParty ? `好友开黑 · ${players.length} / ${state.max_players}` : `${players.length} / ${state.max_players}`;
      if (ws) {
        if (isPrivateParty) {
          ws.textContent = state.track_name || '好友房';
        } else {
          const left = state.auto_start_left_ms !== null ? Math.max(1, Math.ceil(state.auto_start_left_ms / 1000)) : 5;
          ws.textContent = `${left}s`;
        }
      }

      // 好友房专属选图与开赛按钮显隐
      if (partyMapsEl) {
        partyMapsEl.hidden = !isPrivateParty;
        partyMapsEl.querySelectorAll('[data-party-map]').forEach((b) => {
          const tid = b.getAttribute('data-party-map');
          b.classList.toggle('is-active', tid === state.track_id);
          b.disabled = !isHost;
        });
      }
      if (partyCopyBtn) partyCopyBtn.hidden = !isPrivateParty;
      if (partyStartHumanBtn) {
        partyStartHumanBtn.hidden = !isHost;
        partyStartHumanBtn.disabled = players.length < 2;
      }
      if (partyStartAiBtn) partyStartAiBtn.hidden = !isHost;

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
            nm.textContent = p.display_name + (isPrivateParty && p.player_key === partyHostKey ? ' ★' : '');
            card.append(dot, nm);
          } else {
            card.textContent = '—';
          }
          slots.appendChild(card);
        }
      }
      renderPartyInviteRow();
      if (hudTimer) hudTimer.textContent = '--';
    } else if (state.status === 'hiding') {
      runtime.syncWorldClock((state.match_elapsed_ms || 0) / 1000);
      if (waitOverlay) waitOverlay.hidden = true;
      if (isMobileLike && !autoFsDone) {
        autoFsDone = true;
        enterFs();
      }
      const secLeft = Math.max(1, Math.ceil((state.phase_left_ms || 0) / 1000));
      if (selfRole === 'seeker') {
        runtime.setMovementLocked(true);
        if (blindOverlay) blindOverlay.hidden = false;
        if (blindSecEl) blindSecEl.textContent = `${secLeft}s`;
      } else {
        runtime.setMovementLocked(false);
        if (blindOverlay) blindOverlay.hidden = true;
        if (lastStatus !== 'hiding') {
          window.ZenGamesUI?.toast('快找位置按【变身】伪装成场景物品！');
        }
      }
      syncRoleControls('hiding');
      if (hudTimer) hudTimer.textContent = `躲藏 ${secLeft}s`;
    } else if (state.status === 'seeking') {
      runtime.syncWorldClock((state.match_elapsed_ms || 0) / 1000);
      if (isMobileLike && !autoFsDone) {
        autoFsDone = true;
        enterFs();
      }
      if (waitOverlay) waitOverlay.hidden = true;
      if (blindOverlay) blindOverlay.hidden = true;
      if (lastStatus !== 'seeking') {
        if (!caughtLocal) runtime.setMovementLocked(false);
        runtime.audio.play('checkpoint');
      }
      syncRoleControls('seeking');
      if (caughtLocal) {
        updateSpectate(0);
      }
      const secLeft = Math.max(0, Math.ceil((state.phase_left_ms || 0) / 1000));
      if (hudTimer) hudTimer.textContent = `追捕 ${secLeft}s`;
    } else if (state.status === 'finished') {
      runtime.setMovementLocked(true);
      runtime.setSpectateTarget(null);
      runtime.releasePointerLock();
      if (syncTimer) {
        window.clearInterval(syncTimer);
        syncTimer = 0;
      }
      if (waitOverlay) waitOverlay.hidden = true;
      if (blindOverlay) blindOverlay.hidden = true;
      if (specBar) specBar.hidden = true;
      if (touchRoot) touchRoot.hidden = true;
      if (desktopBar) desktopBar.hidden = true;
      if (resultOverlay) resultOverlay.hidden = false;

      const rtTitle = document.getElementById('rk-result-title');
      const rtTrack = document.getElementById('rk-result-track');
      const rtReason = document.getElementById('rk-result-reason');
      if (rtTitle) {
        rtTitle.textContent = state.winner_team === 'seeker' ? '猎人阵营获胜' : '躲藏者阵营获胜';
      }
      if (rtTrack) rtTrack.textContent = state.track_name;
      if (rtReason) rtReason.textContent = state.win_reason || '';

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
          stTxt.textContent = p.role === 'seeker'
            ? `猎人 · 抓获 ${p.catches || 0}`
            : (p.caught ? '躲藏者 · 被抓' : '躲藏者 · 存活');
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

  // ---------- 双模式全屏 + Flutter ZenAppBridge ----------
  const fsBtn = document.getElementById('rk-fs-btn');
  const exitFsBtn = document.getElementById('rk-hud-exit-fs');
  const hudCamBtn = document.getElementById('rk-hud-cam');
  const hudQuitBtn = document.getElementById('rk-hud-quit');

  function syncFs() {
    const nativeFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
    const active = nativeFs || pseudoFs;
    document.body.classList.toggle('zg-pseudo-fs', pseudoFs);
    if (vpWrap) vpWrap.classList.toggle('is-pseudo-fs', pseudoFs);
    if (hudCamBtn) hudCamBtn.hidden = !active;
    if (hudQuitBtn) hudQuitBtn.hidden = !active;
    if (exitFsBtn) exitFsBtn.hidden = !active || isAppEmbed;
    notifyFlutterBridge({ type: 'fullscreen', active });
    window.setTimeout(() => window.dispatchEvent(new Event('resize')), 60);
  }
  function enterFs() {
    if (!vpWrap) return;
    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const req = vpWrap.requestFullscreen || vpWrap.webkitRequestFullscreen;
    if (!isIOS && !isAppEmbed && typeof req === 'function') {
      Promise.resolve(req.call(vpWrap)).then(syncFs).catch(() => { pseudoFs = true; syncFs(); });
    } else {
      pseudoFs = true;
      syncFs();
    }
  }
  function exitFs() {
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      Promise.resolve((document.exitFullscreen || document.webkitExitFullscreen)?.call(document)).catch(() => {});
    }
    pseudoFs = false;
    syncFs();
  }
  fsBtn?.addEventListener('click', () => (pseudoFs || document.fullscreenElement ? exitFs() : enterFs()));
  exitFsBtn?.addEventListener('click', exitFs);
  hudQuitBtn?.addEventListener('click', () => stopArena(true));
  document.addEventListener('fullscreenchange', syncFs);
  document.addEventListener('webkitfullscreenchange', syncFs);

  function cycleCam() {
    const m = runtime?.cycleCameraMode();
    const lbl = document.getElementById('rk-cam-label');
    if (lbl && m) lbl.textContent = ({ third_person: '第三人称', first_person: '第一人称', top_down: '俯视' }[m] || m);
  }
  document.getElementById('rk-cam-btn')?.addEventListener('click', cycleCam);
  hudCamBtn?.addEventListener('click', cycleCam);

  // ---------- 好友弹窗、开黑建房、选图与邀请交互绑定 ----------
  document.getElementById('rk-queue-btn')?.addEventListener('click', () => enterQueue({}));
  document.getElementById('rk-party-btn')?.addEventListener('click', () => enterQueue({ party_create: true }));
  document.getElementById('rk-friends-btn')?.addEventListener('click', () => {
    if (friendsModal) friendsModal.hidden = false;
    refreshFriends();
  });
  document.getElementById('rk-friends-close')?.addEventListener('click', () => {
    if (friendsModal) friendsModal.hidden = true;
  });
  friendsModal?.addEventListener('click', (e) => {
    if (e.target === friendsModal) friendsModal.hidden = true;
  });

  const frTabListBtn = document.getElementById('rk-fr-tab-btn-list');
  const frTabAddBtn = document.getElementById('rk-fr-tab-btn-add');
  const frPaneList = document.getElementById('rk-fr-pane-list');
  const frPaneAdd = document.getElementById('rk-fr-pane-add');
  frTabListBtn?.addEventListener('click', () => {
    frTabListBtn.classList.add('is-active');
    frTabAddBtn?.classList.remove('is-active');
    if (frPaneList) frPaneList.hidden = false;
    if (frPaneAdd) frPaneAdd.hidden = true;
    refreshFriends();
  });
  frTabAddBtn?.addEventListener('click', () => {
    frTabAddBtn.classList.add('is-active');
    frTabListBtn?.classList.remove('is-active');
    if (frPaneList) frPaneList.hidden = true;
    if (frPaneAdd) frPaneAdd.hidden = false;
    runFriendSearch(document.getElementById('rk-fr-search-input')?.value || '');
  });
  document.getElementById('rk-fr-search-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    runFriendSearch(document.getElementById('rk-fr-search-input')?.value || '');
  });

  document.getElementById('rk-invite-accept')?.addEventListener('click', async () => {
    if (!activeInvite) return;
    const inv = activeInvite;
    await apiPost('/api/friends/invite/respond', { invite_id: inv.invite_id, action: 'accept' });
    if (inviteBanner) inviteBanner.hidden = true;
    enterQueue({ invite_code: inv.match_code });
  });
  document.getElementById('rk-invite-decline')?.addEventListener('click', async () => {
    if (!activeInvite) return;
    const inv = activeInvite;
    await apiPost('/api/friends/invite/respond', { invite_id: inv.invite_id, action: 'decline' });
    activeInvite = null;
    if (inviteBanner) inviteBanner.hidden = true;
  });

  partyMapsEl?.querySelectorAll('[data-party-map]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const tid = btn.getAttribute('data-party-map');
      if (!tid || !matchCode) return;
      const r = await apiPost('/api/ranked/party-map', { match_code: matchCode, track_id: tid });
      if (!r.ok) {
        window.ZenGamesUI?.toast(r.error || '切图失败', true);
        return;
      }
      mountArenaScene(r.scene, r.track);
      applyState(r.state);
      window.ZenGamesUI?.toast(`已切换地图：${r.track.name}`);
    });
  });

  partyCopyBtn?.addEventListener('click', async () => {
    if (!matchCode) return;
    const link = `${boot.siteUrl || window.location.origin}/?invite=${encodeURIComponent(matchCode)}`;
    try {
      await navigator.clipboard.writeText(link);
      window.ZenGamesUI?.toast('已复制好友邀请链接，发给好友点开即可直连入房');
    } catch (_) {
      window.ZenGamesUI?.toast(link);
    }
  });

  partyStartHumanBtn?.addEventListener('click', async () => {
    if (!matchCode) return;
    const r = await apiPost('/api/ranked/start', { match_code: matchCode, fill_bots: false });
    if (!r.ok) window.ZenGamesUI?.toast(r.error || '无法开赛', true);
    else syncTick();
  });

  partyStartAiBtn?.addEventListener('click', async () => {
    if (!matchCode) return;
    const r = await apiPost('/api/ranked/start', { match_code: matchCode, fill_bots: true });
    if (!r.ok) window.ZenGamesUI?.toast(r.error || '无法开赛', true);
    else syncTick();
  });

  // ---------- 键盘快捷键 + 观战切换 + 触控按钮 ----------
  document.getElementById('rk-spec-prev')?.addEventListener('click', () => updateSpectate(-1));
  document.getElementById('rk-spec-next')?.addEventListener('click', () => updateSpectate(1));
  morphBtn?.addEventListener('pointerdown', (e) => { e.preventDefault(); e.stopPropagation(); doHiderMorph(); });
  lockBtn?.addEventListener('pointerdown', (e) => { e.preventDefault(); e.stopPropagation(); doHiderToggleLock(); });
  catchBtn?.addEventListener('pointerdown', (e) => { e.preventDefault(); e.stopPropagation(); doSeekerCatch(); });
  scanBtn?.addEventListener('pointerdown', (e) => { e.preventDefault(); e.stopPropagation(); doSeekerScan(); });
  deskMorphBtn?.addEventListener('click', doHiderMorph);
  deskLockBtn?.addEventListener('click', doHiderToggleLock);
  deskCatchBtn?.addEventListener('click', doSeekerCatch);
  deskScanBtn?.addEventListener('click', doSeekerScan);

  window.addEventListener('keydown', (e) => {
    if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
    if (caughtLocal && lastStatus === 'seeking') {
      if (e.code === 'ArrowLeft' || e.code === 'KeyA') updateSpectate(-1);
      else if (e.code === 'ArrowRight' || e.code === 'KeyD') updateSpectate(1);
      return;
    }
    if (selfRole === 'hider' && (lastStatus === 'hiding' || lastStatus === 'seeking')) {
      if (e.code === 'KeyE') doHiderMorph();
      else if (e.code === 'KeyF') doHiderToggleLock();
    } else if (selfRole === 'seeker' && lastStatus === 'seeking') {
      if (e.code === 'KeyJ' || e.code === 'KeyE' || e.code === 'KeyF') doSeekerCatch();
      else if (e.code === 'KeyQ') doSeekerScan();
    }
  });

  if (touchRoot) {
    document.getElementById('rk-touch-btn')?.addEventListener('click', () => {
      if (!caughtLocal) touchRoot.hidden = !touchRoot.hidden;
    });
    const joyBase = document.getElementById('rk-joy-base');
    const joyKnob = document.getElementById('rk-joy-knob');
    if (joyBase && joyKnob) {
      let ptrId = null;
      const moveJoy = (cx, cy) => {
        const rect = joyBase.getBoundingClientRect();
        const maxR = Math.max(28, rect.width * 0.34);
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

  document.getElementById('rk-lb-refresh')?.addEventListener('click', refreshOverview);
  document.getElementById('rk-cancel-queue-btn')?.addEventListener('click', () => stopArena(true));
  document.getElementById('rk-exit-btn')?.addEventListener('click', () => stopArena(true));
  document.getElementById('rk-rematch-btn')?.addEventListener('click', () => {
    const wasPriv = isPrivateParty;
    stopArena(false);
    enterQueue(wasPriv ? { party_create: true } : {});
  });
  document.getElementById('rk-back-lobby-btn')?.addEventListener('click', () => stopArena(false));

  // 启动好友状态轮询 & 处理 ?invite=<CODE> 直连入房
  if (boot.authenticated) {
    refreshFriends();
    window.setInterval(() => {
      if (!document.hidden && (!matchCode || (isPrivateParty && lastStatus === 'waiting'))) {
        refreshFriends();
      }
    }, 6000);
  }
  if (boot.inviteCode) {
    const cleanUrl = window.location.pathname + (isAppEmbed ? '?embed=1' : '');
    try { window.history.replaceState({}, '', cleanUrl); } catch (_) {}
    enterQueue({ invite_code: boot.inviteCode });
  }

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
