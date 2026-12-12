"""Automatic photogrammetry on CPU: validated photos -> colored mesh.

1. Structure from motion (pycolmap): camera poses and sparse points.
2. Undistortion into a COLMAP dense workspace.
3. Depth maps by semi-global stereo matching (OpenCV SGBM) between each
   photo and a neighbouring one, written in COLMAP's depth/normal map format.
4. COLMAP stereo fusion: keeps only points confirmed by several views.
5. Object isolation: the floor plane is found (RANSAC) and removed, and the
   largest cluster standing on it is kept.
6. COLMAP Poisson meshing of the object's points (with colors).

Runs without a GPU. Post-processing (orientation, scale calibration,
simplification, GLB export) is in postprocess.py.
"""

from __future__ import annotations

import shutil
from pathlib import Path

import cv2
import numpy as np
import pycolmap
from scipy.spatial import cKDTree

MAX_SFM_SIZE = 1600  # px, longest side used for feature extraction
STEREO_SCALE = 0.5  # depth maps are computed at this fraction of the undistorted size


class ReconstructionError(Exception):
    """Raised with a short machine-readable code (e.g. 'sfm_failed')."""


# --- 1-2. structure from motion -----------------------------------------------


def structure_from_motion(images: Path, work: Path) -> pycolmap.Reconstruction:
    db = work / "database.db"
    sparse = work / "sparse"
    if db.exists():
        db.unlink()
    shutil.rmtree(sparse, ignore_errors=True)
    sparse.mkdir(parents=True)

    reader = pycolmap.ImageReaderOptions()
    extraction = pycolmap.FeatureExtractionOptions()
    extraction.max_image_size = MAX_SFM_SIZE
    extraction.sift.max_num_features = 8192
    pycolmap.extract_features(db, images, camera_mode=pycolmap.CameraMode.SINGLE, reader_options=reader, extraction_options=extraction, device=pycolmap.Device.cpu)
    pycolmap.match_exhaustive(db, device=pycolmap.Device.cpu)

    maps = pycolmap.incremental_mapping(db, images, sparse)
    if not maps:
        raise ReconstructionError("sfm_failed")
    rec = max(maps.values(), key=lambda r: r.num_reg_images())
    registered = rec.num_reg_images()
    total = len([p for p in images.iterdir() if p.is_file()])
    if registered < max(8, 0.6 * total):
        raise ReconstructionError("sfm_too_few_images_registered")
    return rec


def undistort(rec: pycolmap.Reconstruction, images: Path, work: Path) -> Path:
    sparse_dir = work / "sparse_best"
    shutil.rmtree(sparse_dir, ignore_errors=True)
    sparse_dir.mkdir()
    rec.write(sparse_dir)
    dense = work / "dense"
    shutil.rmtree(dense, ignore_errors=True)
    pycolmap.undistort_images(dense, sparse_dir, images, output_type="COLMAP")
    return dense


# --- 3. depth maps ----------------------------------------------------------------


def _write_colmap_array(path: Path, array: np.ndarray) -> None:
    """COLMAP dense array: 'w&h&c&' then float32, channel by channel, each row-major."""
    array = np.asarray(array, dtype=np.float32)
    if array.ndim == 2:
        array = array[:, :, None]
    h, w, c = array.shape
    with open(path, "wb") as f:
        f.write(f"{w}&{h}&{c}&".encode())
        for k in range(c):
            f.write(np.ascontiguousarray(array[:, :, k]).tobytes())


def _pose(image) -> tuple[np.ndarray, np.ndarray]:
    m = image.cam_from_world().matrix() if callable(image.cam_from_world) else image.cam_from_world.matrix()
    return m[:, :3].astype(np.float64), m[:, 3].astype(np.float64)


def _intrinsics(camera) -> np.ndarray:
    return camera.calibration_matrix().astype(np.float64)


def _choose_partner(i: int, poses: list, centers: np.ndarray, dirs: np.ndarray) -> int | None:
    """Neighbour with a 5-25 degree angle and a mostly horizontal baseline (either side)."""
    R, _ = poses[i]
    best, best_score = None, np.inf
    depth_ref = np.median(np.linalg.norm(centers - centers[i], axis=1)) or 1.0
    for j in range(len(poses)):
        if j == i:
            continue
        ang = np.degrees(np.arccos(float(np.clip(dirs[i] @ dirs[j], -1, 1))))
        if not 5 <= ang <= 25:
            continue
        baseline_cam = R @ (centers[j] - centers[i])
        if abs(baseline_cam[1]) > 0.5 * abs(baseline_cam[0]):
            continue  # SGBM needs a mostly horizontal baseline
        score = abs(ang - 12) + 10 * abs(baseline_cam[1]) / depth_ref
        if score < best_score:
            best, best_score = j, score
    return best


