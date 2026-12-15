"""Photorealistic render of a design with Blender Cycles (path tracing).

    python render_design.py scene.json out.png [--shot interior|aerial] [--samples 96] [--width 1280 --height 960]

scene.json (the platform's coordinates: meters, x along the room length,
z along the width, y up; rotation_y in degrees, 90 = front facing +x):
    {
      "room": {"length": 4.6, "width": 3.8, "height": 2.8,
               "wall_color": "#95c9a6", "wall_colors": {"north": "#..."},
               "floor_color": "#b88150",
               "openings": [{"type": "door"|"window", "wall": "south", "start": 3.15,
                             "width": 0.9, "bottom": 0, "height": 2.1}]},
      "items": [{"model": "/abs/path.glb", "x": 2.1, "z": 3.0, "rotation_y": 180}]
    }

Only the products in the design are rendered: the render never adds,
invents or replaces furniture.
"""

from __future__ import annotations

import argparse
import json
import math
import sys

import bpy

WALL_T = 0.1


def hex_rgba(h: str, a: float = 1.0):
    h = h.lstrip('#')
    srgb = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    lin = [c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in srgb]
    return (*lin, a)


def ours_to_blender(x: float, y: float, z: float):
    """Platform (y up, z = width) -> Blender (z up). Same handedness."""
    return (x, -z, y)


def reset_scene():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    scene = bpy.context.scene
    scene.render.engine = 'CYCLES'
    scene.cycles.device = 'CPU'
    scene.cycles.use_denoising = True
    scene.cycles.max_bounces = 8
    scene.cycles.diffuse_bounces = 4
    scene.cycles.glossy_bounces = 3
    scene.cycles.transparent_max_bounces = 4
    scene.view_settings.view_transform = 'AgX'
    scene.view_settings.exposure = -0.35
    try:
        scene.view_settings.look = 'AgX - Medium High Contrast'
    except TypeError:
        pass
    return scene


def material(name, color, roughness=0.6, metallic=0.0, emission=None, strength=0.0):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    bsdf = m.node_tree.nodes['Principled BSDF']
    bsdf.inputs['Base Color'].default_value = color
    bsdf.inputs['Roughness'].default_value = roughness
    bsdf.inputs['Metallic'].default_value = metallic
    if emission:
        bsdf.inputs['Emission Color'].default_value = emission
        bsdf.inputs['Emission Strength'].default_value = strength
    return m


def wood_floor(color):
    """Procedural plank floor tinted with the room's real floor color."""
    m = bpy.data.materials.new('Floor')
    m.use_nodes = True
    nt = m.node_tree
    bsdf = nt.nodes['Principled BSDF']
    bsdf.inputs['Roughness'].default_value = 0.42
    coord = nt.nodes.new('ShaderNodeTexCoord')
    mapping = nt.nodes.new('ShaderNodeMapping')
    mapping.inputs['Scale'].default_value = (1.0, 6.0, 1.0)  # planks along x
    nt.links.new(coord.outputs['Object'], mapping.inputs['Vector'])
    bricks = nt.nodes.new('ShaderNodeTexBrick')  # plank layout
    bricks.inputs['Scale'].default_value = 1.2
    bricks.inputs['Mortar Size'].default_value = 0.004
    bricks.inputs['Brick Width'].default_value = 1.4
    bricks.inputs['Row Height'].default_value = 0.16
    bricks.offset = 0.37
    base = color
    darker = tuple(c * 0.72 for c in color[:3]) + (1,)
    lighter = tuple(min(1, c * 1.18) for c in color[:3]) + (1,)
    bricks.inputs['Color1'].default_value = darker
    bricks.inputs['Color2'].default_value = lighter
    bricks.inputs['Mortar'].default_value = tuple(c * 0.4 for c in color[:3]) + (1,)
    nt.links.new(mapping.outputs['Vector'], bricks.inputs['Vector'])
    wave = nt.nodes.new('ShaderNodeTexWave')  # grain
    wave.wave_type = 'BANDS'
    wave.bands_direction = 'X'
    wave.inputs['Scale'].default_value = 6.0
    wave.inputs['Distortion'].default_value = 9.0
    wave.inputs['Detail'].default_value = 3.0
    nt.links.new(mapping.outputs['Vector'], wave.inputs['Vector'])
    mix = nt.nodes.new('ShaderNodeMix')
    mix.data_type = 'RGBA'
    mix.blend_type = 'MULTIPLY'
    mix.inputs['Factor'].default_value = 0.22
    nt.links.new(bricks.outputs['Color'], mix.inputs['A'])
    nt.links.new(wave.outputs['Color'], mix.inputs['B'])
    tint = nt.nodes.new('ShaderNodeMix')
    tint.data_type = 'RGBA'
    tint.blend_type = 'MIX'
    tint.inputs['Factor'].default_value = 0.35
    tint.inputs['B'].default_value = base
    nt.links.new(mix.outputs['Result'], tint.inputs['A'])
    nt.links.new(tint.outputs['Result'], bsdf.inputs['Base Color'])
    bump = nt.nodes.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value = 0.08
    nt.links.new(bricks.outputs['Fac'], bump.inputs['Height'])
    nt.links.new(bump.outputs['Normal'], bsdf.inputs['Normal'])
    return m


