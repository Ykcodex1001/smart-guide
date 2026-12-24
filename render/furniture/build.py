"""Parametric furniture builder: a description (spec_schema.json, read from the
product photos by Claude) + the merchant's real dimensions -> a GLB.

    python build.py spec.json L W H out.glb       (cm; runs with Blender as a Python module)

Conventions of the platform: meters, Y up in glTF, front +Z, origin at the
bottom center, exact bounding box = L (x) x W (depth) x H. Materials are real
PBR textures (render/assets/materials, CC0) recolored with the measured colors.
"""

from __future__ import annotations

import json
import math
import os
import sys
import tempfile

import bpy
import numpy as np
from mathutils import Vector

HERE = os.path.dirname(os.path.abspath(__file__))
MATERIALS = os.path.join(HERE, '..', 'assets', 'materials')
FABRICS = {'boucle', 'linen', 'velvet', 'leather', 'cotton'}
WOODS = {'oak', 'light_oak', 'walnut'}
TILE = {'boucle': 0.4, 'linen': 0.5, 'velvet': 0.5, 'leather': 0.6, 'cotton': 0.6, 'oak': 1.0, 'light_oak': 1.2, 'walnut': 1.0, 'marble': 0.6}
ROUGH = {'boucle': 0.95, 'linen': 0.9, 'velvet': 0.8, 'leather': 0.45, 'cotton': 0.95, 'lacquer': 0.35, 'marble': 0.2}
_tmp = tempfile.mkdtemp(prefix='furniture-')
_cache: dict = {}
DEPTH = 0.0


# ---------------------------------------------------------------- colors & materials

def srgb(hexstr: str, fallback=(0.8, 0.78, 0.74)) -> tuple[float, float, float]:
    h = (hexstr or '').strip().lstrip('#')
    if len(h) != 6:
        return fallback
    try:
        return tuple(int(h[i:i + 2], 16) / 255 for i in (0, 2, 4))
    except ValueError:
        return fallback


def linear(c):
    return tuple(x / 12.92 if x <= 0.04045 else ((x + 0.055) / 1.055) ** 2.4 for x in c) + (1.0,)


def tinted_texture(name: str, color) -> str:
    """Colorize the grey detail of a fabric with the measured color (dark/mid/light ramp)."""
    key = (name, tuple(round(c, 3) for c in color))
    out = os.path.join(_tmp, f'{name}-{abs(hash(key))}.png')
    if os.path.exists(out):
        return out
    img = bpy.data.images.load(os.path.join(MATERIALS, name, 'Diffuse.jpg'))
    w, h = img.size
    px = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(px)
    g = px.reshape(-1, 4)[:, 0]  # grey: R = G = B (stored in sRGB)
    c = np.array(color, dtype=np.float32)
    dark, light = c * 0.7, np.minimum(1.0, c * 1.12)
    t = g[:, None]
    rgb = np.where(t < 0.5, dark + (c - dark) * (t / 0.5), c + (light - c) * ((t - 0.5) / 0.5))
    res = bpy.data.images.new(f'{name}-tint', w, h)
    res.pixels.foreach_set(np.concatenate([np.clip(rgb, 0, 1), np.ones((w * h, 1), np.float32)], axis=1).ravel())
    res.filepath_raw = out
    res.file_format = 'PNG'
    res.save()
    bpy.data.images.remove(img)
    return out


