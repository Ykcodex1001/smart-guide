// Room geometry. Coordinates (shared with the API and the AI engine):
// meters, origin at the north-west floor corner, x along the length, z along
// the width, y up. Walls: north z=0, south z=W, west x=0, east x=L.
// An opening's position_x runs from the wall's start (smaller x or z).
import * as THREE from 'three';

const WALL_T = 0.1;

// Deterministic pseudo-random numbers so textures look the same on every load.
function rng(seed) {
  let x = seed >>> 0 || 1;
  return () => ((x = (x * 1664525 + 1013904223) >>> 0) / 4294967296);
}

/** Wood plank floor in the room's real floor color: grain, per-plank tone, seams. */
function floorTexture(hex) {
  const base = new THREE.Color(hex);
  const c = document.createElement('canvas');
  c.width = c.height = 1024;
  const g = c.getContext('2d');
  const rand = rng(7);
  const rows = 8;
  const rowH = c.height / rows;
  for (let r = 0; r < rows; r++) {
    let x = -Math.floor(rand() * 400);
    while (x < c.width) {
      const w = 380 + Math.floor(rand() * 320);
      const tone = 0.88 + rand() * 0.22;
      const col = base.clone().multiplyScalar(tone);
      g.fillStyle = `#${col.getHexString()}`;
      g.fillRect(x, r * rowH, w, rowH);
      // Grain: long, slightly wavy darker and lighter lines.
      for (let k = 0; k < 26; k++) {
        const y = r * rowH + rand() * rowH;
        const dark = rand() < 0.6;
        g.strokeStyle = dark ? `rgba(60,35,15,${0.05 + rand() * 0.08})` : `rgba(255,240,220,${0.04 + rand() * 0.06})`;
        g.lineWidth = 0.6 + rand() * 1.6;
        g.beginPath();
        g.moveTo(x, y);
        for (let t = 0; t <= w; t += 40) g.lineTo(x + t, y + Math.sin((t + k * 13) / 90) * 2.5);
        g.stroke();
      }
      if (rand() < 0.25) { // a knot
        g.fillStyle = 'rgba(70,40,18,0.18)';
        g.beginPath();
        g.ellipse(x + rand() * w, r * rowH + rowH / 2, 9 + rand() * 8, 4 + rand() * 3, 0, 0, Math.PI * 2);
        g.fill();
      }
      g.fillStyle = 'rgba(30,18,8,0.35)'; // seam
      g.fillRect(x + w - 1.5, r * rowH, 1.5, rowH);
      x += w;
    }
    g.fillStyle = 'rgba(30,18,8,0.3)';
    g.fillRect(0, (r + 1) * rowH - 1.5, c.width, 1.5);
  }
  const t = new THREE.CanvasTexture(c);
  t.wrapS = t.wrapT = THREE.RepeatWrapping;
  t.colorSpace = THREE.SRGBColorSpace;
  t.anisotropy = 8;
  return t;
}

/** Very subtle plaster grain for painted walls (used as a bump map). */
function plasterBump() {
  const c = document.createElement('canvas');
  c.width = c.height = 256;
  const g = c.getContext('2d');
  const img = g.createImageData(256, 256);
  const rand = rng(11);
  for (let i = 0; i < img.data.length; i += 4) {
    const v = 120 + rand() * 30;
    img.data[i] = img.data[i + 1] = img.data[i + 2] = v;
    img.data[i + 3] = 255;
  }
  g.putImageData(img, 0, 0);
  const t = new THREE.CanvasTexture(c);
  t.wrapS = t.wrapT = THREE.RepeatWrapping;
  t.repeat.set(4, 4);
  return t;
}