def image_node(nt, path, non_color=False):
    n = nt.nodes.new('ShaderNodeTexImage')
    n.image = bpy.data.images.load(path, check_existing=True)
    if non_color:
        n.image.colorspace_settings.name = 'Non-Color'
    n.projection = 'BOX'
    n.projection_blend = 0.2
    return n


def textured(name, tex_dir, tile=2.0, tint=None, tint_amount=0.0, normal_strength=1.0, use_color=True, rough_add=0.0):
    """PBR material from a texture folder (Diffuse.jpg, Rough.jpg, nor_gl.jpg),
    tiled in world space every `tile` meters so stretched boxes keep scale."""
    import os
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    nt = m.node_tree
    bsdf = nt.nodes['Principled BSDF']
    geo = nt.nodes.new('ShaderNodeNewGeometry')
    mapping = nt.nodes.new('ShaderNodeMapping')
    mapping.inputs['Scale'].default_value = (1 / tile,) * 3
    nt.links.new(geo.outputs['Position'], mapping.inputs['Vector'])
    color_src = None
    if use_color and os.path.exists(f'{tex_dir}/Diffuse.jpg'):
        d = image_node(nt, f'{tex_dir}/Diffuse.jpg')
        nt.links.new(mapping.outputs['Vector'], d.inputs['Vector'])
        color_src = d.outputs['Color']
    if tint is not None:
        if color_src is None:
            bsdf.inputs['Base Color'].default_value = tint
        else:
            mix = nt.nodes.new('ShaderNodeMix')
            mix.data_type = 'RGBA'
            mix.blend_type = 'COLOR'
            mix.inputs['Factor'].default_value = tint_amount
            mix.inputs['B'].default_value = tint
            nt.links.new(color_src, mix.inputs['A'])
            color_src = mix.outputs['Result']
    if color_src is not None:
        nt.links.new(color_src, bsdf.inputs['Base Color'])
    if os.path.exists(f'{tex_dir}/Rough.jpg'):
        r = image_node(nt, f'{tex_dir}/Rough.jpg', True)
        nt.links.new(mapping.outputs['Vector'], r.inputs['Vector'])
        add = nt.nodes.new('ShaderNodeMath')
        add.operation = 'ADD'
        add.use_clamp = True
        add.inputs[1].default_value = rough_add
        nt.links.new(r.outputs['Color'], add.inputs[0])
        nt.links.new(add.outputs['Value'], bsdf.inputs['Roughness'])
    if os.path.exists(f'{tex_dir}/nor_gl.jpg'):
        n = image_node(nt, f'{tex_dir}/nor_gl.jpg', True)
        nt.links.new(mapping.outputs['Vector'], n.inputs['Vector'])
        nm = nt.nodes.new('ShaderNodeNormalMap')
        nm.inputs['Strength'].default_value = normal_strength
        nt.links.new(n.outputs['Color'], nm.inputs['Color'])
        nt.links.new(nm.outputs['Normal'], bsdf.inputs['Normal'])
    return m


def box(name, x0, x1, y0, y1, z0, z1, mat):
    """Axis-aligned box in platform coordinates."""
    bpy.ops.mesh.primitive_cube_add(size=1)
    o = bpy.context.active_object
    o.name = name
    o.scale = (x1 - x0, z1 - z0, y1 - y0)
    o.location = ours_to_blender((x0 + x1) / 2, (y0 + y1) / 2, (z0 + z1) / 2)
    o.data.materials.append(mat)
    return o


