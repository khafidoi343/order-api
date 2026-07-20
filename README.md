# Order/Product API

E-commerce API backend built with Laravel, demonstrating three core Laravel patterns:
**Form Requests**, **Observers**, and **API Resources**.

## Quick Start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

**Seeded credentials** (password: `password`):
| Email | Role |
|---|---|
| `admin@example.com` | Admin |
| `user1@example.com` | User |
| `user2@example.com` | User |

**API docs:** [http://localhost:8000/docs/api](http://localhost:8000/docs/api) (Scramble)

## Concept Mapping

### Form Requests — Validation + Authorization

| Concept | File | One-line explanation |
|---|---|---|
| Validation rules | `app/Http/Requests/StoreProductRequest.php:13` | `name` required, `sku` unique across products, `price` numeric ≥0, `stock` integer ≥0 |
| Partial update + unique ignore | `app/Http/Requests/UpdateProductRequest.php:15` | `sometimes` rules let fields be optional; `Rule::unique()->ignore()` skips current product ID from uniqueness check |
| Nested array validation | `app/Http/Requests/StoreOrderRequest.php:14` | Validates `items` as array, each `items.*.product_id` exists in DB, each `items.*.quantity` ≥1 |
| Custom validation (stock check) | `app/Http/Requests/StoreOrderRequest.php:23` | `withValidator()` closure iterates items and checks requested quantity ≤ available stock per product |
| Image upload validation | `app/Http/Requests/UpdateProductImageRequest.php:17` | Validates `image` as required, must be an image file, allowed mimes: jpeg/png/jpg/gif/webp, max 2MB |
| Authorization guard | `app/Services/OrderService.php:69` | `authorizeAccess()` throws 403 for non-owners, skips for admins — called from controller via service |

### Observers — Model Lifecycle Side Effects

| Concept | File | One-line explanation |
|---|---|---|
| Stock change logging | `app/Observers/ProductObserver.php:10` | `updating` event: if `stock` is dirty, logs old→new value with product id, SKU, and counts |
| Auto-deactivate on zero stock | `app/Observers/ProductObserver.php:26` | `updated` event: if stock hits 0, sets `is_active = false` via `updateQuietly()` (no recursive observer) |
| Cancel restores stock | `app/Observers/OrderObserver.php:17` | `updated` event: when status changes to `cancelled`, increments each product's stock by item quantity |
| Observer registration | `app/Providers/AppServiceProvider.php:17` | `Product::observe(ProductObserver::class)` and `Order::observe(OrderObserver::class)` in `boot()` |
| Total calc boundary decision | `app/Observers/OrderObserver.php:8` | Docblock explains total is computed in OrderService, not Observer — items don't exist yet when `creating` fires |

### API Resources — Consistent Response Shape

| Concept | File | One-line explanation |
|---|---|---|
| Product response shape | `app/Http/Resources/ProductResource.php:12` | Exposes `id, name, sku, price, stock, is_active, image, created_at` — `image` resolves to full URL via `Storage::disk('public')->url()`, hides soft-delete internals |
| Order with nested items | `app/Http/Resources/OrderResource.php:12` | Exposes `id, status, total, created_at` with `items` as `OrderItemResource::collection($this->whenLoaded('items'))` |
| Item with computed subtotal | `app/Http/Resources/OrderItemResource.php:12` | Nested product via `ProductResource::whenLoaded()`, plus `quantity`, `unit_price`, and computed `subtotal()` |
| Pagination meta | `app/Http/Controllers/ProductController.php:24` | `ProductResource::collection($paginator)` auto-includes `links` and `meta` in collection responses |

### Service Layer — Business Logic Separation

| Concept | File | One-line explanation |
|---|---|---|
| Order creation | `app/Services/OrderService.php:21` | Creates order + items, deducts stock per product, computes total — one transaction, no observer double-save |
| Order cancellation | `app/Services/OrderService.php:52` | Authorizes user, validates pending status, sets cancelled — stock restore handled by OrderObserver |
| Ownership guard | `app/Services/OrderService.php:69` | `authorizeAccess()` — admin bypass, non-owners get 403; reused by show/cancel controller actions |

### Auth (Sanctum Token)

| Concept | File | One-line explanation |
|---|---|---|
| Token auth trait | `app/Models/User.php:12` | `HasApiTokens` trait enables `$user->createToken()` for Bearer token authentication |
| Register/Login/Logout | `app/Http/Controllers/AuthController.php` | Returns plain-text token; logout deletes current access token |
| Auth middleware | `routes/api.php:10` | All product/order routes wrapped in `Route::middleware('auth:sanctum')` |

## API Endpoints

| Method | Endpoint | Auth | Notes |
|---|---|---|---|
| POST | `/api/register` | No | Returns user + token |
| POST | `/api/login` | No | Returns user + token |
| POST | `/api/logout` | Bearer | Revokes current token |
| GET | `/api/products` | Bearer | Paginated, filterable `?is_active=1\|0` |
| POST | `/api/products` | Bearer | `StoreProductRequest` |
| GET | `/api/products/{id}` | Bearer | ProductResource |
| PATCH | `/api/products/{id}/image` | Bearer | `UpdateProductImageRequest` — upload product image (multipart) |
| PUT | `/api/products/{id}` | Bearer | `UpdateProductRequest` (partial) |
| DELETE | `/api/products/{id}` | Bearer | Soft delete |
| GET | `/api/orders` | Bearer | User sees own, admin sees all |
| POST | `/api/orders` | Bearer | `StoreOrderRequest` — accepts `{items: [{product_id, quantity}]}` |
| GET | `/api/orders/{id}` | Bearer | Eager-loads items.product |
| PATCH | `/api/orders/{id}/cancel` | Bearer | Pending only, restores stock via Observer |

## Architecture

```
Request → FormRequest (validate + authorize)
        → Controller (thin, delegates)
        → Service (business logic, transactions)
        → Model (Eloquent)
        → Observer (side effects: logs, stock restore, auto-deactivate)
        → API Resource (consistent JSON shape)
```

## Domain Model

```
User ──hasMany──> Order ──hasMany──> OrderItem ──belongsTo──> Product

Product: name, sku, price, stock, is_active, image (nullable path)
OrderItem: quantity, unit_price (snapshot)
```

## Image Upload

Products support an optional image via `PATCH /api/products/{product}/image`. Uploaded files are stored on the `public` disk (`storage/app/public/products/`) and served via the symlinked `public/storage` directory. The `image` column stores a relative path, which `ProductResource` resolves to a full URL. Re-uploading replaces the old file (old file is deleted before the new one is stored).

| Component | File | Role |
|---|---|---|
| Migration | `database/migrations/..._add_image_to_products_table.php` | Adds nullable `image` VARCHAR column to `products` |
| FormRequest | `app/Http/Requests/UpdateProductImageRequest.php` | Validates required image, allowed mimes, max 2MB |
| Controller | `app/Http/Controllers/ProductController.php:58` | Deletes old image, stores new, updates DB |
| Resource | `app/Http/Resources/ProductResource.php:20` | Converts path to full URL via `Storage::disk('public')->url()` |

## Testing

```bash
php artisan test
```

**36 tests, 124 assertions** across 5 files:

| File | Tests |
|---|---|
| `tests/Unit/OrderItemTest.php` | 3 — `subtotal()` computation |
| `tests/Unit/OrderServiceTest.php` | 9 — create/cancel/authorize logic |
| `tests/Unit/ProductObserverTest.php` | 5 — stock logging + auto-deactivate |
| `tests/Feature/ProductTest.php` | 9 — CRUD, validation (422), resource shapes |
| `tests/Feature/OrderTest.php` | 10 — stock reduce/restore, auth, eager-load shapes |

## Manual Testing

Use the `api-tests.http` file with VS Code REST Client or IntelliJ HTTP Client.
