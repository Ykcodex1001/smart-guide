// Placement rules, mirroring the AI engine (ai-engine/designer/engine.py):
// inside the room, no overlap, door swing kept free, nothing taller than a
// window's sill in front of it. Units: centimeters.

const DOOR_CLEARANCE = 20;
const WINDOW_DEPTH = 15;

export function footprint(item, pos = item.position, rot = item.rotation_y) {
  const cx = pos.x * 100, cz = pos.z * 100;
  const quarter = Math.round(rot / 90) % 2 !== 0;
  const hx = (quarter ? item.dimensions.width : item.dimensions.length) / 2;
  const hz = (quarter ? item.dimensions.length : item.dimensions.width) / 2;
  return { x0: cx - hx, z0: cz - hz, x1: cx + hx, z1: cz + hz };
}

const intersects = (a, b) => a.x0 < b.x1 - 1e-6 && b.x0 < a.x1 - 1e-6 && a.z0 < b.z1 - 1e-6 && b.z0 < a.z1 - 1e-6;

function openingRect(o, room, depth) {
  const p = o.position_x, w = o.width;
  switch (o.wall_id) {
    case 'north': return { x0: p, z0: 0, x1: p + w, z1: depth };
    case 'south': return { x0: p, z0: room.width - depth, x1: p + w, z1: room.width };
    case 'west': return { x0: 0, z0: p, x1: depth, z1: p + w };
    default: return { x0: room.length - depth, z0: p, x1: room.length, z1: p + w };
  }
}

/** @returns {string|null} the first problem code, or null when the placement is valid */
export function placementIssue(item, pos, rot, room, others) {
  const r = footprint(item, pos, rot);
  const e = 1e-6;
  if (r.x0 < -e || r.z0 < -e || r.x1 > room.length + e || r.z1 > room.width + e) return 'outside_room';
  for (const o of room.openings) {
    if (o.opening_type === 'door' && intersects(r, openingRect(o, room, o.width + DOOR_CLEARANCE))) return 'blocks_door';
    if (o.opening_type === 'window' && item.dimensions.height > o.position_y && intersects(r, openingRect(o, room, WINDOW_DEPTH))) return 'blocks_window';
  }
  for (const other of others) {
    if (other.id !== item.id && intersects(r, footprint(other))) return 'overlaps';
  }
  return null;
}

/** First free spot for a new item: scans the floor in 10 cm steps from the center. */
export function findFreeSpot(item, room, others) {
  const L = room.length, W = room.width;
  const spots = [];
  for (let x = 0; x <= L; x += 10) for (let z = 0; z <= W; z += 10) spots.push([x, z]);
  spots.sort((a, b) => Math.hypot(a[0] - L / 2, a[1] - W / 2) - Math.hypot(b[0] - L / 2, b[1] - W / 2));
  for (const rot of [0, 90]) {
    for (const [x, z] of spots) {
      const pos = { x: x / 100, z: z / 100 };
      if (!placementIssue(item, pos, rot, room, others)) return { position: pos, rotation_y: rot };
    }
  }
  return null;
}

/** Keeps the walking camera out of walls and furniture (meters). */
export function resolveWalker(p, room, items, radius = 0.25) {
  const L = room.length / 100, W = room.width / 100;
  p.x = Math.min(Math.max(p.x, radius), L - radius);
  p.z = Math.min(Math.max(p.z, radius), W - radius);
  for (const it of items) {
    if (it.dimensions.height < 30) continue; // rugs and low items can be walked over
    const f = footprint(it);
    const b = { x0: f.x0 / 100 - radius, z0: f.z0 / 100 - radius, x1: f.x1 / 100 + radius, z1: f.z1 / 100 + radius };
    if (p.x > b.x0 && p.x < b.x1 && p.z > b.z0 && p.z < b.z1) {
      const push = [[b.x0 - p.x, 0], [b.x1 - p.x, 0], [0, b.z0 - p.z], [0, b.z1 - p.z]]
        .sort((a, c) => Math.abs(a[0] + a[1]) - Math.abs(c[0] + c[1]))[0];
      p.x += push[0];
      p.z += push[1];
    }
  }
  return p;
}

/**
 * Free space (cm) in front of a piece: from its front edge to the wall it
 * faces. rotation 0 faces +z, 90 +x, 180 -z, 270 -x.
 */
export function frontSpace(item, pos, rot, room) {
  const f = footprint(item, pos, rot);
  switch (((Math.round(rot / 90) % 4) + 4) % 4) {
    case 0: return room.width - f.z1;
    case 1: return room.length - f.x1;
    case 2: return f.z0;
    default: return f.x0;
  }
}