def material(kind: str, color_hex: str = '', name: str | None = None):
    """kind: a texture material (fabrics, woods, marble), lacquer, or metal_black / metal_gold / dark."""
    key = (kind, color_hex)
    if key in _cache:
        return _cache[key]
    m = bpy.data.materials.new(name or f'{kind}')
    m.use_nodes = True
    nt = m.node_tree
    b = nt.nodes['Principled BSDF']
    b.inputs['Roughness'].default_value = ROUGH.get(kind, 0.5)
    color = srgb(color_hex)
    if kind == 'metal_gold':
        b.inputs['Base Color'].default_value = (0.8, 0.6, 0.3, 1)
        b.inputs['Metallic'].default_value = 1.0
        b.inputs['Roughness'].default_value = 0.28
    elif kind == 'metal_black':
        b.inputs['Base Color'].default_value = (0.03, 0.03, 0.03, 1)
        b.inputs['Metallic'].default_value = 0.8
        b.inputs['Roughness'].default_value = 0.4
    elif kind == 'dark':
        b.inputs['Base Color'].default_value = (0.04, 0.04, 0.04, 1)
    elif kind == 'lacquer' or not os.path.isdir(os.path.join(MATERIALS, kind)):
        b.inputs['Base Color'].default_value = linear(color if color_hex else (0.9, 0.89, 0.86))
    else:
        d = os.path.join(MATERIALS, kind)
        tex = nt.nodes.new('ShaderNodeTexImage')
        tex.image = bpy.data.images.load(tinted_texture(kind, color) if kind in FABRICS else os.path.join(d, 'Diffuse.jpg'))
        nt.links.new(tex.outputs['Color'], b.inputs['Base Color'])
        if os.path.exists(os.path.join(d, 'Rough.jpg')):
            r = nt.nodes.new('ShaderNodeTexImage')
            r.image = bpy.data.images.load(os.path.join(d, 'Rough.jpg'))
            r.image.colorspace_settings.name = 'Non-Color'
            sep = nt.nodes.new('ShaderNodeSeparateColor')
            nt.links.new(r.outputs['Color'], sep.inputs['Color'])
            nt.links.new(sep.outputs['Green'], b.inputs['Roughness'])
        if os.path.exists(os.path.join(d, 'nor_gl.jpg')):
            n = nt.nodes.new('ShaderNodeTexImage')
            n.image = bpy.data.images.load(os.path.join(d, 'nor_gl.jpg'))
            n.image.colorspace_settings.name = 'Non-Color'
            nm = nt.nodes.new('ShaderNodeNormalMap')
            nm.inputs['Strength'].default_value = 0.8
            nt.links.new(n.outputs['Color'], nm.inputs['Color'])
            nt.links.new(nm.outputs['Normal'], b.inputs['Normal'])
    m['tile'] = TILE.get(kind, 1.0)
    _cache[key] = m
    return m


# ---------------------------------------------------------------- geometry helpers

def finish(o, m, bevel=0.0, segs=2):
    o.data.materials.append(m)
    bpy.context.view_layer.objects.active = o
    o.select_set(True)
    bpy.ops.object.transform_apply(location=False, rotation=True, scale=True)
    if bevel > 0:
        md = o.modifiers.new('bevel', 'BEVEL')
        md.width = bevel
        md.segments = segs
        md.limit_method = 'ANGLE'
        bpy.ops.object.modifier_apply(modifier='bevel')
    bpy.ops.object.mode_set(mode='EDIT')
    bpy.ops.mesh.select_all(action='SELECT')
    bpy.ops.uv.cube_project(cube_size=m.get('tile', 1.0), scale_to_bounds=False, correct_aspect=True)
    bpy.ops.object.mode_set(mode='OBJECT')
    bpy.ops.object.shade_smooth_by_angle(angle=math.radians(40))
    o.select_set(False)
    return o


def box(x0, x1, y0, y1, z0, z1, m, bevel=0.004, segs=2):
    """x across, y depth (0 = front), z up, meters."""
    bpy.ops.mesh.primitive_cube_add(size=1)
    o = bpy.context.active_object
    o.scale = (max(x1 - x0, 1e-3), max(y1 - y0, 1e-3), max(z1 - z0, 1e-3))
    o.location = ((x0 + x1) / 2, (y0 + y1) / 2 - DEPTH / 2, (z0 + z1) / 2)
    return finish(o, m, bevel, segs)


def cyl(x, y, z0, z1, r, m, bevel=0.0, segs=3, sx=1.0, sy=1.0, verts=48):
    bpy.ops.mesh.primitive_cylinder_add(vertices=verts, radius=r, depth=z1 - z0)
    o = bpy.context.active_object
    o.scale = (sx, sy, 1)
    o.location = (x, y - DEPTH / 2, (z0 + z1) / 2)
    return finish(o, m, bevel, segs)


