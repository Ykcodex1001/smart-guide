# Smart Furniture — 3D Interior Design Platform

A mobile app (Android & iOS) that connects furniture stores (meubles) with
customers: merchants digitize their real furniture in 3D, customers scan their
room, set a budget and choose stores, and the app designs the room **only with
real products from those stores**, in an interactive 3D room and as a realistic
photo, then sends purchase requests to each store.

- **Market:** Algeria · **Languages:** Arabic (RTL, default), French, English
- **Stage:** functional prototype (MVP)

**Core principle:** the AI never invents furniture. Every object in a customer's
room is a real product uploaded by a registered merchant, at its real size.

![App v2](docs/design/app-v2-preview.jpg)

## What works

| Area | Status |
|---|---|
| Accounts, roles (customer / merchant / admin), stores, catalog, 3 languages | done |
| Product 3D: upload a GLB (checked against the product's dimensions, ±5%) | done |
| **Photo → 3D with Claude**: 3-6 photos, Claude (vision, structured output) describes the piece and `render/furniture/build.py` builds it at the real dimensions with real materials; merchant review as for scans | done, needs `ANTHROPIC_API_KEY` |
| Product scan: photos or video → 3D via the **KIRI Engine API**, auto-oriented and calibrated to the real dimensions, merchant review and approval | done, needs a `KIRI_API_KEY` |
| Room scan — **iPhone/iPad with LiDAR**: Apple RoomPlan (walls, doors, windows) | done (needs a device test) |
| Room scan — **Android**: ARCore measurement (floor corners, ceiling height, doors/windows on the walls, real wall/floor colors from the camera) | done (needs a device test) |
| Room by hand: dimensions, doors and windows on a live plan, wall/floor colors from photos | done |
| AI design: budget, chosen stores, room type, clearances, doors/windows, 3 options | done (`ai-engine/`) |
| Interactive 3D room: dollhouse and walk modes, move / rotate / replace / delete / add, live total, undo/redo, floating price tags | done (`backend/public/viewer`, three.js) |
| Realistic photo of a design (path-traced, the real room + exactly the design's products) | done (`render/`, ~2 min on CPU) |
| Purchase requests grouped by store, merchant notifications | done |

## Repository layout

| Folder | Component | Technology |
|---|---|---|
| [`mobile/`](mobile/) | App (customer + merchant) | Flutter; native ARCore room scan (Kotlin) on Android, RoomPlan on iOS |
| [`backend/`](backend/) | REST API `/api/v1/`, 3D viewer (`public/viewer`) | Laravel 13 / PHP 8.3, MySQL (SQLite locally), queues, Sanctum |
| [`ai-engine/`](ai-engine/) | Furniture selection and placement | Python (standard library) |
| [`scan-processing/`](scan-processing/) | Finishing scanned models; experimental local photogrammetry | Python, trimesh, OpenCV, pycolmap |
| [`render/`](render/) | Realistic photo of a design | Blender Cycles (Python module) |
| [`docs/`](docs/) | Specification, design (`docs/design`) | — |

The 3D room is a three.js page served by the backend and shown in the app
(WebView). It replaced the Unity option of the specification: no separate
engine to ship, same rendering on Android, iOS and the web.

## Run it with Docker (one computer, phone on the same Wi-Fi)

```bash
docker compose up -d --build     # API + 3D viewer + jobs + MySQL, demo data on first start
```

Then install `smart-furniture.apk` and set the server (globe icon on the login screen) to `http://<computer-ip>:8000`. Step-by-step guide in Arabic: [`docs/INSTALL-ar.md`](docs/INSTALL-ar.md).

## Run it locally (development)

```bash
# API
cd backend && composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed && php artisan storage:link
# php/uploads.ini lets a product scan upload up to 300 photos (PHP keeps 20 by default)
PHP_INI_SCAN_DIR=:./php php artisan serve                       # http://localhost:8000
PHP_INI_SCAN_DIR=:./php php artisan queue:work --timeout=1800   # scans and realistic photos

# App (web for a quick look; Android/iOS on a device for the scans)
cd mobile && flutter run -d chrome
flutter run --dart-define=API_HOST=http://<your-computer-ip>:8000   # on a phone
```

Demo accounts (password `password`): customer `0500000001`, merchants
`0500000002` (Meubles Demo), `0500000003` (Oran Prestige), `0500000004`
(Constantine Bois), `0500000005` (GM3 Meubles & Fourniture), admin `0500000000`.

Python parts: `ai-engine/` needs only Python 3; `scan-processing/` and
`render/` have their own setup (see their READMEs). Product scanning uses KIRI
Engine when `KIRI_API_KEY` is set in `backend/.env`.

## Tests

- `backend`: `php artisan test` (63 tests, real Python design engine)
- `ai-engine`: `python3 -m unittest`
- `scan-processing`: `.venv/bin/python -m unittest`
- `mobile`: `flutter test`, `flutter analyze`

The demo catalog (models, photos, credits) is in `backend/database/seeders/demo/`.
