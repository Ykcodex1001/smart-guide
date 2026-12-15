// Interactive 3D room: explore a design, move / rotate / replace / delete /
// add real catalog products, with live prices. Runs in the app's WebView
// (or any browser) and talks to the REST API.
//
// Start:  /viewer/#design=ID&token=TOKEN&lang=ar   (hash: never sent to the server)
//    or:  SmartRoom.init({ design, token, lang, api })  from the host app.
// Events to the host app go through window.FlutterBridge.postMessage(json)
// when present: ready, selected, changed, saved, error.
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { GTAOPass } from 'three/addons/postprocessing/GTAOPass.js';
import { OutputPass } from 'three/addons/postprocessing/OutputPass.js';
import { buildRoom, updateWallCutaway } from './room.js';
import { findFreeSpot, footprint, frontSpace, placementIssue, resolveWalker } from './collision.js';
import { amount, money, setLang, t } from './i18n.js';

const $ = (id) => document.getElementById(id);
const deg = (r) => (r * Math.PI) / 180;
const SNAP = 0.05;

const state = {
  api: '/api/v1', token: null, designId: null,
  design: null, room: null, items: new Map(), // itemId -> { data, object }
  selected: null, walking: false, undo: [], redo: [], busy: false,
  categories: null,
};

function notify(type, payload = {}) {
  const msg = JSON.stringify({ type, ...payload });
  try { window.FlutterBridge?.postMessage(msg); } catch { /* host may not listen */ }
  if (window.parent !== window) window.parent.postMessage({ source: 'smartroom', type, ...payload }, '*');
  window.dispatchEvent(new CustomEvent('smartroom', { detail: { type, ...payload } }));
}

// --- API ---------------------------------------------------------------------------