def leg(x, y, z0, z1, r0, r1, m):
    bpy.ops.mesh.primitive_cone_add(vertices=20, radius1=r0, radius2=r1, depth=z1 - z0)
    o = bpy.context.active_object
    o.location = (x, y - DEPTH / 2, (z0 + z1) / 2)
    return finish(o, m)


def legs4(L, W, h, style, wood, inset=0.06):
    if style in ('none', 'plinth') or h <= 0:
        if style == 'plinth' and h > 0:
            box(-L / 2 + 0.02, L / 2 - 0.02, 0.03, W - 0.02, 0, h, material('dark'), 0, 1)
        return
    m = {'metal_black': material('metal_black'), 'metal_gold': material('metal_gold')}.get(style, wood)
    for x in (-L / 2 + inset, L / 2 - inset):
        for y in (inset, W - inset):
            if style == 'wood_block':
                box(x - 0.025, x + 0.025, y - 0.025, y + 0.025, 0, h, m, 0.003, 2)
            elif style == 'wood_tapered':
                leg(x, y, 0, h, 0.018, 0.024, m)
            else:
                leg(x, y, 0, h, 0.011, 0.013, m)


def handle_bar(cx, z, length, style, vertical=False):
    if style == 'none':
        return
    m = {'bar_gold': material('metal_gold'), 'knob_gold': material('metal_gold'), 'bar_wood': material('walnut')}.get(style, material('metal_black'))
    if style.startswith('knob'):
        bpy.ops.mesh.primitive_cylinder_add(vertices=24, radius=0.016, depth=0.024)
        o = bpy.context.active_object
        o.rotation_euler = (math.radians(90), 0, 0)  # faces the front
        o.location = (cx, -0.012 - DEPTH / 2, z)
        finish(o, m, 0.004, 2)
        return
    if vertical:
        box(cx - 0.01, cx + 0.01, -0.025, 0.0, z - length / 2, z + length / 2, m, 0.006, 3)
    else:
        box(cx - length / 2, cx + length / 2, -0.018, 0.0, z - 0.008, z + 0.008, m, 0.004, 2)


# ---------------------------------------------------------------- recipes

def sofa(L, W, H, s, main, sec):
    if s['shape'] == 'rounded':
        box(-L / 2, L / 2, 0.0, W, 0.0, H * 0.54, main, 0.2, 8)
        box(-L / 2 + 0.02, L / 2 - 0.02, W - 0.3, W, H * 0.38, H, main, 0.15, 8)
        for sgn in (-1, 1):
            cyl(sgn * (L / 2 - 0.17), 0.52, H * 0.38, H * 0.82, 0.17, main, 0.12, 6, sy=2.2)
        box(-L / 2 + 0.32, L / 2 - 0.32, 0.04, W - 0.28, H * 0.5, H * 0.64, main, 0.08, 6)
        return
    leg_h = 0.0 if s['legs'] in ('none', 'plinth') else min(0.14, H * 0.18)
    arm = min(0.16, L * 0.1) if s['type'] == 'sofa' else min(0.14, L * 0.16)
    seat = leg_h + (H - leg_h) * 0.45
    box(-L / 2 + 0.02, L / 2 - 0.02, 0.06, W - 0.01, leg_h, seat - 0.12, main, 0.03, 4)
    for sgn in (-1, 1):
        x0, x1 = (L / 2 - arm, L / 2) if sgn > 0 else (-L / 2, -L / 2 + arm)
        box(x0, x1, 0.02, W, leg_h, leg_h + (H - leg_h) * 0.75, main, 0.06, 5)
    box(-L / 2 + arm, L / 2 - arm, W - 0.2, W, seat - 0.12, H, main, 0.06, 5)
    n = max(1, min(int(s['count']), 6))
    w = (L - 2 * arm) / n
    for i in range(n):
        x0 = -L / 2 + arm + i * w
        box(x0 + 0.005, x0 + w - 0.005, 0.0, W - 0.18, seat - 0.12, seat, main, 0.07, 6)
        box(x0 + 0.01, x0 + w - 0.01, W - 0.34, W - 0.18, seat - 0.02, H - 0.04, main, 0.08, 6)
    legs4(L, W, leg_h, s['legs'], sec)