def compute_depth_maps(dense: Path) -> int:
    """Write photometric depth + normal maps for every image that has a stereo partner."""
    rec = pycolmap.Reconstruction(dense / "sparse")
    images = sorted(rec.images.values(), key=lambda im: im.name)
    poses = [_pose(im) for im in images]
    centers = np.array([-R.T @ t for R, t in poses])
    dirs = np.array([R[2] for R, _ in poses])  # viewing direction (camera +z) in world

    depth_dir = dense / "stereo" / "depth_maps"
    normal_dir = dense / "stereo" / "normal_maps"
    for folder in (depth_dir, normal_dir):
        shutil.rmtree(folder, ignore_errors=True)
        folder.mkdir(parents=True)

    written = 0
    for i, im in enumerate(images):
        j = _choose_partner(i, poses, centers, dirs)
        if j is None:
            continue
        cam = rec.cameras[im.camera_id]
        K = _intrinsics(cam)
        img_i = cv2.imread(str(dense / "images" / im.name))
        img_j = cv2.imread(str(dense / "images" / images[j].name))
        if img_i is None or img_j is None:
            continue
        sparse = np.array([rec.points3D[p.point3D_id].xyz for p in im.points2D if p.has_point3D()])
        depth = _pair_depth(img_i, img_j, K, poses[i], poses[j], sparse)
        if depth is None:
            continue
        normals = _normals_from_depth(depth, K)
        _write_colmap_array(depth_dir / f"{im.name}.photometric.bin", depth)
        _write_colmap_array(normal_dir / f"{im.name}.photometric.bin", normals)
        written += 1
    return written


def _pair_depth(img_i, img_j, K, pose_i, pose_j, sparse: np.ndarray) -> np.ndarray | None:
    """Depth map for image i from a stereo pair with image j (j on either side)."""
    Ri, ti = pose_i
    Rj, tj = pose_j
    centre_i, centre_j = -Ri.T @ ti, -Rj.T @ tj
    if (Ri @ (centre_j - centre_i))[0] < 0:
        # Partner is on the left: match with it as the left image.
        left, right, (Rl, tl), (Rr, tr) = img_j, img_i, pose_j, pose_i
    else:
        left, right, (Rl, tl), (Rr, tr) = img_i, img_j, pose_i, pose_j

    h, w = img_i.shape[:2]
    s = STEREO_SCALE
    small = (int(w * s), int(h * s))
    Ks = K.copy()
    Ks[:2] *= s
    a = cv2.resize(left, small, interpolation=cv2.INTER_AREA)
    b = cv2.resize(right, small, interpolation=cv2.INTER_AREA)

    R_rel = Rr @ Rl.T
    T_rel = tr - R_rel @ tl
    zero = np.zeros(5)
    R1, R2, P1, P2, Q, _, _ = cv2.stereoRectify(Ks, zero, Ks, zero, small, R_rel, T_rel.reshape(3, 1), flags=cv2.CALIB_ZERO_DISPARITY, alpha=0)
    if abs(P2[1, 3]) > abs(P2[0, 3]):
        return None
    m1 = cv2.initUndistortRectifyMap(Ks, zero, R1, P1, small, cv2.CV_32FC1)
    m2 = cv2.initUndistortRectifyMap(Ks, zero, R2, P2, small, cv2.CV_32FC1)
    ra = cv2.remap(a, *m1, cv2.INTER_LINEAR)
    rb = cv2.remap(b, *m2, cv2.INTER_LINEAR)

    # Disparity search range from the sparse points this photo sees.
    if len(sparse) < 20:
        return None
    rect_h = np.hstack([(sparse @ Rl.T + tl) @ R1.T, np.ones((len(sparse), 1))])
    p1 = rect_h @ P1.T
    p2 = rect_h @ P2.T
    disparities = p1[:, 0] / p1[:, 2] - p2[:, 0] / p2[:, 2]
    lo, hi = np.percentile(disparities, [2, 98])
    span = hi - lo
    min_disp = int(np.floor(lo - 0.15 * span - 4))
    num_disp = 16 * int(np.ceil((hi + 0.15 * span + 4 - min_disp) / 16))
    if num_disp > 512 or num_disp <= 0:
        return None
    block = 5
    sgbm = cv2.StereoSGBM_create(
        minDisparity=min_disp, numDisparities=num_disp, blockSize=block,
        P1=8 * 3 * block * block, P2=32 * 3 * block * block,
        disp12MaxDiff=1, uniquenessRatio=10, speckleWindowSize=100, speckleRange=2,
        mode=cv2.STEREO_SGBM_MODE_SGBM_3WAY,
    )
    ga, gb = cv2.cvtColor(ra, cv2.COLOR_BGR2GRAY), cv2.cvtColor(rb, cv2.COLOR_BGR2GRAY)
    disp = sgbm.compute(ga, gb).astype(np.float32) / 16.0
    disp = _filter_disparity(disp, ga, gb, sgbm, min_disp, block)
    valid = disp > (min_disp + 0.5)
    if valid.mean() < 0.02:
        return None

    pts = cv2.reprojectImageTo3D(disp, Q)[valid]      # rectified left-camera frame
    world = (pts @ R1 - tl) @ Rl                       # -> left camera -> world
    cam_i = world @ Ri.T + ti                          # -> reference camera
    z = cam_i[:, 2]
    keep = z > 0
    cam_i, z = cam_i[keep], z[keep]

    uv = cam_i @ K.T
    u = np.round(uv[:, 0] / uv[:, 2]).astype(int)
    v = np.round(uv[:, 1] / uv[:, 2]).astype(int)
    inside = (u >= 0) & (u < w) & (v >= 0) & (v < h)
    u, v, z = u[inside], v[inside], z[inside]
    depth = np.zeros((h, w), np.float32)
    order = np.argsort(-z)  # far first, near overwrites
    depth[v[order], u[order]] = z[order]
    filled = cv2.morphologyEx(depth, cv2.MORPH_CLOSE, np.ones((3, 3), np.uint8))
    return np.where(depth > 0, depth, filled)