/** Builds floor, walls (with door/window holes), frames, glass, ceiling. */
export function buildRoom(room) {
  const L = room.length / 100, W = room.width / 100, H = room.height / 100;
  const group = new THREE.Group();
  group.name = 'room';

  const look = room.appearance || {};
  const floorTex = floorTexture(look.floor_color || '#c9a27a');
  floorTex.repeat.set(L / 3.2, W / 3.2);
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(L, W), new THREE.MeshStandardMaterial({ map: floorTex, bumpMap: floorTex, bumpScale: 0.6, roughness: 0.55, envMapIntensity: 0.6 }));
  floor.rotation.x = -Math.PI / 2;
  floor.position.set(L / 2, 0, W / 2);
  floor.receiveShadow = true;
  floor.name = 'floor';
  group.add(floor);

  const ceiling = new THREE.Mesh(new THREE.PlaneGeometry(L, W), new THREE.MeshStandardMaterial({ color: 0xfbfaf7, side: THREE.BackSide }));
  ceiling.rotation.x = -Math.PI / 2;
  ceiling.position.set(L / 2, H, W / 2);
  ceiling.name = 'ceiling';
  ceiling.visible = false;
  group.add(ceiling);

  const bump = plasterBump();
  const wallMat = (id) => new THREE.MeshStandardMaterial({
    color: new THREE.Color((look.wall_colors || {})[id] || look.wall_color || '#efe9e1'),
    roughness: 0.92,
    bumpMap: bump,
    bumpScale: 0.15,
    envMapIntensity: 0.35,
    transparent: true,
  });
  const trimMat = new THREE.MeshStandardMaterial({ color: 0xf7f5f0, roughness: 0.5 });
  const frameMat = new THREE.MeshStandardMaterial({ color: 0x8a6a4a, roughness: 0.6 });
  // Windows read as daylight: bright, slightly blue, glowing glass.
  const glassMat = new THREE.MeshPhysicalMaterial({ color: 0xdfeef8, emissive: 0xeaf4fb, emissiveIntensity: 0.9, transparent: true, opacity: 0.85, roughness: 0.05 });
  const doorMat = new THREE.MeshStandardMaterial({ color: 0xa0784f, roughness: 0.55 });

  const walls = {
    north: { len: L, at: (u, y, d) => new THREE.Vector3(u, y, -d), along: 'x' },
    south: { len: L, at: (u, y, d) => new THREE.Vector3(u, y, W + d), along: 'x' },
    west: { len: W, at: (u, y, d) => new THREE.Vector3(-d, y, u), along: 'z' },
    east: { len: W, at: (u, y, d) => new THREE.Vector3(L + d, y, u), along: 'z' },
  };

  const wallMeshes = {};
  for (const [id, wall] of Object.entries(walls)) {
    const mat = wallMat(id);
    const wg = new THREE.Group();
    wg.name = `wall-${id}`;
    const box = (u0, u1, y0, y1, material = mat, depth = WALL_T) => {
      if (u1 - u0 < 1e-3 || y1 - y0 < 1e-3) return;
      const size = wall.along === 'x' ? [u1 - u0, y1 - y0, depth] : [depth, y1 - y0, u1 - u0];
      const m = new THREE.Mesh(new THREE.BoxGeometry(...size), material);
      m.position.copy(wall.at((u0 + u1) / 2, (y0 + y1) / 2, depth === WALL_T ? WALL_T / 2 : 0));
      m.castShadow = m.receiveShadow = true;
      wg.add(m);
    };
    // Extend walls by their thickness so the corners close.
    const openings = room.openings.filter((o) => o.wall_id === id)
      .map((o) => ({ ...o, u0: o.position_x / 100, u1: (o.position_x + o.width) / 100, y0: o.opening_type === 'door' ? 0 : o.position_y / 100, y1: (o.opening_type === 'door' ? 0 : o.position_y / 100) + o.height / 100 }))
      .sort((a, b) => a.u0 - b.u0);
    let u = -WALL_T;
    for (const o of openings) {
      box(u, o.u0, 0, H);
      box(o.u0, o.u1, o.y1, H); // above
      box(o.u0, o.u1, 0, o.y0); // below (windows)
      // Frame and filling.
      const ft = 0.04;
      box(o.u0 - ft, o.u0, o.y0, o.y1, frameMat, WALL_T * 1.3);
      box(o.u1, o.u1 + ft, o.y0, o.y1, frameMat, WALL_T * 1.3);
      box(o.u0 - ft, o.u1 + ft, o.y1, o.y1 + ft, frameMat, WALL_T * 1.3);
      if (o.opening_type === 'window') {
        box(o.u0 - ft, o.u1 + ft, o.y0 - ft, o.y0, frameMat, WALL_T * 1.3);
        box(o.u0, o.u1, o.y0, o.y1, glassMat, 0.01);
      } else {
        // Door leaf, slightly open into the room is confusing for planning: shown closed.
        box(o.u0, o.u1, o.y0, o.y1, doorMat, 0.04);
      }
      u = o.u1;
    }
    box(u, wall.len + WALL_T, 0, H);
    // Baseboard (skirting) along the wall, interrupted by doors.
    const BB_H = 0.08, BB_T = 0.012;
    let start = 0;
    for (const o of [...openings.filter((o) => o.opening_type === 'door'), { u0: wall.len, u1: wall.len }]) {
      if (o.u0 - start > 0.02) {
        const len = o.u0 - start;
        const size = wall.along === 'x' ? [len, BB_H, BB_T] : [BB_T, BB_H, len];
        const m = new THREE.Mesh(new THREE.BoxGeometry(...size), trimMat);
        m.position.copy(wall.at(start + len / 2, BB_H / 2, -BB_T / 2));
        m.receiveShadow = true;
        wg.add(m);
      }
      start = o.u1;
    }
    // Window sills.
    for (const o of openings.filter((o) => o.opening_type === 'window')) {
      const len = o.u1 - o.u0 + 0.1;
      const size = wall.along === 'x' ? [len, 0.025, 0.06] : [0.06, 0.025, len];
      const m = new THREE.Mesh(new THREE.BoxGeometry(...size), trimMat);
      m.position.copy(wall.at((o.u0 + o.u1) / 2, o.y0 - 0.0125, -0.03));
      m.castShadow = true;
      wg.add(m);
    }
    wallMeshes[id] = { group: wg, material: mat };
    group.add(wg);
  }

  return { group, walls: wallMeshes, ceiling, floor, size: { L, W, H } };
}

/** Fade the walls between the camera and the room (orbit view cutaway). */
export function updateWallCutaway(walls, camera, size, walking) {
  const p = camera.position;
  const outside = { north: p.z < 0, south: p.z > size.W, west: p.x < 0, east: p.x > size.L };
  for (const [id, w] of Object.entries(walls)) {
    // Dollhouse view: walls between the camera and the room disappear completely.
    const target = !walking && outside[id] ? 0 : 1;
    w.material.opacity += (target - w.material.opacity) * 0.25;
    w.material.depthWrite = w.material.opacity > 0.9;
    w.group.visible = w.material.opacity > 0.04;
  }
}