def armchair(L, W, H, s, main, sec):
    if s['shape'] != 'rounded':
        return sofa(L, W, H, {**s, 'count': 1}, main, sec)
    r = min(L, W) / 2
    cyl(0, W / 2, 0.0, H * 0.5, r * 0.92, main, 0.12, 6)
    bpy.ops.mesh.primitive_cylinder_add(vertices=64, radius=r, depth=H)
    back = bpy.context.active_object
    back.location = (0, 0, H / 2)
    for cutter in (('cyl', r - 0.17), ('box', None)):
        if cutter[0] == 'cyl':
            bpy.ops.mesh.primitive_cylinder_add(vertices=64, radius=cutter[1], depth=H)
            c = bpy.context.active_object
            c.location = (0, 0, H * 0.4 + H / 2)
        else:
            bpy.ops.mesh.primitive_cube_add(size=1)
            c = bpy.context.active_object
            c.scale = (2 * r + 0.2, r + 0.1, H)
            c.location = (0, -r / 2 - 0.05, H * 0.4 + H / 2)
        md = back.modifiers.new('cut', 'BOOLEAN')
        md.object = c
        md.operation = 'DIFFERENCE'
        bpy.context.view_layer.objects.active = back
        bpy.ops.object.modifier_apply(modifier='cut')
        bpy.data.objects.remove(c)
    finish(back, main, 0.08, 6)
    cyl(0, W / 2 - 0.05, H * 0.48, H * 0.64, r * 0.72, main, 0.08, 6)


def bed(L, W, H, s, main, sec):
    sheet = material('cotton', '#efede8')
    shape = s['shape'] if s['shape'] in ('panel', 'channel', 'cloud') else 'panel'
    head_d = 0.12
    if shape == 'cloud':
        r = 0.16
        n = 6
        for i in range(n):
            y0 = i * (W - 0.2) / n
            for x0 in (-L / 2, L / 2 - 2 * r):
                box(x0, x0 + 2 * r, y0 + 0.005, y0 + (W - 0.2) / n - 0.005, 0.02, 0.42, main, 0.13, 6)
        for i in range(4):
            x0 = -L / 2 + 2 * r + i * (L - 4 * r) / 4
            box(x0 + 0.005, x0 + (L - 4 * r) / 4 - 0.005, 0.0, 2 * r, 0.02, 0.42, main, 0.13, 6)
        box(-L / 2 + 2 * r - 0.02, L / 2 - 2 * r + 0.02, 2 * r - 0.02, W - 0.2, 0.40, 0.62, sheet, 0.06, 5)
        rows = 3
        for k in range(rows):
            z0 = 0.30 + k * (H - 0.30) / rows
            box(-L / 2, L / 2, W - 0.22, W, z0, z0 + (H - 0.30) / rows, main, 0.11, 6)
        return
    frame = main if s['main_material'] in FABRICS else sec
    box(-L / 2, L / 2, 0.0, W - head_d, 0.05, 0.34, frame, 0.04, 4)
    for x in (-L / 2 + 0.06, L / 2 - 0.06):
        for y in (0.06, W - head_d - 0.06):
            box(x - 0.03, x + 0.03, y - 0.03, y + 0.03, 0, 0.05, material('dark'), 0, 1)
    box(-L / 2 + 0.05, L / 2 - 0.05, 0.05, W - head_d - 0.04, 0.34, 0.56, sheet, 0.05, 5)
    box(-L / 2 + 0.03, L / 2 - 0.03, 0.03, W * 0.66, 0.52, 0.60, sheet, 0.05, 5)
    if shape == 'channel':
        n = max(3, min(int(s['count']), 12))
        cw = L / n
        for i in range(n):
            x0 = -L / 2 + i * cw
            box(x0 + 0.004, x0 + cw - 0.004, W - head_d, W, 0.30, H, main, 0.045, 6)
    else:
        box(-L / 2, L / 2, W - head_d, W, 0.08, H, main, 0.05, 5)
    pw = (L - 0.3) / 2
    for sgn in (-1, 1):
        cx = sgn * (pw / 2 + 0.04)
        box(cx - pw / 2, cx + pw / 2, W - head_d - 0.42, W - head_d - 0.04, 0.56, 0.70, sheet, 0.07, 6)