def build_room(room, skip_walls=()):
    L, W, H = room['length'], room['width'], room['height']
    if room.get('floor_texture'):
        floor_mat = textured('Floor', room['floor_texture'], room.get('floor_tile', 2.0), rough_add=0.18,
                             tint=hex_rgba(room['floor_color']) if room.get('floor_color') else None, tint_amount=0.55)
    else:
        floor_mat = wood_floor(hex_rgba(room.get('floor_color') or '#c9a27a'))
    box('floor', 0, L, -0.02, 0, 0, W, floor_mat)
    trim = material('Trim', hex_rgba('#f4f2ee'), 0.45)
    # Window/door trim: light and slightly self-lit so reveals don't turn black against the sky.
    frame = material('Frame', hex_rgba('#f2f0eb'), 0.4, emission=hex_rgba('#f2f0eb'), strength=0.35)
    door_mat = material('Door', hex_rgba('#9b7652'), 0.45)
    ceiling = material('Ceiling', hex_rgba('#f7f6f3'), 0.9)
    if 'ceiling' not in skip_walls:
        box('ceiling', 0, L, H, H + 0.02, 0, W, ceiling)

    walls = {
        'north': (L, lambda u0, u1, y0, y1, d=WALL_T: (u0, u1, y0, y1, -d, 0)),
        'south': (L, lambda u0, u1, y0, y1, d=WALL_T: (u0, u1, y0, y1, W, W + d)),
        'west': (W, lambda u0, u1, y0, y1, d=WALL_T: (-d, 0, y0, y1, u0, u1)),
        'east': (W, lambda u0, u1, y0, y1, d=WALL_T: (L, L + d, y0, y1, u0, u1)),
    }
    for wid, (length, span) in walls.items():
        if wid in skip_walls:
            continue
        wall_hex = (room.get('wall_colors') or {}).get(wid) or room.get('wall_color') or '#efe9e1'
        if room.get('wall_texture'):
            # Real plaster relief, painted in the room's measured color.
            mat = textured(f'Wall {wid}', room['wall_texture'], 2.0, tint=hex_rgba(wall_hex), normal_strength=0.35, use_color=False)
        else:
            mat = material(f'Wall {wid}', hex_rgba(wall_hex), 0.85)
        ops = sorted([o for o in room['openings'] if o['wall'] == wid], key=lambda o: o['start'])

        def seg(u0, u1, y0, y1, m=mat, d=WALL_T):
            if u1 - u0 > 1e-3 and y1 - y0 > 1e-3:
                x0, x1, yy0, yy1, z0, z1 = span(u0, u1, y0, y1, d)
                box(f'{wid}-wall', x0, x1, yy0, yy1, z0, z1, m)

        u = -WALL_T
        for o in ops:
            a, b = o['start'], o['start'] + o['width']
            y0 = 0 if o['type'] == 'door' else o['bottom']
            y1 = y0 + o['height']
            seg(u, a, 0, H)
            seg(a, b, y1, H)
            seg(a, b, 0, y0)
            f = 0.04
            seg(a - f, a, y0, y1, frame, WALL_T * 1.2)
            seg(b, b + f, y0, y1, frame, WALL_T * 1.2)
            seg(a - f, b + f, y1, y1 + f, frame, WALL_T * 1.2)
            if o['type'] == 'window':
                seg(a - 0.05, b + 0.05, y0 - 0.025, y0, trim, WALL_T + 0.05)  # sill
            else:
                seg(a, b, 0, y1, door_mat, 0.04)
            u = b
        seg(u, length + WALL_T, 0, H)
        # Baseboards.
        start = 0.0
        for o in [*[o for o in ops if o['type'] == 'door'], {'start': length, 'width': 0}]:
            if o['start'] - start > 0.02:
                x0, x1, y0, y1, z0, z1 = span(start, o['start'], 0, 0.08, 0.012)
                # Put the board on the inside face of the wall.
                if wid == 'north':
                    z0, z1 = 0, 0.012
                elif wid == 'south':
                    z0, z1 = W - 0.012, W
                elif wid == 'west':
                    x0, x1 = 0, 0.012
                else:
                    x0, x1 = L - 0.012, L
                box(f'{wid}-baseboard', x0, x1, y0, y1, z0, z1, trim)
            start = o['start'] + o['width']


