# REST API

Base path `/api`. JSON in and out. Defined in [`api/routes/api.php`](../api/routes/api.php).

## Authentication

Cookie sessions (Laravel Sanctum) for the web interface:

1. `GET /sanctum/csrf-cookie`
2. `POST /api/login` with `email`, `password`, optional `remember`
3. Send the `XSRF-TOKEN` cookie value in the `X-XSRF-TOKEN` header on every write.

Requests must come from a host listed in `SANCTUM_STATEFUL_DOMAINS`.

## Status codes

| Code | Meaning |
|---|---|
| 200 / 201 / 204 | Success |
| 401 | Not signed in, or the account was deactivated |
| 403 | Missing permission |
| 404 | Not found |
| 419 | CSRF token missing or expired |
| 422 | Validation failed or a business rule refused the request (`message`, `errors`) |
| 429 | Too many requests (sign-in: 5 per minute) |

Lists are paginated with `page` and `per_page` (maximum 100).

## Endpoints

| Method and path | Permission | Notes |
|---|---|---|
| `POST /login` | none | |
| `GET /me`, `POST /logout`, `PUT /password` | signed in | |
| `GET /options` | signed in | Categories, brands, suppliers for drop-downs |
| `GET /dashboard` | `dashboard.view` | |
| `GET /products`, `GET /products/{id}` | `products.view` or `sales.create` | `search`, `category_id`, `brand_id`, `supplier_id`, `status`, `stock`, `sort`, `direction` |
| `POST /products`, `PUT /products/{id}` | `products.manage` | `initial_quantity` only on create |
| `POST /products/{id}/image`, `DELETE /products/{id}/image` | `products.manage` | multipart field `image` |
| `DELETE /products/{id}` | `products.delete` | Archives products with history |
| `GET /categories`, `GET /brands` | `products.view` | |
| `POST, PUT, DELETE /categories…`, `/brands…` | `catalog.manage` | |
| `GET /inventory/summary`, `/alerts`, `/movements`, `/adjustments`, `/batches` | `inventory.view` | |
| `POST /inventory/stock-in` | `inventory.stock_in` | `product_id`, `quantity`, `reason`, `unit_cost`, `batch_code`, `expiry_date` |
| `POST /inventory/stock-out` | `inventory.stock_out` | `product_id`, `quantity`, `reason`, `stock_batch_id` |
| `POST /inventory/adjustments` | `inventory.adjust` | `product_id`, `counted_quantity`, `reason`, lot fields |
| `GET /suppliers`, `GET /suppliers/{id}` | `suppliers.view` | Detail includes orders and deliveries |
| `POST, PUT, DELETE /suppliers…` | `suppliers.manage` | |
| `GET /purchases`, `GET /purchases/{id}` | `purchases.view` | |
| `POST /purchases`, `PUT /purchases/{id}` | `purchases.manage` | Drafts only for updates |
| `POST /purchases/{id}/order`, `/cancel`, `/close` | `purchases.manage` | |
| `POST /purchases/{id}/receive` | `purchases.receive` | `items[].purchase_item_id`, `quantity`, `batch_code`, `expiry_date` |
| `GET /sales`, `GET /sales/{id}` | `sales.create` or `sales.view` | Without `sales.view`, own sales only |
| `POST /sales/quote` | `sales.create` | Server-side totals for a cart |
| `POST /sales` | `sales.create` | See below |
| `POST /sales/{id}/void` | `sales.void` | `reason` |
| `GET /reports/{type}` | `reports.view` | `from`, `to`, `group`, `limit` |
| `GET /reports/{type}/export` | `reports.export` | `format=pdf` or `xlsx` |
| `GET /analytics`, `GET /analytics/products/{id}` | `analytics.view` | `horizon=7`, `30` or `90` |
| `POST /analytics/generate` | `analytics.generate` | |
| `GET, POST /users`, `PUT /users/{id}`, `GET /roles`, `PUT /roles/{id}` | `users.manage` | |
| `GET /audit-logs` | `audit.view` | |
| `GET, PUT /settings` | `settings.manage` | |

Report types: `sales`, `products`, `best-sellers`, `least-sellers`, `revenue`,
`profit`, `inventory-valuation`.

### Creating a sale

```json
{
  "idempotency_key": "8f0f6c1e-6a8e-4d0b-9b2e-0c7f3b1a2d44",
  "items": [{ "product_id": 9, "quantity": 2 }],
  "discount": { "type": "percent", "value": 5, "reason": "Loyalty customer" },
  "payments": [{ "method": "cash", "amount": 20 }],
  "age_verification": { "id_type": "passport", "date_of_birth": "1990-05-01", "confirmed": true }
}
```

Prices are taken from the database; any price sent by the client is ignored. Repeating
the same `idempotency_key` returns the original sale.

## Default permissions

| Permission group | Administrator | Manager | Staff |
|---|---|---|---|
| Dashboard | all | all | view |
| Products | all | all, including costs | view |
| Inventory | all | all | view, stock in |
| Suppliers | all | all | view |
| Purchasing | all | all | view, receive |
| Sales | all | all (discount up to 20%) | create (no discount) |
| Reports and forecasts | all | all | none |
| Users, settings, audit log | all | none | none |

Administrators can change the Manager and Staff permissions. User and settings
management cannot be granted to other roles.
