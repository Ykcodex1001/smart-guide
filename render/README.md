# Realistic photo of a design

`render_design.py` renders a design with Blender Cycles (path tracing): the
customer's real room (size, doors, windows, measured wall and floor colors)
with exactly the design's products at their positions. It never adds or
replaces furniture. The backend calls it from the `RenderDesign` job
(`POST /api/v1/designs/{id}/render`), about two minutes on a CPU.

```bash
# Blender as a Python module (needs Python 3.11)
python3.11 -m venv /opt/blender-venv && /opt/blender-venv/bin/pip install bpy==5.0.*
# then in backend/.env: RENDER_PYTHON=/opt/blender-venv/bin/python

/opt/blender-venv/bin/python render_design.py scene.json out.png --samples 64 --width 900 --height 1560
```

`scene.json` is built by `App\Services\DesignRenderer` (format at the top of
the script). `assets/` holds the CC0 materials (parquet, plaster, sky) from
Poly Haven, see `assets/CREDITS.md`.
