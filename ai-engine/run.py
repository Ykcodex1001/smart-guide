#!/usr/bin/env python3
"""CLI entry point: reads a JSON request on stdin, writes JSON on stdout.

    {"action": "generate", ...}  -> designer.generate
    {"action": "validate", ...}  -> designer.validate_layout
"""

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from designer import generate, validate_layout  # noqa: E402


def main() -> int:
    try:
        request = json.load(sys.stdin)
        action = request.get("action", "generate")
        if action == "generate":
            result = generate(request)
        elif action == "validate":
            result = validate_layout(request)
        else:
            raise ValueError(f"unknown action: {action}")
    except (KeyError, ValueError, TypeError) as exc:
        json.dump({"ok": False, "error": {"code": "bad_request", "message": str(exc)}}, sys.stdout)
        return 2
    json.dump(result, sys.stdout)
    return 0


if __name__ == "__main__":
    sys.exit(main())
