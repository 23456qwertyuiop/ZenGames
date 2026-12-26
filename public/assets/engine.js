import * as THREE from './vendor/three/three.module.min.js';
import { GLTFLoader } from './vendor/three/GLTFLoader.js';

export { THREE, GLTFLoader };

// ============================================================================
// WebAudio 零外链合成音效引擎
// ============================================================================
export class ZenAudio {
  constructor() {
    this.muted = false;
    this.ctx = null;
  }

  _ensure() {
    if (this.muted) return null;
    if (!this.ctx && (window.AudioContext || window.webkitAudioContext)) {
      const AC = window.AudioContext || window.webkitAudioContext;
      this.ctx = new AC();
    }
    if (this.ctx && this.ctx.state === 'suspended') {
      this.ctx.resume().catch(() => {});
    }
    return this.ctx;
  }

  play(name) {
    const ctx = this._ensure();
    if (!ctx) return;
    const now = ctx.currentTime;
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.connect(gain);
    gain.connect(ctx.destination);

    if (name === 'coin') {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(660, now);
      osc.frequency.exponentialRampToValueAtTime(1180, now + 0.12);
      gain.gain.setValueAtTime(0.16, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.18);
      osc.start(now);
      osc.stop(now + 0.19);
    } else if (name === 'jump') {
      osc.type = 'triangle';
      osc.frequency.setValueAtTime(240, now);
      osc.frequency.exponentialRampToValueAtTime(520, now + 0.14);
      gain.gain.setValueAtTime(0.14, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.16);
      osc.start(now);
      osc.stop(now + 0.17);
    } else if (name === 'bounce') {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(220, now);
      osc.frequency.exponentialRampToValueAtTime(840, now + 0.22);
      gain.gain.setValueAtTime(0.18, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.24);
      osc.start(now);
      osc.stop(now + 0.25);
    } else if (name === 'roll') {
      osc.type = 'triangle';
      osc.frequency.setValueAtTime(320, now);
      osc.frequency.exponentialRampToValueAtTime(760, now + 0.16);
      gain.gain.setValueAtTime(0.14, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.2);
      osc.start(now);
      osc.stop(now + 0.21);
    } else if (name === 'boost') {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(440, now);
      osc.frequency.exponentialRampToValueAtTime(1320, now + 0.18);
      gain.gain.setValueAtTime(0.16, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.22);
      osc.start(now);
      osc.stop(now + 0.23);
    } else if (name === 'hit') {
      osc.type = 'sawtooth';
      osc.frequency.setValueAtTime(190, now);
      osc.frequency.exponentialRampToValueAtTime(75, now + 0.22);
      gain.gain.setValueAtTime(0.16, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
      osc.start(now);
      osc.stop(now + 0.26);
    } else if (name === 'checkpoint') {
      osc.type = 'triangle';
      osc.frequency.setValueAtTime(523, now);
      osc.frequency.setValueAtTime(659, now + 0.08);
      osc.frequency.setValueAtTime(784, now + 0.16);
      gain.gain.setValueAtTime(0.14, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.32);
      osc.start(now);
      osc.stop(now + 0.34);
    } else if (name === 'win') {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(523, now);
      osc.frequency.setValueAtTime(659, now + 0.1);
      osc.frequency.setValueAtTime(784, now + 0.2);
      osc.frequency.setValueAtTime(1046, now + 0.3);
      gain.gain.setValueAtTime(0.18, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.55);
      osc.start(now);
      osc.stop(now + 0.56);
    } else {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(480, now);
      gain.gain.setValueAtTime(0.08, now);
      gain.gain.exponentialRampToValueAtTime(0.001, now + 0.08);
      osc.start(now);
      osc.stop(now + 0.09);
    }
  }
}

// ============================================================================
// ZenDB 开发者云数据库客户端
// ============================================================================
export class ZenDBClient {
  constructor(slug, csrf) {
    this.slug = slug;
    this.csrf = csrf;
  }

  async _req(url, opts = {}) {
    const headers = Object.assign({ 'X-CSRF-Token': this.csrf }, opts.headers || {});
    const res = await fetch(url, Object.assign({}, opts, { headers }));
    return res.json();
  }

  get(scope, key) {
    return this._req(`/api/db/${encodeURIComponent(this.slug)}/kv?scope=${encodeURIComponent(scope)}&key=${encodeURIComponent(key)}`);
  }