async function api(method, path, body) {
  const res = await fetch(state.api + path, {
    method,
    headers: {
      Accept: 'application/json',
      'Accept-Language': document.documentElement.lang,
      ...(state.token ? { Authorization: `Bearer ${state.token}` } : {}),
      ...(body ? { 'Content-Type': 'application/json' } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error(data?.message || `HTTP ${res.status}`);
    err.status = res.status;
    err.data = data;
    throw err;
  }
  return data;
}

// --- scene -------------------------------------------------------------------------------

const canvas = $('scene');
const lite = new URLSearchParams(location.hash.slice(1)).get('lite') === '1' || (navigator.hardwareConcurrency || 4) <= 2;
const renderer = new THREE.WebGLRenderer({ canvas, antialias: !lite, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(window.devicePixelRatio, lite ? 1 : 1.75));
renderer.shadowMap.enabled = !lite;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 0.92;

const scene = new THREE.Scene();
scene.background = new THREE.Color().setRGB(2.2, 1.65, 1.05); // linear, above 1: reads as the app cream (#f3eee5) after ACES tone mapping
// Soft image-based lighting: gives materials natural reflections and depth.
const pmrem = new THREE.PMREMGenerator(renderer);
scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
scene.environmentIntensity = 0.45;
const camera = new THREE.PerspectiveCamera(45, 1, 0.05, 100);
const controls = new OrbitControls(camera, canvas);
controls.enableDamping = true;
controls.maxPolarAngle = Math.PI / 2.05;
controls.minDistance = 1;
controls.maxDistance = 25;

const hemi = new THREE.HemisphereLight(0xfffaf2, 0xc9b9a3, 0.55);
scene.add(hemi);
// Daylight entering through a window (placed in loadDesign).
const sun = new THREE.DirectionalLight(0xfff4e5, 2.1);
sun.castShadow = !lite;
sun.shadow.mapSize.set(2048, 2048);
sun.shadow.bias = -0.0004;
sun.shadow.normalBias = 0.02;
sun.shadow.radius = 4;
scene.add(sun, sun.target);
// Ceiling bounce light, so the room never looks flat or dark.
const bounce = new THREE.PointLight(0xfff1de, 1.2, 0, 2);
scene.add(bounce);

// Ambient occlusion: soft contact shadows in corners and under furniture.
let composer = null;
let aoPass = null;
if (!lite) {
  composer = new EffectComposer(renderer);
  composer.addPass(new RenderPass(scene, camera));
  aoPass = new GTAOPass(scene, camera, 1, 1);
  aoPass.updateGtaoMaterial({ radius: 0.35, distanceExponent: 1.5, thickness: 1, scale: 1.1, samples: 12 });
  aoPass.updatePdMaterial({ lumaPhi: 10, depthPhi: 2, normalPhi: 3, radius: 6, rings: 2, samples: 16 });
  aoPass.blendIntensity = 0.85;
  composer.addPass(aoPass);
  composer.addPass(new OutputPass());
}

const furniture = new THREE.Group();
scene.add(furniture);
let roomView = null;

const loader = new GLTFLoader();
const modelCache = new Map();
function loadModel(url) {
  if (!modelCache.has(url)) modelCache.set(url, loader.loadAsync(url).then((g) => g.scene));
  return modelCache.get(url).then((s) => s.clone(true));
}

function placeholder(d) {
  const m = new THREE.Mesh(
    new THREE.BoxGeometry(d.length / 100, d.height / 100, d.width / 100),
    new THREE.MeshStandardMaterial({ color: 0xc9b8a3, roughness: 0.8 }),
  );
  m.position.y = d.height / 200;
  return m;
}

async function buildItemObject(item) {
  const holder = new THREE.Group();
  holder.userData.itemId = item.id;
  let model;
  try {
    model = item.model_3d_url ? await loadModel(item.model_3d_url) : placeholder(item.dimensions);
  } catch {
    model = placeholder(item.dimensions);
  }
  model.traverse((o) => { if (o.isMesh) { o.castShadow = !lite; o.receiveShadow = true; o.userData.itemId = item.id; } });
  holder.add(model);
  placeObject(holder, item.position, item.rotation_y);
  return holder;
}

function placeObject(obj, pos, rot) {
  obj.position.set(pos.x, 0, pos.z);
  obj.rotation.y = deg(rot);
}

const selectionBox = new THREE.Box3Helper(new THREE.Box3(), 0xf2994a);
selectionBox.visible = false;
scene.add(selectionBox);

function refreshSelectionBox(invalid = false) {
  const entry = state.selected && state.items.get(state.selected);
  selectionBox.visible = !!entry;
  if (!entry) return;
  selectionBox.box.setFromObject(entry.object);
  selectionBox.material.color.set(invalid ? 0xc8553d : 0xf2994a);
}

// --- loading a design --------------------------------------------------------------------

async function loadDesign() {
  const design = (await api('GET', `/designs/${state.designId}`)).data;
  const room = (await api('GET', `/rooms/${design.room_id}`)).data;
  state.design = design;
  state.room = { ...room.dimensions, openings: room.openings, appearance: room.appearance };

  if (roomView) scene.remove(roomView.group);
  roomView = buildRoom(state.room);
  scene.add(roomView.group);

  const { L, W, H } = roomView.size;
  // Sunlight comes in through the first window (or from above the north side).
  const win = state.room.openings.find((o) => o.opening_type === 'window');
  const c = win ? (win.position_x + win.width / 2) / 100 : L / 2;
  const outside = {
    north: [c, H * 1.6, -W * 0.9], south: [c, H * 1.6, W * 1.9],
    west: [-L * 0.9, H * 1.6, c], east: [L * 1.9, H * 1.6, c],
  }[win?.wall_id ?? 'north'];
  sun.position.set(...outside);
  sun.target.position.set(L / 2, 0, W / 2);
  const ext = Math.max(L, W) * 1.2;
  Object.assign(sun.shadow.camera, { left: -ext, right: ext, top: ext, bottom: -ext, near: 0.1, far: ext * 4 });
  sun.shadow.camera.updateProjectionMatrix();
  bounce.position.set(L / 2, H - 0.3, W / 2);
  frameRoom();

  await syncItems(design.items);
  updateTotals();
}

/** Fit the whole room on screen, seen from above the south side at ~50 degrees. */
function frameRoom() {
  const { L, W } = roomView.size;
  const vfov = deg(camera.fov);
  const hfov = 2 * Math.atan(Math.tan(vfov / 2) * camera.aspect);
  const radius = Math.hypot(L, W) / 2;
  const dist = (radius / Math.sin(Math.min(vfov, hfov) / 2)) * 0.9;
  const elev = deg(52);
  controls.target.set(L / 2, 0.3, W / 2);
  camera.position.set(L / 2, 0.3 + dist * Math.sin(elev), W / 2 + dist * Math.cos(elev));
  controls.update();
}

/** Bring the scene in line with the API's list of items. */
async function syncItems(items) {
  const keep = new Set(items.map((i) => i.id));
  for (const [id, entry] of state.items) {
    if (!keep.has(id)) { furniture.remove(entry.object); state.items.delete(id); }
  }
  await Promise.all(items.map(async (item) => {
    const entry = state.items.get(item.id);
    if (entry && entry.data.model_3d_url === item.model_3d_url) {
      entry.data = item;
      placeObject(entry.object, item.position, item.rotation_y);
      return;
    }
    // New or replaced product: update the data now, swap the 3D model when it has loaded.
    if (entry) entry.data = item;
    const object = await buildItemObject(item);
    const current = state.items.get(item.id);
    if (current?.object) furniture.remove(current.object);
    furniture.add(object);
    state.items.set(item.id, { data: current?.data ?? item, object });
  }));
  if (state.selected && !state.items.has(state.selected)) select(null);
  refreshSelectionBox();
  renderTags();
}

function applyDesign(design) {
  state.design = design;
  updateTotals();
  return syncItems(design.items);
}

function updateTotals() {
  const d = state.design;
  $('total').textContent = money(d.total_price);
  const el = $('remaining');
  if (d.over_budget) {
    el.textContent = `${t('over')} ${money(-d.remaining_budget)}`;
    el.classList.add('over');
  } else {
    el.textContent = `${t('remaining')}: ${money(d.remaining_budget)}`;
    el.classList.remove('over');
  }
  const used = d.budget > 0 ? Math.min(1, d.total_price / d.budget) : 0;
  const meter = $('meter-fill');
  meter.style.width = `${(used * 100).toFixed(1)}%`;
  meter.classList.toggle('over', d.over_budget);
  $('undo').disabled = !state.undo.length;
  $('redo').disabled = !state.redo.length;
  notify('changed', { total_price: d.total_price, remaining_budget: d.remaining_budget, over_budget: d.over_budget, products_count: d.items.length });
}

// --- selection panel -------------------------------------------------------------------------

function select(itemId) {
  state.selected = itemId;
  const entry = itemId && state.items.get(itemId);
  $('panel').classList.toggle('hidden', !entry);
  $('add').classList.toggle('hidden', !!entry || state.walking);
  refreshSelectionBox();
  if (!entry) { hint(''); return; }
  const d = entry.data;
  $('p-img').src = d.thumbnail_url || '';
  $('p-name').textContent = d.name;
  $('p-store').textContent = d.store.store_name;
  $('p-dims').textContent = `${d.dimensions.length} × ${d.dimensions.width} × ${d.dimensions.height} ${t('cm')}`;
  $('p-price').textContent = money(d.unit_price);
  if (!state.walking) hint(t('hintDrag'));
  notify('selected', { item_id: d.id, product_id: d.product_id });
}

let hintTimer;
function hint(text) {
  $('hint').textContent = text;
  clearTimeout(hintTimer);
  if (text) hintTimer = setTimeout(() => { $('hint').textContent = ''; }, 4000);
}

let toastTimer;
function toast(text, bad = false) {
  const el = $('toast');
  el.textContent = text;
  el.classList.toggle('bad', bad);
  el.classList.remove('hidden');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.add('hidden'), 3200);
}

function reportError(err) {
  const issue = err?.data?.issues?.[0]?.code;
  toast(issue ? t(issue) : (err?.message || t('error')), true);
  notify('error', { message: err?.message, status: err?.status });
}

// --- edit operations (each one is undoable) -----------------------------------------------------

const others = (id) => [...state.items.values()].map((e) => e.data).filter((d) => d.id !== id);

async function run(op, { record = true } = {}) {
  if (state.busy) return false;
  state.busy = true;
  try {
    const inverse = await op.apply();
    if (record) { state.undo.push(inverse); state.redo = []; }
    return inverse;
  } catch (err) {
    reportError(err);
    return false;
  } finally {
    state.busy = false;
    updateTotals();
  }
}

function itemOrFail(itemId) {
  const entry = state.items.get(itemId);
  if (!entry) throw new Error(t('error'));
  return entry.data;
}

function moveOp(itemId, to) {
  return {
    async apply() {
      const item = itemOrFail(itemId);
      const from = { position: { ...item.position }, rotation_y: item.rotation_y };
      const issue = placementIssue(item, to.position, to.rotation_y, state.room, others(itemId));
      if (issue) throw Object.assign(new Error(t(issue)), { data: { issues: [{ code: issue }] } });
      const res = await api('PUT', `/designs/${state.designId}/products/${itemId}/position`, { position: { x: to.position.x, z: to.position.z }, rotation_y: to.rotation_y });
      await applyDesign(res.data);
      return moveOp(itemId, from);
    },
  };
}

function deleteOp(itemId) {
  return {
    async apply() {
      const item = itemOrFail(itemId);
      const res = await api('DELETE', `/designs/${state.designId}/products/${itemId}`);
      select(null);
      await applyDesign(res.data);
      return addOp(item.product_id, item.variant_id, { position: item.position, rotation_y: item.rotation_y });
    },
  };
}

function addOp(productId, variantId, at) {
  return {
    async apply() {
      const before = new Set(state.items.keys());
      const res = await api('POST', `/designs/${state.designId}/products`, {
        product_id: productId, variant_id: variantId || null,
        position: { x: at.position.x, z: at.position.z }, rotation_y: at.rotation_y,
      });
      await applyDesign(res.data);
      const added = res.data.items.find((i) => !before.has(i.id));
      if (added) select(added.id);
      return deleteOp(added.id);
    },
  };
}

function replaceOp(itemId, productId) {
  return {
    async apply() {
      const previous = itemOrFail(itemId).product_id;
      const res = await api('PUT', `/designs/${state.designId}/products/${itemId}`, { product_id: productId });
      await applyDesign(res.data);
      select(itemId);
      return replaceOp(itemId, previous);
    },
  };
}

async function undo() {
  const op = state.undo.pop();
  if (!op) return;
  const inverse = await run(op, { record: false });
  if (inverse) state.redo.push(inverse); else state.undo.push(op);
  updateTotals();
}

async function redo() {
  const op = state.redo.pop();
  if (!op) return;
  const inverse = await run(op, { record: false });
  if (inverse) state.undo.push(inverse); else state.redo.push(op);
  updateTotals();
}

function rotateSelected() {
  const item = state.items.get(state.selected)?.data;
  if (!item) return;
  // Next quarter turn that fits and leaves room to use the piece (never facing a wall).
  for (const step of [90, 180, 270]) {
    const r = (item.rotation_y + step) % 360;
    if (placementIssue(item, item.position, r, state.room, others(item.id))) continue;
    if (frontSpace(item, item.position, r, state.room) < 40) continue;
    return run(moveOp(item.id, { position: item.position, rotation_y: r }));
  }
  toast(t('noSpace'), true);
}

// --- product picker (replace / add) ------------------------------------------------------------------

async function categoryId(slug) {
  if (!state.categories) {
    const res = await api('GET', '/categories');
    state.categories = new Map();
    for (const parent of res.data) for (const c of [parent, ...(parent.children || [])]) state.categories.set(c.slug, c.id);
  }
  return state.categories.get(slug);
}

let pickerMode = null; // { kind: 'replace', itemId, category } | { kind: 'add' }

async function openPicker(mode) {
  pickerMode = mode;
  $('picker-title').textContent = mode.kind === 'replace' ? t('replaceTitle') : t('addTitle');
  $('picker').classList.remove('hidden');
  $('panel').classList.add('hidden');
  await renderPicker();
}

async function renderPicker() {
  const list = $('picker-list');
  list.innerHTML = '<div class="picker-empty"><div class="spinner" style="margin:auto"></div></div>';
  const params = new URLSearchParams({ per_page: '50', sort: 'price_asc' });
  if (!$('all-stores').checked) for (const id of state.design.store_ids || []) params.append('store_ids[]', id);
  if (pickerMode.kind === 'replace') {
    const cid = await categoryId(pickerMode.category);
    if (cid) params.set('category_id', cid);
  }
  try {
    const res = await api('GET', `/products?${params}`);
    const products = res.data.filter((p) => p.model_3d_url && (pickerMode.kind !== 'replace' || p.id !== pickerMode.productId));
    list.innerHTML = products.length ? '' : `<div class="picker-empty">${t('empty')}</div>`;
    for (const p of products) {
      const card = document.createElement('button');
      card.className = 'card';
      card.innerHTML = `<img alt="" loading="lazy"><div><div class="n"></div><div class="s"></div><div class="p"></div></div>`;
      card.querySelector('img').src = p.thumbnail_url || '';
      card.querySelector('.n').textContent = p.name;
      card.querySelector('.s').textContent = `${p.store.store_name} · ${p.dimensions.length}×${p.dimensions.width}×${p.dimensions.height}`;
      card.querySelector('.p').textContent = money(p.price);
      card.onclick = () => choose(p);
      list.appendChild(card);
    }
  } catch (err) {
    list.innerHTML = '';
    reportError(err);
  }
}

async function choose(product) {
  $('picker').classList.add('hidden');
  if (pickerMode.kind === 'replace') {
    await run(replaceOp(pickerMode.itemId, product.id));
  } else {
    const probe = { id: -1, dimensions: product.dimensions };
    const spot = findFreeSpot(probe, state.room, others(-1));
    if (!spot) { toast(t('noSpace'), true); return; }
    await run(addOp(product.id, null, spot));
  }
  if (state.selected) select(state.selected);
}

// --- pointer: select and drag (top view) -----------------------------------------------------------

const raycaster = new THREE.Raycaster();
const floorPlane = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0);
const ndc = new THREE.Vector2();
let drag = null;

function pointerToNdc(e) {
  const r = canvas.getBoundingClientRect();
  ndc.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
  raycaster.setFromCamera(ndc, camera);
}

function pickItem(e) {
  pointerToNdc(e);
  const hit = raycaster.intersectObjects(furniture.children, true)[0];
  return hit?.object?.userData?.itemId ?? null;
}

function floorPoint(e) {
  pointerToNdc(e);
  const p = new THREE.Vector3();
  return raycaster.ray.intersectPlane(floorPlane, p) ? p : null;
}

let downAt = null;
canvas.addEventListener('pointerdown', (e) => {
  downAt = { x: e.clientX, y: e.clientY, time: performance.now() };
  if (state.walking || !state.selected) return;
  const id = pickItem(e);
  if (id !== state.selected) return;
  const entry = state.items.get(id);
  const p = floorPoint(e);
  if (!p) return;
  drag = { id, offset: new THREE.Vector3().subVectors(entry.object.position, p), start: { ...entry.data.position }, pos: null, valid: true };
  controls.enabled = false;
  canvas.setPointerCapture(e.pointerId);
});

canvas.addEventListener('pointermove', (e) => {
  if (!drag) return;
  const p = floorPoint(e);
  if (!p) return;
  const entry = state.items.get(drag.id);
  const pos = {
    x: Math.round((p.x + drag.offset.x) / SNAP) * SNAP,
    z: Math.round((p.z + drag.offset.z) / SNAP) * SNAP,
  };
  drag.pos = pos;
  drag.valid = !placementIssue(entry.data, pos, entry.data.rotation_y, state.room, others(drag.id));
  placeObject(entry.object, pos, entry.data.rotation_y);
  refreshSelectionBox(!drag.valid);
});

canvas.addEventListener('pointerup', async (e) => {
  const moved = downAt && Math.hypot(e.clientX - downAt.x, e.clientY - downAt.y) > 6;
  if (drag) {
    const d = drag;
    drag = null;
    controls.enabled = !state.walking;
    const entry = state.items.get(d.id);
    if (d.pos && moved) {
      if (d.valid) {
        const ok = await run(moveOp(d.id, { position: d.pos, rotation_y: entry.data.rotation_y }));
        if (!ok) placeObject(entry.object, entry.data.position, entry.data.rotation_y);
      } else {
        const issue = placementIssue(entry.data, d.pos, entry.data.rotation_y, state.room, others(d.id));
        toast(t(issue), true);
        placeObject(entry.object, entry.data.position, entry.data.rotation_y);
      }
      refreshSelectionBox();
      return;
    }
  }
  if (!moved && downAt && performance.now() - downAt.time < 500) select(pickItem(e));
});

// --- walk mode (first person) ---------------------------------------------------------------------

const walker = { pos: new THREE.Vector3(), yaw: 0, pitch: 0, move: { x: 0, z: 0 }, keys: new Set() };
const EYE = 1.6;

function setWalking(on) {
  state.walking = on;
  controls.enabled = !on;
  roomView.ceiling.visible = on;
  $('joystick').classList.toggle('hidden', !on);
  $('mode').classList.toggle('active', on);
  $('mode').setAttribute('aria-label', on ? t('orbit') : t('walk'));
  $('mode').title = on ? t('orbit') : t('walk');
  $('add').classList.toggle('hidden', on || !!state.selected);
  if (on) {
    // Enter by the first door, or the room center.
    const door = state.room.openings.find((o) => o.opening_type === 'door');
    const { L, W } = roomView.size;
    let x = L / 2, z = W / 2;
    if (door) {
      const c = (door.position_x + door.width / 2) / 100;
      ({ x, z } = { north: { x: c, z: 0.35 }, south: { x: c, z: W - 0.35 }, west: { x: 0.35, z: c }, east: { x: L - 0.35, z: c } }[door.wall_id]);
    }
    // Look towards the middle of the room (camera forward is -z rotated by yaw).
    const yaw = Math.atan2(-(L / 2 - x), -(W / 2 - z));
    walker.pos.set(x, EYE, z);
    walker.yaw = yaw;
    walker.pitch = -0.18;
    camera.fov = 62;
    camera.updateProjectionMatrix();
    hint(t('hintWalk'));
  } else {
    camera.fov = 45;
    camera.updateProjectionMatrix();
    frameRoom();
  }
}

// Look around: drag anywhere except the joystick.
let look = null;
canvas.addEventListener('pointerdown', (e) => { if (state.walking) look = { x: e.clientX, y: e.clientY }; });
window.addEventListener('pointermove', (e) => {
  if (!state.walking || !look) return;
  walker.yaw -= (e.clientX - look.x) * 0.005;
  walker.pitch = Math.max(-1.2, Math.min(1.2, walker.pitch - (e.clientY - look.y) * 0.004));
  look = { x: e.clientX, y: e.clientY };
});
window.addEventListener('pointerup', () => { look = null; });

// Joystick.
const stick = $('joystick');
const knob = stick.querySelector('.knob');
let stickId = null;
stick.addEventListener('pointerdown', (e) => { stickId = e.pointerId; stick.setPointerCapture(e.pointerId); moveStick(e); });
stick.addEventListener('pointermove', (e) => { if (e.pointerId === stickId) moveStick(e); });
stick.addEventListener('pointerup', () => { stickId = null; walker.move = { x: 0, z: 0 }; knob.style.transform = ''; });
function moveStick(e) {
  const r = stick.getBoundingClientRect();
  let dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2);
  const len = Math.hypot(dx, dy), max = r.width / 2 - 10;
  if (len > max) { dx = (dx / len) * max; dy = (dy / len) * max; }
  knob.style.transform = `translate(${dx}px, ${dy}px)`;
  walker.move = { x: dx / max, z: dy / max };
}

window.addEventListener('keydown', (e) => walker.keys.add(e.key.toLowerCase()));
window.addEventListener('keyup', (e) => walker.keys.delete(e.key.toLowerCase()));

function stepWalker(dt) {
  const k = walker.keys;
  let fwd = -walker.move.z, side = walker.move.x;
  if (k.has('w') || k.has('arrowup')) fwd += 1;
  if (k.has('s') || k.has('arrowdown')) fwd -= 1;
  if (k.has('d') || k.has('arrowright')) side += 1;
  if (k.has('a') || k.has('arrowleft')) side -= 1;
  const speed = 1.4 * dt;
  const sin = Math.sin(walker.yaw), cos = Math.cos(walker.yaw);
  walker.pos.x += (-sin * fwd + cos * side) * speed;
  walker.pos.z += (-cos * fwd - sin * side) * speed;
  resolveWalker(walker.pos, state.room, [...state.items.values()].map((e) => e.data));
  camera.position.copy(walker.pos);
  camera.rotation.set(walker.pitch, walker.yaw, 0, 'YXZ');
}

// --- loop and buttons -------------------------------------------------------------------------------

// --- floating price tags ---------------------------------------------------------------------------------

const tagLayer = $('tags');
const tagBox = new THREE.Box3();
const tagPos = new THREE.Vector3();

/** One glass tag per item: name + price, pinned above the piece. Tapping it selects the piece. */
function renderTags() {
  const seen = new Set();
  for (const [id, entry] of state.items) {
    seen.add(String(id));
    let el = tagLayer.querySelector(`[data-id="${id}"]`);
    if (!el) {
      el = document.createElement('div');
      el.className = 'tag';
      el.dataset.id = id;
      el.innerHTML = '<div class="chip"><span class="n"></span><b></b></div><span class="dot"></span>';
      el.addEventListener('pointerdown', (e) => e.stopPropagation());
      el.addEventListener('click', (e) => { e.stopPropagation(); select(id); });
      tagLayer.appendChild(el);
    }
    el.querySelector('.n').textContent = entry.data.name;
    el.querySelector('b').textContent = amount(entry.data.unit_price);
    el.setAttribute('role', 'button');
    el.setAttribute('aria-label', `${entry.data.name} ${money(entry.data.unit_price)}`);
  }
  for (const el of [...tagLayer.children]) if (!seen.has(el.dataset.id)) el.remove();
}

function updateTags() {
  if (tagLayer.classList.contains('off')) return;
  const w = window.innerWidth, h = window.innerHeight;
  for (const el of tagLayer.children) {
    const entry = state.items.get(Number(el.dataset.id)) ?? state.items.get(el.dataset.id);
    if (!entry) continue;
    tagBox.setFromObject(entry.object);
    tagBox.getCenter(tagPos);
    tagPos.y = tagBox.max.y + 0.08;
    const dist = tagPos.distanceTo(camera.position);
    tagPos.project(camera);
    const hidden = tagPos.z > 1 || tagPos.z < -1 || Math.abs(tagPos.x) > 1.1 || Math.abs(tagPos.y) > 1.1 || (state.walking && dist < 0.9);
    el.classList.toggle('hide', hidden);
    el.classList.toggle('sel', String(state.selected) === el.dataset.id);
    if (hidden) continue;
    // Keep the whole chip on screen (the pin still marks the piece).
    const half = (el.offsetWidth || 120) / 2 + 8;
    const x = Math.min(w - half, Math.max(half, (tagPos.x + 1) / 2 * w)), y = (1 - tagPos.y) / 2 * h;
    el.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px) translate(-50%, -100%)`;
    el.style.zIndex = String(1000 - Math.round(dist * 10));
  }
}

$('tags-toggle').onclick = () => {
  const off = tagLayer.classList.toggle('off');
  $('tags-toggle').classList.toggle('active', !off);
  $('tags-toggle').setAttribute('aria-pressed', String(!off));
};

function resize() {
  const w = window.innerWidth, h = window.innerHeight;
  renderer.setSize(w, h, false);
  composer?.setSize(w, h);
  camera.aspect = w / h;
  camera.updateProjectionMatrix();
  if (roomView && !state.walking) frameRoom();
}
window.addEventListener('resize', resize);

let last = performance.now();
function frame(now) {
  const dt = Math.min(0.05, (now - last) / 1000);
  last = now;
  if (roomView) {
    if (state.walking) stepWalker(dt); else controls.update();
    updateWallCutaway(roomView.walls, camera, roomView.size, state.walking);
    updateTags();
  }
  if (composer) composer.render(); else renderer.render(scene, camera);
  requestAnimationFrame(frame);
}

$('mode').onclick = () => { select(null); setWalking(!state.walking); };
$('rotate').onclick = rotateSelected;
$('delete').onclick = () => state.selected && run(deleteOp(state.selected));
$('replace').onclick = () => {
  const d = state.items.get(state.selected)?.data;
  if (d) openPicker({ kind: 'replace', itemId: d.id, category: d.category, productId: d.product_id });
};
$('close').onclick = () => select(null);
$('add').onclick = () => openPicker({ kind: 'add' });
$('picker-close').onclick = () => { $('picker').classList.add('hidden'); if (state.selected) select(state.selected); };
$('all-stores').onchange = renderPicker;
$('undo').onclick = undo;
$('redo').onclick = redo;
$('save').onclick = async () => {
  try {
    const res = await api('PUT', `/designs/${state.designId}`, { design_status: 'saved' });
    state.design = { ...state.design, ...res.data };
    toast(t('saved'));
    notify('saved', { design_id: state.designId });
  } catch (err) { reportError(err); }
};

// --- start -----------------------------------------------------------------------------------------------

let resolveReady;
const ready = new Promise((r) => { resolveReady = r; });

async function init(opts = {}) {
  const hash = new URLSearchParams(location.hash.slice(1));
  state.designId = opts.design ?? hash.get('design');
  state.token = opts.token ?? hash.get('token');
  state.api = opts.api ?? hash.get('api') ?? state.api;
  setLang(opts.lang ?? hash.get('lang') ?? 'ar');
  for (const [id, key] of [['undo', 'undo'], ['redo', 'redo'], ['mode', 'walk'], ['save', 'save'], ['add', 'add'], ['tags-toggle', 'prices']]) {
    $(id).title = t(key);
    $(id).setAttribute('aria-label', t(key));
  }
  if (location.hash) history.replaceState(null, '', location.pathname); // do not keep the token in the URL
  resize();
  requestAnimationFrame(frame);
  if (!state.designId) return;
  try {
    await loadDesign();
    $('loading').classList.add('done');
    notify('ready', { design_id: Number(state.designId), products_count: state.items.size });
    resolveReady(true);
  } catch (err) {
    $('loading').classList.add('done');
    reportError(err);
    resolveReady(false);
  }
}

// Public API for the host app and automated tests.
window.SmartRoom = {
  init, ready, state,
  select, rotate: rotateSelected, undo, redo, setWalking,
  move: (itemId, x, z) => state.items.has(itemId) && run(moveOp(itemId, { position: { x, z }, rotation_y: state.items.get(itemId).data.rotation_y })),
  remove: (itemId) => state.items.has(itemId) && run(deleteOp(itemId)),
  replace: (itemId, productId) => run(replaceOp(itemId, productId)),
  add: async (productId) => {
    const product = (await api('GET', `/products/${productId}`)).data;
    pickerMode = { kind: 'add' };
    return choose(product);
  },
  reload: loadDesign,
  footprint, placementIssue, frontSpace,
};

if (!window.SMARTROOM_MANUAL_INIT) init();