def _filter_disparity(disp: np.ndarray, left: np.ndarray, right: np.ndarray, sgbm, min_disp: int, block: int) -> np.ndarray:
    """Remove unreliable disparities.

    - Left-right check: match again with the right image as reference (by
      mirroring both images) and keep pixels whose two disparities agree.
    - Edge fattening: drop pixels close to depth discontinuities, where
      block matching smears foreground depth onto the background.
    """
    invalid = min_disp - 1.0
    disp = np.where(disp > min_disp + 0.5, disp, invalid).astype(np.float32)

    # Mirroring both images and swapping them turns the right view into a left
    # view with the same (positive) disparities, so the same matcher works.
    disp_r = sgbm.compute(np.ascontiguousarray(right[:, ::-1]), np.ascontiguousarray(left[:, ::-1])).astype(np.float32) / 16.0
    disp_r = disp_r[:, ::-1]  # disparity of each right-image pixel
    h, w = disp.shape
    xs = np.arange(w)[None, :].repeat(h, 0)
    xr = np.round(xs - disp).astype(int)
    ok = (disp > min_disp + 0.5) & (xr >= 0) & (xr < w)
    back = np.full_like(disp, np.inf)
    rows = np.arange(h)[:, None].repeat(w, 1)
    back[ok] = disp_r[rows[ok], xr[ok]]
    consistent = ok & (np.abs(back - disp) <= 1.0)

    # Discontinuities: large disparity range within a small window.
    d = np.where(consistent, disp, np.nan)
    filled = np.where(consistent, disp, 0).astype(np.float32)
    k = np.ones((block, block), np.uint8)
    hi = cv2.dilate(filled, k)
    lo = cv2.erode(np.where(consistent, disp, 1e6).astype(np.float32), k)
    edge = (hi - lo) > max(2.0, 0.03 * float(np.nanmedian(d)) if np.isfinite(np.nanmedian(d)) else 2.0)
    return np.where(consistent & ~edge, disp, invalid).astype(np.float32)


def _normals_from_depth(depth: np.ndarray, K: np.ndarray) -> np.ndarray:
    h, w = depth.shape
    fx, fy, cx, cy = K[0, 0], K[1, 1], K[0, 2], K[1, 2]
    xs, ys = np.meshgrid(np.arange(w), np.arange(h))
    X = (xs - cx) * depth / fx
    Y = (ys - cy) * depth / fy
    P = np.stack([X, Y, depth], -1)
    dx = np.zeros_like(P)
    dy = np.zeros_like(P)
    dx[:, 1:-1] = P[:, 2:] - P[:, :-2]
    dy[1:-1] = P[2:] - P[:-2]
    n = np.cross(dx, dy)
    norm = np.linalg.norm(n, axis=2, keepdims=True)
    n = np.where(norm > 0, n / np.maximum(norm, 1e-12), 0)
    # Normals face the camera (negative z in camera frame).
    flip = n[:, :, 2] > 0
    n[flip] *= -1
    n[depth <= 0] = 0
    return n.astype(np.float32)


