"""Photo -> furniture description with Claude (vision + structured output).

The description follows render/furniture/spec_schema.json; render/furniture/
build.py turns it into a GLB at the merchant's real dimensions. Claude only
describes what is in the photos: it never sets the dimensions.
"""

from __future__ import annotations

import base64
import json
import os
import re
from pathlib import Path

import cv2

SCHEMA_PATH = Path(__file__).resolve().parents[2] / "render" / "furniture" / "spec_schema.json"
MODEL = os.environ.get("CLAUDE_3D_MODEL", "claude-opus-5-6")
MAX_PHOTOS = 6
MAX_SIDE = 1568  # longest side sent to the model

# Catalog category (platform slug) -> furniture type the builder knows.
CATEGORY_TYPES = {
    "sofas": "sofa", "armchairs": "armchair", "beds": "bed", "wardrobes": "wardrobe",
    "nightstands": "nightstand", "dressers": "dresser", "buffets": "sideboard", "tv-units": "tv_unit",
    "desks": "desk", "dining-tables": "dining_table", "coffee-tables": "coffee_table", "shelves": "shelf",
}

SYSTEM = """You look at photos of one piece of furniture sold by a furniture store and describe it so a parametric 3D builder can rebuild it recognizably.

Rules:
- Describe only what the photos show. When a detail is hidden, choose the most common option for that kind of piece.
- Pick the closest value of each enum. Shapes and counts matter most: count doors, drawers, cushions and headboard channels carefully.
- Colors are the real colors of the materials under neutral light, ignoring shadows, highlights and the room around the piece.
- Do not give dimensions: the merchant's measured dimensions are used as they are.
- If the photos do not show one piece of the stated category, set matches_category to false."""


def _image_block(path: Path) -> dict:
    img = cv2.imread(str(path))
    if img is None:
        raise ValueError(f"unreadable image: {path.name}")
    h, w = img.shape[:2]
    scale = min(1.0, MAX_SIDE / max(h, w))
    if scale < 1.0:
        img = cv2.resize(img, (int(w * scale), int(h * scale)), interpolation=cv2.INTER_AREA)
    ok, buf = cv2.imencode(".jpg", img, [cv2.IMWRITE_JPEG_QUALITY, 85])
    if not ok:
        raise ValueError(f"cannot encode image: {path.name}")
    return {"type": "image", "source": {"type": "base64", "media_type": "image/jpeg", "data": base64.standard_b64encode(buf.tobytes()).decode()}}


def _spread(paths: list[Path], n: int) -> list[Path]:
    if len(paths) <= n:
        return paths
    step = len(paths) / n
    return [paths[int(i * step)] for i in range(n)]


def validate(spec: dict, forced_type: str) -> dict:
    """Clamp and normalize Claude's answer against the schema; the catalog category decides the type."""
    schema = json.loads(SCHEMA_PATH.read_text())
    props = schema["properties"]
    out = {}
    for key in schema["required"]:
        value = spec.get(key)
        enum = props[key].get("enum")
        if enum is not None and value not in enum:
            value = enum[0] if key != "secondary_material" else spec.get("main_material", enum[0])
        out[key] = value
    out["type"] = forced_type
    out["count"] = max(1, min(int(out.get("count") or 1), 12))
    out["rows"] = max(1, min(int(out.get("rows") or 1), 8))
    for key in ("main_color", "secondary_color"):
        m = re.fullmatch(r"#?([0-9a-fA-F]{6})", str(out.get(key) or "").strip())
        out[key] = f"#{m.group(1).lower()}" if m else "#cfc8bc"
    out["confidence"] = max(0.0, min(float(out.get("confidence") or 0), 1.0))
    out["summary"] = str(out.get("summary") or "")[:300]
    out["matches_category"] = bool(out.get("matches_category"))
    return out


def describe(images: list[str], category: str, name: str, dims_cm: tuple[float, float, float], client=None) -> dict:
    forced = CATEGORY_TYPES.get(category)
    if forced is None:
        return {"ok": False, "error": "unsupported_category"}
    paths = _spread(sorted(Path(p) for p in images), MAX_PHOTOS)
    if not paths:
        return {"ok": False, "error": "no_images"}

    if client is None:
        if not os.environ.get("ANTHROPIC_API_KEY"):
            return {"ok": False, "error": "claude_not_configured"}
        import anthropic
        client = anthropic.Anthropic()

    import anthropic
    L, W, H = dims_cm
    content = [_image_block(p) for p in paths]
    content.append({"type": "text", "text": (
        f"Store category: {category} (build type: {forced}). Product name: {name}.\n"
        f"Measured size: {L:g} cm wide x {W:g} cm deep x {H:g} cm high.\n"
        "Describe this piece with the schema."
    )})
    schema = json.loads(SCHEMA_PATH.read_text())

    last_reason = None
    for _ in range(2):  # a schema_enforcement_failed reply is discarded and asked once more
        try:
            response = client.beta.messages.create(
                model=MODEL,
                max_tokens=8000,
                betas=["server-side-fallback-2026-07-01"],
                fallbacks="default",  # a declined request is re-run on a fallback model inside the call
                system=SYSTEM,
                output_config={"effort": "medium", "format": {"type": "json_schema", "schema": schema}},
                messages=[{"role": "user", "content": content}],
            )
        except anthropic.AuthenticationError:
            return {"ok": False, "error": "claude_unauthorized"}
        except anthropic.PermissionDeniedError:
            return {"ok": False, "error": "claude_forbidden"}
        except anthropic.RateLimitError:
            return {"ok": False, "error": "claude_rate_limited"}
        except anthropic.APIStatusError as e:
            return {"ok": False, "error": f"claude_error: {e.status_code} {str(e.message)[:160]}"}
        except anthropic.APIConnectionError:
            return {"ok": False, "error": "claude_unreachable"}

        last_reason = response.stop_reason
        usage = {"input_tokens": response.usage.input_tokens, "output_tokens": response.usage.output_tokens}
        if response.stop_reason == "schema_enforcement_failed":
            continue
        if response.stop_reason == "refusal":
            return {"ok": False, "error": "claude_refused", "usage": usage}
        if response.stop_reason != "end_turn":
            return {"ok": False, "error": f"claude_stopped: {response.stop_reason}", "usage": usage}
        text = next((b.text for b in reversed(response.content) if b.type == "text"), "")
        try:
            raw = json.loads(text)
        except json.JSONDecodeError:
            continue
        spec = validate(raw, forced)
        if not spec["matches_category"]:
            return {"ok": False, "error": "photos_do_not_match", "spec": spec, "usage": usage, "model": response.model}
        return {"ok": True, "spec": spec, "usage": usage, "model": response.model, "photos_used": len(paths)}
    return {"ok": False, "error": f"claude_no_valid_output: {last_reason}"}