  set(scope, key, value) {
    return this._req(`/api/db/${encodeURIComponent(this.slug)}/kv`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope, key, value }),
    });
  }

  submitLeaderboard(board, score, meta = {}) {
    return this._req(`/api/db/${encodeURIComponent(this.slug)}/leaderboard/${encodeURIComponent(board || 'main')}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ score, meta }),
    });
  }
}

// ============================================================================
// CSP 严格兼容的 ZenScript 安全解释器（零 eval / 零 new Function）
// ============================================================================
export function parseZenScript(source) {
  const handlers = { start: [], collect: [], checkpoint: [], goal: [], hazard: [] };
  if (!source || typeof source !== 'string') return handlers;
  const cleaned = source.replace(/\/\/[^\n]*/g, '');
  const blockRe = /on\(\s*["']([a-zA-Z]+)["']\s*\)\s*\{([^}]*)\}/g;
  let m;
  while ((m = blockRe.exec(cleaned)) !== null) {
    const ev = m[1].toLowerCase();
    if (!handlers[ev]) continue;
    const body = m[2];
    const callRe = /([a-zA-Z_]+)\.([a-zA-Z_]+)\s*\(([^)]*)\)/g;
    let c;
    while ((c = callRe.exec(body)) !== null) {
      const args = splitArgs(c[3]);
      handlers[ev].push({ ns: c[1], fn: c[2], args });
    }
  }
  return handlers;
}

function splitArgs(raw) {
  const out = [];
  let cur = '';
  let inStr = null;
  for (let i = 0; i < raw.length; i++) {
    const ch = raw[i];
    if (inStr) {
      if (ch === '\\' && i + 1 < raw.length) {
        cur += raw[++i];
      } else if (ch === inStr) {
        inStr = null;
      } else {
        cur += ch;
      }
    } else if (ch === '"' || ch === "'") {
      inStr = ch;
    } else if (ch === ',') {
      out.push(coerceArg(cur.trim()));
      cur = '';
    } else {
      cur += ch;
    }
  }
  if (cur.trim() !== '') out.push(coerceArg(cur.trim()));
  return out;
}

function coerceArg(s) {
  if (s === 'true') return true;
  if (s === 'false') return false;
  if (s !== '' && !Number.isNaN(Number(s))) return Number(s);
  return s;
}

// ============================================================================
// 精致圆润 3D 角色模型构造（ZenAvatar v2 — 圆润蛋仔风 + 关节动画 + 地面投影）
// ============================================================================
export function buildZenAvatar3D(colors = {}) {
  const c = Object.assign({
    headColor: '#f5cfa0',
    torsoColor: '#1873d3',
    armColor: '#2b86e6',
    legColor: '#243447',
    visorColor: '#141c24',
    accessory: 'none',
  }, colors);

  const root = new THREE.Group();
  const bodyPivot = new THREE.Group();
  bodyPivot.position.set(0, 0.96, 0);
  root.add(bodyPivot);

  const mat = (hex, rough = 0.34, metal = 0.08) => new THREE.MeshStandardMaterial({
    color: hex,
    roughness: rough,
    metalness: metal,
  });

  // 柔和地面接触阴影圆盘
  const shadowDisc = new THREE.Mesh(
    new THREE.CircleGeometry(0.56, 20),
    new THREE.MeshBasicMaterial({ color: '#141c24', transparent: true, opacity: 0.24, depthWrite: false })
  );
  shadowDisc.rotation.x = -Math.PI / 2;
  shadowDisc.position.y = 0.03;
  root.add(shadowDisc);

  // 圆润胶囊腿部 + 可爱运动鞋
  const legGeo = new THREE.CapsuleGeometry(0.145, 0.22, 6, 12);
  const shoeGeo = new THREE.SphereGeometry(0.18, 12, 10);
  const soleMat = mat('#ffffff', 0.45, 0.05);

  const makeLeg = (xOff) => {
    const grp = new THREE.Group();
    grp.position.set(xOff, -0.34, 0);
    const leg = new THREE.Mesh(legGeo, mat(c.legColor, 0.38));
    leg.position.y = -0.22;
    leg.castShadow = true;
    const shoe = new THREE.Mesh(shoeGeo, mat(c.torsoColor, 0.3));
    shoe.scale.set(0.95, 0.65, 1.32);
    shoe.position.set(0, -0.46, -0.06);
    shoe.castShadow = true;
    const sole = new THREE.Mesh(new THREE.CylinderGeometry(0.15, 0.16, 0.06, 12), soleMat);
    sole.position.set(0, -0.55, -0.04);
    grp.add(leg, shoe, sole);
    return grp;
  };
  const legLGroup = makeLeg(-0.21);
  const legRGroup = makeLeg(0.21);

  // 圆润蛋形胶囊躯干 + 胸徽 + 腰带
  const torso = new THREE.Mesh(new THREE.CapsuleGeometry(0.43, 0.34, 10, 22), mat(c.torsoColor, 0.3, 0.1));
  torso.position.y = 0.08;
  torso.scale.set(1.06, 1.0, 0.96);
  torso.castShadow = true;

  const belly = new THREE.Mesh(new THREE.SphereGeometry(0.26, 16, 14), mat('#ffffff', 0.4, 0.05));
  belly.scale.set(1.0, 1.05, 0.42);
  belly.position.set(0, 0.05, -0.35);

  const belt = new THREE.Mesh(new THREE.TorusGeometry(0.41, 0.045, 8, 24), mat(c.legColor, 0.35, 0.15));
  belt.rotation.x = Math.PI / 2;
  belt.position.y = -0.18;

  // 圆润胶囊双臂 + 手套球
  const armGeo = new THREE.CapsuleGeometry(0.115, 0.3, 6, 12);
  const handGeo = new THREE.SphereGeometry(0.13, 12, 10);
  const makeArm = (xOff, zTilt) => {
    const grp = new THREE.Group();
    grp.position.set(xOff, 0.36, 0);
    grp.rotation.z = zTilt;
    const arm = new THREE.Mesh(armGeo, mat(c.armColor, 0.34));
    arm.position.y = -0.22;
    arm.castShadow = true;
    const hand = new THREE.Mesh(handGeo, mat('#ffffff', 0.35));
    hand.position.y = -0.44;
    hand.castShadow = true;
    grp.add(arm, hand);
    return grp;
  };
  const armLGroup = makeArm(-0.54, 0.18);
  const armRGroup = makeArm(0.54, -0.18);

  // 精致圆润头部 + 灵动双眼 + 高光 + 腮红 + 护目镜带
  const headGroup = new THREE.Group();
  headGroup.position.set(0, 0.82, 0);
  const head = new THREE.Mesh(new THREE.SphereGeometry(0.44, 24, 20), mat(c.headColor, 0.32, 0.04));
  head.scale.set(1.08, 0.98, 1.02);
  head.castShadow = true;
  headGroup.add(head);

  // 双眼 + 高光白点
  const eyeMat = new THREE.MeshStandardMaterial({ color: c.visorColor, roughness: 0.12, metalness: 0.3 });
  const shineMat = new THREE.MeshBasicMaterial({ color: '#ffffff' });
  const cheekMat = new THREE.MeshBasicMaterial({ color: '#ff8da1', transparent: true, opacity: 0.55 });
  [-0.15, 0.15].forEach((ex) => {
    const eye = new THREE.Mesh(new THREE.SphereGeometry(0.068, 12, 10), eyeMat);
    eye.scale.set(0.9, 1.15, 0.6);
    eye.position.set(ex, 0.03, -0.41);
    const shine = new THREE.Mesh(new THREE.SphereGeometry(0.022, 8, 8), shineMat);
    shine.position.set(ex - 0.02, 0.06, -0.45);
    const cheek = new THREE.Mesh(new THREE.SphereGeometry(0.058, 10, 8), cheekMat);
    cheek.scale.set(1.2, 0.7, 0.35);
    cheek.position.set(ex * 1.75, -0.07, -0.37);
    headGroup.add(eye, shine, cheek);
  });

  // 额头运动镜框装饰带
  const headband = new THREE.Mesh(new THREE.TorusGeometry(0.42, 0.045, 8, 24), mat(c.visorColor, 0.25, 0.2));
  headband.rotation.x = Math.PI / 2;
  headband.position.set(0, 0.17, 0);
  headGroup.add(headband);

  // 精致饰品
  if (c.accessory === 'cap') {
    const dome = new THREE.Mesh(new THREE.SphereGeometry(0.455, 20, 14, 0, Math.PI * 2, 0, Math.PI * 0.52), mat(c.torsoColor, 0.32));
    dome.position.set(0, 0.05, 0);
    const brim = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.36, 0.05, 16), mat(c.torsoColor, 0.32));
    brim.scale.set(1.05, 1, 0.7);
    brim.position.set(0, 0.12, -0.36);
    const btn = new THREE.Mesh(new THREE.SphereGeometry(0.06, 10, 10), mat('#ffffff', 0.3));
    btn.position.set(0, 0.5, 0);
    headGroup.add(dome, brim, btn);
  } else if (c.accessory === 'crown') {
    const crownMat = new THREE.MeshStandardMaterial({ color: '#f5b301', metalness: 0.6, roughness: 0.2, emissive: '#a87400', emissiveIntensity: 0.15 });
    const base = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.28, 0.18, 8), crownMat);
    base.position.set(0, 0.46, 0);
    headGroup.add(base);
    for (let i = 0; i < 4; i++) {
      const ang = (i * Math.PI) / 2;
      const tip = new THREE.Mesh(new THREE.ConeGeometry(0.07, 0.16, 6), crownMat);
      tip.position.set(Math.cos(ang) * 0.2, 0.6, Math.sin(ang) * 0.2);
      const gem = new THREE.Mesh(new THREE.SphereGeometry(0.036, 8, 8), new THREE.MeshBasicMaterial({ color: '#ff5c8a' }));
      gem.position.set(Math.cos(ang) * 0.25, 0.46, Math.sin(ang) * 0.25);
      headGroup.add(tip, gem);
    }
  } else if (c.accessory === 'halo') {
    const halo = new THREE.Mesh(
      new THREE.TorusGeometry(0.34, 0.048, 10, 28),
      new THREE.MeshStandardMaterial({ color: '#ffd447', emissive: '#f5b301', emissiveIntensity: 0.55, metalness: 0.35, roughness: 0.2 })
    );
    halo.rotation.x = Math.PI / 2;
    halo.position.set(0, 0.58, 0);
    headGroup.add(halo);
  } else if (c.accessory === 'backpack') {
    const packMat = mat('#8f5c00', 0.35, 0.15);
    const nozzleMat = new THREE.MeshStandardMaterial({ color: '#00b4d8', emissive: '#00b4d8', emissiveIntensity: 0.45 });
    [-0.16, 0.16].forEach((px) => {
      const pod = new THREE.Mesh(new THREE.CapsuleGeometry(0.13, 0.26, 6, 12), packMat);
      pod.position.set(px, 0.1, 0.42);
      pod.castShadow = true;
      const jet = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.09, 0.12, 10), nozzleMat);
      jet.position.set(px, -0.14, 0.42);
      bodyPivot.add(pod, jet);
    });
  }

  bodyPivot.add(legLGroup, legRGroup, torso, belly, belt, armLGroup, armRGroup, headGroup);
  root.userData.parts = { bodyPivot, legLGroup, legRGroup, armLGroup, armRGroup, headGroup, shadowDisc };
  return root;
}

function createNameplateSprite(name) {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 64;
  const ctx = c.getContext('2d');
  ctx.fillStyle = 'rgba(20, 28, 36, 0.78)';
  roundRect(ctx, 16, 12, 224, 40, 20);
  ctx.fill();
  ctx.fillStyle = '#ffffff';
  ctx.font = 'bold 24px sans-serif';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  const label = String(name || '玩家').slice(0, 12);
  ctx.fillText(label, 128, 33);
  const tex = new THREE.CanvasTexture(c);
  tex.needsUpdate = true;
  const mat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: false });
  const sp = new THREE.Sprite(mat);
  sp.scale.set(2.4, 0.6, 1);
  sp.position.set(0, 2.75, 0);
  return sp;
}

// ============================================================================
// 3D 物件变身躲猫猫（Prop Hunt）共享高精度道具网格工厂（真道具与玩家伪装 100% 同模对齐地面 y=0）
// ============================================================================
export const PROP_HUNT_TYPES = [
  'prop_crate',
  'prop_barrel',
  'prop_chair',
  'prop_bush',
  'prop_lamp',
  'prop_mushroom',
];

export const PROP_HUNT_SPECS = {
  prop_crate: { hx: 0.56, hy: 0.56, hz: 0.56 },
  prop_barrel: { hx: 0.48, hy: 0.62, hz: 0.48 },
  prop_chair: { hx: 0.46, hy: 0.58, hz: 0.46 },
  prop_bush: { hx: 0.58, hy: 0.68, hz: 0.58 },
  prop_lamp: { hx: 0.36, hy: 0.98, hz: 0.36 },
  prop_mushroom: { hx: 0.54, hy: 0.6, hz: 0.54 },
};

export function buildPropDisguise3D(propType, baseColor = '#e67e22') {
  const grp = new THREE.Group();
  const mkMat = (col, rough = 0.45, metal = 0.08, em = '#000000', emI = 0) =>
    new THREE.MeshStandardMaterial({ color: col, roughness: rough, metalness: metal, emissive: em, emissiveIntensity: emI });

  if (propType === 'prop_barrel') {
    const body = new THREE.Mesh(new THREE.CylinderGeometry(0.46, 0.48, 1.2, 20), mkMat(baseColor, 0.38, 0.12));
    body.position.y = 0.6;
    const hoopMat = mkMat('#25303b', 0.32, 0.45);
    const h1 = new THREE.Mesh(new THREE.CylinderGeometry(0.49, 0.49, 0.1, 20), hoopMat);
    h1.position.y = 0.32;
    const h2 = new THREE.Mesh(new THREE.CylinderGeometry(0.48, 0.48, 0.1, 20), hoopMat);
    h2.position.y = 0.9;
    const lid = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.42, 0.06, 18), mkMat('#ffffff', 0.4));
    lid.position.y = 1.21;
    grp.add(body, h1, h2, lid);
  } else if (propType === 'prop_chair') {
    const woodMat = mkMat(baseColor, 0.46);
    const legMat = mkMat('#3f5065', 0.4, 0.2);
    [[-0.34, -0.34], [0.34, -0.34], [-0.34, 0.34], [0.34, 0.34]].forEach(([lx, lz]) => {
      const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.05, 0.5, 10), legMat);
      leg.position.set(lx, 0.25, lz);
      grp.add(leg);
    });
    const seat = new THREE.Mesh(new THREE.BoxGeometry(0.86, 0.12, 0.86), woodMat);
    seat.position.y = 0.54;
    const back = new THREE.Mesh(new THREE.BoxGeometry(0.86, 0.62, 0.12), woodMat);
    back.position.set(0, 0.88, 0.37);
    grp.add(seat, back);
  } else if (propType === 'prop_bush') {
    const pot = new THREE.Mesh(new THREE.CylinderGeometry(0.38, 0.3, 0.42, 14), mkMat('#9c6634', 0.65));
    pot.position.y = 0.21;
    const leafMat = mkMat(baseColor, 0.58);
    const cMain = new THREE.Mesh(new THREE.SphereGeometry(0.56, 18, 16), leafMat);
    cMain.position.y = 0.84;
    const cL = new THREE.Mesh(new THREE.SphereGeometry(0.36, 14, 12), leafMat);
    cL.position.set(-0.28, 0.68, 0.16);
    const cR = new THREE.Mesh(new THREE.SphereGeometry(0.36, 14, 12), leafMat);
    cR.position.set(0.28, 0.72, -0.14);
    grp.add(pot, cMain, cL, cR);
  } else if (propType === 'prop_lamp') {
    const poleMat = mkMat('#334155', 0.35, 0.4);
    const base = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.34, 0.18, 16), poleMat);
    base.position.y = 0.09;
    const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.1, 1.46, 12), poleMat);
    pole.position.y = 0.9;
    const globe = new THREE.Mesh(new THREE.SphereGeometry(0.28, 16, 14), mkMat(baseColor, 0.2, 0.05, baseColor, 0.55));
    globe.position.y = 1.78;
    grp.add(base, pole, globe);
  } else if (propType === 'prop_mushroom') {
    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.32, 0.68, 16), mkMat('#fff7eb', 0.48));
    stem.position.y = 0.34;
    const cap = new THREE.Mesh(new THREE.SphereGeometry(0.56, 20, 14, 0, Math.PI * 2, 0, Math.PI * 0.55), mkMat(baseColor, 0.35));
    cap.position.y = 0.64;
    grp.add(stem, cap);
    const dotMat = mkMat('#ffffff', 0.3);
    [[0.24, 1.0, 0.18], [-0.26, 0.96, -0.15], [0, 1.16, -0.12], [-0.14, 0.92, 0.28]].forEach(([dx, dy, dz]) => {
      const dot = new THREE.Mesh(new THREE.SphereGeometry(0.085, 10, 8), dotMat);
      dot.position.set(dx, dy, dz);
      grp.add(dot);
    });
  } else {
    // 默认 prop_crate 精致包边礼盒/木箱
    const box = new THREE.Mesh(new THREE.BoxGeometry(1.08, 1.08, 1.08), mkMat(baseColor, 0.44));
    box.position.y = 0.54;
    const bandMat = mkMat('#fff6e5', 0.4);
    const b1 = new THREE.Mesh(new THREE.BoxGeometry(1.12, 0.16, 1.12), bandMat);
    b1.position.y = 0.54;
    const b2 = new THREE.Mesh(new THREE.BoxGeometry(0.2, 1.12, 1.12), bandMat);
    b2.position.y = 0.54;
    grp.add(box, b1, b2);
  }

  grp.traverse((ch) => {
    if (ch.isMesh) {
      ch.castShadow = true;
      ch.receiveShadow = true;
    }
  });
  return grp;
}

function buildHunterRing3D() {
  const ring = new THREE.Mesh(
    new THREE.TorusGeometry(0.66, 0.055, 10, 28),
    new THREE.MeshBasicMaterial({ color: '#e04f3e' })
  );
  ring.rotation.x = Math.PI / 2;
  ring.position.y = 0.07;
  return ring;
}

// ============================================================================
// 共享 3D 场景对象网格工厂（供游玩引擎与编辑器复用）
// ============================================================================
const gltfLoader = new GLTFLoader();

function buildDecorLandmark3D(decorType, baseColor = '#ec5b86') {
  const grp = new THREE.Group();
  const mkMat = (col, rough = 0.42, metal = 0.08, em = '#000000', emI = 0) =>
    new THREE.MeshStandardMaterial({ color: col, roughness: rough, metalness: metal, emissive: em, emissiveIntensity: emI });

  if (decorType === 'decor_umbrella') {
    const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.07, 2.5, 12), mkMat('#ffffff', 0.35));
    pole.position.y = 1.25;
    const canopy = new THREE.Mesh(new THREE.ConeGeometry(1.7, 0.72, 12), mkMat(baseColor, 0.45));
    canopy.position.y = 2.65;
    const topBtn = new THREE.Mesh(new THREE.SphereGeometry(0.12, 10, 8), mkMat('#fff6e5', 0.3));
    topBtn.position.y = 3.04;
    const rim = new THREE.Mesh(new THREE.TorusGeometry(1.66, 0.06, 8, 24), mkMat('#ffffff', 0.4));
    rim.rotation.x = Math.PI / 2;
    rim.position.y = 2.3;
    grp.add(pole, canopy, topBtn, rim);
  } else if (decorType === 'decor_lollipop') {
    const stick = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 2.8, 12), mkMat('#ffffff', 0.3));
    stick.position.y = 1.4;
    const candy = new THREE.Mesh(new THREE.CylinderGeometry(0.92, 0.92, 0.28, 24), mkMat(baseColor, 0.28));
    candy.rotation.x = Math.PI / 2;
    candy.position.y = 3.35;
    const swirl = new THREE.Mesh(new THREE.TorusGeometry(0.54, 0.11, 10, 24), mkMat('#ffffff', 0.25));
    swirl.position.set(0, 3.35, 0.13);
    const swirl2 = swirl.clone();
    swirl2.position.z = -0.13;
    grp.add(stick, candy, swirl, swirl2);
  } else if (decorType === 'decor_donut') {
    const dough = new THREE.Mesh(new THREE.TorusGeometry(1.45, 0.52, 16, 28), mkMat('#e6a96b', 0.55));
    dough.position.y = 1.95;
    const icing = new THREE.Mesh(new THREE.TorusGeometry(1.45, 0.48, 14, 28, Math.PI * 1.4), mkMat(baseColor, 0.3));
    icing.position.set(0, 2.02, 0.06);
    icing.rotation.z = -0.2;
    const pedL = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.36, 0.7, 12), mkMat('#ffffff', 0.4));
    pedL.position.set(-0.9, 0.35, 0);
    const pedR = pedL.clone();
    pedR.position.x = 0.9;
    grp.add(dough, icing, pedL, pedR);
  } else if (decorType === 'decor_giant_mushroom') {
    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.45, 0.65, 2.4, 16), mkMat('#fff5e6', 0.5));
    stem.position.y = 1.2;
    const cap = new THREE.Mesh(new THREE.SphereGeometry(1.75, 22, 16, 0, Math.PI * 2, 0, Math.PI * 0.52), mkMat(baseColor, 0.32, 0.05, baseColor, 0.18));
    cap.position.y = 2.25;
    const glowRim = new THREE.Mesh(new THREE.TorusGeometry(1.5, 0.08, 8, 24), mkMat('#fff7c2', 0.2, 0, '#ffe885', 0.5));
    glowRim.rotation.x = Math.PI / 2;
    glowRim.position.y = 2.28;
    grp.add(stem, cap, glowRim);
    const dotMat = mkMat('#ffffff', 0.3);
    [[0.75, 3.3, 0.55], [-0.8, 3.2, -0.45], [0.1, 3.85, -0.35], [-0.4, 3.05, 0.95], [0.95, 2.95, -0.6]].forEach(([dx, dy, dz]) => {
      const dot = new THREE.Mesh(new THREE.SphereGeometry(0.22, 10, 8), dotMat);
      dot.position.set(dx, dy, dz);
      grp.add(dot);
    });
  } else if (decorType === 'decor_holo') {
    const ring1 = new THREE.Mesh(new THREE.TorusGeometry(1.25, 0.07, 10, 32), mkMat(baseColor, 0.18, 0.3, baseColor, 0.7));
    const ring2 = new THREE.Mesh(new THREE.TorusGeometry(0.85, 0.055, 10, 28), mkMat('#ffffff', 0.18, 0.3, baseColor, 0.55));
    ring2.rotation.x = Math.PI / 3;
    ring2.rotation.y = Math.PI / 4;
    const core = new THREE.Mesh(new THREE.OctahedronGeometry(0.45, 0), mkMat('#e0f2fe', 0.15, 0.4, baseColor, 0.65));
    grp.add(ring1, ring2, core);
  } else {
    // decor_arch 精美双柱彩拱门
    const pL = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.38, 3.8, 14), mkMat('#ffffff', 0.4));
    pL.position.set(-2.6, 1.9, 0);
    const pR = pL.clone();
    pR.position.x = 2.6;
    const arch = new THREE.Mesh(new THREE.TorusGeometry(2.6, 0.32, 12, 24, Math.PI), mkMat(baseColor, 0.35));
    arch.position.set(0, 3.8, 0);
    grp.add(pL, pR, arch);
  }

  grp.traverse((ch) => {
    if (ch.isMesh) {
      ch.castShadow = true;
      ch.receiveShadow = true;
    }
  });
  return grp;
}

export function createSceneObject3D(def, onModelLoaded) {
  const type = def.type || 'box';
  const color = def.color || '#1873d3';
  const pos = Array.isArray(def.position) ? def.position : [0, 0, 0];
  const rot = Array.isArray(def.rotation) ? def.rotation : [0, 0, 0];
  const scl = Array.isArray(def.scale) ? def.scale : [1, 1, 1];

  let obj;
  if (type.startsWith('prop_')) {
    obj = buildPropDisguise3D(type, color);
  } else if (type.startsWith('decor_')) {
    obj = buildDecorLandmark3D(type, color);
  } else if (type === 'sphere') {
    obj = new THREE.Mesh(
      new THREE.SphereGeometry(0.5, 24, 18),
      new THREE.MeshStandardMaterial({ color, roughness: 0.35, metalness: 0.1 })
    );
  } else if (type === 'cylinder') {
    obj = new THREE.Mesh(
      new THREE.CylinderGeometry(0.5, 0.5, 1, 20),
      new THREE.MeshStandardMaterial({ color, roughness: 0.4, metalness: 0.1 })
    );
  } else if (type === 'coin') {
    obj = new THREE.Mesh(
      new THREE.OctahedronGeometry(0.55, 0),
      new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: 0.25, metalness: 0.55, roughness: 0.2 })
    );
  } else if (type === 'hazard') {
    obj = new THREE.Mesh(
      new THREE.BoxGeometry(1, 1, 1),
      new THREE.MeshStandardMaterial({ color, emissive: '#a81810', emissiveIntensity: 0.4, roughness: 0.3 })
    );
  } else if (type === 'spinner') {
    const grp = new THREE.Group();
    const hub = new THREE.Mesh(
      new THREE.CylinderGeometry(0.1, 0.14, 2.2, 14),
      new THREE.MeshStandardMaterial({ color: '#25303b', metalness: 0.35, roughness: 0.3 })
    );
    const bar = new THREE.Mesh(
      new THREE.CapsuleGeometry(0.5, 1.0, 6, 12),
      new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: 0.22, roughness: 0.28 })
    );
    bar.rotation.z = Math.PI / 2;
    bar.scale.set(1, 0.6, 1);
    grp.add(hub, bar);
    obj = grp;
  } else if (type === 'bumper') {
    const grp = new THREE.Group();
    const body = new THREE.Mesh(
      new THREE.CylinderGeometry(0.48, 0.52, 1.0, 20),
      new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: 0.2, roughness: 0.25 })
    );
    const ring = new THREE.Mesh(
      new THREE.TorusGeometry(0.52, 0.08, 8, 22),
      new THREE.MeshStandardMaterial({ color: '#ffffff', emissive: '#ffffff', emissiveIntensity: 0.25 })
    );
    ring.rotation.x = Math.PI / 2;
    ring.position.y = 0.22;
    grp.add(body, ring);
    obj = grp;
  } else if (type === 'boost') {
    obj = new THREE.Mesh(
      new THREE.BoxGeometry(1, 1, 1),
      new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: 0.55, roughness: 0.2 })
    );
  } else if (type === 'goal') {
    const grp = new THREE.Group();
    const ring = new THREE.Mesh(
      new THREE.TorusGeometry(0.42, 0.1, 12, 24),
      new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: 0.4, metalness: 0.45, roughness: 0.2 })
    );
    const core = new THREE.Mesh(
      new THREE.CircleGeometry(0.36, 20),
      new THREE.MeshBasicMaterial({ color: '#ffffff', transparent: true, opacity: 0.45, side: THREE.DoubleSide })
    );
    grp.add(ring, core);
    obj = grp;
  } else if (type === 'tree') {
    const grp = new THREE.Group();
    const trunk = new THREE.Mesh(
      new THREE.CylinderGeometry(0.28, 0.38, 2.0, 10),
      new THREE.MeshStandardMaterial({ color: '#7a5230', roughness: 0.8 })
    );
    trunk.position.y = 1.0;
    trunk.castShadow = true;
    const crown1 = new THREE.Mesh(
      new THREE.ConeGeometry(1.5, 2.2, 10),
      new THREE.MeshStandardMaterial({ color, roughness: 0.7 })
    );
    crown1.position.y = 2.6;
    crown1.castShadow = true;
    const crown2 = new THREE.Mesh(
      new THREE.ConeGeometry(1.1, 1.8, 10),
      new THREE.MeshStandardMaterial({ color, roughness: 0.7 })
    );
    crown2.position.y = 3.8;
    crown2.castShadow = true;
    grp.add(trunk, crown1, crown2);
    obj = grp;
  } else if (type === 'npc') {
    const grp = buildZenAvatar3D({
      headColor: '#f5cfa0',
      torsoColor: color,
      armColor: color,
      legColor: '#25303b',
      visorColor: '#ffffff',
      accessory: 'halo',
    });
    obj = grp;
  } else if (type === 'light') {
    const grp = new THREE.Group();
    const bulb = new THREE.Mesh(
      new THREE.SphereGeometry(0.35, 14, 14),
      new THREE.MeshBasicMaterial({ color })
    );
    const pt = new THREE.PointLight(color, Number(def.props?.intensity ?? 2.2), Number(def.props?.distance ?? 24));
    grp.add(bulb, pt);
    obj = grp;
  } else if (type === 'model_glb' && def.props?.modelUrl) {
    const grp = new THREE.Group();
    const placeholder = new THREE.Mesh(
      new THREE.BoxGeometry(1, 1, 1),
      new THREE.MeshStandardMaterial({ color, wireframe: true })
    );
    grp.add(placeholder);
    gltfLoader.load(
      def.props.modelUrl,
      (gltf) => {
        grp.remove(placeholder);
        const mRoot = gltf.scene;
        mRoot.traverse((n) => {
          if (n.isMesh) {
            n.castShadow = true;
            n.receiveShadow = true;
          }
        });
        grp.add(mRoot);
        if (onModelLoaded) onModelLoaded(grp);
      },
      undefined,
      () => {}
    );
    obj = grp;
  } else {
    const emissive = type === 'bounce' ? '#0d5e3a' : (type === 'checkpoint' ? '#0a4a3c' : '#000000');
    obj = new THREE.Mesh(
      new THREE.BoxGeometry(1, 1, 1),
      new THREE.MeshStandardMaterial({
        color,
        emissive,
        emissiveIntensity: emissive === '#000000' ? 0 : 0.2,
        roughness: 0.48,
        metalness: 0.08,
      })
    );
  }

  obj.traverse((child) => {
    if (child.isMesh) {
      child.castShadow = true;
      child.receiveShadow = true;
      child.userData.objectId = def.id;
    }
  });
  obj.userData.objectId = def.id;
  obj.userData.def = def;
  obj.position.set(Number(pos[0]) || 0, Number(pos[1]) || 0, Number(pos[2]) || 0);
  obj.rotation.set(Number(rot[0]) || 0, Number(rot[1]) || 0, Number(rot[2]) || 0);
  if (type !== 'npc') {
    obj.scale.set(Number(scl[0]) || 1, Number(scl[1]) || 1, Number(scl[2]) || 1);
  } else {
    const s = Number(scl[0]) || 1;
    obj.scale.set(s, s, s);
  }
  return obj;
}

// ============================================================================
// 统一运行态引擎（支持 3D Three.js 与 2D Canvas 物理）
// ============================================================================
export class ZenRuntime {
  constructor(container, config, callbacks = {}) {
    this.container = container;
    this.config = config;
    this.sceneData = JSON.parse(JSON.stringify(config.scene || {}));
    this.callbacks = callbacks;
    this.audio = new ZenAudio();
    this.db = new ZenDBClient(config.slug || '', config.csrf || '');
    this.scriptHandlers = parseZenScript(this.sceneData.script || '');

    this.keys = new Set();
    this.virtualKeys = new Set();
    this.joy = { x: 0, y: 0 };
    this.coyoteTimer = 0;
    this.jumpBuffer = 0;
    this.rollTimer = 0;
    this.rollCooldown = 0;
    this.rollBoost = Number(this.sceneData.avatar?.rollBoost ?? 16.0);
    this.movementLocked = !!config.lockStart;
    this.knockVel = { x: 0, z: 0 };
    this.score = 0;
    this.coins = 0;
    this.elapsed = 0;
    this.won = false;
    this.destroyed = false;
    this.rafId = 0;
    this.lastTs = 0;
    this.localAnim = 'idle';
    this.spectateKey = null;
    this.propRole = 'hider';
    this.propDisguise = '';
    this.propLocked = false;
    this.propCaught = false;
    this.speedScale = 1.0;
    this.attackRings3D = [];
    this.remotePeers3D = new Map();
    this.remotePeers2D = new Map();

    this.mode = (this.sceneData.mode === '2d' || config.engineMode === '2d') ? '2d' : '3d';
    this.cameraMode = (this.sceneData.camera && this.sceneData.camera.mode) || (this.mode === '2d' ? 'side_2d' : 'third_person');

    this._onKeyDown = (e) => this._handleKey(e, true);
    this._onKeyUp = (e) => this._handleKey(e, false);
    window.addEventListener('keydown', this._onKeyDown);
    window.addEventListener('keyup', this._onKeyUp);

    if (this.mode === '3d') {
      this._init3D();
    } else {
      this._init2D();
    }

    this._emitEvent('start');
    this.lastTs = performance.now();
    this._loop(this.lastTs);
  }

  _log(msg) {
    if (this.callbacks.onLog) this.callbacks.onLog(msg);
  }

  _toast(msg) {
    if (window.ZenGamesUI && window.ZenGamesUI.toast) {
      window.ZenGamesUI.toast(msg);
    }
    this._log('[提示] ' + msg);
  }

  _dialog(msg) {
    this.releasePointerLock();
    if (this.callbacks.onDialog) this.callbacks.onDialog(msg);
    else this._toast(msg);
  }

  releasePointerLock() {
    if (this.renderer && document.pointerLockElement === this.renderer.domElement) {
      try {
        document.exitPointerLock?.();
      } catch (_) {}
    }
  }

  _handleKey(e, down) {
    if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT')) {
      return;
    }
    const k = e.code;
    if (['Space', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(k)) {
      e.preventDefault();
    }
    if (down) {
      this.keys.add(k);
      if (k === 'Space') this.jumpBuffer = 0.14;
      if (k === 'ShiftLeft' || k === 'ShiftRight' || k === 'KeyK') this.triggerRoll();
      if (k === 'KeyV' && this.mode === '3d' && this.sceneData.camera?.allowSwitch !== false) {
        this.cycleCameraMode();
      }
    } else {
      this.keys.delete(k);
    }
  }

  setMovementLocked(locked) {
    this.movementLocked = !!locked;
    if (locked && this.playerVel) {
      this.playerVel.x = 0;
      this.playerVel.z = 0;
    }
  }

  setSpectateTarget(playerKey) {
    this.spectateKey = playerKey || null;
    if (this.avatar3D && this.avatar3D.userData.parts) {
      this.avatar3D.userData.parts.headGroup.visible = (!!this.spectateKey || this.cameraMode !== 'first_person');
    }
  }

  setPropRole(role) {
    this.propRole = role === 'seeker' ? 'seeker' : 'hider';
    if (this.propRole === 'seeker') {
      this.setDisguise('');
      this.propLocked = false;
    }
    if (this.localHunterRing3D) {
      this.localHunterRing3D.visible = (this.propRole === 'seeker' && !this.propCaught);
    }
  }

  setSpeedScale(mult) {
    this.speedScale = Math.max(0.2, Math.min(2.0, Number(mult) || 1.0));
  }

  setDisguise(propType) {
    const clean = PROP_HUNT_TYPES.includes(propType) ? propType : '';
    if (this.propDisguise === clean) return clean;
    this.propDisguise = clean;
    if (this.localDisguiseGroup3D) {
      this.localDisguiseGroup3D.clear();
      if (clean) {
        const pal = this.sceneData.propPalette || {};
        const mesh = buildPropDisguise3D(clean, pal[clean] || '#e67e22');
        this.localDisguiseGroup3D.add(mesh);
      }
    }
    this._syncLocalAvatarVisibility();
    if (clean) this.audio.play('bounce');
    return clean;
  }

  morphNearestOrNextProp() {
    if (this.propRole !== 'hider' || this.propCaught) return { propType: '', copied: false };
    let bestType = '';
    let bestDist = 3.8;
    if (this.mode === '3d' && this.runtimeItems3D) {
      for (const it of this.runtimeItems3D) {
        const t = it.def?.type || '';
        if (!t.startsWith('prop_')) continue;
        const d = Math.hypot(this.playerPos.x - it.mesh.position.x, this.playerPos.z - it.mesh.position.z);
        const dy = Math.abs(this.playerPos.y - it.mesh.position.y);
        if (dy < 1.6 && d < bestDist && t !== this.propDisguise) {
          bestDist = d;
          bestType = t;
        }
      }
    }
    if (bestType) {
      this.setDisguise(bestType);
      return { propType: bestType, copied: true };
    }
    const curIdx = PROP_HUNT_TYPES.indexOf(this.propDisguise);
    const nextType = PROP_HUNT_TYPES[(curIdx + 1) % PROP_HUNT_TYPES.length];
    this.setDisguise(nextType);
    return { propType: nextType, copied: false };
  }

  togglePropLock(forceVal) {
    if (this.propRole !== 'hider' || this.propCaught) {
      this.propLocked = false;
      return false;
    }
    const next = typeof forceVal === 'boolean' ? forceVal : !this.propLocked;
    this.propLocked = next;
    if (next) {
      const snap = Math.PI / 4;
      this.playerYaw = Math.round(this.playerYaw / snap) * snap;
      if (this.playerVel) {
        this.playerVel.x = 0;
        this.playerVel.z = 0;
      }
    }
    return this.propLocked;
  }

  setPropCaught(caught) {
    this.propCaught = !!caught;
    if (this.propCaught) {
      this.propLocked = false;
    }
    this._syncLocalAvatarVisibility();
  }

  _syncLocalAvatarVisibility() {
    if (!this.avatar3D) return;
    const disguised = !!(this.propDisguise && this.propRole === 'hider');
    this.avatar3D.visible = !this.propCaught && !disguised;
    if (this.localDisguiseGroup3D) {
      this.localDisguiseGroup3D.visible = !this.propCaught && disguised;
    }
    if (this.localHunterRing3D) {
      this.localHunterRing3D.visible = !this.propCaught && this.propRole === 'seeker';
    }
  }

  spawnAttackRing(x, y, z, color = '#e04f3e') {
    if (this.mode !== '3d' || !this.scene) return;
    const mesh = new THREE.Mesh(
      new THREE.RingGeometry(0.45, 0.72, 28),
      new THREE.MeshBasicMaterial({ color, transparent: true, opacity: 0.85, side: THREE.DoubleSide })
    );
    mesh.rotation.x = -Math.PI / 2;
    mesh.position.set(x, y + 0.18, z);
    this.scene.add(mesh);
    this.attackRings3D.push({ mesh, age: 0, dur: 0.34 });
  }

  syncWorldClock(sec) {
    if (typeof sec !== 'number' || !Number.isFinite(sec)) return;
    if (sec <= 0.001) {
      this.elapsed = 0;
    } else if (Math.abs(this.elapsed - sec) > 0.16) {
      this.elapsed = sec;
    } else {
      this.elapsed += (sec - this.elapsed) * 0.35;
    }
  }

  setSpawnOffset(x, y, z) {
    if (this.mode === '3d' && this.initialSpawnPos) {
      this.initialSpawnPos.set(x, y, z);
      this.respawnPos.set(x, y, z);
      this.playerPos.set(x, y, z);
      this.playerVel.set(0, 0, 0);
      if (this.avatar3D) this.avatar3D.position.copy(this.playerPos);
    }
  }

  triggerRoll() {
    if (this.movementLocked || this.rollCooldown > 0) return false;
    this.rollTimer = 0.85;
    this.rollCooldown = 3.0;
    this.audio.play('roll');
    return true;
  }

  setVirtualKey(name, pressed) {
    if (pressed) {
      this.virtualKeys.add(name);
      if (name === 'jump') this.jumpBuffer = 0.14;
      if (name === 'roll') this.triggerRoll();
    } else {
      this.virtualKeys.delete(name);
    }
  }

  setJoystick(x, y) {
    this.joy.x = Math.max(-1, Math.min(1, Number(x) || 0));
    this.joy.y = Math.max(-1, Math.min(1, Number(y) || 0));
  }

  _isPressed(dir) {
    if (dir === 'up') return this.keys.has('KeyW') || this.keys.has('ArrowUp') || this.virtualKeys.has('up');
    if (dir === 'down') return this.keys.has('KeyS') || this.keys.has('ArrowDown') || this.virtualKeys.has('down');
    if (dir === 'left') return this.keys.has('KeyA') || this.keys.has('ArrowLeft') || this.virtualKeys.has('left');
    if (dir === 'right') return this.keys.has('KeyD') || this.keys.has('ArrowRight') || this.virtualKeys.has('right');
    if (dir === 'jump') return this.keys.has('Space') || this.virtualKeys.has('jump');
    return false;
  }

  setMuted(muted) {
    this.audio.muted = !!muted;
  }

  cycleCameraMode() {
    if (this.mode !== '3d') return this.cameraMode;
    const order = ['third_person', 'first_person', 'top_down'];
    const idx = order.indexOf(this.cameraMode);
    this.cameraMode = order[(idx + 1) % order.length];
    if (this.avatar3D && this.avatar3D.userData.parts) {
      this.avatar3D.userData.parts.headGroup.visible = (this.cameraMode !== 'first_person');
    }
    if (this.callbacks.onCameraChange) this.callbacks.onCameraChange(this.cameraMode);
    this._toast('视角已切换：' + ({ third_person: '第三人称', first_person: '第一人称', top_down: '俯视视角', fixed: '固定机位' }[this.cameraMode] || this.cameraMode));
    return this.cameraMode;
  }

  reset() {
    this.score = 0;
    this.coins = 0;
    this.elapsed = 0;
    this.won = false;
    if (this.mode === '3d') {
      this.respawnPos.copy(this.initialSpawnPos);
      this.playerPos.copy(this.initialSpawnPos);
      this.playerVel.set(0, 0, 0);
      this.runtimeItems3D.forEach((it) => {
        if (it.def.type === 'coin') {
          it.collected = false;
          it.mesh.visible = true;
        }
      });
    } else {
      this.p2d.x = this.spawn2d.x;
      this.p2d.y = this.spawn2d.y;
      this.p2d.vx = 0;
      this.p2d.vy = 0;
      this.respawn2d = { x: this.spawn2d.x, y: this.spawn2d.y };
      this.items2d.forEach((it) => {
        if (it.type === 'coin') it.collected = false;
      });
    }
    this._emitHud();
    this._toast('已重置本局');
  }

  _emitHud() {
    if (this.callbacks.onHud) {
      this.callbacks.onHud({
        score: Math.round(this.score),
        coins: this.coins,
        elapsed: this.elapsed,
        cameraMode: this.cameraMode,
        rollCooldown: this.rollCooldown,
        rollActive: this.rollTimer > 0,
      });
    }
  }

  _emitEvent(eventName) {
    // 1. 触发可视化规则
    const triggers = Array.isArray(this.sceneData.triggers) ? this.sceneData.triggers : [];
    const mapKey = { start: 'onStart', collect: 'onCollect', checkpoint: 'onCheckpoint', goal: 'onGoal', hazard: 'onHazard' }[eventName];
    triggers.forEach((tr) => {
      if (tr.event !== mapKey) return;
      if (tr.action === 'toast' && tr.value) this._toast(String(tr.value));
      else if (tr.action === 'dialog' && tr.value) this._dialog(String(tr.value));
      else if (tr.action === 'sound') this.audio.play(String(tr.value || 'coin'));
      else if (tr.action === 'addScore') this.score += Number(tr.value) || 0;
      else if (tr.action === 'submitLeaderboard') this._submitBoard(String(tr.value || 'main'));
      else if (tr.action === 'saveData') this.db.set('player', String(tr.value || 'progress'), { score: this.score, at: Date.now() }).catch(() => {});
    });

    // 2. 触发 ZenScript 语句
    const calls = this.scriptHandlers[eventName] || [];
    calls.forEach((c) => {
      if (c.ns === 'ui') {
        if (c.fn === 'toast') this._toast(c.args[0] ?? '');
        else if (c.fn === 'dialog') this._dialog(c.args[0] ?? '');
        else if (c.fn === 'addScore') this.score += Number(c.args[0]) || 0;
      } else if (c.ns === 'audio' && c.fn === 'play') {
        this.audio.play(String(c.args[0] || 'coin'));
      } else if (c.ns === 'leaderboard' && c.fn === 'submit') {
        this._submitBoard(String(c.args[0] || 'main'));
      } else if (c.ns === 'db' && c.fn === 'set') {
        const scope = String(c.args[0] || 'player');
        const key = String(c.args[1] || 'state');
        const val = c.args[2] !== undefined ? c.args[2] : true;
        this.db.set(scope === 'global' ? 'player' : scope, key, val).catch(() => {});
      } else if (c.ns === 'player') {
        if (c.fn === 'setSpeed') this.moveSpeed = Math.max(1, Number(c.args[0]) || this.moveSpeed);
        if (c.fn === 'setJump') this.jumpForce = Math.max(0, Number(c.args[0]) || this.jumpForce);
        if (c.fn === 'setCamera' && c.args[0]) this.cameraMode = String(c.args[0]);
      }
    });
  }

  _submitBoard(board) {
    if (!this.config.slug) return;
    this.db.submitLeaderboard(board, Math.round(this.score), { coins: this.coins, time: Number(this.elapsed.toFixed(1)) })
      .then((r) => {
        if (r && r.ok) {
          this._log(`[ZenDB] 排行榜 ${board} 已记录分数：${Math.round(this.score)}`);
          if (this.callbacks.onLeaderboardUpdated) this.callbacks.onLeaderboardUpdated();
        }
      })
      .catch(() => {});
  }

  // -------------------- 3D Three.js 运行态 --------------------
  _init3D() {
    this.container.innerHTML = '';
    const w = this.container.clientWidth || 800;
    const h = this.container.clientHeight || 450;

    const world = this.sceneData.world || {};
    this.scene = new THREE.Scene();
    const skyColor = world.skyColor || '#cfe6ff';
    this.scene.background = new THREE.Color(skyColor);
    const fogDensity = Number(world.fogDensity ?? 0.006);
    if (fogDensity > 0) {
      this.scene.fog = new THREE.FogExp2(world.fogColor || skyColor, fogDensity);
    }

    this.camera = new THREE.PerspectiveCamera(Number(this.sceneData.camera?.fov ?? 60), w / h, 0.1, 400);
    this.renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
    this.renderer.setSize(w, h);
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    this.container.appendChild(this.renderer.domElement);

    const hemi = new THREE.HemisphereLight(world.ambientColor || '#e8f3ff', '#7c93ad', Number(world.ambientIntensity ?? 0.85));
    this.scene.add(hemi);
    const sun = new THREE.DirectionalLight(world.sunColor || '#ffffff', Number(world.sunIntensity ?? 1.1));
    sun.position.set(24, 38, 22);
    sun.castShadow = true;
    sun.shadow.mapSize.set(1024, 1024);
    sun.shadow.camera.near = 2;
    sun.shadow.camera.far = 140;
    const d = 48;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    this.scene.add(sun);

    this.gravity = Number(world.gravity ?? -24);
    this.fallResetY = Number(world.fallResetY ?? -14);
    const avCfg = this.sceneData.avatar || {};
    this.moveSpeed = Number(avCfg.speed ?? 8.2);
    this.jumpForce = Number(avCfg.jumpForce ?? 11.0);
    const avColors = (avCfg.usePlayerAvatar !== false && this.config.playerAvatar)
      ? this.config.playerAvatar
      : (avCfg.defaultColors || {});
    this.avatar3D = buildZenAvatar3D(avColors);
    const avScale = Number(avCfg.scale ?? 1.0);
    this.avatar3D.scale.setScalar(avScale);
    this.scene.add(this.avatar3D);
    this.localDisguiseGroup3D = new THREE.Group();
    this.localDisguiseGroup3D.visible = false;
    this.scene.add(this.localDisguiseGroup3D);
    this.localHunterRing3D = buildHunterRing3D();
    this.localHunterRing3D.visible = false;
    this.scene.add(this.localHunterRing3D);
    if (this.cameraMode === 'first_person' && this.avatar3D.userData.parts) {
      this.avatar3D.userData.parts.headGroup.visible = false;
    }

    this.runtimeItems3D = [];
    this.initialSpawnPos = new THREE.Vector3(0, 2.2, 0);
    const objects = Array.isArray(this.sceneData.objects) ? this.sceneData.objects : [];
    objects.forEach((def) => {
      const mesh = createSceneObject3D(def);
      this.scene.add(mesh);
      const basePos = mesh.position.clone();
      const item = {
        def,
        mesh,
        basePos,
        prevPos: basePos.clone(),
        collected: false,
        npcCooldown: 0,
      };
      this.runtimeItems3D.push(item);
      if (def.type === 'spawn') {
        const sy = Number((def.scale && def.scale[1]) || 1);
        this.initialSpawnPos.set(basePos.x, basePos.y + sy * 0.5 + 0.3, basePos.z);
      }
    });

    this.respawnPos = this.initialSpawnPos.clone();
    this.playerPos = this.initialSpawnPos.clone();
    this.playerVel = new THREE.Vector3();
    this.playerYaw = 0;
    this.camYaw = 0;
    this.camPitch = 0.32;
    this.camDistance = Number(this.sceneData.camera?.distance ?? 9.5);
    this.grounded = false;
    this.walkPhase = 0;
    this.avatar3D.position.copy(this.playerPos);

    // 桌面端点击画布直接 Pointer Lock 捕获鼠标自由转视角（ESC 释放）+ 滚轮缩放；移动端保持多点触控拖转
    this.camPtrId = null;
    this.lastPtr = { x: 0, y: 0 };
    const dom = this.renderer.domElement;
    dom.style.cursor = 'crosshair';
    dom.addEventListener('contextmenu', (e) => e.preventDefault());

    dom.addEventListener('pointerdown', (e) => {
      if (e.pointerType === 'mouse' && e.button === 0) {
        if (document.pointerLockElement === dom) {
          this.callbacks.onPrimaryAction?.();
          return;
        }
        if (typeof dom.requestPointerLock === 'function') {
          try {
            const p = dom.requestPointerLock();
            if (p && typeof p.catch === 'function') p.catch(() => {});
          } catch (_) {}
        }
      }
      if (document.pointerLockElement === dom) return;
      if (this.camPtrId !== null) return;
      this.camPtrId = e.pointerId;
      this.lastPtr = { x: e.clientX, y: e.clientY };
    });

    this._onLockedMouseMove = (e) => {
      if (document.pointerLockElement !== dom) return;
      const mx = e.movementX || 0;
      const my = e.movementY || 0;
      // 过滤偶发单帧极大跳变（部分触控板/浏览器在锁定瞬间会报异常值）
      if (Math.abs(mx) > 260 || Math.abs(my) > 260) return;
      this.camYaw -= mx * 0.0032;
      this.camPitch = Math.max(-0.22, Math.min(1.25, this.camPitch + my * 0.0026));
    };

    this._onPtrMove = (e) => {
      if (document.pointerLockElement === dom) return;
      if (e.pointerId !== this.camPtrId) return;
      const dx = e.clientX - this.lastPtr.x;
      const dy = e.clientY - this.lastPtr.y;
      this.lastPtr = { x: e.clientX, y: e.clientY };
      this.camYaw -= dx * 0.0078;
      this.camPitch = Math.max(-0.22, Math.min(1.25, this.camPitch + dy * 0.0052));
    };

    this._onPtrUp = (e) => {
      if (e.pointerId === this.camPtrId) this.camPtrId = null;
    };

    this._onWheel = (e) => {
      if (this.cameraMode !== 'third_person') return;
      e.preventDefault();
      this.camDistance = Math.max(4.5, Math.min(18, this.camDistance + Math.sign(e.deltaY) * 0.8));
    };

    document.addEventListener('mousemove', this._onLockedMouseMove);
    window.addEventListener('pointermove', this._onPtrMove);
    window.addEventListener('pointerup', this._onPtrUp);
    window.addEventListener('pointercancel', this._onPtrUp);
    dom.addEventListener('wheel', this._onWheel, { passive: false });

    this._resizeObserver = new ResizeObserver(() => {
      if (this.destroyed || !this.renderer) return;
      const nw = this.container.clientWidth || 800;
      const nh = this.container.clientHeight || 450;
      this.camera.aspect = nw / nh;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(nw, nh);
    });
    this._resizeObserver.observe(this.container);
  }

  _step3D(dt) {
    // 1. 移动平台与收集物动画
    for (const it of this.runtimeItems3D) {
      it.prevPos.copy(it.mesh.position);
      if (it.def.type === 'moving') {
        const axis = it.def.props?.axis || 'x';
        const range = Number(it.def.props?.range ?? 4);
        const speed = Number(it.def.props?.speed ?? 1.5);
        const offset = Math.sin(this.elapsed * speed) * range;
        it.mesh.position.copy(it.basePos);
        if (axis === 'y') it.mesh.position.y += offset;
        else if (axis === 'z') it.mesh.position.z += offset;
        else it.mesh.position.x += offset;
      } else if (it.def.type === 'coin' && !it.collected) {
        it.mesh.rotation.y += dt * 2.4;
        it.mesh.position.y = it.basePos.y + Math.sin(this.elapsed * 3.2) * 0.16;
      } else if (it.def.type === 'goal') {
        it.mesh.rotation.y += dt * 1.1;
      } else if (it.def.type === 'decor_holo') {
        it.mesh.rotation.y += dt * 0.9;
        it.mesh.position.y = it.basePos.y + Math.sin(this.elapsed * 2.1) * 0.18;
      } else if (it.def.type === 'spinner') {
        it.mesh.rotation.y += dt * Number(it.def.props?.speed ?? 1.8);
      }
      if (it.npcCooldown > 0) it.npcCooldown -= dt;
    }

    if (this.rollTimer > 0) this.rollTimer = Math.max(0, this.rollTimer - dt);
    if (this.rollCooldown > 0) this.rollCooldown = Math.max(0, this.rollCooldown - dt);

    // 2. 玩家移动输入（融合键盘 + 360° 模拟摇杆 + 翻滚冲刺 + 躲猫猫原位锁定）
    const lockMove = this.movementLocked || this.propLocked || this.propCaught;
    let ix = lockMove ? 0 : this.joy.x;
    let iz = lockMove ? 0 : this.joy.y;
    if (!lockMove) {
      if (this._isPressed('up')) iz -= 1;
      if (this._isPressed('down')) iz += 1;
      if (this._isPressed('left')) ix -= 1;
      if (this._isPressed('right')) ix += 1;
    }

    let moving = false;
    const isRolling = this.rollTimer > 0 && !lockMove;
    const mag = Math.hypot(ix, iz);
    const spdScale = this.speedScale || 1.0;
    if (mag > 0.08) {
      const clampedMag = Math.min(1, mag);
      ix /= mag;
      iz /= mag;
      const sin = Math.sin(this.camYaw);
      const cos = Math.cos(this.camYaw);
      const wx = ix * cos + iz * sin;
      const wz = -ix * sin + iz * cos;
      const spd = (isRolling ? this.rollBoost : (this.moveSpeed * clampedMag)) * spdScale;
      this.playerVel.x = wx * spd + this.knockVel.x;
      this.playerVel.z = wz * spd + this.knockVel.z;
      this.playerYaw = Math.atan2(-wx, -wz);
      moving = true;
    } else if (isRolling) {
      const fx = -Math.sin(this.playerYaw);
      const fz = -Math.cos(this.playerYaw);
      this.playerVel.x = fx * this.rollBoost * spdScale + this.knockVel.x;
      this.playerVel.z = fz * this.rollBoost * spdScale + this.knockVel.z;
      moving = true;
    } else {
      this.playerVel.x = this.playerVel.x * Math.max(0, 1 - dt * 12) + this.knockVel.x;
      this.playerVel.z = this.playerVel.z * Math.max(0, 1 - dt * 12) + this.knockVel.z;
    }
    this.knockVel.x *= Math.max(0, 1 - dt * 6);
    this.knockVel.z *= Math.max(0, 1 - dt * 6);

    if (this.grounded) this.coyoteTimer = 0.13;
    else this.coyoteTimer = Math.max(0, this.coyoteTimer - dt);
    if (this.jumpBuffer > 0) this.jumpBuffer = Math.max(0, this.jumpBuffer - dt);

    if (!this.movementLocked && !this.propCaught && this.coyoteTimer > 0 && (this.jumpBuffer > 0 || this._isPressed('jump'))) {
      if (this.propLocked) {
        this.propLocked = false;
        this.callbacks.onLockChanged?.(false);
      }
      this.playerVel.y = this.jumpForce;
      this.grounded = false;
      this.coyoteTimer = 0;
      this.jumpBuffer = 0;
      this.audio.play('jump');
    }

    this.playerVel.y += this.gravity * dt;
    const prevY = this.playerPos.y;
    this.playerPos.x += this.playerVel.x * dt;
    this.playerPos.z += this.playerVel.z * dt;
    this.playerPos.y += this.playerVel.y * dt;

    // 3. AABB 碰撞与互动检测
    const pHalf = 0.42;
    const pHeight = 2.1;
    this.grounded = false;

    for (const it of this.runtimeItems3D) {
      const def = it.def;
      if (def.type === 'light') continue;
      if (def.type === 'coin' && it.collected) continue;

      const s = def.scale || [1, 1, 1];
      let hx = (Number(s[0]) || 1) * 0.5;
      let hy = (Number(s[1]) || 1) * 0.5;
      let hz = (Number(s[2]) || 1) * 0.5;
      let cy = it.mesh.position.y;
      if (def.type === 'tree') {
        hx = 0.5; hy = 1.6; hz = 0.5; cy = it.mesh.position.y + 1.6;
      } else if (def.type === 'npc') {
        hx = 0.6; hy = 1.1; hz = 0.6; cy = it.mesh.position.y + 1.0;
      } else if (PROP_HUNT_SPECS[def.type]) {
        const ps = PROP_HUNT_SPECS[def.type];
        hx = ps.hx; hy = ps.hy; hz = ps.hz; cy = it.mesh.position.y + ps.hy;
      }

      const cx = it.mesh.position.x;
      const cz = it.mesh.position.z;

      const overlapX = Math.abs(this.playerPos.x - cx) < (hx + pHalf);
      const overlapZ = Math.abs(this.playerPos.z - cz) < (hz + pHalf);
      const topY = cy + hy;
      const botY = cy - hy;
      const overlapY = (this.playerPos.y < topY) && (this.playerPos.y + pHeight > botY);

      if (def.type === 'spinner') {
        // 检测玩家是否撞上旋转横杆
        const barLen = (Number(s[0]) || 10) * 0.5;
        const dy = Math.abs((this.playerPos.y + 0.7) - it.mesh.position.y);
        if (dy < 0.72) {
          const ang = it.mesh.rotation.y;
          const dx = this.playerPos.x - cx;
          const dz = this.playerPos.z - cz;
          const along = dx * Math.cos(ang) - dz * Math.sin(ang);
          const perp = dx * Math.sin(ang) + dz * Math.cos(ang);
          if (Math.abs(along) < barLen && Math.abs(perp) < 0.85) {
            const kb = Number(def.props?.knockback ?? 15);
            const sign = Number(def.props?.speed ?? 1.8) >= 0 ? 1 : -1;
            this.knockVel.x = Math.sin(ang) * kb * sign;
            this.knockVel.z = Math.cos(ang) * kb * sign;
            this.playerVel.y = Math.max(this.playerVel.y, 6.2);
            this.audio.play('hit');
          }
        }
        continue;
      }

      if (overlapX && overlapZ && overlapY) {
        if (def.type === 'boost') {
          this.knockVel.z = Math.min(this.knockVel.z, -Number(def.props?.power ?? 17));
          if (it.npcCooldown <= 0) {
            it.npcCooldown = 0.45;
            this.audio.play('boost');
          }
          continue;
        }
        if (def.type === 'bumper') {
          const dx = this.playerPos.x - cx;
          const dz = this.playerPos.z - cz;
          const len = Math.max(0.01, Math.hypot(dx, dz));
          const kb = Number(def.props?.knockback ?? 14);
          this.knockVel.x = (dx / len) * kb;
          this.knockVel.z = (dz / len) * kb;
          this.playerVel.y = Math.max(this.playerVel.y, 5.0);
          if (it.npcCooldown <= 0) {
            it.npcCooldown = 0.3;
            this.audio.play('bounce');
          }
        }
        if (def.type === 'coin') {
          it.collected = true;
          it.mesh.visible = false;
          this.coins += 1;
          this.score += Number(def.props?.points ?? 100);
          this.audio.play('coin');
          this._emitEvent('collect');
          continue;
        }
        if (def.type === 'hazard') {
          this.audio.play('hit');
          this.playerPos.copy(this.respawnPos);
          this.playerVel.set(0, 0, 0);
          this._emitEvent('hazard');
          this._toast('触碰陷阱，已回到检查点');
          continue;
        }
        if (def.type === 'goal' && !this.won) {
          this.won = true;
          this.score += Number(def.props?.bonus ?? 300);
          this.audio.play('win');
          this._emitEvent('goal');
          if (this.callbacks.onGoal) this.callbacks.onGoal();
          continue;
        }
        if (def.type === 'npc' && it.npcCooldown <= 0) {
          it.npcCooldown = 5.0;
          const msg = def.props?.dialog || `你好，我是 ${def.name || '向导'}！`;
          this._dialog(`${def.name || 'NPC'}：${msg}`);
        }
      }

      if (def.collider === false || def.type === 'coin' || def.type === 'hazard' || def.type === 'goal' || def.type === 'boost' || def.type === 'spinner') {
        continue;
      }

      if (overlapX && overlapZ && overlapY) {
        // 优先判断是否落在平台顶面（0.42 顺滑跨阶容差，支持免跳直上阶梯）
        if (prevY >= topY - 0.42 && this.playerVel.y <= 0) {
          this.playerPos.y = topY;
          this.playerVel.y = 0;
          this.grounded = true;
          // 跟随移动平台位移
          if (def.type === 'moving') {
            this.playerPos.x += (it.mesh.position.x - it.prevPos.x);
            this.playerPos.z += (it.mesh.position.z - it.prevPos.z);
          }
          if (def.type === 'bounce') {
            this.playerVel.y = Number(def.props?.power ?? 18);
            this.grounded = false;
            this.audio.play('bounce');
          } else if (def.type === 'checkpoint') {
            const newSp = new THREE.Vector3(cx, topY + 0.3, cz);
            if (this.respawnPos.distanceTo(newSp) > 0.5) {
              this.respawnPos.copy(newSp);
              this.audio.play('checkpoint');
              this._emitEvent('checkpoint');
              this._toast('已激活检查点：' + (def.name || '检查点'));
            }
          }
        } else if (prevY + pHeight <= botY + 0.25 && this.playerVel.y > 0) {
          this.playerPos.y = botY - pHeight;
          this.playerVel.y = 0;
        } else {
          // 水平推开
          const dx = this.playerPos.x - cx;
          const dz = this.playerPos.z - cz;
          const penX = (hx + pHalf) - Math.abs(dx);
          const penZ = (hz + pHalf) - Math.abs(dz);
          if (penX < penZ) {
            this.playerPos.x += dx >= 0 ? penX : -penX;
          } else {
            this.playerPos.z += dz >= 0 ? penZ : -penZ;
          }
        }
      }
    }

    // 掉落重置
    if (this.playerPos.y < this.fallResetY) {
      this.audio.play('hit');
      this.playerPos.copy(this.respawnPos);
      this.playerVel.set(0, 0, 0);
    }

    // 4. 更新统一角色姿态、伪装道具与抓捕特效环
    this.avatar3D.position.copy(this.playerPos);
    this.avatar3D.rotation.y = this.playerYaw;
    if (this.localDisguiseGroup3D) {
      this.localDisguiseGroup3D.position.copy(this.playerPos);
      this.localDisguiseGroup3D.rotation.y = this.playerYaw;
    }
    if (this.localHunterRing3D) {
      this.localHunterRing3D.position.set(this.playerPos.x, this.playerPos.y + 0.06, this.playerPos.z);
    }
    for (let ri = this.attackRings3D.length - 1; ri >= 0; ri--) {
      const r = this.attackRings3D[ri];
      r.age += dt;
      const u = Math.min(1, r.age / r.dur);
      const sc = 0.55 + u * 3.9;
      r.mesh.scale.set(sc, sc, 1);
      r.mesh.material.opacity = 0.85 * (1 - u);
      if (r.age >= r.dur) {
        this.scene.remove(r.mesh);
        r.mesh.geometry.dispose();
        r.mesh.material.dispose();
        this.attackRings3D.splice(ri, 1);
      }
    }
    this.localAnim = isRolling ? 'roll' : (!this.grounded ? 'jump' : (moving ? 'walk' : 'idle'));
    const parts = this.avatar3D.userData.parts;
    if (parts) {
      if (isRolling) {
        parts.bodyPivot.rotation.x -= dt * 16;
        parts.bodyPivot.rotation.z = 0;
        parts.legLGroup.rotation.x = 0.6;
        parts.legRGroup.rotation.x = 0.6;
        parts.armLGroup.rotation.x = -0.8;
        parts.armRGroup.rotation.x = -0.8;
      } else {
        parts.bodyPivot.rotation.x *= 0.72;
        if (moving && this.grounded) {
          this.walkPhase += dt * 11;
          const swing = Math.sin(this.walkPhase) * 0.72;
          parts.bodyPivot.rotation.z = Math.sin(this.walkPhase) * 0.1;
          parts.bodyPivot.position.y = 0.96 + Math.abs(Math.sin(this.walkPhase)) * 0.08;
          parts.legLGroup.rotation.x = swing;
          parts.legRGroup.rotation.x = -swing;
          parts.armLGroup.rotation.x = -swing * 0.85;
          parts.armRGroup.rotation.x = swing * 0.85;
        } else if (!this.grounded) {
          parts.bodyPivot.rotation.z *= 0.8;
          parts.bodyPivot.position.y = 0.96;
          parts.legLGroup.rotation.x = 0.42;
          parts.legRGroup.rotation.x = -0.3;
          parts.armLGroup.rotation.x = -0.75;
          parts.armRGroup.rotation.x = -0.75;
        } else {
          parts.bodyPivot.rotation.z *= 0.8;
          parts.bodyPivot.position.y = 0.96 + Math.sin(this.elapsed * 3.2) * 0.025;
          parts.legLGroup.rotation.x *= 0.8;
          parts.legRGroup.rotation.x *= 0.8;
          parts.armLGroup.rotation.x *= 0.8;
          parts.armRGroup.rotation.x *= 0.8;
        }
      }
    }

    // 4.5 速度外推 + 60fps 平滑插值远端联机/巅峰赛玩家角色 + 防穿模推离
    const lerpAlpha = Math.min(1, dt * 16);
    const peerArr = [];
    this.remotePeers3D.forEach((peer) => {
      peer.extrapAge = Math.min(0.22, (peer.extrapAge || 0) + dt);
      const predX = peer.targetPos.x + (peer.vx || 0) * peer.extrapAge;
      const predZ = peer.targetPos.z + (peer.vz || 0) * peer.extrapAge;
      peer.group.position.x += (predX - peer.group.position.x) * lerpAlpha;
      peer.group.position.y += (peer.targetPos.y - peer.group.position.y) * lerpAlpha;
      peer.group.position.z += (predZ - peer.group.position.z) * lerpAlpha;
      peerArr.push(peer);
      let dYaw = peer.targetYaw - peer.group.rotation.y;
      while (dYaw > Math.PI) dYaw -= Math.PI * 2;
      while (dYaw < -Math.PI) dYaw += Math.PI * 2;
      peer.group.rotation.y += dYaw * lerpAlpha;
      const pp = peer.group.userData.parts;
      if (pp) {
        if (peer.anim === 'roll') {
          pp.bodyPivot.rotation.x -= dt * 16;
          pp.bodyPivot.rotation.z = 0;
        } else {
          pp.bodyPivot.rotation.x *= 0.72;
          if (peer.anim === 'walk') {
            peer.walkPhase += dt * 11;
            const sw = Math.sin(peer.walkPhase) * 0.72;
            pp.bodyPivot.rotation.z = Math.sin(peer.walkPhase) * 0.1;
            pp.legLGroup.rotation.x = sw;
            pp.legRGroup.rotation.x = -sw;
            pp.armLGroup.rotation.x = -sw * 0.85;
            pp.armRGroup.rotation.x = sw * 0.85;
          } else if (peer.anim === 'jump') {
            pp.bodyPivot.rotation.z *= 0.8;
            pp.legLGroup.rotation.x = 0.42;
            pp.legRGroup.rotation.x = -0.3;
            pp.armLGroup.rotation.x = -0.75;
            pp.armRGroup.rotation.x = -0.75;
          } else {
            pp.bodyPivot.rotation.z *= 0.8;
            pp.legLGroup.rotation.x *= 0.8;
            pp.legRGroup.rotation.x *= 0.8;
            pp.armLGroup.rotation.x *= 0.8;
            pp.armRGroup.rotation.x *= 0.8;
          }
        }
      }
    });

    // 远端角色之间防穿模分离（跳过已被抓出局角色）
    const livePeers = peerArr.filter((pr) => pr.group.visible);
    const minPeerDist = 0.96;
    for (let i = 0; i < livePeers.length; i++) {
      for (let j = i + 1; j < livePeers.length; j++) {
        const pa = livePeers[i].group.position;
        const pb = livePeers[j].group.position;
        if (Math.abs(pa.y - pb.y) > 1.5) continue;
        const dx = pa.x - pb.x;
        const dz = pa.z - pb.z;
        const d = Math.hypot(dx, dz);
        if (d < minPeerDist) {
          const nx = d > 0.001 ? dx / d : (i % 2 === 0 ? 1 : -1);
          const nz = d > 0.001 ? dz / d : 0;
          const push = (minPeerDist - d) * 0.5;
          pa.x += nx * push; pa.z += nz * push;
          pb.x -= nx * push; pb.z -= nz * push;
        }
      }
    }

    // 本地玩家与远端角色柔和碰撞推离（杜绝穿模）
    if (!this.movementLocked && !this.propCaught && !this.propLocked) {
      for (const peer of livePeers) {
        const pp = peer.group.position;
        if (Math.abs(this.playerPos.y - pp.y) > 1.55) continue;
        const dx = this.playerPos.x - pp.x;
        const dz = this.playerPos.z - pp.z;
        const d = Math.hypot(dx, dz);
        if (d < minPeerDist) {
          const nx = d > 0.001 ? dx / d : 1;
          const nz = d > 0.001 ? dz / d : 0;
          const push = (minPeerDist - d) * 0.65;
          this.playerPos.x += nx * push;
          this.playerPos.z += nz * push;
          this.avatar3D.position.copy(this.playerPos);
          if (this.localDisguiseGroup3D) this.localDisguiseGroup3D.position.copy(this.playerPos);
        }
      }
    }

    // 5. 更新镜头位置（支持个人冲线后观战其他选手视角 + 第三人称/第一人称/俯视/固定）
    const specPeer = (this.spectateKey && this.remotePeers3D.has(this.spectateKey))
      ? this.remotePeers3D.get(this.spectateKey)
      : null;
    const focusPos = specPeer ? specPeer.group.position : this.playerPos;
    const camCfg = this.sceneData.camera || {};
    const dist = this.camDistance ?? Number(camCfg.distance ?? 9.5);
    const height = Number(camCfg.height ?? 4.2);
    if (!specPeer && this.cameraMode === 'first_person') {
      this.camera.position.set(focusPos.x, focusPos.y + 1.85, focusPos.z);
      const lookX = focusPos.x - Math.sin(this.camYaw) * 8;
      const lookY = focusPos.y + 1.85 - Math.sin(this.camPitch) * 6;
      const lookZ = focusPos.z - Math.cos(this.camYaw) * 8;
      this.camera.lookAt(lookX, lookY, lookZ);
    } else if (this.cameraMode === 'top_down') {
      const target = new THREE.Vector3(focusPos.x, focusPos.y + 18, focusPos.z + 10);
      this.camera.position.lerp(target, Math.min(1, dt * 8));
      this.camera.lookAt(focusPos.x, focusPos.y + 1.0, focusPos.z);
    } else if (this.cameraMode === 'fixed') {
      this.camera.position.set(0, 14, 18);
      this.camera.lookAt(focusPos.x, focusPos.y + 1.2, focusPos.z);
    } else {
      // third_person 默认第三人称跟随（观战时同样支持自由转动视角）
      const desired = new THREE.Vector3(
        focusPos.x + Math.sin(this.camYaw) * Math.cos(this.camPitch) * dist,
        focusPos.y + height + Math.sin(this.camPitch) * dist * 0.6,
        focusPos.z + Math.cos(this.camYaw) * Math.cos(this.camPitch) * dist
      );
      this.camera.position.lerp(desired, Math.min(1, dt * 10));
      this.camera.lookAt(focusPos.x, focusPos.y + 1.5, focusPos.z);
    }

    this.renderer.render(this.scene, this.camera);
  }

  // -------------------- 2D Canvas 运行态 --------------------
  _init2D() {
    this.container.innerHTML = '';
    this.canvas2d = document.createElement('canvas');
    this.ctx2d = this.canvas2d.getContext('2d');
    this.container.appendChild(this.canvas2d);

    const world = this.sceneData.world || {};
    this.world2d = {
      width: Number(world.width ?? 1600),
      height: Number(world.height ?? 720),
      skyColor: world.skyColor || '#e8f3ff',
      gravity: Number(world.gravity ?? (this.cameraMode === 'top_down' ? 0 : 1350)),
    };
    const avCfg = this.sceneData.avatar || {};
    this.moveSpeed = Number(avCfg.speed ?? 300);
    this.jumpForce = Number(avCfg.jumpForce ?? 580);
    this.avatarColors2d = (avCfg.usePlayerAvatar !== false && this.config.playerAvatar)
      ? this.config.playerAvatar
      : (avCfg.defaultColors || {});

    this.items2d = (Array.isArray(this.sceneData.objects) ? this.sceneData.objects : []).map((o) => ({
      ...o,
      baseX: Number(o.x) || 0,
      baseY: Number(o.y) || 0,
      x: Number(o.x) || 0,
      y: Number(o.y) || 0,
      w: Number(o.w) || 48,
      h: Number(o.h) || 48,
      prevX: Number(o.x) || 0,
      prevY: Number(o.y) || 0,
      collected: false,
      npcCooldown: 0,
    }));

    const sp = this.items2d.find((i) => i.type === 'spawn');
    this.spawn2d = sp ? { x: sp.x + 6, y: sp.y - 6 } : { x: 80, y: 420 };
    this.respawn2d = { ...this.spawn2d };
    this.p2d = { x: this.spawn2d.x, y: this.spawn2d.y, w: 34, h: 48, vx: 0, vy: 0, grounded: false, facing: 1, walk: 0 };
    this.cam2d = { x: 0, y: 0 };

    this._resize2D();
    this._resizeObserver = new ResizeObserver(() => this._resize2D());
    this._resizeObserver.observe(this.container);
  }

  _resize2D() {
    if (this.destroyed || !this.canvas2d) return;
    const w = this.container.clientWidth || 800;
    const h = this.container.clientHeight || 450;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.canvas2d.width = Math.round(w * dpr);
    this.canvas2d.height = Math.round(h * dpr);
    this.view2dW = w;
    this.view2dH = h;
    this.dpr2d = dpr;
  }

  _step2D(dt) {
    const isTopDown = (this.cameraMode === 'top_down' || this.world2d.gravity === 0);
    // 移动平台更新
    for (const it of this.items2d) {
      it.prevX = it.x;
      it.prevY = it.y;
      if (it.type === 'moving' || it.type === 'hazard') {
        const axis = it.props?.axis || 'x';
        const range = Number(it.props?.range ?? 0);
        const speed = Number(it.props?.speed ?? 1.8);
        if (range > 0) {
          const off = Math.sin(this.elapsed * speed) * range;
          if (axis === 'y') it.y = it.baseY + off;
          else it.x = it.baseX + off;
        }
      }
      if (it.npcCooldown > 0) it.npcCooldown -= dt;
    }

    const p = this.p2d;
    let mx = this.joy.x;
    let my = this.joy.y;
    if (this._isPressed('left')) mx -= 1;
    if (this._isPressed('right')) mx += 1;
    if (mx < -0.1) p.facing = -1;
    else if (mx > 0.1) p.facing = 1;

    if (isTopDown) {
      if (this._isPressed('up')) my -= 1;
      if (this._isPressed('down')) my += 1;
      const mLen = Math.hypot(mx, my);
      if (mLen > 1) { mx /= mLen; my /= mLen; }
      p.vx = mx * this.moveSpeed;
      p.vy = my * this.moveSpeed;
    } else {
      p.vx = Math.max(-1, Math.min(1, mx)) * this.moveSpeed;
      if (p.grounded) this.coyoteTimer = 0.13;
      else this.coyoteTimer = Math.max(0, this.coyoteTimer - dt);
      if (this.jumpBuffer > 0) this.jumpBuffer = Math.max(0, this.jumpBuffer - dt);
      const wantJump = this.jumpBuffer > 0 || this._isPressed('jump') || this._isPressed('up') || this.joy.y < -0.58;
      if (this.coyoteTimer > 0 && wantJump) {
        p.vy = -this.jumpForce;
        p.grounded = false;
        this.coyoteTimer = 0;
        this.jumpBuffer = 0;
        this.audio.play('jump');
      }
      p.vy += this.world2d.gravity * dt;
    }

    const isMoving2d = Math.abs(p.vx) > 5 || (isTopDown && Math.abs(p.vy) > 5);
    if (isMoving2d) {
      p.walk += dt * 11;
    }
    this.localAnim = (!isTopDown && !p.grounded) ? 'jump' : (isMoving2d ? 'walk' : 'idle');

    // X 轴移动与碰撞
    p.x += p.vx * dt;
    p.x = Math.max(0, Math.min(this.world2d.width - p.w, p.x));
    for (const it of this.items2d) {
      if (!it.collider) continue;
      if (aabb2d(p, it)) {
        if (p.vx > 0) p.x = it.x - p.w;
        else if (p.vx < 0) p.x = it.x + it.w;
      }
    }

    // Y 轴移动与碰撞
    const prevBottom = p.y + p.h;
    p.y += p.vy * dt;
    p.grounded = false;
    for (const it of this.items2d) {
      if (!it.collider) continue;
      if (aabb2d(p, it)) {
        if (p.vy >= 0 && (!isTopDown && prevBottom <= it.y + 18)) {
          p.y = it.y - p.h;
          p.vy = 0;
          p.grounded = true;
          if (it.type === 'moving') {
            p.x += (it.x - it.prevX);
          }
          if (it.type === 'bounce') {
            p.vy = -Number(it.props?.power ?? 820);
            p.grounded = false;
            this.audio.play('bounce');
          }
        } else if (p.vy < 0) {
          p.y = it.y + it.h;
          p.vy = 0;
        } else if (isTopDown) {
          if (p.vy > 0) p.y = it.y - p.h;
          else if (p.vy < 0) p.y = it.y + it.h;
        }
      }
    }

    // 交互体检测（金币、检查点、陷阱、NPC、终点）
    for (const it of this.items2d) {
      if (it.type === 'coin' && !it.collected && aabb2d(p, it)) {
        it.collected = true;
        this.coins += 1;
        this.score += Number(it.props?.points ?? 100);
        this.audio.play('coin');
        this._emitEvent('collect');
      } else if (it.type === 'checkpoint' && aabb2d(p, it)) {
        if (Math.hypot(this.respawn2d.x - it.x, this.respawn2d.y - it.y) > 20) {
          this.respawn2d = { x: it.x, y: it.y };
          this.audio.play('checkpoint');
          this._emitEvent('checkpoint');
          this._toast('已激活检查点');
        }
      } else if (it.type === 'hazard' && aabb2d(p, it)) {
        this.audio.play('hit');
        p.x = this.respawn2d.x;
        p.y = this.respawn2d.y;
        p.vx = 0;
        p.vy = 0;
        this._emitEvent('hazard');
        this._toast('触碰陷阱，已回到检查点');
      } else if (it.type === 'goal' && !this.won && aabb2d(p, it)) {
        this.won = true;
        this.score += Number(it.props?.bonus ?? 200);
        this.audio.play('win');
        this._emitEvent('goal');
      } else if (it.type === 'npc' && it.npcCooldown <= 0 && aabb2d(p, it)) {
        it.npcCooldown = 5.0;
        this._dialog(`${it.name || 'NPC'}：${it.props?.dialog || '欢迎来到 2D 世界！'}`);
      }
    }

    if (!isTopDown && p.y > this.world2d.height + 140) {
      this.audio.play('hit');
      p.x = this.respawn2d.x;
      p.y = this.respawn2d.y;
      p.vy = 0;
    }

    // 2D 镜头跟随
    const targetCamX = Math.max(0, Math.min(Math.max(0, this.world2d.width - this.view2dW), p.x + p.w * 0.5 - this.view2dW * 0.5));
    const targetCamY = Math.max(0, Math.min(Math.max(0, this.world2d.height - this.view2dH), p.y + p.h * 0.5 - this.view2dH * 0.5));
    if (this.cameraMode === 'fixed') {
      this.cam2d.x = 0;
      this.cam2d.y = 0;
    } else {
      this.cam2d.x += (targetCamX - this.cam2d.x) * Math.min(1, dt * 8);
      this.cam2d.y += (targetCamY - this.cam2d.y) * Math.min(1, dt * 8);
    }

    // 渲染 2D 画面
    const ctx = this.ctx2d;
    ctx.save();
    ctx.scale(this.dpr2d, this.dpr2d);
    ctx.fillStyle = this.world2d.skyColor;
    ctx.fillRect(0, 0, this.view2dW, this.view2dH);

    // 轻网格背景
    ctx.strokeStyle = 'rgba(20, 28, 36, 0.05)';
    ctx.lineWidth = 1;
    const gx = -(this.cam2d.x % 48);
    const gy = -(this.cam2d.y % 48);
    ctx.beginPath();
    for (let x = gx; x < this.view2dW; x += 48) { ctx.moveTo(x, 0); ctx.lineTo(x, this.view2dH); }
    for (let y = gy; y < this.view2dH; y += 48) { ctx.moveTo(0, y); ctx.lineTo(this.view2dW, y); }
    ctx.stroke();

    ctx.translate(-this.cam2d.x, -this.cam2d.y);

    for (const it of this.items2d) {
      if (it.type === 'coin' && it.collected) continue;
      if (it.type === 'coin') {
        const bob = Math.sin(this.elapsed * 4) * 3;
        ctx.fillStyle = it.color || '#f5b301';
        ctx.beginPath();
        ctx.arc(it.x + it.w / 2, it.y + it.h / 2 + bob, Math.min(it.w, it.h) * 0.45, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(it.x + it.w / 2 - 4, it.y + it.h / 2 - 4 + bob, 3, 0, Math.PI * 2);
        ctx.fill();
      } else if (it.type === 'spawn') {
        ctx.fillStyle = 'rgba(24, 115, 211, 0.22)';
        ctx.fillRect(it.x, it.y, it.w, it.h);
        ctx.strokeStyle = it.color || '#1873d3';
        ctx.lineWidth = 2;
        ctx.strokeRect(it.x, it.y, it.w, it.h);
      } else if (it.type === 'goal') {
        ctx.fillStyle = it.color || '#f5b301';
        roundRect(ctx, it.x, it.y, it.w, it.h, 8);
        ctx.fill();
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('终点', it.x + it.w / 2, it.y + it.h / 2 + 4);
      } else {
        ctx.fillStyle = it.color || '#2d6a3e';
        roundRect(ctx, it.x, it.y, it.w, it.h, 6);
        ctx.fill();
        if (it.type === 'checkpoint' || it.type === 'npc') {
          ctx.fillStyle = '#ffffff';
          ctx.font = 'bold 11px sans-serif';
          ctx.textAlign = 'center';
          ctx.fillText(it.type === 'npc' ? 'NPC' : 'CP', it.x + it.w / 2, it.y + it.h / 2 + 4);
        }
      }
    }

    // 绘制远端联机玩家 2D 角色与名牌
    const lerp2d = Math.min(1, dt * 12);
    this.remotePeers2D.forEach((peer) => {
      peer.x += (peer.tx - peer.x) * lerp2d;
      peer.y += (peer.ty - peer.y) * lerp2d;
      if (peer.anim === 'walk') peer.walk += dt * 11;
      drawZenAvatar2D(ctx, peer, peer.avatar);
      const label = String(peer.display_name || '玩家').slice(0, 10);
      ctx.font = 'bold 11px sans-serif';
      const tw = ctx.measureText(label).width + 12;
      const bx = peer.x + peer.w * 0.5 - tw * 0.5;
      const by = peer.y - 22;
      ctx.fillStyle = 'rgba(20, 28, 36, 0.78)';
      roundRect(ctx, bx, by, tw, 17, 8);
      ctx.fill();
      ctx.fillStyle = '#ffffff';
      ctx.textAlign = 'center';
      ctx.fillText(label, peer.x + peer.w * 0.5, by + 12);
    });

    // 绘制统一 2D ZenAvatar 角色
    drawZenAvatar2D(ctx, p, this.avatarColors2d);
    ctx.restore();
  }

  getLocalPlayerState() {
    if (this.mode === '3d') {
      return {
        x: Number(this.playerPos.x.toFixed(2)),
        y: Number(this.playerPos.y.toFixed(2)),
        z: Number(this.playerPos.z.toFixed(2)),
        vx: Number(this.playerVel.x.toFixed(2)),
        vz: Number(this.playerVel.z.toFixed(2)),
        yaw: Number(this.playerYaw.toFixed(3)),
        anim: this.localAnim,
        score: Math.round(this.score),
      };
    }
    return {
      x: Math.round(this.p2d.x),
      y: Math.round(this.p2d.y),
      z: 0,
      vx: Math.round(this.p2d.vx),
      vz: Math.round(this.p2d.vy),
      yaw: this.p2d.facing,
      anim: this.localAnim,
      score: Math.round(this.score),
    };
  }

  syncRemotePlayers(players, selfKey, matchFinished = false) {
    const activeKeys = new Set();
    const list = Array.isArray(players) ? players : [];
    const propPal = this.sceneData.propPalette || {};

    if (this.mode === '3d' && this.scene) {
      list.forEach((p) => {
        if (!p || p.player_key === selfKey) return;
        activeKeys.add(p.player_key);
        let peer = this.remotePeers3D.get(p.player_key);
        const labelTxt = p.role === 'seeker' ? `猎人 · ${p.display_name}` : p.display_name;
        if (!peer) {
          const holder = new THREE.Group();
          const avRoot = buildZenAvatar3D(p.avatar || {});
          const propHolder = new THREE.Group();
          propHolder.visible = false;
          const hunterRing = buildHunterRing3D();
          hunterRing.visible = (p.role === 'seeker');
          const plate = createNameplateSprite(labelTxt);
          holder.add(avRoot, propHolder, hunterRing, plate);
          holder.userData.parts = avRoot.userData.parts;
          holder.position.set(Number(p.x) || 0, Number(p.y) || 0, Number(p.z) || 0);
          holder.rotation.y = Number(p.yaw) || 0;
          this.scene.add(holder);
          peer = {
            group: holder,
            avRoot,
            propHolder,
            hunterRing,
            plate,
            propType: '',
            role: p.role || '',
            swingSeq: Number(p.swing_seq) || 0,
            targetPos: new THREE.Vector3(Number(p.x) || 0, Number(p.y) || 0, Number(p.z) || 0),
            vx: Number(p.vx) || 0,
            vz: Number(p.vz) || 0,
            extrapAge: 0,
            targetYaw: Number(p.yaw) || 0,
            anim: p.anim || 'idle',
            walkPhase: 0,
          };
          this.remotePeers3D.set(p.player_key, peer);
        } else {
          peer.targetPos.set(Number(p.x) || 0, Number(p.y) || 0, Number(p.z) || 0);
          peer.vx = Number(p.vx) || 0;
          peer.vz = Number(p.vz) || 0;
          peer.extrapAge = 0;
          peer.targetYaw = Number(p.yaw) || 0;
          peer.anim = p.anim || 'idle';
        }

        // 更新猎人光环与攻击波特效
        const isSeeker = p.role === 'seeker';
        peer.hunterRing.visible = isSeeker;
        const newSwing = Number(p.swing_seq) || 0;
        if (newSwing > peer.swingSeq) {
          peer.swingSeq = newSwing;
          this.spawnAttackRing(Number(p.x) || 0, Number(p.y) || 0, Number(p.z) || 0, '#e04f3e');
        }

        // 更新躲藏者伪装模型与被抓隐藏态
        const isCaught = !!p.caught;
        peer.group.visible = !isCaught;
        const wantProp = (!isSeeker && p.disguised && PROP_HUNT_TYPES.includes(p.prop_type)) ? p.prop_type : '';
        if (peer.propType !== wantProp) {
          peer.propType = wantProp;
          peer.propHolder.clear();
          if (wantProp) {
            peer.propHolder.add(buildPropDisguise3D(wantProp, propPal[wantProp] || '#e67e22'));
          }
        }
        peer.avRoot.visible = !wantProp;
        peer.propHolder.visible = !!wantProp;

        // 躲猫猫核心防作弊：猎人视角绝不能看到存活躲藏者头顶名牌！队友与观战视角正常可见
        const viewerIsLiveSeeker = (this.propRole === 'seeker' && !matchFinished);
        peer.plate.visible = isSeeker ? true : !viewerIsLiveSeeker;
      });

      this.remotePeers3D.forEach((peer, key) => {
        if (!activeKeys.has(key)) {
          this.scene.remove(peer.group);
          if (peer.plate?.material?.map) peer.plate.material.map.dispose();
          if (peer.plate?.material) peer.plate.material.dispose();
          this.remotePeers3D.delete(key);
        }
      });
    } else if (this.mode === '2d') {
      list.forEach((p) => {
        if (!p || p.player_key === selfKey) return;
        activeKeys.add(p.player_key);
        let peer = this.remotePeers2D.get(p.player_key);
        if (!peer) {
          peer = {
            x: Number(p.x) || 0,
            y: Number(p.y) || 0,
            tx: Number(p.x) || 0,
            ty: Number(p.y) || 0,
            w: 34,
            h: 48,
            facing: Number(p.yaw) >= 0 ? 1 : -1,
            walk: 0,
            anim: p.anim || 'idle',
            display_name: p.display_name || '玩家',
            avatar: p.avatar || {},
          };
          this.remotePeers2D.set(p.player_key, peer);
        } else {
          peer.tx = Number(p.x) || 0;
          peer.ty = Number(p.y) || 0;
          peer.facing = Number(p.yaw) >= 0 ? 1 : -1;
          peer.anim = p.anim || 'idle';
        }
      });

      this.remotePeers2D.forEach((_, key) => {
        if (!activeKeys.has(key)) this.remotePeers2D.delete(key);
      });
    }
  }

  clearRemotePlayers() {
    this.syncRemotePlayers([], '');
  }

  _loop(ts) {
    if (this.destroyed) return;
    const dt = Math.min(0.05, Math.max(0.001, (ts - this.lastTs) / 1000));
    this.lastTs = ts;
    if (!(this.config.lockStart && this.movementLocked && !this.won)) {
      this.elapsed += dt;
    }

    if (this.mode === '3d') {
      this._step3D(dt);
    } else {
      this._step2D(dt);
    }
    this._emitHud();
    this.rafId = requestAnimationFrame((t) => this._loop(t));
  }

  captureThumbnail() {
    if (this.mode === '3d' && this.renderer) {
      this.renderer.render(this.scene, this.camera);
      return this.renderer.domElement.toDataURL('image/png');
    }
    if (this.canvas2d) {
      return this.canvas2d.toDataURL('image/png');
    }
    return null;
  }

  destroy() {
    this.destroyed = true;
    this.releasePointerLock();
    if (this.rafId) cancelAnimationFrame(this.rafId);
    window.removeEventListener('keydown', this._onKeyDown);
    window.removeEventListener('keyup', this._onKeyUp);
    if (this._onLockedMouseMove) document.removeEventListener('mousemove', this._onLockedMouseMove);
    if (this._onPtrMove) window.removeEventListener('pointermove', this._onPtrMove);
    if (this._onPtrUp) {
      window.removeEventListener('pointerup', this._onPtrUp);
      window.removeEventListener('pointercancel', this._onPtrUp);
    }
    if (this._resizeObserver) this._resizeObserver.disconnect();
    if (this.renderer) {
      this.renderer.dispose();
    }
    this.container.innerHTML = '';
  }
}

// ============================================================================
// 移动端左半屏全区浮动虚拟摇杆绑定器（落指即居中 + 随指微跟随 + 0 误触）
// ============================================================================
export function bindFloatingJoystick(zoneEl, joyBase, joyKnob, onVector) {
  if (!zoneEl || !joyBase || !joyKnob) return;
  let ptrId = null;
  let anchorX = 0;
  let anchorY = 0;

  const placeBase = (zoneRect, cx, cy, half) => {
    joyBase.style.left = `${(cx - half).toFixed(1)}px`;
    joyBase.style.top = `${(cy - half).toFixed(1)}px`;
    joyBase.style.bottom = 'auto';
    anchorX = zoneRect.left + cx;
    anchorY = zoneRect.top + cy;
  };

  const updateFromPointer = (clientX, clientY) => {
    const zoneRect = zoneEl.getBoundingClientRect();
    const baseW = joyBase.offsetWidth || 104;
    const half = baseW * 0.5;
    const maxR = Math.max(30, baseW * 0.38);

    let dx = clientX - anchorX;
    let dy = clientY - anchorY;
    let dist = Math.hypot(dx, dy);

    // 随指微跟随：滑动大幅超出外圈时，摇杆底座平滑跟手移动，急停反跑零延迟
    const followLimit = maxR * 1.42;
    if (dist > followLimit) {
      const pull = dist - followLimit;
      const nx = dx / dist;
      const ny = dy / dist;
      const nextCx = Math.max(half + 6, Math.min(zoneRect.width - half - 6, (anchorX + nx * pull) - zoneRect.left));
      const nextCy = Math.max(half + 6, Math.min(zoneRect.height - half - 6, (anchorY + ny * pull) - zoneRect.top));
      placeBase(zoneRect, nextCx, nextCy, half);
      dx = clientX - anchorX;
      dy = clientY - anchorY;
      dist = Math.hypot(dx, dy);
    }

    const clamped = Math.min(dist, maxR);
    const kx = dist > 0.001 ? (dx / dist) * clamped : 0;
    const ky = dist > 0.001 ? (dy / dist) * clamped : 0;
    joyKnob.style.transform = `translate(${kx.toFixed(1)}px, ${ky.toFixed(1)}px)`;

    const vx = kx / maxR;
    const vy = ky / maxR;
    if (Math.hypot(vx, vy) < 0.1) {
      onVector(0, 0);
    } else {
      onVector(vx, vy);
    }
  };

  const resetJoy = () => {
    ptrId = null;
    joyBase.classList.remove('is-active');
    joyBase.style.left = '';
    joyBase.style.top = '';
    joyBase.style.bottom = '';
    joyKnob.style.transform = 'translate(0px, 0px)';
    onVector(0, 0);
  };

  zoneEl.addEventListener('pointerdown', (e) => {
    if (ptrId !== null) return;
    e.preventDefault();
    e.stopPropagation();
    ptrId = e.pointerId;
    zoneEl.setPointerCapture?.(e.pointerId);

    const zoneRect = zoneEl.getBoundingClientRect();
    const baseW = joyBase.offsetWidth || 104;
    const half = baseW * 0.5;
    const cx = Math.max(half + 6, Math.min(zoneRect.width - half - 6, e.clientX - zoneRect.left));
    const cy = Math.max(half + 6, Math.min(zoneRect.height - half - 6, e.clientY - zoneRect.top));
    placeBase(zoneRect, cx, cy, half);
    joyBase.classList.add('is-active');
    updateFromPointer(e.clientX, e.clientY);
  });

  zoneEl.addEventListener('pointermove', (e) => {
    if (e.pointerId !== ptrId) return;
    e.preventDefault();
    e.stopPropagation();
    updateFromPointer(e.clientX, e.clientY);
  });

  const endJoy = (e) => {
    if (e.pointerId !== ptrId) return;
    e.preventDefault();
    resetJoy();
  };
  zoneEl.addEventListener('pointerup', endJoy);
  zoneEl.addEventListener('pointercancel', endJoy);
  zoneEl.addEventListener('lostpointercapture', () => {
    if (ptrId !== null) resetJoy();
  });
}

function aabb2d(a, b) {
  return a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
}

function roundRect(ctx, x, y, w, h, r) {
  const rr = Math.min(r, w / 2, h / 2);
  ctx.beginPath();
  ctx.moveTo(x + rr, y);
  ctx.arcTo(x + w, y, x + w, y + h, rr);
  ctx.arcTo(x + w, y + h, x, y + h, rr);
  ctx.arcTo(x, y + h, x, y, rr);
  ctx.arcTo(x, y, x + w, y, rr);
  ctx.closePath();
}

function drawZenAvatar2D(ctx, p, colors) {
  const c = Object.assign({
    headColor: '#f5cfa0',
    torsoColor: '#1873d3',
    armColor: '#2b86e6',
    legColor: '#243447',
    visorColor: '#141c24',
    accessory: 'none',
  }, colors || {});

  const swing = Math.sin(p.walk) * 4;
  // 地面椭圆投影
  ctx.fillStyle = 'rgba(20, 28, 36, 0.2)';
  ctx.beginPath();
  ctx.ellipse(p.x + 17, p.y + 48, 13, 3.5, 0, 0, Math.PI * 2);
  ctx.fill();
  // 圆润腿与鞋
  ctx.fillStyle = c.legColor;
  roundRect(ctx, p.x + 7, p.y + 34 + swing * 0.4, 8, 13, 4); ctx.fill();
  roundRect(ctx, p.x + 19, p.y + 34 - swing * 0.4, 8, 13, 4); ctx.fill();
  // 蛋形圆润躯干 + 白肚兜
  ctx.fillStyle = c.torsoColor;
  roundRect(ctx, p.x + 5, p.y + 17, 24, 20, 10); ctx.fill();
  ctx.fillStyle = '#ffffff';
  roundRect(ctx, p.x + 11, p.y + 21, 12, 11, 6); ctx.fill();
  // 圆润手臂
  ctx.fillStyle = c.armColor;
  roundRect(ctx, p.x + 1, p.y + 19 - swing * 0.4, 6, 14, 3); ctx.fill();
  roundRect(ctx, p.x + 27, p.y + 19 + swing * 0.4, 6, 14, 3); ctx.fill();
  // 圆润头部 + 双眼 + 腮红
  ctx.fillStyle = c.headColor;
  ctx.beginPath();
  ctx.arc(p.x + 17, p.y + 10, 10.5, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = c.visorColor;
  const ex1 = p.facing >= 0 ? p.x + 15 : p.x + 11;
  const ex2 = p.facing >= 0 ? p.x + 22 : p.x + 18;
  ctx.beginPath(); ctx.arc(ex1, p.y + 10, 2.2, 0, Math.PI * 2); ctx.fill();
  ctx.beginPath(); ctx.arc(ex2, p.y + 10, 2.2, 0, Math.PI * 2); ctx.fill();
  ctx.fillStyle = 'rgba(255, 141, 161, 0.7)';
  ctx.beginPath(); ctx.arc(ex1 - 2, p.y + 13.5, 2, 0, Math.PI * 2); ctx.fill();
  ctx.beginPath(); ctx.arc(ex2 + 2, p.y + 13.5, 2, 0, Math.PI * 2); ctx.fill();
  if (c.accessory === 'crown') {
    ctx.fillStyle = '#f5b301';
    roundRect(ctx, p.x + 10, p.y - 4, 14, 6, 2); ctx.fill();
  } else if (c.accessory === 'cap') {
    ctx.fillStyle = c.torsoColor;
    roundRect(ctx, p.x + 7, p.y - 2, 20, 6, 3); ctx.fill();
  } else if (c.accessory === 'halo') {
    ctx.strokeStyle = '#f5b301';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.ellipse(p.x + 17, p.y - 4, 10, 3, 0, 0, Math.PI * 2);
    ctx.stroke();
  }
}

// ============================================================================
// ZenNet 实时联机房间客户端（HTTP/2 高频同步 + 聊天 + 自动断线清理）
// ============================================================================
export class ZenMultiplayerClient {
  constructor(runtime, config, callbacks = {}) {
    this.runtime = runtime;
    this.slug = config.slug || '';
    this.csrf = config.csrf || '';
    this.callbacks = callbacks;
    this.room = null;
    this.selfKey = '';
    this.lastMsgId = 0;
    this.timer = 0;
    this.inFlight = false;
    this.connected = false;

    this._onUnload = () => this._beaconLeave();
    window.addEventListener('pagehide', this._onUnload);
  }

  async listRooms() {
    const res = await fetch(`/api/mp/${encodeURIComponent(this.slug)}/rooms`);
    return res.json();
  }

  async join(opts = {}) {
    this.stopLoop();
    const st = this.runtime.getLocalPlayerState();
    const res = await fetch(`/api/mp/${encodeURIComponent(this.slug)}/join`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': this.csrf,
      },
      body: JSON.stringify({
        room_code: opts.roomCode || '',
        create: !!opts.create,
        is_private: !!opts.isPrivate,
        x: st.x,
        y: st.y,
        z: st.z,
        yaw: st.yaw,
      }),
    });
    const data = await res.json();
    if (!data.ok) {
      return data;
    }
    this.room = data.room;
    this.selfKey = data.self_key || '';
    this.lastMsgId = data.last_msg_id || 0;
    this.connected = true;
    this.runtime.syncRemotePlayers(data.players || [], this.selfKey);
    if (this.callbacks.onJoined) this.callbacks.onJoined(data);
    if (this.callbacks.onPlayers) this.callbacks.onPlayers(data.players || [], this.selfKey);
    if (this.callbacks.onMessages) this.callbacks.onMessages(data.messages || [], true);
    this.startLoop();
    return data;
  }

  startLoop() {
    this.stopLoop();
    this.timer = window.setInterval(() => this._tick(), 75);
  }

  stopLoop() {
    if (this.timer) {
      window.clearInterval(this.timer);
      this.timer = 0;
    }
  }

  async _tick() {
    if (!this.connected || !this.room || this.inFlight) return;
    this.inFlight = true;
    try {
      const st = this.runtime.getLocalPlayerState();
      const res = await fetch(`/api/mp/${encodeURIComponent(this.slug)}/sync`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': this.csrf,
        },
        body: JSON.stringify({
          room_code: this.room.room_code,
          since_msg_id: this.lastMsgId,
          x: st.x,
          y: st.y,
          z: st.z,
          vx: st.vx,
          vz: st.vz,
          yaw: st.yaw,
          anim: st.anim,
          score: st.score,
        }),
      });
      const data = await res.json();
      if (!data.ok) {
        if (res.status === 404) {
          this.disconnectLocal();
        }
        return;
      }
      this.selfKey = data.self_key || this.selfKey;
      if (data.last_msg_id && data.last_msg_id > this.lastMsgId) {
        this.lastMsgId = data.last_msg_id;
      }
      this.runtime.syncRemotePlayers(data.players || [], this.selfKey);
      if (this.callbacks.onPlayers) this.callbacks.onPlayers(data.players || [], this.selfKey);
      if (Array.isArray(data.messages) && data.messages.length > 0 && this.callbacks.onMessages) {
        this.callbacks.onMessages(data.messages, false);
      }
    } catch (_) {
      // 短暂网络波动静默重试
    } finally {
      this.inFlight = false;
    }
  }

  async sendChat(body) {
    if (!this.connected || !this.room) return { ok: false, error: '未加入房间' };
    const res = await fetch(`/api/mp/${encodeURIComponent(this.slug)}/chat`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': this.csrf,
      },
      body: JSON.stringify({
        room_code: this.room.room_code,
        body,
      }),
    });
    const data = await res.json();
    if (data.ok && data.message) {
      if (data.message.id > this.lastMsgId) this.lastMsgId = data.message.id;
      if (this.callbacks.onMessages) this.callbacks.onMessages([data.message], false);
    }
    return data;
  }

  async leave() {
    const wasConnected = this.connected;
    this.disconnectLocal();
    if (!wasConnected) return;
    try {
      await fetch(`/api/mp/${encodeURIComponent(this.slug)}/leave`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': this.csrf,
        },
        body: JSON.stringify({ _token: this.csrf }),
      });
    } catch (_) {}
  }

  disconnectLocal() {
    this.stopLoop();
    this.connected = false;
    this.room = null;
    this.lastMsgId = 0;
    this.runtime.clearRemotePlayers();
    if (this.callbacks.onLeft) this.callbacks.onLeft();
  }

  _beaconLeave() {
    if (!this.connected || !this.slug) return;
    try {
      fetch(`/api/mp/${encodeURIComponent(this.slug)}/leave`, {
        method: 'POST',
        keepalive: true,
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': this.csrf,
        },
        body: JSON.stringify({ _token: this.csrf }),
      });
    } catch (_) {}
  }

  destroy() {
    window.removeEventListener('pagehide', this._onUnload);
    this.leave();
  }
}

// ============================================================================
// 主页 3D 巅峰领奖台角色展示组件（Three.js 轻量常驻预览）
// ============================================================================
export class ZenAvatarShowcase3D {
  constructor(container, avatarColors) {
    this.container = container;
    this.destroyed = false;
    this.rafId = 0;

    container.innerHTML = '';
    const w = container.clientWidth || 420;
    const h = container.clientHeight || 220;

    this.scene = new THREE.Scene();
    this.scene.background = new THREE.Color('#d2e6fc');

    this.camera = new THREE.PerspectiveCamera(40, w / h, 0.1, 100);
    this.camera.position.set(0, 2.35, 5.2);
    this.camera.lookAt(0, 1.15, 0);

    this.renderer = new THREE.WebGLRenderer({ antialias: true });
    this.renderer.setSize(w, h);
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    this.renderer.shadowMap.enabled = true;
    container.appendChild(this.renderer.domElement);

    const hemi = new THREE.HemisphereLight('#ffffff', '#7a9ec2', 1.0);
    const sun = new THREE.DirectionalLight('#fff8eb', 1.15);
    sun.position.set(5, 9, 6);
    sun.castShadow = true;
    this.scene.add(hemi, sun);

    // 巅峰圆台 + 金色星环
    const podium = new THREE.Mesh(
      new THREE.CylinderGeometry(1.45, 1.65, 0.45, 28),
      new THREE.MeshStandardMaterial({ color: '#ffffff', roughness: 0.3, metalness: 0.08 })
    );
    podium.position.y = -0.22;
    podium.receiveShadow = true;
    const trim = new THREE.Mesh(
      new THREE.TorusGeometry(1.48, 0.06, 10, 32),
      new THREE.MeshStandardMaterial({ color: '#f5b301', metalness: 0.55, roughness: 0.25 })
    );
    trim.rotation.x = Math.PI / 2;
    trim.position.y = 0.01;
    this.scene.add(podium, trim);

    // 背景装饰云台环
    this.haloRing = new THREE.Mesh(
      new THREE.TorusGeometry(2.4, 0.04, 8, 36),
      new THREE.MeshBasicMaterial({ color: '#1873d3', transparent: true, opacity: 0.28 })
    );
    this.haloRing.position.set(0, 1.3, -1.2);
    this.scene.add(this.haloRing);

    this.avatar = buildZenAvatar3D(avatarColors || {});
    this.avatar.rotation.y = Math.PI; // 面向镜头
    this.scene.add(this.avatar);

    this._ro = new ResizeObserver(() => {
      if (this.destroyed || !this.renderer) return;
      const nw = container.clientWidth || 420;
      const nh = container.clientHeight || 220;
      this.camera.aspect = nw / nh;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(nw, nh);
    });
    this._ro.observe(container);

    this.t0 = performance.now();
    const loop = (ts) => {
      if (this.destroyed) return;
      const t = (ts - this.t0) / 1000;
      this.avatar.rotation.y = Math.PI + Math.sin(t * 0.9) * 0.48;
      const parts = this.avatar.userData.parts;
      if (parts) {
        parts.bodyPivot.position.y = 0.96 + Math.sin(t * 3.0) * 0.04;
        parts.armRGroup.rotation.x = -0.35 + Math.sin(t * 4.2) * 0.28;
        parts.armLGroup.rotation.x = Math.sin(t * 2.1) * 0.12;
      }
      this.haloRing.rotation.z = t * 0.35;
      this.renderer.render(this.scene, this.camera);
      this.rafId = requestAnimationFrame(loop);
    };
    this.rafId = requestAnimationFrame(loop);
  }

  destroy() {
    this.destroyed = true;
    if (this.rafId) cancelAnimationFrame(this.rafId);
    if (this._ro) this._ro.disconnect();
    if (this.renderer) this.renderer.dispose();
    this.container.innerHTML = '';
  }
}