# --- 4. fusion ---------------------------------------------------------------------


def fuse(dense: Path) -> Path:
    options = pycolmap.StereoFusionOptions()
    options.min_num_pixels = 5
    options.max_reproj_error = 2.0
    options.max_depth_error = 0.005
    options.max_normal_error = 25
    out = dense / "fused.ply"
    pycolmap.stereo_fusion(out, dense, input_type="photometric", options=options, output_type="PLY")
    if not out.exists():
        raise ReconstructionError("fusion_failed")
    return out


# --- PLY io --------------------------------------------------------------------------


def read_ply_points(path: Path) -> dict[str, np.ndarray]:
    with open(path, "rb") as f:
        header = []
        while True:
            line = f.readline().decode("ascii", "replace").strip()
            header.append(line)
            if line == "end_header":
                break
        data = f.read()
    count = next(int(l.split()[-1]) for l in header if l.startswith("element vertex"))
    fmt = next(l.split()[1] for l in header if l.startswith("format"))
    types = {"float": "f4", "double": "f8", "uchar": "u1", "uint8": "u1", "int": "i4", "uint": "u4", "short": "i2", "ushort": "u2"}
    props = [(l.split()[2], types[l.split()[1]]) for l in header if l.startswith("property") and "list" not in l]
    endian = "<" if "little" in fmt else ">"
    dtype = np.dtype([(n, endian + t) for n, t in props])
    arr = np.frombuffer(data[: count * dtype.itemsize], dtype=dtype, count=count)
    out = {"xyz": np.stack([arr["x"], arr["y"], arr["z"]], 1).astype(np.float64)}
    if "nx" in arr.dtype.names:
        out["normal"] = np.stack([arr["nx"], arr["ny"], arr["nz"]], 1).astype(np.float64)
    if "red" in arr.dtype.names:
        out["rgb"] = np.stack([arr["red"], arr["green"], arr["blue"]], 1).astype(np.uint8)
    return out


def write_ply_points(path: Path, xyz: np.ndarray, normal: np.ndarray, rgb: np.ndarray) -> None:
    n = len(xyz)
    header = (
        "ply\nformat binary_little_endian 1.0\n"
        f"element vertex {n}\n"
        "property float x\nproperty float y\nproperty float z\n"
        "property float nx\nproperty float ny\nproperty float nz\n"
        "property uchar red\nproperty uchar green\nproperty uchar blue\nend_header\n"
    )
    dtype = np.dtype([("x", "<f4"), ("y", "<f4"), ("z", "<f4"), ("nx", "<f4"), ("ny", "<f4"), ("nz", "<f4"), ("r", "u1"), ("g", "u1"), ("b", "u1")])
    arr = np.empty(n, dtype)
    arr["x"], arr["y"], arr["z"] = xyz.T
    arr["nx"], arr["ny"], arr["nz"] = normal.T
    arr["r"], arr["g"], arr["b"] = rgb.T
    with open(path, "wb") as f:
        f.write(header.encode())
        f.write(arr.tobytes())


# --- 5. object isolation -----------------------------------------------------------


def _ransac_plane(points: np.ndarray, thresh: float, iters: int, rng) -> tuple[np.ndarray, float, np.ndarray]:
    best_n, best_d, best_count = None, 0.0, -1
    for _ in range(iters):
        p = points[rng.choice(len(points), 3, replace=False)]
        n = np.cross(p[1] - p[0], p[2] - p[0])
        norm = np.linalg.norm(n)
        if norm < 1e-12:
            continue
        n /= norm
        d = -n @ p[0]
        count = int((np.abs(points @ n + d) < thresh).sum())
        if count > best_count:
            best_n, best_d, best_count = n, d, count
    if best_n is None:
        raise ReconstructionError("floor_not_found")
    inliers = np.abs(points @ best_n + best_d) < thresh
    c = points[inliers].mean(0)
    _, _, vt = np.linalg.svd(points[inliers] - c, full_matrices=False)
    n = vt[2]
    return n, float(-n @ c), inliers