def drawers(L, W, H, s, main, sec, legs_default=0.12):
    leg_h = 0.0 if s['legs'] == 'none' else (0.08 if s['legs'] == 'plinth' else min(legs_default, H * 0.25))
    box(-L / 2, L / 2, 0.02, W, leg_h, H, main, 0.008, 2)
    rows = max(1, min(int(s['rows']), 8))
    cols = max(1, min(int(s['count']) if s['type'] == 'dresser' else 1, 4))
    fh = (H - leg_h - 0.03) / rows
    fw = L / cols
    front = sec if s['secondary_material'] != s['main_material'] else main
    for r in range(rows):
        for c in range(cols):
            x0 = -L / 2 + c * fw
            z0 = leg_h + 0.015 + r * fh
            box(x0 + 0.004, x0 + fw - 0.004, 0.0, 0.02, z0 + 0.004, z0 + fh - 0.004, front, 0.004, 2)
            handle_bar(x0 + fw / 2, z0 + fh * 0.62, min(0.16, fw * 0.35), s['handles'])
    legs4(L, W, leg_h, s['legs'], sec if s['secondary_material'] in WOODS else material('oak'), inset=0.04)


def wardrobe(L, W, H, s, main, sec):
    plinth = 0.06
    box(-L / 2, L / 2, 0.02, W, plinth, H, main, 0.004, 2)
    box(-L / 2 + 0.02, L / 2 - 0.02, 0.04, W - 0.02, 0, plinth, material('dark'), 0, 1)
    n = max(1, min(int(s['count']), 8))
    dw = L / n
    door = sec if s['secondary_material'] != s['main_material'] else main
    for i in range(n):
        x0 = -L / 2 + i * dw
        box(x0 + 0.003, x0 + dw - 0.003, 0.0, 0.022, plinth + 0.005, H - 0.005, door, 0.003, 2)
        hx = x0 + (dw - 0.06 if i % 2 == 0 else 0.06)
        handle_bar(hx, H * 0.5, min(0.9, H * 0.4), s['handles'], vertical=True)


def sideboard(L, W, H, s, main, sec):
    leg_h = 0.0 if s['legs'] == 'none' else min(0.16, H * 0.25)
    box(-L / 2, L / 2, 0.02, W, leg_h, H, main, 0.006, 2)
    n = max(1, min(int(s['count']), 6))
    dw = L / n
    door = sec if s['secondary_material'] != s['main_material'] else main
    for i in range(n):
        x0 = -L / 2 + i * dw
        if s['shape'] == 'fluted':
            slats = max(5, int(dw / 0.05))
            sw = (dw - 0.01) / slats
            for k in range(slats):
                sx = x0 + 0.005 + k * sw
                box(sx + 0.002, sx + sw - 0.002, -0.006, 0.02, leg_h + 0.02, H - 0.02, door, 0.006, 3)
        else:
            box(x0 + 0.004, x0 + dw - 0.004, 0.0, 0.022, leg_h + 0.01, H - 0.01, door, 0.003, 2)
            handle_bar(x0 + dw / 2, H - 0.06, min(0.16, dw * 0.3), s['handles'])
    legs4(L, W, leg_h, s['legs'], sec if s['secondary_material'] in WOODS else material('walnut'))


def desk(L, W, H, s, main, sec):
    top = sec if s['secondary_material'] != s['main_material'] else main
    box(-L / 2, L / 2, 0, W, H - 0.03, H, top, 0.004, 2)
    rows = max(1, min(int(s['rows']), 4))
    bw = min(0.42, L * 0.35)
    box(L / 2 - bw, L / 2 - 0.02, 0.02, W - 0.02, 0.05, H - 0.03, main, 0.004, 2)
    fh = (H - 0.1) / rows
    for k in range(rows):
        z0 = 0.06 + k * fh
        box(L / 2 - bw + 0.01, L / 2 - 0.03, 0.0, 0.022, z0, z0 + fh - 0.006, main, 0.004, 2)
        handle_bar(L / 2 - bw / 2, z0 + fh * 0.6, 0.12, s['handles'])
    if s['legs'] in ('metal_black', 'metal_gold'):
        m = material(s['legs'])
        for y0, y1 in ((0.03, 0.06), (W - 0.06, W - 0.03)):
            box(-L / 2 + 0.03, -L / 2 + 0.06, y0, y1, 0, H - 0.03, m, 0.003, 2)
        box(-L / 2 + 0.03, -L / 2 + 0.06, 0.03, W - 0.03, 0, 0.03, m, 0.003, 2)
    else:
        box(-L / 2 + 0.02, -L / 2 + 0.06, 0.02, W - 0.02, 0, H - 0.03, main, 0.004, 2)


