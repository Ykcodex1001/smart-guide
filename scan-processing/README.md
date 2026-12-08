# Product scan processing

Pipeline: upload media → scan job → frame extraction (OpenCV) → quality validation → photogrammetry (COLMAP/Meshroom) → textured mesh → cleanup (Blender) → scale calibration → GLB export (meters, PBR, compressed) → merchant approval.

The MVP may use an operator-assisted step; the app still provides the full capture, status and approval workflow.

See docs/SPECIFICATION.md section 3.
