# Smart Furniture — 3D Interior Design Platform

A cross-platform mobile app (Android & iOS) that connects furniture stores (Meubles) with customers through 3D product scanning, AI-assisted interior design and interactive 3D room visualization.

- **Primary market:** Algeria
- **Languages:** Arabic (RTL), French, English
- **Stage:** Functional prototype (MVP)

**Core principle:** the AI never invents furniture. Every object placed in a customer's room is a real 3D product uploaded by a registered merchant.

## Repository layout

| Folder | Component | Technology |
|---|---|---|
| [`mobile/`](mobile/) | Mobile app (customer + merchant modes) | Flutter / Dart |
| [`unity-3d/`](unity-3d/) | Interactive 3D room engine | Unity / C# |
| [`backend/`](backend/) | REST API `/api/v1/` | Laravel / PHP, MySQL, Redis, Sanctum |
| [`ai-engine/`](ai-engine/) | Furniture selection & placement | Python |
| [`scan-processing/`](scan-processing/) | Photo/video → GLB pipeline | Python, OpenCV, COLMAP, Blender |
| [`docs/`](docs/) | Specification and design documents | — |

The full technical specification is in [`docs/SPECIFICATION.md`](docs/SPECIFICATION.md).

## Roadmap

1. Foundation — Flutter app, Laravel API, MySQL, auth and roles, store management *(backend done; Flutter app pending)*
2. Merchant catalog — products, images, dimensions, prices, 3D model upload, publishing *(backend done)*
3. 3D product scanning — capture, upload, scan jobs, photogrammetry, GLB, approval
4. Room scanning — capture, dimensions, doors and windows, room geometry *(backend done: rooms, openings, private scan media)*
5. AI furniture selection — budget and dimension filtering, placement, collision checks *(done: `ai-engine/`)*
6. Interactive 3D editor — Unity integration, navigation, editing, live budget *(backend editing API done; Unity pending)*
7. Shopping — single/multi-store designs, purchase inquiries grouped by merchant *(backend done)*
8. Testing and optimization