def dining_table(L, W, H, s, main, sec):
    top_t = 0.035
    if s['shape'] in ('oval', 'round'):
        cyl(0, W / 2, H - top_t, H, W / 2, main, 0.012, 3, sx=L / W, verts=72)
        base = sec
        if s['shape'] == 'round' or L < 1.3:
            cyl(0, W / 2, 0, H - top_t, min(L, W) * 0.12, base, 0.01, 2)
            cyl(0, W / 2, 0, 0.03, min(L, W) * 0.3, base, 0.01, 2)
        else:
            for sgn in (-1, 1):
                cyl(sgn * L * 0.25, W / 2, 0, H - top_t, 0.14, base, 0.01, 2, sx=0.7)
        return
    box(-L / 2, L / 2, 0, W, H - top_t, H, main, 0.006, 3)
    box(-L / 2 + 0.12, L / 2 - 0.12, 0.10, W - 0.10, H - 0.11, H - top_t, sec, 0.003, 2)
    legs4(L, W, H - top_t, s['legs'] if s['legs'] not in ('none', 'plinth') else 'wood_tapered', sec, inset=0.1)


def coffee_table(L, W, H, s, main, sec):
    if s['shape'] == 'nesting':
        base = sec if sec is not main else material('dark')
        cyl(0, W / 2, 0.06, H - 0.03, min(L, W) * 0.4, base, 0.01, 2)
        cyl(0, W / 2, H - 0.03, H, min(L, W) / 2, main, 0.008, 2)
        cyl(L * 0.32, W / 2 - W * 0.3, 0, H * 0.72, min(L, W) * 0.17, base, 0.01, 2)
        cyl(L * 0.32, W / 2 - W * 0.3, H * 0.72, H * 0.79, min(L, W) * 0.2, main, 0.006, 2)
        return
    if s['shape'] in ('round', 'oval'):
        cyl(0, W / 2, H - 0.04, H, W / 2, main, 0.01, 3, sx=L / W)
        cyl(0, W / 2, 0, H - 0.04, min(L, W) * 0.3, sec, 0.01, 2)
        return
    box(-L / 2, L / 2, 0, W, H - 0.04, H, main, 0.006, 3)
    legs4(L, W, H - 0.04, s['legs'] if s['legs'] != 'none' else 'wood_block', sec, inset=0.05)


def shelf(L, W, H, s, main, sec):
    cols = max(1, min(int(s['count']), 6))
    rows = max(1, min(int(s['rows']), 8))
    t = 0.022
    box(-L / 2, -L / 2 + t, 0, W, 0, H, main, 0.002, 1)
    box(L / 2 - t, L / 2, 0, W, 0, H, main, 0.002, 1)
    box(-L / 2, L / 2, W - 0.01, W, 0, H, main, 0, 1)
    for r in range(rows + 1):
        z = r * (H - t) / rows
        box(-L / 2 + t, L / 2 - t, 0, W - 0.01, z, z + t, main, 0.002, 1)
    for c in range(1, cols):
        x = -L / 2 + c * L / cols
        box(x - t / 2, x + t / 2, 0, W - 0.01, 0, H, main, 0.002, 1)


