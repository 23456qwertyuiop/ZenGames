import { THREE, createSceneObject3D, ZenRuntime } from './engine.js?v=11';
import { OrbitControls } from './vendor/three/OrbitControls.js';
import { TransformControls } from './vendor/three/TransformControls.js';

const bootEl = document.getElementById('zg-studio-bootstrap');
const canvasHost = document.getElementById('st-canvas-host');

if (bootEl && canvasHost) {
  const boot = JSON.parse(bootEl.value || '{}');
  const is3d = boot.engineMode === '3d';
  const csrf = boot.csrf || '';
  let sceneData = JSON.parse(JSON.stringify(boot.scene || {}));
  sceneData.mode = is3d ? '3d' : '2d';
  sceneData.objects = Array.isArray(sceneData.objects) ? sceneData.objects : [];
  sceneData.triggers = Array.isArray(sceneData.triggers) ? sceneData.triggers : [];
  sceneData.world = sceneData.world || {};
  sceneData.camera = sceneData.camera || { mode: is3d ? 'third_person' : 'side_2d' };
  sceneData.avatar = sceneData.avatar || { usePlayerAvatar: true, speed: is3d ? 8 : 300, jumpForce: is3d ? 10.5 : 560 };
  sceneData.multiplayer = sceneData.multiplayer || { enabled: true, enableChat: true, maxPlayers: 16 };

  let assets = Array.isArray(boot.assets) ? boot.assets : [];
  let selectedId = sceneData.objects[0] ? sceneData.objects[0].id : null;
  let gizmoMode = 'translate';
  let snapEnabled = true;
  let dirty = false;
  let playRuntime = null;

  const undoStack = [];
  const redoStack = [];

  // -------------------- 控制台与状态日志 --------------------
  const consoleEl = document.getElementById('st-console-log');
  const saveStateEl = document.getElementById('st-save-state');

  function log(msg) {
    if (!consoleEl) return;
    const line = document.createElement('div');
    const now = new Date();
    const ts = [now.getHours(), now.getMinutes(), now.getSeconds()].map((n) => String(n).padStart(2, '0')).join(':');
    line.textContent = `[${ts}] ${msg}`;
    consoleEl.appendChild(line);
    consoleEl.scrollTop = consoleEl.scrollHeight;
  }

  function markDirty(pushHistory = true) {
    if (pushHistory) {
      undoStack.push(JSON.stringify(sceneData));
      if (undoStack.length > 40) undoStack.shift();
      redoStack.length = 0;
    }
    dirty = true;
    if (saveStateEl) saveStateEl.textContent = '有未保存更改';
  }

  function pushSnapshotBeforeEdit() {
    undoStack.push(JSON.stringify(sceneData));
    if (undoStack.length > 40) undoStack.shift();
    redoStack.length = 0;
  }

  // -------------------- Tab 切换 --------------------
  document.querySelectorAll('[data-tab-group]').forEach((group) => {
    const tabs = group.querySelectorAll('[data-tab-target]');
    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const targetId = tab.getAttribute('data-tab-target');
        tabs.forEach((t) => t.classList.toggle('is-active', t === tab));
        tabs.forEach((t) => {
          const pane = document.getElementById(t.getAttribute('data-tab-target'));
          if (pane) pane.classList.toggle('is-active', t === tab);
        });
        if (targetId === 'right-db') loadDbOverview();
      });
    });
  });

  // ==========================================================================
  // 3D 编辑器视口 (Three.js + OrbitControls + TransformControls)
  // ==========================================================================
  let edScene = null;
  let edCamera = null;
  let edRenderer = null;
  let edOrbit = null;
  let edTransform = null;
  let edMeshMap = new Map();
  let edRaf = 0;
  let edResizeObs = null;
  const raycaster = new THREE.Raycaster();
  const pointerNdc = new THREE.Vector2();

  function init3DEditor() {
    canvasHost.innerHTML = '';
    const w = canvasHost.clientWidth || 800;
    const h = canvasHost.clientHeight || 480;

    edScene = new THREE.Scene();
    edScene.background = new THREE.Color(sceneData.world.skyColor || '#d8ebff');

    edCamera = new THREE.PerspectiveCamera(58, w / h, 0.1, 500);
    edCamera.position.set(14, 12, 18);

    edRenderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
    edRenderer.setSize(w, h);
    edRenderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    edRenderer.shadowMap.enabled = true;
    canvasHost.appendChild(edRenderer.domElement);

    const hemi = new THREE.HemisphereLight(sceneData.world.ambientColor || '#eef6ff', '#7d92ab', Number(sceneData.world.ambientIntensity ?? 0.9));
    edScene.add(hemi);
    edScene.userData.hemi = hemi;
    const sun = new THREE.DirectionalLight('#ffffff', 1.1);
    sun.position.set(22, 36, 20);
    sun.castShadow = true;
    edScene.add(sun);

    const grid = new THREE.GridHelper(80, 80, '#6f7c8c', '#bfd0e2');
    grid.position.y = -0.01;
    edScene.add(grid);

    edOrbit = new OrbitControls(edCamera, edRenderer.domElement);
    edOrbit.enableDamping = true;
    edOrbit.dampingFactor = 0.08;

    edTransform = new TransformControls(edCamera, edRenderer.domElement);
    edTransform.setMode(gizmoMode);
    applySnap3D();
    edScene.add(edTransform.getHelper());

    edTransform.addEventListener('dragging-changed', (ev) => {
      edOrbit.enabled = !ev.value;
      if (ev.value) {
        pushSnapshotBeforeEdit();
      } else {
        syncMeshToDef3D();
        dirty = true;
        if (saveStateEl) saveStateEl.textContent = '有未保存更改';
        renderInspector();
      }
    });

    edTransform.addEventListener('objectChange', () => {
      syncMeshToDef3D();
    });

    // 视口点击选物
    let downPt = { x: 0, y: 0 };
    edRenderer.domElement.addEventListener('pointerdown', (e) => {
      downPt = { x: e.clientX, y: e.clientY };
    });
    edRenderer.domElement.addEventListener('pointerup', (e) => {
      if (e.button !== 0 || playRuntime) return;
      if (Math.hypot(e.clientX - downPt.x, e.clientY - downPt.y) > 5) return;
      const rect = edRenderer.domElement.getBoundingClientRect();
      pointerNdc.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
      pointerNdc.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
      raycaster.setFromCamera(pointerNdc, edCamera);
      const targets = Array.from(edMeshMap.values());
      const hits = raycaster.intersectObjects(targets, true);
      if (hits.length > 0) {
        let cur = hits[0].object;
        while (cur && !cur.userData.objectId && cur.parent) cur = cur.parent;
        if (cur && cur.userData.objectId) {
          selectObject(cur.userData.objectId);
        }
      }
    });

    rebuild3DMeshes();

    edResizeObs = new ResizeObserver(() => {
      if (!edRenderer || playRuntime) return;
      const nw = canvasHost.clientWidth || 800;
      const nh = canvasHost.clientHeight || 480;
      edCamera.aspect = nw / nh;
      edCamera.updateProjectionMatrix();
      edRenderer.setSize(nw, nh);
    });
    edResizeObs.observe(canvasHost);

    const tick = () => {
      if (playRuntime || !edRenderer) return;
      edOrbit.update();
      edRenderer.render(edScene, edCamera);
      edRaf = requestAnimationFrame(tick);
    };
    tick();
  }

  function applySnap3D() {
    if (!edTransform) return;
    edTransform.setTranslationSnap(snapEnabled ? 0.5 : null);
    edTransform.setRotationSnap(snapEnabled ? THREE.MathUtils.degToRad(15) : null);
    edTransform.setScaleSnap(snapEnabled ? 0.25 : null);
  }

  function rebuild3DMeshes() {
    if (!edScene) return;
    edTransform.detach();
    edMeshMap.forEach((m) => edScene.remove(m));
    edMeshMap.clear();

    edScene.background = new THREE.Color(sceneData.world.skyColor || '#d8ebff');
    if (edScene.userData.hemi) {
      edScene.userData.hemi.intensity = Number(sceneData.world.ambientIntensity ?? 0.9);
    }

    sceneData.objects.forEach((def) => {
      const m = createSceneObject3D(def);
      edScene.add(m);
      edMeshMap.set(def.id, m);
    });

    if (selectedId && edMeshMap.has(selectedId)) {
      edTransform.attach(edMeshMap.get(selectedId));
    }
  }

  function syncMeshToDef3D() {
    if (!selectedId || !edMeshMap.has(selectedId)) return;
    const def = sceneData.objects.find((o) => o.id === selectedId);
    const mesh = edMeshMap.get(selectedId);
    if (!def || !mesh) return;
    const r = (v) => Math.round(v * 100) / 100;
    def.position = [r(mesh.position.x), r(mesh.position.y), r(mesh.position.z)];
    def.rotation = [r(mesh.rotation.x), r(mesh.rotation.y), r(mesh.rotation.z)];
    def.scale = [Math.max(0.2, r(mesh.scale.x)), Math.max(0.2, r(mesh.scale.y)), Math.max(0.2, r(mesh.scale.z))];
  }

  function teardown3DEditor() {
    if (edRaf) cancelAnimationFrame(edRaf);
    if (edResizeObs) edResizeObs.disconnect();
    if (edRenderer) edRenderer.dispose();
    edScene = null;
    edCamera = null;
    edRenderer = null;
    edOrbit = null;
    edTransform = null;
    edMeshMap.clear();
  }

  // ==========================================================================
  // 2D 可视化舞台编辑器（拖拽移动 / 角落缩放 / 画布平移缩放）
  // ==========================================================================
  let ed2dCanvas = null;
  let ed2dCtx = null;
  let ed2dCam = { x: 0, y: 0, zoom: 0.72 };
  let ed2dDrag = null;
  let ed2dResizeObs = null;

  function init2DEditor() {
    canvasHost.innerHTML = '';
    ed2dCanvas = document.createElement('canvas');
    ed2dCtx = ed2dCanvas.getContext('2d');
    canvasHost.appendChild(ed2dCanvas);

    const resize = () => {
      if (!ed2dCanvas || playRuntime) return;
      const w = canvasHost.clientWidth || 800;
      const h = canvasHost.clientHeight || 480;
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      ed2dCanvas.width = Math.round(w * dpr);
      ed2dCanvas.height = Math.round(h * dpr);
      ed2dCanvas.dataset.w = String(w);
      ed2dCanvas.dataset.h = String(h);
      ed2dCanvas.dataset.dpr = String(dpr);
      draw2DEditor();
    };
    resize();
    ed2dResizeObs = new ResizeObserver(resize);
    ed2dResizeObs.observe(canvasHost);

    const toWorld = (ev) => {
      const rect = ed2dCanvas.getBoundingClientRect();
      return {
        x: (ev.clientX - rect.left) / ed2dCam.zoom + ed2dCam.x,
        y: (ev.clientY - rect.top) / ed2dCam.zoom + ed2dCam.y,
      };
    };

    ed2dCanvas.addEventListener('contextmenu', (e) => e.preventDefault());
    ed2dCanvas.addEventListener('wheel', (e) => {
      e.preventDefault();
      const factor = e.deltaY < 0 ? 1.1 : 0.9;
      ed2dCam.zoom = Math.max(0.3, Math.min(2.2, ed2dCam.zoom * factor));
      draw2DEditor();
    }, { passive: false });

    ed2dCanvas.addEventListener('pointerdown', (e) => {
      if (playRuntime) return;
      const pt = toWorld(e);
      if (e.button === 1 || e.button === 2) {
        ed2dDrag = { mode: 'pan', startX: e.clientX, startY: e.clientY, camX: ed2dCam.x, camY: ed2dCam.y };
        return;
      }
      // 先检查选中对象的右下角缩放手柄
      const sel = sceneData.objects.find((o) => o.id === selectedId);
      if (sel) {
        const hx = (Number(sel.x) || 0) + (Number(sel.w) || 48);
        const hy = (Number(sel.y) || 0) + (Number(sel.h) || 48);
        if (Math.hypot(pt.x - hx, pt.y - hy) < 16 / ed2dCam.zoom) {
          pushSnapshotBeforeEdit();
          ed2dDrag = { mode: 'resize', obj: sel, startX: pt.x, startY: pt.y, origW: Number(sel.w) || 48, origH: Number(sel.h) || 48 };
          return;
        }
      }
      // 从上到下命中对象
      let hit = null;
      for (let i = sceneData.objects.length - 1; i >= 0; i--) {
        const o = sceneData.objects[i];
        const x = Number(o.x) || 0;
        const y = Number(o.y) || 0;
        const w = Number(o.w) || 48;
        const h = Number(o.h) || 48;
        if (pt.x >= x && pt.x <= x + w && pt.y >= y && pt.y <= y + h) {
          hit = o;
          break;
        }
      }
      if (hit) {
        selectObject(hit.id);
        pushSnapshotBeforeEdit();
        ed2dDrag = {
          mode: gizmoMode === 'scale' ? 'resize' : 'move',
          obj: hit,
          startX: pt.x,
          startY: pt.y,
          origX: Number(hit.x) || 0,
          origY: Number(hit.y) || 0,
          origW: Number(hit.w) || 48,
          origH: Number(hit.h) || 48,
        };
      } else {
        ed2dDrag = { mode: 'pan', startX: e.clientX, startY: e.clientY, camX: ed2dCam.x, camY: ed2dCam.y };
      }
    });

    ed2dCanvas.addEventListener('pointermove', (e) => {
      if (!ed2dDrag || playRuntime) return;
      if (ed2dDrag.mode === 'pan') {
        ed2dCam.x = ed2dDrag.camX - (e.clientX - ed2dDrag.startX) / ed2dCam.zoom;
        ed2dCam.y = ed2dDrag.camY - (e.clientY - ed2dDrag.startY) / ed2dCam.zoom;
        draw2DEditor();
        return;
      }
      const pt = toWorld(e);
      const snap = (v) => (snapEnabled ? Math.round(v / 10) * 10 : Math.round(v));
      if (ed2dDrag.mode === 'move') {
        ed2dDrag.obj.x = snap(ed2dDrag.origX + (pt.x - ed2dDrag.startX));
        ed2dDrag.obj.y = snap(ed2dDrag.origY + (pt.y - ed2dDrag.startY));
      } else if (ed2dDrag.mode === 'resize') {
        ed2dDrag.obj.w = Math.max(16, snap(ed2dDrag.origW + (pt.x - ed2dDrag.startX)));
        ed2dDrag.obj.h = Math.max(16, snap(ed2dDrag.origH + (pt.y - ed2dDrag.startY)));
      }
      dirty = true;
      if (saveStateEl) saveStateEl.textContent = '有未保存更改';
      draw2DEditor();
    });

    const stopDrag = () => {
      if (ed2dDrag && (ed2dDrag.mode === 'move' || ed2dDrag.mode === 'resize')) {
        renderInspector();
      }
      ed2dDrag = null;
    };
    ed2dCanvas.addEventListener('pointerup', stopDrag);
    ed2dCanvas.addEventListener('pointerleave', stopDrag);
  }

  function draw2DEditor() {
    if (!ed2dCanvas || !ed2dCtx) return;
    const w = Number(ed2dCanvas.dataset.w || 800);
    const h = Number(ed2dCanvas.dataset.h || 480);
    const dpr = Number(ed2dCanvas.dataset.dpr || 1);
    const ctx = ed2dCtx;
    ctx.save();
    ctx.scale(dpr, dpr);
    ctx.fillStyle = '#1d2733';
    ctx.fillRect(0, 0, w, h);

    ctx.scale(ed2dCam.zoom, ed2dCam.zoom);
    ctx.translate(-ed2dCam.x, -ed2dCam.y);

    const stageW = Number(sceneData.world.width ?? 1600);
    const stageH = Number(sceneData.world.height ?? 720);
    ctx.fillStyle = sceneData.world.skyColor || '#e8f3ff';
    ctx.fillRect(0, 0, stageW, stageH);

    // 网格
    ctx.strokeStyle = 'rgba(20, 28, 36, 0.08)';
    ctx.lineWidth = 1;
    ctx.beginPath();
    for (let x = 0; x <= stageW; x += 40) { ctx.moveTo(x, 0); ctx.lineTo(x, stageH); }
    for (let y = 0; y <= stageH; y += 40) { ctx.moveTo(0, y); ctx.lineTo(stageW, y); }
    ctx.stroke();

    sceneData.objects.forEach((o) => {
      const ox = Number(o.x) || 0;
      const oy = Number(o.y) || 0;
      const ow = Number(o.w) || 48;
      const oh = Number(o.h) || 48;
      ctx.fillStyle = o.color || '#1873d3';
      if (o.type === 'coin') {
        ctx.beginPath();
        ctx.arc(ox + ow / 2, oy + oh / 2, Math.min(ow, oh) * 0.48, 0, Math.PI * 2);
        ctx.fill();
      } else {
        ctx.fillRect(ox, oy, ow, oh);
      }
      ctx.fillStyle = '#ffffff';
      ctx.font = 'bold 12px sans-serif';
      ctx.fillText(o.name || o.type, ox + 6, oy + 16);

      if (o.id === selectedId) {
        ctx.strokeStyle = '#1873d3';
        ctx.lineWidth = 3 / ed2dCam.zoom;
        ctx.strokeRect(ox - 2, oy - 2, ow + 4, oh + 4);
        // 缩放手柄
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(ox + ow - 6, oy + oh - 6, 12, 12);
        ctx.strokeRect(ox + ow - 6, oy + oh - 6, 12, 12);
      }
    });

    ctx.restore();
  }

  function teardown2DEditor() {
    if (ed2dResizeObs) ed2dResizeObs.disconnect();
    ed2dCanvas = null;
    ed2dCtx = null;
  }

  function refreshViewport() {
    if (playRuntime) return;
    if (is3d) rebuild3DMeshes();
    else draw2DEditor();
  }

  // ==========================================================================
  // 大纲、对象选择与属性检查器
  // ==========================================================================
  const hierList = document.getElementById('st-hierarchy-list');
  const hierSearch = document.getElementById('st-hier-search');
  const inspectorRoot = document.getElementById('st-obj-inspector');

  function renderHierarchy() {
    if (!hierList) return;
    const q = (hierSearch ? hierSearch.value : '').trim().toLowerCase();
    hierList.innerHTML = '';
    sceneData.objects.forEach((o) => {
      if (q && !(o.name || '').toLowerCase().includes(q) && !(o.type || '').toLowerCase().includes(q)) return;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hier-item' + (o.id === selectedId ? ' is-selected' : '');
      const n = document.createElement('span');
      n.textContent = o.name || o.id;
      const t = document.createElement('span');
      t.className = 'hier-type';
      t.textContent = o.type;
      btn.append(n, t);
      btn.addEventListener('click', () => selectObject(o.id));
      hierList.appendChild(btn);
    });
  }

  function selectObject(id) {
    selectedId = id;
    renderHierarchy();
    renderInspector();
    if (is3d && edTransform && !playRuntime) {
      if (id && edMeshMap.has(id)) edTransform.attach(edMeshMap.get(id));
      else edTransform.detach();
    } else if (!is3d && !playRuntime) {
      draw2DEditor();
    }
  }

  function fieldInput(label, type, value, onChange, extra = {}) {
    const wrap = document.createElement('label');
    wrap.className = 'field' + (extra.full ? ' field-full' : '');
    const sp = document.createElement('span');
    sp.textContent = label;
    const inp = document.createElement(type === 'textarea' ? 'textarea' : 'input');
    if (type !== 'textarea') inp.type = type;
    if (type === 'checkbox') {
      wrap.classList.add('check-field');
      inp.checked = !!value;
      wrap.append(inp, sp);
      inp.addEventListener('change', () => onChange(inp.checked));
      return wrap;
    }
    inp.value = value ?? '';
    if (extra.step) inp.step = String(extra.step);
    if (extra.rows) inp.rows = extra.rows;
    wrap.append(sp, inp);
    inp.addEventListener('change', () => onChange(type === 'number' ? Number(inp.value) : inp.value));
    return wrap;
  }

  function renderInspector() {
    if (!inspectorRoot) return;
    const obj = sceneData.objects.find((o) => o.id === selectedId);
    inspectorRoot.innerHTML = '';
    if (!obj) {
      const m = document.createElement('div');
      m.className = 'empty-inline';
      m.textContent = '未选中对象';
      inspectorRoot.appendChild(m);
      return;
    }

    const h = document.createElement('h3');
    h.className = 'inspector-h3';
    h.textContent = `对象属性（${obj.type}）`;
    inspectorRoot.appendChild(h);

    const grid = document.createElement('div');
    grid.className = 'form-grid';

    grid.appendChild(fieldInput('名称', 'text', obj.name || '', (v) => {
      markDirty();
      obj.name = v;
      renderHierarchy();
      if (!is3d) draw2DEditor();
    }, { full: true }));

    grid.appendChild(fieldInput('颜色', 'color', obj.color || '#1873d3', (v) => {
      markDirty();
      obj.color = v;
      refreshViewport();
    }));

    grid.appendChild(fieldInput('启用碰撞体', 'checkbox', obj.collider !== false, (v) => {
      markDirty();
      obj.collider = v;
    }));

    if (is3d) {
      obj.position = obj.position || [0, 0, 0];
      obj.rotation = obj.rotation || [0, 0, 0];
      obj.scale = obj.scale || [1, 1, 1];
      ['位置 X,Y,Z', '旋转 X,Y,Z', '缩放 X,Y,Z'].forEach((lbl, idx) => {
        const key = ['position', 'rotation', 'scale'][idx];
        const block = document.createElement('div');
        block.className = 'field field-full';
        const sp = document.createElement('span');
        sp.textContent = lbl;
        const row = document.createElement('div');
        row.className = 'vec3-grid';
        [0, 1, 2].forEach((axis) => {
          const inp = document.createElement('input');
          inp.type = 'number';
          inp.step = idx === 1 ? '0.1' : '0.25';
          inp.value = String(obj[key][axis] ?? (idx === 2 ? 1 : 0));
          inp.addEventListener('change', () => {
            markDirty();
            obj[key][axis] = Number(inp.value) || 0;
            refreshViewport();
          });
          row.appendChild(inp);
        });
        block.append(sp, row);
        grid.appendChild(block);
      });
    } else {
      grid.appendChild(fieldInput('X 坐标', 'number', obj.x ?? 0, (v) => { markDirty(); obj.x = v; refreshViewport(); }, { step: 10 }));
      grid.appendChild(fieldInput('Y 坐标', 'number', obj.y ?? 0, (v) => { markDirty(); obj.y = v; refreshViewport(); }, { step: 10 }));
      grid.appendChild(fieldInput('宽度 W', 'number', obj.w ?? 48, (v) => { markDirty(); obj.w = Math.max(12, v); refreshViewport(); }, { step: 10 }));
      grid.appendChild(fieldInput('高度 H', 'number', obj.h ?? 48, (v) => { markDirty(); obj.h = Math.max(12, v); refreshViewport(); }, { step: 10 }));
    }

    // 特殊玩法属性
    obj.props = obj.props || {};
    if (obj.type === 'coin') {
      grid.appendChild(fieldInput('收集得分', 'number', obj.props.points ?? 100, (v) => { markDirty(); obj.props.points = v; }, { step: 10, full: true }));
    } else if (obj.type === 'bounce') {
      grid.appendChild(fieldInput('弹跳力度', 'number', obj.props.power ?? (is3d ? 18 : 820), (v) => { markDirty(); obj.props.power = v; }, { step: 1, full: true }));
    } else if (obj.type === 'moving') {
      grid.appendChild(fieldInput('移动轴 (x/y/z)', 'text', obj.props.axis || 'x', (v) => { markDirty(); obj.props.axis = v; }));
      grid.appendChild(fieldInput('移动幅度', 'number', obj.props.range ?? (is3d ? 4 : 120), (v) => { markDirty(); obj.props.range = v; }));
      grid.appendChild(fieldInput('移动速度', 'number', obj.props.speed ?? 1.5, (v) => { markDirty(); obj.props.speed = v; }, { step: 0.2, full: true }));
    } else if (obj.type === 'npc') {
      grid.appendChild(fieldInput('NPC 对话内容', 'textarea', obj.props.dialog || '你好，欢迎来到我的世界！', (v) => { markDirty(); obj.props.dialog = v; }, { full: true, rows: 2 }));
    } else if (obj.type === 'goal') {
      grid.appendChild(fieldInput('通关奖励分', 'number', obj.props.bonus ?? 300, (v) => { markDirty(); obj.props.bonus = v; }, { step: 50, full: true }));
    } else if (obj.type === 'model_glb') {
      grid.appendChild(fieldInput('GLB 模型地址', 'text', obj.props.modelUrl || '', (v) => { markDirty(); obj.props.modelUrl = v; refreshViewport(); }, { full: true }));
    }

    inspectorRoot.appendChild(grid);
  }

  // -------------------- 添加预制件、复制、删除 --------------------
  function addPrefab(type, extraProps = {}) {
    markDirty();
    const id = type + '_' + Math.random().toString(36).slice(2, 7);
    const labelMap = {
      box: '立方体', sphere: '球体', cylinder: '圆柱', spawn: '出生点', checkpoint: '检查点',
      coin: '星币', bounce: '弹跳板', moving: '移动平台', hazard: '陷阱', goal: '终点门',
      npc: '向导NPC', tree: '树木', light: '点光源', model_glb: '3D模型', platform: '平台',
    };
    const colorMap = {
      spawn: '#1873d3', checkpoint: '#0f7661', coin: '#f5b301', bounce: '#1fa36b',
      moving: '#6750a4', hazard: '#d93829', goal: '#f5b301', npc: '#0f7661',
      tree: '#2d6a3e', light: '#fff2a6', platform: '#2d6a3e',
    };

    let def;
    if (is3d) {
      const noCol = ['coin', 'hazard', 'goal', 'light'].includes(type);
      const scaleMap = {
        box: [3, 1, 3], spawn: [4, 0.4, 4], checkpoint: [4, 0.8, 4], coin: [0.9, 0.9, 0.9],
        bounce: [2.8, 0.5, 2.8], moving: [3, 0.6, 3], hazard: [3, 0.5, 1.5], goal: [2.4, 3, 1],
      };
      def = {
        id,
        name: (labelMap[type] || type) + ' ' + (sceneData.objects.length + 1),
        type,
        position: [0, type === 'coin' ? 2 : 1, -4],
        rotation: [0, 0, 0],
        scale: scaleMap[type] || [1.2, 1.2, 1.2],
        color: colorMap[type] || '#3b8ee6',
        collider: !noCol,
        props: extraProps,
      };
    } else {
      const noCol = ['spawn', 'coin', 'checkpoint', 'hazard', 'goal', 'npc'].includes(type);
      const sizeMap = { platform: [180, 32], moving: [140, 26], coin: [32, 32], bounce: [56, 24], hazard: [100, 36], goal: [48, 84] };
      const [w, h] = sizeMap[type] || [48, 48];
      def = {
        id,
        name: (labelMap[type] || type) + ' ' + (sceneData.objects.length + 1),
        type,
        x: Math.round(ed2dCam.x + 220),
        y: Math.round(ed2dCam.y + 220),
        w,
        h,
        color: colorMap[type] || '#1873d3',
        collider: !noCol,
        props: extraProps,
      };
    }

    sceneData.objects.push(def);
    selectObject(def.id);
    refreshViewport();
    log('已添加预制件：' + def.name);
  }

  document.querySelectorAll('[data-add-prefab]').forEach((btn) => {
    btn.addEventListener('click', () => addPrefab(btn.getAttribute('data-add-prefab')));
  });

  if (hierSearch) hierSearch.addEventListener('input', renderHierarchy);

  document.getElementById('st-dup-btn')?.addEventListener('click', () => {
    const src = sceneData.objects.find((o) => o.id === selectedId);
    if (!src) return;
    markDirty();
    const copy = JSON.parse(JSON.stringify(src));
    copy.id = src.type + '_' + Math.random().toString(36).slice(2, 7);
    copy.name = (src.name || src.type) + ' 副本';
    if (is3d && Array.isArray(copy.position)) copy.position[0] += 2;
    else if (!is3d) copy.x = (Number(copy.x) || 0) + 40;
    sceneData.objects.push(copy);
    selectObject(copy.id);
    refreshViewport();
    log('已复制对象：' + copy.name);
  });

  document.getElementById('st-del-btn')?.addEventListener('click', () => {
    const idx = sceneData.objects.findIndex((o) => o.id === selectedId);
    if (idx === -1) return;
    markDirty();
    const removed = sceneData.objects.splice(idx, 1)[0];
    selectedId = sceneData.objects[0] ? sceneData.objects[0].id : null;
    selectObject(selectedId);
    refreshViewport();
    log('已删除对象：' + (removed.name || removed.id));
  });

  // -------------------- 工具栏（Gizmo / 吸附 / 撤销重做 / 快捷键） --------------------
  document.querySelectorAll('[data-gizmo]').forEach((btn) => {
    btn.addEventListener('click', () => {
      gizmoMode = btn.getAttribute('data-gizmo') || 'translate';
      document.querySelectorAll('[data-gizmo]').forEach((b) => b.classList.toggle('is-active', b === btn));
      if (edTransform) edTransform.setMode(gizmoMode);
    });
  });

  document.getElementById('st-snap')?.addEventListener('change', (e) => {
    snapEnabled = !!e.target.checked;
    applySnap3D();
  });

  function doUndo() {
    if (undoStack.length === 0 || playRuntime) return;
    redoStack.push(JSON.stringify(sceneData));
    sceneData = JSON.parse(undoStack.pop());
    renderAllPanels();
    refreshViewport();
    log('已撤销上一步操作');
  }

  function doRedo() {
    if (redoStack.length === 0 || playRuntime) return;
    undoStack.push(JSON.stringify(sceneData));
    sceneData = JSON.parse(redoStack.pop());
    renderAllPanels();
    refreshViewport();
    log('已重做操作');
  }

  document.getElementById('st-undo')?.addEventListener('click', doUndo);
  document.getElementById('st-redo')?.addEventListener('click', doRedo);

  window.addEventListener('keydown', (e) => {
    if (playRuntime) return;
    if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'z') {
      e.preventDefault();
      if (e.shiftKey) doRedo(); else doUndo();
    } else if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      saveProject();
    } else if (e.key.toLowerCase() === 'w') {
      document.querySelector('[data-gizmo="translate"]')?.click();
    } else if (e.key.toLowerCase() === 'e') {
      document.querySelector('[data-gizmo="rotate"]')?.click();
    } else if (e.key.toLowerCase() === 'r') {
      document.querySelector('[data-gizmo="scale"]')?.click();
    }
  });

  // -------------------- 世界、角色与镜头设置绑定 --------------------
  function bindWorldFields() {
    const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };
    const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = !!v; };

    setVal('st-camera-mode', sceneData.camera.mode || (is3d ? 'third_person' : 'side_2d'));
    setVal('st-cam-dist', sceneData.camera.distance ?? 9.5);
    setVal('st-cam-height', sceneData.camera.height ?? 4.2);
    setChk('st-cam-allow-switch', sceneData.camera.allowSwitch !== false);

    setChk('st-avatar-use-player', sceneData.avatar.usePlayerAvatar !== false);
    setVal('st-avatar-speed', sceneData.avatar.speed ?? (is3d ? 8.2 : 300));
    setVal('st-avatar-jump', sceneData.avatar.jumpForce ?? (is3d ? 11 : 580));

    setVal('st-world-sky', sceneData.world.skyColor || '#d8ebff');
    setVal('st-world-gravity', sceneData.world.gravity ?? (is3d ? -24 : 1350));
    setVal('st-world-ambient', sceneData.world.ambientIntensity ?? 0.85);
    setVal('st-world-fog', sceneData.world.fogDensity ?? 0.006);
    setVal('st-world-width', sceneData.world.width ?? 1600);
    setVal('st-world-height', sceneData.world.height ?? 720);

    sceneData.multiplayer = sceneData.multiplayer || { enabled: true, enableChat: true, maxPlayers: 16 };
    setChk('st-mp-enabled', sceneData.multiplayer.enabled !== false);
    setChk('st-mp-chat', sceneData.multiplayer.enableChat !== false);
    setVal('st-mp-max', sceneData.multiplayer.maxPlayers ?? 16);
  }

  const onBind = (id, ev, fn) => document.getElementById(id)?.addEventListener(ev, (e) => { markDirty(); fn(e.target); });
  onBind('st-camera-mode', 'change', (el) => { sceneData.camera.mode = el.value; });
  onBind('st-cam-dist', 'change', (el) => { sceneData.camera.distance = Number(el.value) || 9.5; });
  onBind('st-cam-height', 'change', (el) => { sceneData.camera.height = Number(el.value) || 4.2; });
  onBind('st-cam-allow-switch', 'change', (el) => { sceneData.camera.allowSwitch = el.checked; });
  onBind('st-avatar-use-player', 'change', (el) => { sceneData.avatar.usePlayerAvatar = el.checked; });
  onBind('st-avatar-speed', 'change', (el) => { sceneData.avatar.speed = Number(el.value) || 8; });
  onBind('st-avatar-jump', 'change', (el) => { sceneData.avatar.jumpForce = Number(el.value) || 10; });
  onBind('st-world-sky', 'input', (el) => { sceneData.world.skyColor = el.value; sceneData.world.fogColor = el.value; refreshViewport(); });
  onBind('st-world-gravity', 'change', (el) => { sceneData.world.gravity = Number(el.value); });
  onBind('st-world-ambient', 'change', (el) => { sceneData.world.ambientIntensity = Number(el.value); refreshViewport(); });
  onBind('st-world-fog', 'change', (el) => { sceneData.world.fogDensity = Number(el.value); });
  onBind('st-world-width', 'change', (el) => { sceneData.world.width = Number(el.value) || 1600; refreshViewport(); });
  onBind('st-world-height', 'change', (el) => { sceneData.world.height = Number(el.value) || 720; refreshViewport(); });
  onBind('st-mp-enabled', 'change', (el) => { sceneData.multiplayer.enabled = el.checked; });
  onBind('st-mp-chat', 'change', (el) => { sceneData.multiplayer.enableChat = el.checked; });
  onBind('st-mp-max', 'change', (el) => { sceneData.multiplayer.maxPlayers = Math.max(2, Math.min(32, Number(el.value) || 16)); });

  // -------------------- 可视化触发规则 + ZenScript 脚本 --------------------
  const trListEl = document.getElementById('st-triggers-list');
  const scriptEl = document.getElementById('st-script-editor');

  function renderTriggersAndScript() {
    if (trListEl) {
      trListEl.innerHTML = '';
      if (sceneData.triggers.length === 0) {
        const m = document.createElement('div');
        m.className = 'empty-inline';
        m.textContent = '无规则';
        trListEl.appendChild(m);
      } else {
        sceneData.triggers.forEach((tr, i) => {
          const row = document.createElement('div');
          row.className = 'trigger-item';
          const txt = document.createElement('span');
          txt.textContent = `${tr.event} → ${tr.action}(${tr.value || ''})`;
          const del = document.createElement('button');
          del.type = 'button';
          del.className = 'btn btn-quiet-danger btn-xs';
          del.textContent = '删';
          del.addEventListener('click', () => {
            markDirty();
            sceneData.triggers.splice(i, 1);
            renderTriggersAndScript();
          });
          row.append(txt, del);
          trListEl.appendChild(row);
        });
      }
    }
    if (scriptEl) {
      scriptEl.value = sceneData.script || '';
    }
  }

  document.getElementById('st-tr-add-btn')?.addEventListener('click', () => {
    const ev = document.getElementById('st-tr-event')?.value || 'onStart';
    const act = document.getElementById('st-tr-action')?.value || 'toast';
    const val = document.getElementById('st-tr-value')?.value.trim() || '';
    markDirty();
    sceneData.triggers.push({ id: 'tr_' + Date.now(), event: ev, target: '*', action: act, value: val });
    const vEl = document.getElementById('st-tr-value');
    if (vEl) vEl.value = '';
    renderTriggersAndScript();
  });

  if (scriptEl) {
    scriptEl.addEventListener('input', () => {
      sceneData.script = scriptEl.value;
      dirty = true;
      if (saveStateEl) saveStateEl.textContent = '有未保存更改';
    });
  }

  const snippets = {
    toast: '\non("start") {\n  ui.toast("开始");\n}\n',
    dialog: '\non("goal") {\n  ui.dialog("通关");\n}\n',
    audio: '\non("collect") {\n  audio.play("coin");\n}\n',
    db: '\non("goal") {\n  db.set("player", "cleared", "true");\n}\n',
    lb: '\non("goal") {\n  leaderboard.submit("main");\n}\n',
  };
  document.querySelectorAll('[data-insert-snippet]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!scriptEl) return;
      const key = btn.getAttribute('data-insert-snippet');
      scriptEl.value += snippets[key] || '';
      sceneData.script = scriptEl.value;
      markDirty();
    });
  });

  // -------------------- 素材管理（.glb / 图片 / 音频） --------------------
  const assetListEl = document.getElementById('st-asset-list');
  function renderAssets() {
    if (!assetListEl) return;
    assetListEl.innerHTML = '';
    if (assets.length === 0) {
      const m = document.createElement('div');
      m.className = 'empty-inline';
      m.textContent = '暂无素材';
      assetListEl.appendChild(m);
      return;
    }
    assets.forEach((a) => {
      const row = document.createElement('div');
      row.className = 'asset-item';
      const name = document.createElement('span');
      name.className = 'asset-name';
      name.title = a.filename;
      name.textContent = `[${a.asset_type}] ${a.filename}`;
      row.appendChild(name);

      if (a.asset_type === 'model_glb' && is3d) {
        const useBtn = document.createElement('button');
        useBtn.type = 'button';
        useBtn.className = 'btn btn-tonal btn-xs';
        useBtn.textContent = '+场景';
        useBtn.addEventListener('click', () => addPrefab('model_glb', { modelUrl: a.url }));
        row.appendChild(useBtn);
      }

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-quiet-danger btn-xs';
      delBtn.textContent = '删';
      delBtn.addEventListener('click', async () => {
        const res = await fetch(`/api/studio/games/${boot.gameId}/assets/${a.id}/delete`, {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrf },
        });
        const data = await res.json();
        if (data.ok) {
          assets = assets.filter((x) => x.id !== a.id);
          renderAssets();
          log('已删除素材：' + a.filename);
        }
      });
      row.appendChild(delBtn);
      assetListEl.appendChild(row);
    });
  }

  async function uploadAssetFile(file, purpose) {
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    if (purpose) fd.append('purpose', purpose);
    log('正在上传素材：' + file.name + ' …');
    const res = await fetch(`/api/studio/games/${boot.gameId}/assets`, {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf },
      body: fd,
    });
    const data = await res.json();
    if (!data.ok) {
      window.ZenGamesUI?.toast(data.error || '上传失败', true);
      log('上传失败：' + (data.error || '未知错误'));
      return;
    }
    assets.unshift(data.asset);
    renderAssets();
    window.ZenGamesUI?.toast(purpose === 'cover' ? '封面图已更新' : '素材上传成功');
    log('素材上传成功：' + data.asset.filename);
    if (data.asset.asset_type === 'model_glb' && is3d) {
      addPrefab('model_glb', { modelUrl: data.asset.url });
    }
  }

  document.getElementById('st-asset-upload')?.addEventListener('change', (e) => {
    uploadAssetFile(e.target.files?.[0], 'asset');
    e.target.value = '';
  });
  document.getElementById('st-cover-upload')?.addEventListener('change', (e) => {
    uploadAssetFile(e.target.files?.[0], 'cover');
    e.target.value = '';
  });

  // -------------------- 实时试玩切换 --------------------
  const playBtn = document.getElementById('st-playtest-btn');
  const playLabel = document.getElementById('st-playtest-label');
  const playHud = document.getElementById('st-play-hud');
  const vpBadge = document.getElementById('st-vp-mode-badge');
  const stDialog = document.getElementById('st-game-dialog');
  const stDialogText = document.getElementById('st-game-dialog-text');

  function startPlaytest() {
    if (playRuntime) return;
    if (is3d) teardown3DEditor(); else teardown2DEditor();
    if (playHud) playHud.hidden = false;
    if (playLabel) playLabel.textContent = '停止';

    const scoreEl = document.getElementById('st-hud-score');
    const coinsEl = document.getElementById('st-hud-coins');
    const timeEl = document.getElementById('st-hud-time');

    playRuntime = new ZenRuntime(canvasHost, {
      slug: boot.slug,
      csrf,
      engineMode: boot.engineMode,
      scene: sceneData,
      playerAvatar: boot.playerAvatar,
      playerName: boot.playerName,
    }, {
      onHud(h) {
        if (scoreEl) scoreEl.textContent = String(h.score);
        if (coinsEl) coinsEl.textContent = String(h.coins);
        if (timeEl) timeEl.textContent = h.elapsed.toFixed(1) + 's';
      },
      onDialog(msg) {
        if (stDialog && stDialogText) {
          stDialogText.textContent = String(msg || '');
          stDialog.hidden = false;
        }
      },
      onLog(m) { log(m); },
    });
    log(`试玩开始`);
  }

  function stopPlaytest() {
    if (!playRuntime) return;
    playRuntime.destroy();
    playRuntime = null;
    if (playHud) playHud.hidden = true;
    if (stDialog) stDialog.hidden = true;
    if (playLabel) playLabel.textContent = '试玩';
    if (is3d) init3DEditor(); else init2DEditor();
    log('编辑模式');
  }

  playBtn?.addEventListener('click', () => (playRuntime ? stopPlaytest() : startPlaytest()));
  document.getElementById('st-stop-test-btn')?.addEventListener('click', stopPlaytest);
  document.getElementById('st-play-cam-btn')?.addEventListener('click', () => playRuntime?.cycleCameraMode());
  document.getElementById('st-game-dialog-close')?.addEventListener('click', () => { if (stDialog) stDialog.hidden = true; });

  // -------------------- 保存 / 截封面 / 导入ZIP / 直接上架 --------------------
  async function saveProject(coverDataUrl = null) {
    const payload = {
      title: document.getElementById('st-title')?.value.trim() || boot.title,
      summary: document.getElementById('st-summary')?.value.trim() || '',
      description: document.getElementById('st-description')?.value.trim() || '',
      category: document.getElementById('st-category')?.value || boot.category,
      tags: document.getElementById('st-tags')?.value.trim() || '',
      cover_color: document.getElementById('st-cover-color')?.value || boot.coverColor,
      scene: sceneData,
    };
    if (coverDataUrl) payload.cover_data_url = coverDataUrl;

    if (saveStateEl) saveStateEl.textContent = '正在保存…';
    const res = await fetch(`/api/studio/games/${boot.gameId}/save`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!data.ok) {
      window.ZenGamesUI?.toast(data.error || '保存失败', true);
      if (saveStateEl) saveStateEl.textContent = '保存失败';
      return false;
    }
    dirty = false;
    if (saveStateEl) saveStateEl.textContent = `已保存 v${data.version} (${data.saved_at})`;
    window.ZenGamesUI?.toast(coverDataUrl ? '封面已截取并保存' : '项目已保存');
    log(`项目保存成功，当前版本 v${data.version}`);
    return true;
  }

  document.getElementById('st-save-btn')?.addEventListener('click', () => saveProject());

  document.getElementById('st-capture-btn')?.addEventListener('click', () => {
    let dataUrl = null;
    if (playRuntime) {
      dataUrl = playRuntime.captureThumbnail();
    } else if (is3d && edRenderer) {
      edTransform.getHelper().visible = false;
      edRenderer.render(edScene, edCamera);
      dataUrl = edRenderer.domElement.toDataURL('image/png');
      edTransform.getHelper().visible = true;
    } else if (!is3d && ed2dCanvas) {
      dataUrl = ed2dCanvas.toDataURL('image/png');
    }
    if (dataUrl) saveProject(dataUrl);
  });

  document.getElementById('st-submit-btn')?.addEventListener('click', async () => {
    const ok = await saveProject();
    if (!ok) return;
    const res = await fetch(`/api/studio/games/${boot.gameId}/publish`, {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf },
    });
    const data = await res.json();
    if (!data.ok) {
      window.ZenGamesUI?.toast(data.error || '上架失败', true);
      return;
    }
    const badge = document.getElementById('st-status-badge');
    if (badge) {
      badge.className = 'badge badge-status-' + data.status;
      badge.textContent = data.status_label;
    }
    const lbl = document.getElementById('st-submit-label');
    if (lbl) lbl.textContent = '更新上架';
    window.ZenGamesUI?.toast(data.updated_only ? '已更新线上版本' : '已发布上架到自制图');
    log(data.updated_only ? '已同步线上版本' : '已直接发布上架：' + (data.play_url || ''));
  });

  document.getElementById('st-import-zip-input')?.addEventListener('change', async (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    if (!window.confirm('导入 ZIP 将覆盖当前项目的场景与配置，确定继续吗？')) return;
    const fd = new FormData();
    fd.append('zip', file);
    fd.append('target_game_id', String(boot.gameId));
    const res = await fetch('/api/studio/games/import', {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf },
      body: fd,
    });
    const data = await res.json();
    if (!data.ok) {
      window.ZenGamesUI?.toast(data.error || 'ZIP 导入失败', true);
      return;
    }
    window.ZenGamesUI?.toast('ZIP 导入成功，正在刷新编辑器…');
    window.location.reload();
  });

  // ==========================================================================
  // ZenDB 开发者专属云数据库管理器
  // ==========================================================================
  async function loadDbOverview() {
    try {
      const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/overview`);
      const data = await res.json();
      if (!data.ok) return;
      const qEl = document.getElementById('db-quota-text');
      if (qEl) qEl.textContent = `${(data.used_bytes / 1024).toFixed(1)} / ${data.quota_kb} KB`;
      loadKvList();
      loadColList();
      loadLbList();
    } catch (_) {}
  }

  async function loadKvList() {
    const root = document.getElementById('db-kv-list');
    if (!root) return;
    const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/kv?scope=all`);
    const data = await res.json();
    root.innerHTML = '';
    if (!data.ok || !data.items || data.items.length === 0) {
      root.innerHTML = '<div class="muted-note">暂无 KV 键值记录。</div>';
      return;
    }
    data.items.forEach((it) => {
      const row = document.createElement('div');
      row.className = 'db-row';
      const main = document.createElement('div');
      main.className = 'db-row-main';
      main.innerHTML = `<strong>${escapeHtml(it.key)}</strong> <span class="muted-inline">[${escapeHtml(it.scope)}]</span><br><code>${escapeHtml(JSON.stringify(it.value))}</code>`;
      const del = document.createElement('button');
      del.type = 'button';
      del.className = 'btn btn-quiet-danger btn-xs';
      del.textContent = '删';
      del.addEventListener('click', async () => {
        await fetch(`/api/db/${encodeURIComponent(boot.slug)}/kv/delete`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ scope: it.scope, key: it.key }),
        });
        loadDbOverview();
      });
      row.append(main, del);
      root.appendChild(row);
    });
  }

  async function loadColList() {
    const root = document.getElementById('db-col-list');
    const colName = document.getElementById('db-col-name')?.value.trim() || 'items';
    if (!root) return;
    const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/collections/${encodeURIComponent(colName)}?scope=all`);
    const data = await res.json();
    root.innerHTML = '';
    if (!data.ok || !data.items || data.items.length === 0) {
      root.innerHTML = '<div class="muted-note">该集合暂无文档记录。</div>';
      return;
    }
    data.items.forEach((doc) => {
      const row = document.createElement('div');
      row.className = 'db-row';
      const main = document.createElement('div');
      main.className = 'db-row-main';
      main.innerHTML = `<strong>${escapeHtml(doc.doc_id)}</strong><br><code>${escapeHtml(JSON.stringify(doc.data))}</code>`;
      const del = document.createElement('button');
      del.type = 'button';
      del.className = 'btn btn-quiet-danger btn-xs';
      del.textContent = '删';
      del.addEventListener('click', async () => {
        await fetch(`/api/db/${encodeURIComponent(boot.slug)}/collections/${encodeURIComponent(colName)}/delete`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ doc_id: doc.doc_id }),
        });
        loadDbOverview();
      });
      row.append(main, del);
      root.appendChild(row);
    });
  }

  async function loadLbList() {
    const root = document.getElementById('db-lb-list');
    const board = document.getElementById('db-lb-name')?.value.trim() || 'main';
    if (!root) return;
    const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/leaderboard/${encodeURIComponent(board)}`);
    const data = await res.json();
    root.innerHTML = '';
    if (!data.ok || !data.items || data.items.length === 0) {
      root.innerHTML = '<div class="muted-note">该榜单暂无玩家成绩。</div>';
      return;
    }
    data.items.forEach((r) => {
      const row = document.createElement('div');
      row.className = 'db-row';
      row.innerHTML = `<div class="db-row-main">#${r.rank} <strong>${escapeHtml(r.player_name)}</strong></div><strong>${r.score}</strong>`;
      root.appendChild(row);
    });
  }

  document.getElementById('db-kv-save')?.addEventListener('click', async () => {
    const scope = document.getElementById('db-kv-scope')?.value || 'global';
    const key = document.getElementById('db-kv-key')?.value.trim() || '';
    const rawVal = document.getElementById('db-kv-val')?.value || '';
    if (!key) return;
    let parsedVal = rawVal;
    try { parsedVal = JSON.parse(rawVal); } catch (_) {}
    const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/kv`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ scope, key, value: parsedVal }),
    });
    const data = await res.json();
    if (!data.ok) window.ZenGamesUI?.toast(data.error || '写入失败', true);
    else {
      window.ZenGamesUI?.toast('KV 数据已写入');
      loadDbOverview();
    }
  });

  document.getElementById('db-col-load')?.addEventListener('click', loadColList);
  document.getElementById('db-col-save')?.addEventListener('click', async () => {
    const col = document.getElementById('db-col-name')?.value.trim() || 'items';
    const docId = document.getElementById('db-col-docid')?.value.trim() || '';
    const raw = document.getElementById('db-col-json')?.value.trim() || '{}';
    let parsed;
    try { parsed = JSON.parse(raw); } catch (_) {
      window.ZenGamesUI?.toast('请输入合法 JSON 对象', true);
      return;
    }
    const res = await fetch(`/api/db/${encodeURIComponent(boot.slug)}/collections/${encodeURIComponent(col)}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ doc_id: docId, scope: 'global', data: parsed }),
    });
    const data = await res.json();
    if (!data.ok) window.ZenGamesUI?.toast(data.error || '保存文档失败', true);
    else {
      window.ZenGamesUI?.toast('集合文档已保存：' + data.doc_id);
      loadDbOverview();
    }
  });

  document.getElementById('db-lb-load')?.addEventListener('click', loadLbList);
  document.getElementById('db-lb-reset')?.addEventListener('click', async () => {
    const board = document.getElementById('db-lb-name')?.value.trim() || 'main';
    if (!window.confirm(`确定清空排行榜 "${board}" 的全部记录吗？`)) return;
    await fetch(`/api/db/${encodeURIComponent(boot.slug)}/leaderboard/${encodeURIComponent(board)}/reset`, {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf },
    });
    window.ZenGamesUI?.toast('排行榜已清空');
    loadDbOverview();
  });

  document.getElementById('db-copy-key')?.addEventListener('click', () => {
    const k = document.getElementById('db-api-key')?.textContent || '';
    navigator.clipboard?.writeText(k).then(() => window.ZenGamesUI?.toast('已复制开发者 API Key'));
  });

  document.getElementById('db-rotate-key')?.addEventListener('click', async () => {
    if (!window.confirm('重置后旧 API Key 将立即失效，确定继续？')) return;
    const res = await fetch(`/api/studio/games/${boot.gameId}/rotate-key`, {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf },
    });
    const data = await res.json();
    if (data.ok) {
      const el = document.getElementById('db-api-key');
      if (el) el.textContent = data.api_key;
      window.ZenGamesUI?.toast('API Key 已重置');
    }
  });

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  }

  function renderAllPanels() {
    renderHierarchy();
    renderInspector();
    bindWorldFields();
    renderTriggersAndScript();
    renderAssets();
  }

  // 启动编辑器
  renderAllPanels();
  if (is3d) init3DEditor();
  else init2DEditor();
  log(`READY · ${is3d ? '3D' : '2D'} · ${sceneData.objects.length} objects`);
}
