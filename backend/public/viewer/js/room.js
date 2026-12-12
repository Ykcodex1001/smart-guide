// Room geometry. Coordinates (shared with the API and the AI engine):
// meters, origin at the north-west floor corner, x along the length, z along
// the width, y up. Walls: north z=0, south z=W, west x=0, east x=L.
// An opening's position_x runs from the wall's start (smaller x or z).
import * as THREE from 'three';

const WALL_T = 0.1;

/** Plank texture in the room's real floor color (slight variation per plank). */
function floorTexture(hex) {
  const base = new THREE.Color(hex);
  const c = document.createElement('canvas');
  c.width = c.height = 512;
  const g = c.getContext('2d');
  const rows = 8;
  for (let r = 0; r < rows; r++) {
    let x = -((r * 137) % 256);
    while (x < 512) {
      const w = 160 + ((r * 53 + x) % 120);
      const k = 0.9 + (((r * 31 + x * 7) % 23) / 23) * 0.2; // 0.9 - 1.1
      const col = base.clone().multiplyScalar(k);
      g.fillStyle = `#${col.getHexString()}`;
      g.fillRect(x, r * 64, w - 2, 62);
      g.fillStyle = 'rgba(0,0,0,0.05)';
      for (let i = 0; i < 6; i++) g.fillRect(x, r * 64 + 8 + i * 9, w - 2, 1);
      x += w;
    }
  }
  const t = new THREE.CanvasTexture(c);
  t.wrapS = t.wrapT = THREE.RepeatWrapping;
  t.colorSpace = THREE.SRGBColorSpace;
  t.anisotropy = 4;
  return t;
}

/** Builds floor, walls (with door/window holes), frames, glass, ceiling. */
export function buildRoom(room) {
  const L = room.length / 100, W = room.width / 100, H = room.height / 100;
  const group = new THREE.Group();
  group.name = 'room';

  const look = room.appearance || {};
  const floorTex = floorTexture(look.floor_color || '#c9a27a');
  floorTex.repeat.set(L / 2, W / 2);
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(L, W), new THREE.MeshStandardMaterial({ map: floorTex, roughness: 0.75 }));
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

  const wallMat = (id) => new THREE.MeshStandardMaterial({
    color: new THREE.Color((look.wall_colors || {})[id] || look.wall_color || '#efe9e1'),
    roughness: 0.9,
    transparent: true,
  });
  const frameMat = new THREE.MeshStandardMaterial({ color: 0x8a6a4a, roughness: 0.6 });
  const glassMat = new THREE.MeshPhysicalMaterial({ color: 0xbfd9ea, transparent: true, opacity: 0.35, roughness: 0.05 });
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
    const target = !walking && outside[id] ? 0.12 : 1;
    w.material.opacity += (target - w.material.opacity) * 0.25;
    w.material.depthWrite = w.material.opacity > 0.9;
  }
}
