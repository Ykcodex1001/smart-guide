# Backend API (Laravel)

REST API for the Smart Furniture platform, under `/api/v1/`.
Stack: Laravel 13, PHP 8.3, MySQL, Laravel Sanctum (bearer tokens). Later phases add Redis queues, S3-compatible storage and FCM.

## Run locally

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

`.env.example` targets MySQL (`smart_furniture` database). For a quick start without MySQL, set `DB_CONNECTION=sqlite` and create `database/database.sqlite`.

The seeder always creates the furniture categories in Arabic, French and English. With `APP_ENV=local` it also creates demo data (password `password` for every account):

- admin `0500000000`, customer `0500000001`
- three merchants, `0500000002` to `0500000004`, with the stores Meubles Demo (Alger), Meubles Oran Prestige and Constantine Bois
- 12 published products. Each one has a **placeholder GLB box with its exact dimensions**, so room fitting and the 3D editor can be tested before real scanned models exist.

## Tests

```bash
php artisan test
```

Tests run on in-memory SQLite.

## Conventions

- **Auth:** send `Authorization: Bearer <token>`. Login accepts a phone number or an email in the `login` field.
- **Roles:** `customer`, `merchant`, `admin`. Only customer and merchant can self-register. Merchant routes are protected by the `role:merchant` middleware.
- **Language:** `Accept-Language: ar | fr | en` (Arabic by default) localizes error messages and category names.
- **Units:** product and room dimensions are stored in **centimeters**; 3D positions in designs are in **meters** (Unity units); prices are in **DZD**.
- **File uploads on update:** PHP does not parse multipart bodies on `PUT`. To upload images while updating, send `POST` with `_method=PUT`.
- **3D models:** GLB (glTF 2.0 binary) only, max 50 MB, checked by header. Models use meters, Y up, with the origin at the center of the bottom face (front facing +Z). Uploading a GLB marks the product's model as `approved`.
- **Publishing:** a product needs an approved 3D model, at least one image and an active store. `publish_blockers` in the merchant view lists what is missing (`model_3d`, `images`, `store_inactive`).
- **Deleting:** a product used in a saved design or an inquiry cannot be deleted (409); unpublish it instead.
- **Stock:** hidden in the public catalog unless the merchant sets `show_stock`.
- **Inquiries:** one `purchase_inquiries` row per store, so a multi-store design produces one inquiry for each merchant.
- **Rate limits:** 10 requests/min per IP on register/login, 120 requests/min on the rest of the API.

## Endpoints

| Method | Path | Access |
|---|---|---|
| POST | `/auth/register` | public |
| POST | `/auth/login` | public |
| POST | `/auth/logout` | authenticated |
| GET | `/auth/me` | authenticated |
| GET | `/stores?search=&wilaya=` | public |
| GET | `/stores/{id}` | public |
| GET | `/categories` | public |
| GET | `/products` | public: see filters below |
| GET | `/products/{id}` | public |
| GET / POST / PUT | `/merchant/store` | merchant |
| GET / POST | `/merchant/products?status=published\|draft&search=` | merchant |
| GET / PUT / DELETE | `/merchant/products/{id}` | merchant (owner) |
| POST | `/merchant/products/{id}/model` | merchant (owner): GLB upload, field `model` |
| DELETE | `/merchant/products/{id}/images/{imageId}` | merchant (owner) |
| POST | `/merchant/products/{id}/publish` and `/unpublish` | merchant (owner) |
| POST | `/merchant/products/{id}/variants` | merchant (owner) |
| PUT / DELETE | `/merchant/products/{id}/variants/{variantId}` | merchant (owner) |
|Product create/update accept `images[]` (up to 10 jpg/png/webp, 5 MB each). Variants take `color`, `material`, `price_adjustment` and an optional GLB `model`.

**`GET /products` filters:** `search`, `store_ids[]` (one or several stores), `category_id` (a parent category includes its sub-categories), `min_price`, `max_price`, `max_length` / `max_width` (footprint in cm; it matches in either orientation), `max_height`, `sort=newest|price_asc|price_desc`, `per_page` (max 50).

## Rooms

`room_type`: `bedroom`, `living-room`, `dining-room`, `office` or `kids-room`. Dimensions are in cm. `openings[]` holds the doors and windows, each with `opening_type`, `wall_id` (north/south/west/east), `position_x` (offset along the wall), `position_y` (window sill height; doors are always 0), `width` and `height`. An opening must fit inside its wall. The coordinate system is described in `ai-engine/README.md`.

Scan media is stored on the private `local` disk and only streamed back to its owner. Unless `retain_scan_media` is true, it is deleted once a design has been generated (or as soon as the customer turns retention off).

## Designs

`POST /designs/generate` takes `room_id`, `budget` (DZD), optional `store_ids[]` (none means every active store) and optional `categories[]` (overrides the room template; the first one is required). It runs the Python engine on the published products of those stores and stores up to three options with status `suggestion`. Generating again replaces the room's unsaved suggestions. Save one with `PUT /designs/{id}` and `design_status=saved`. On failure it returns 422 with a translated `message` and `error.code`: `no_products`, `budget_too_low` (with `min_price`) or `does_not_fit`.

Every design response includes `total_price`, `remaining_budget`, `over_budget`, `products_count`, `items[]` (product, GLB URL, dimensions, store, position in meters, `rotation_y`, unit price) and `by_store[]` (subtotal per merchant).

**Editing:**
- Positions are in meters and `rotation_y` is 0, 90, 180 or 270.
- Add, move and replace are checked by the engine. A product that would go through a wall or other furniture, or block a door or window, is refused with 422 and the list of `issues`.
- The total is recalculated after every change.
- Items are addressed by their design item id, since the same product can be placed twice.
- `validate-budget` suggests cheaper products of the same category that fit in the same footprint.
- `recalculate` refreshes prices from the catalog and reports `price_changes` and `unavailable` products.
- Undo/redo is done in the app by replaying these calls.

## Inquiries

`POST /inquiries` (with `design_id` and an optional `message`) groups the design's products by store and creates **one inquiry per merchant**. It uses current catalog prices; repeated products become one line with a quantity. Each merchant gets an in-app notification (database channel; FCM push comes later) and sees the customer's name and phone so they can confirm availability. Statuses: `pending`, `contacted`, `confirmed`, `cancelled`.

## Design engine

The backend runs `python3 ../ai-engine/run.py`. Configure it with `AI_ENGINE_PYTHON`, `AI_ENGINE_SCRIPT` and `AI_ENGINE_TIMEOUT` (see `.env.example`). Python 3.10+ is required on the server; there are no extra packages.

esigns/{id}/products/{itemId}` | customer: remove |
| POST | `/designs/{id}/validate-budget` | customer |
| POST | `/designs/{id}/recalculate` | customer |
| POST | `/inquiries` | customer |
| GET | `/inquiries`, `/inquiries/{id}` | customer (sent) or merchant (received) |
| PUT | `/inquiries/{id}` | merchant: any status; customer: `cancelled` only |
| GET | `/notifications`; POST `/notifications/read` | authenticated |

Product create/update accept `images[]` (up to 10 jpg/png/webp, 5 MB each). Variants take `color`, `material`, `price_adjustment` and an optional GLB `model`.

**`GET /products` filters:** `search`, `store_ids[]` (one or several stores), `category_id` (a parent category includes its sub-categories), `min_price`, `max_price`, `max_length` / `max_width` (footprint in cm; it matches in either orientation), `max_height`, `sort=newest|price_asc|price_desc`, `per_page` (max 50).

See `docs/SPECIFICATION.md` sections 10, 11, 13.