def place_items(items):
    for i, it in enumerate(items):
        before = set(bpy.data.objects)
        bpy.ops.import_scene.gltf(filepath=it['model'])
        new = [o for o in bpy.data.objects if o not in before]
        holder = bpy.data.objects.new(f'item-{i}', None)
        bpy.context.scene.collection.objects.link(holder)
        for o in new:
            if o.parent is None:
                o.parent = holder
        holder.location = ours_to_blender(it['x'], it.get('y', 0), it['z'])
        holder.rotation_euler = (0, 0, math.radians(it.get('rotation_y', 0)))


def lighting(room, strength=1.0, hdri=None):
    L, W, H = room['length'], room['width'], room['height']
    world = bpy.data.worlds.new('Sky')
    bpy.context.scene.world = world
    world.use_nodes = True
    if hdri:
        env = world.node_tree.nodes.new('ShaderNodeTexEnvironment')
        env.image = bpy.data.images.load(hdri)
        sky = env
    else:
        sky = world.node_tree.nodes.new('ShaderNodeTexSky')
    if not hdri:
        sky.sky_type = 'NISHITA' if 'NISHITA' in {e.identifier for e in sky.bl_rna.properties['sky_type'].enum_items} else sky.sky_type
    try:
        sky.sun_elevation = math.radians(35)
        sky.sun_rotation = math.radians(30)
    except AttributeError:
        pass
    bg = world.node_tree.nodes['Background']
    bg.inputs['Strength'].default_value = (1.0 if hdri else 0.35) * strength
    world.node_tree.links.new(sky.outputs['Color'], bg.inputs['Color'])

    # Sun through the first window (or from above when there is none).
    win = next((o for o in room['openings'] if o['type'] == 'window'), None)
    c = (win['start'] + win['width'] / 2) if win else L / 2
    out = {'north': (c, 4, -6), 'south': (c, 4, W + 6), 'west': (-6, 4, c), 'east': (L + 6, 4, c)}[win['wall'] if win else 'north']
    sun_data = bpy.data.lights.new('Sun', 'SUN')
    sun_data.energy = 4.0 * strength
    sun_data.angle = math.radians(3)
    sun = bpy.data.objects.new('Sun', sun_data)
    bpy.context.scene.collection.objects.link(sun)
    sun.location = ours_to_blender(*out)
    target = ours_to_blender(L / 2, 0, W / 2)
    d = [t - s for t, s in zip(target, sun.location)]
    sun.rotation_euler = vec_to_euler(d)

    # Soft daylight filling each window opening (a portal-like area light).
    for o in [o for o in room['openings'] if o['type'] == 'window']:
        a = bpy.data.lights.new('Window', 'AREA')
        a.shape = 'RECTANGLE'
        a.size, a.size_y = o['width'], o['height']
        a.energy = 120 * o['width'] * o['height'] * strength
        a.color = (0.95, 0.97, 1.0)
        obj = bpy.data.objects.new('WindowLight', a)
        bpy.context.scene.collection.objects.link(obj)
        mid = o['start'] + o['width'] / 2
        y = o['bottom'] + o['height'] / 2
        pos, inward = {
            'north': ((mid, y, 0.02), (0, 0, 1)), 'south': ((mid, y, W - 0.02), (0, 0, -1)),
            'west': ((0.02, y, mid), (1, 0, 0)), 'east': ((L - 0.02, y, mid), (-1, 0, 0)),
        }[o['wall']]
        obj.location = ours_to_blender(*pos)
        obj.rotation_euler = vec_to_euler(ours_to_blender(*inward))
        if o['wall'] in ('west', 'east'):
            a.size, a.size_y = o['height'], o['width']

    # Gentle ceiling bounce so corners are not black.
    p = bpy.data.lights.new('Ceiling', 'AREA')
    p.size, p.size_y = L * 0.6, W * 0.6
    p.energy = 35 * strength
    p.color = (1.0, 0.95, 0.88)
    obj = bpy.data.objects.new('CeilingLight', p)
    bpy.context.scene.collection.objects.link(obj)
    obj.location = ours_to_blender(L / 2, H - 0.05, W / 2)


def vec_to_euler(direction):
    """Rotation that points -Z (lights / cameras) along `direction`."""
    from mathutils import Vector
    return Vector(direction).to_track_quat('-Z', 'Y').to_euler()


ITEMS: list = []