def fit_floor(points: np.ndarray, cameras: np.ndarray, iters: int = 2000, seed: int = 0) -> tuple[np.ndarray, float]:
    """The floor is the large plane with (almost) nothing below it.

    A tabletop or a bed is also a large plane, so a plane with many points
    under it is set aside and the search continues on the remaining points.
    The normal points towards the cameras.
    """
    rng = np.random.default_rng(seed)
    extent = np.linalg.norm(np.percentile(points, 98, 0) - np.percentile(points, 2, 0))
    thresh = extent * 0.005
    remaining = points
    for _ in range(4):
        if len(remaining) < 100:
            break
        n, d, inliers = _ransac_plane(remaining, thresh, iters, rng)
        if np.mean(cameras @ n + d) < 0:
            n, d = -n, -d
        below = np.mean(points @ n + d < -3 * thresh)
        if below < 0.02:
            return n, d
        remaining = remaining[~inliers]
    raise ReconstructionError("floor_not_found")


def isolate_object(cloud: dict, floor_n: np.ndarray, floor_d: float) -> dict:
    xyz = cloud["xyz"]
    height = xyz @ floor_n + floor_d
    extent = np.linalg.norm(np.percentile(xyz, 98, 0) - np.percentile(xyz, 2, 0))
    above = height > extent * 0.01  # drop the floor and anything below it
    # Density filter: real surfaces are dense; false stereo matches form a
    # sparse halo of streaks around object edges.
    idx_above = np.flatnonzero(above)
    sub = xyz[idx_above]
    r = extent * 0.006
    counts = np.array([len(c) for c in cKDTree(sub).query_ball_point(sub, r, return_length=False)]) if len(sub) < 0 else cKDTree(sub).query_ball_point(sub, r, return_length=True)
    dense_enough = counts >= max(8, 0.25 * np.median(counts))
    above = np.zeros_like(above)
    above[idx_above[dense_enough]] = True
    pts = xyz[above]
    if len(pts) < 500:
        raise ReconstructionError("object_not_found")

    # Largest connected cluster (radius graph), seeded near the center of mass.
    radius = extent * 0.02
    tree = cKDTree(pts)
    labels = -np.ones(len(pts), int)
    current = 0
    for seed in np.argsort(np.linalg.norm(pts - np.median(pts, 0), axis=1)):
        if labels[seed] >= 0:
            continue
        stack = [seed]
        labels[seed] = current
        while stack:
            idx = stack.pop()
            for nb in tree.query_ball_point(pts[idx], radius):
                if labels[nb] < 0:
                    labels[nb] = current
                    stack.append(nb)
        current += 1
        if current > 50:
            break
    sizes = np.bincount(labels[labels >= 0])
    main = labels == sizes.argmax()
    sel = np.flatnonzero(above)[main]
    out = {k: v[sel] for k, v in cloud.items()}
    out["floor_height"] = height[sel]
    return out


def mesh_points(cloud: dict, work: Path, depth: int = 9) -> Path:
    src = work / "object_points.ply"
    write_ply_points(src, cloud["xyz"], cloud["normal"], cloud["rgb"])
    out = work / "object_mesh.ply"
    options = pycolmap.PoissonMeshingOptions()
    options.depth = depth
    options.trim = 7.0
    options.color = True
    pycolmap.poisson_meshing(src, out, options)
    if not out.exists():
        raise ReconstructionError("meshing_failed")
    return out


def reconstruct(images: Path, work: Path) -> dict:
    """Full pipeline up to a colored mesh in the SfM frame, plus the floor plane."""
    work.mkdir(parents=True, exist_ok=True)
    rec = structure_from_motion(images, work)
    dense = undistort(rec, images, work)
    if compute_depth_maps(dense) < 6:
        raise ReconstructionError("depth_failed")
    cloud = read_ply_points(fuse(dense))
    if len(cloud["xyz"]) < 2000:
        raise ReconstructionError("fusion_too_sparse")
    cameras = np.array([im.projection_center() for im in rec.images.values()])
    floor_n, floor_d = fit_floor(cloud["xyz"], cameras)
    obj = isolate_object(cloud, floor_n, floor_d)
    mesh = mesh_points(obj, work)
    return {
        "mesh": mesh,
        "floor_normal": floor_n,
        "floor_offset": floor_d,
        "registered_images": rec.num_reg_images(),
        "fused_points": int(len(cloud["xyz"])),
        "object_points": int(len(obj["xyz"])),
    }