def vanity(L, W, H, s, main, sec):
    desk_h = min(0.78, H * 0.5)
    box(-L / 2, L / 2, 0.02, W, 0.02, desk_h, main, 0.006, 2)
    rows = max(1, min(int(s['rows']), 4))
    fh = (desk_h - 0.04) / rows
    for k in range(rows):
        z0 = 0.03 + k * fh
        box(L / 2 - L * 0.38, L / 2 - 0.01, 0.0, 0.022, z0 + 0.004, z0 + fh - 0.004, main, 0.004, 2)
        handle_bar(L / 2 - L * 0.19, z0 + fh * 0.6, 0.12, s['handles'])
    glow = material('lacquer', '#ffe2b0', name='mirror light')
    glow.node_tree.nodes['Principled BSDF'].inputs['Emission Color'].default_value = (1, 0.82, 0.55, 1)
    glow.node_tree.nodes['Principled BSDF'].inputs['Emission Strength'].default_value = 3.0
    mirror = material('metal_black', name='mirror')
    mirror.node_tree.nodes['Principled BSDF'].inputs['Base Color'].default_value = (0.85, 0.87, 0.88, 1)
    mirror.node_tree.nodes['Principled BSDF'].inputs['Roughness'].default_value = 0.03
    r = min(L * 0.38, (H - desk_h) / 2 - 0.02)
    for mat_, rr, y in ((glow, r, W - 0.03), (mirror, r - 0.02, W - 0.05)):
        bpy.ops.mesh.primitive_cylinder_add(vertices=64, radius=rr, depth=0.02)
        o = bpy.context.active_object
        o.rotation_euler = (math.radians(90), 0, 0)
        o.location = (-L * 0.08, y - DEPTH / 2, desk_h + 0.02 + r)
        finish(o, mat_, 0.003 if mat_ is glow else 0, 2)


RECIPES = {
    'sofa': sofa, 'armchair': armchair, 'bed': bed, 'wardrobe': wardrobe,
    'nightstand': lambda L, W, H, s, m, sec: drawers(L, W, H, {**s, 'count': 1}, m, sec, 0.16),
    'dresser': drawers, 'sideboard': sideboard, 'tv_unit': sideboard, 'desk': desk,
    'dining_table': dining_table, 'coffee_table': coffee_table, 'shelf': shelf, 'vanity': vanity,
}


# ---------------------------------------------------------------- build

def build(spec: dict, L: float, W: float, H: float, out: str) -> dict:
    global DEPTH
    bpy.ops.wm.read_factory_settings(use_empty=True)
    _cache.clear()
    DEPTH = W
    main = material(spec['main_material'], spec['main_color'], 'main')
    sec = material(spec['secondary_material'], spec['secondary_color'], 'secondary')
    RECIPES[spec['type']](L, W, H, spec, main, sec)

    # One mesh, origin at the bottom center, scaled to the exact real dimensions.
    meshes = [o for o in bpy.data.objects if o.type == 'MESH']
    bpy.ops.object.select_all(action='DESELECT')
    for o in meshes:
        o.select_set(True)
    bpy.context.view_layer.objects.active = meshes[0]
    bpy.ops.object.join()
    obj = bpy.context.active_object
    obj.name = spec['type']
    bpy.ops.object.transform_apply(location=True, rotation=True, scale=True)
    pts = [Vector(c) for c in obj.bound_box]
    mn = Vector([min(p[i] for p in pts) for i in range(3)])
    mx = Vector([max(p[i] for p in pts) for i in range(3)])
    size = mx - mn
    for v in obj.data.vertices:
        v.co.x = (v.co.x - (mn.x + mx.x) / 2) * (L / size.x)
        v.co.y = (v.co.y - (mn.y + mx.y) / 2) * (W / size.y)
        v.co.z = (v.co.z - mn.z) * (H / size.z)
    obj.data.update()
    bpy.ops.export_scene.gltf(filepath=out, export_format='GLB', export_image_format='JPEG', export_yup=True, export_apply=True)
    return {'ok': True, 'out': out, 'type': spec['type'], 'shape': spec['shape'], 'triangles': sum(len(p.vertices) - 2 for p in obj.data.polygons)}


def main(argv):
    spec_path, L, W, H, out = argv[0], float(argv[1]) / 100, float(argv[2]) / 100, float(argv[3]) / 100, os.path.abspath(argv[4])
    spec = json.load(open(spec_path))
    if spec.get('type') not in RECIPES:
        print(json.dumps({'ok': False, 'error': 'unknown_type'}))
        return 1
    print(json.dumps(build(spec, L, W, H, out)))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