def camera(room, shot, fixed=None):
    L, W, H = room['length'], room['width'], room['height']
    cam_data = bpy.data.cameras.new('Camera')
    cam = bpy.data.objects.new('Camera', cam_data)
    bpy.context.scene.collection.objects.link(cam)
    bpy.context.scene.camera = cam
    if fixed:
        cam_data.lens = fixed.get('lens', 24)
        eye, look = fixed['eye'], fixed['look']
    elif shot == 'aerial':
        cam_data.lens = 28
        eye = (L / 2 + L * 0.05, max(L, W) * 1.35, W + max(L, W) * 0.75)
        look = (L / 2, 0.2, W / 2)
    else:
        cam_data.lens = 18
        # Real-estate style shot: search eye positions along the walls and keep
        # the one that sees the most furniture with nothing right in front of it.
        items = ITEMS or [{'x': L / 2, 'z': W / 2}]
        half_fov = math.atan(36 / 2 / cam_data.lens) * (4 / 3) * 0.5
        best, best_score = None, -1e9
        m = 0.3
        steps = 12
        candidates = [(m + (L - 2 * m) * k / steps, z) for k in range(steps + 1) for z in (m, W - m)]
        candidates += [(x, m + (W - 2 * m) * k / steps) for k in range(steps + 1) for x in (m, L - m)]
        def clearance(ex, ez, i):
            """Distance from the eye to the item's footprint (0 inside)."""
            sx, sz = (i.get('size') or [0.6, 0.6])
            dx = max(abs(ex - i['x']) - sx / 2, 0)
            dz = max(abs(ez - i['z']) - sz / 2, 0)
            return math.hypot(dx, dz)

        for ex, ez in candidates:
            tx, tz = L - ex, W - ez  # aim across the room
            tx, tz = (tx + L / 2) / 2, (tz + W / 2) / 2
            heading = math.atan2(tz - ez, tx - ex)
            seen = 0
            nearest = min(clearance(ex, ez, i) for i in items)
            for i in items:
                a = math.atan2(i['z'] - ez, i['x'] - ex) - heading
                a = (a + math.pi) % (2 * math.pi) - math.pi
                if abs(a) < half_fov and math.hypot(i['x'] - ex, i['z'] - ez) > 1.2:
                    seen += 1
            # See many pieces, but never stand on or right next to one.
            score = seen * 2 + min(nearest, 0.9) * 8
            if score > best_score:
                best, best_score = (ex, ez, tx, tz), score
        ex, ez, tx, tz = best
        eye = (ex, 1.55, ez)
        look = (tx, 0.55, tz)
    cam.location = ours_to_blender(*eye)
    cam.rotation_euler = vec_to_euler([l - e for l, e in zip(ours_to_blender(*look), cam.location)])
    return cam


def main(argv):
    ap = argparse.ArgumentParser()
    ap.add_argument('scene')
    ap.add_argument('out')
    ap.add_argument('--shot', default='interior', choices=['interior', 'aerial'])
    ap.add_argument('--samples', type=int, default=96)
    ap.add_argument('--width', type=int, default=1280)
    ap.add_argument('--height', type=int, default=960)
    args = ap.parse_args(argv)
    import os
    args.out = os.path.abspath(args.out)  # Blender resolves relative paths against its own blend file
    spec = json.load(open(args.scene))
    room = spec['room']

    scene = reset_scene()
    scene.cycles.samples = args.samples
    scene.render.resolution_x = args.width
    scene.render.resolution_y = args.height
    scene.render.image_settings.file_format = 'PNG'
    scene.render.filepath = args.out

    skip = ()
    if args.shot == 'aerial':
        # Transparent background: the app places the cut-away room on its own background.
        scene.render.film_transparent = True
        scene.render.image_settings.color_mode = 'RGBA'
        skip = ('ceiling', 'south', 'east')  # dollhouse cut towards the camera
    build_room(room, skip)
    for i, r in enumerate(spec.get('rugs', [])):
        # Flat textile on the floor (part of the design's styling, not a product).
        mat = textured(f'Rug {i}', r['texture'], r.get('tile', 0.6), tint=hex_rgba(r['color']) if r.get('color') else None,
                       tint_amount=r.get('tint', 0.6), normal_strength=0.8)
        box(f'rug-{i}', r['x0'], r['x1'], 0, 0.012, r['z0'], r['z1'], mat)
    place_items(spec['items'])
    ITEMS.extend(spec['items'])
    lighting(room, spec.get('light', 1.0), spec.get('hdri'))
    camera(room, args.shot, spec.get('camera') if args.shot == 'interior' else None)
    bpy.ops.render.render(write_still=True)
    print(json.dumps({'ok': True, 'out': args.out}))


if __name__ == '__main__':
    main(sys.argv[1:])
