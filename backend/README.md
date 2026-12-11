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

With `APP_ENV=local`, the seeder creates demo accounts (password `password`): admin `0500000000`, customer `0500000001`, merchant `0500000002` (with the store "Meubles Demo"). It always seeds the furniture categories in Arabic, French and English.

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
- **Inquiries:** one `purchase_inquiries` row per store, so a multi-store design produces one inquiry for each merchant.
- **Rate limits:** 10 requests/min per IP on register/login, 120 requests/min on the rest of the API.

## Endpoints (Phase 1)

| Method | Path | Access |
|---|---|---|
| POST | `/auth/register` | public |
| POST | `/auth/login` | public |
| POST | `/auth/logout` | authenticated |
| GET | `/auth/me` | authenticated |
| GET | `/stores?search=&wilaya=` | public |
| GET | `/stores/{id}` | public |
| GET | `/categories` | public |
| GET / POST / PUT | `/merchant/store` | merchant |

The database schema for every table in spec section 10 is already migrated (products, variants, rooms, designs, inquiries); their endpoints come in the next phases.

See `docs/SPECIFICATION.md` sections 10, 11, 13.
