# Database

MySQL 8 / MariaDB 10.4+, `utf8mb4`. The schema is defined by the migrations in
[`api/database/migrations`](../api/database/migrations).

## Entity relationship diagram

```mermaid
erDiagram
    roles ||--o{ users : "has"
    roles ||--o{ permission_role : ""
    permissions ||--o{ permission_role : ""

    categories ||--o{ products : "groups"
    brands |o--o{ products : "labels"
    suppliers |o--o{ products : "preferred for"

    suppliers ||--o{ purchases : "receives orders"
    users ||--o{ purchases : "creates"
    purchases ||--|{ purchase_items : "contains"
    products ||--o{ purchase_items : "ordered as"

    users ||--o{ sales : "processes"
    sales ||--|{ sale_items : "contains"
    sales ||--|{ payments : "paid by"
    products ||--o{ sale_items : "sold as"

    products ||--o{ stock_batches : "held in"
    products ||--o{ inventory_movements : "ledger"
    stock_batches |o--o{ inventory_movements : "lot"
    users ||--o{ inventory_movements : "records"
    products ||--o{ stock_adjustments : "corrected by"
    stock_batches |o--o{ stock_adjustments : "lot"
    users ||--o{ stock_adjustments : "makes"

    products |o--o{ forecasts : "predicted"
    users |o--o{ audit_logs : "performs"

    roles {
        bigint id PK
        string slug UK
        decimal max_discount_percent
    }
    permissions {
        bigint id PK
        string slug UK
    }
    users {
        bigint id PK
        bigint role_id FK
        string email UK
        string password
        boolean is_active
    }
    categories {
        bigint id PK
        string name UK
        string slug UK
    }
    brands {
        bigint id PK
        string name UK
    }
    suppliers {
        bigint id PK
        string name UK
        int lead_time_days
    }
    products {
        bigint id PK
        string sku UK
        string barcode UK
        bigint category_id FK
        bigint brand_id FK
        bigint supplier_id FK
        decimal cost_price
        decimal selling_price
        int quantity
        int min_stock_level
        enum status
    }
    stock_batches {
        bigint id PK
        bigint product_id FK
        string batch_code
        date expiry_date
        int quantity
    }
    purchases {
        bigint id PK
        string reference UK
        bigint supplier_id FK
        bigint created_by FK
        enum status
        decimal total
    }
    purchase_items {
        bigint id PK
        bigint purchase_id FK
        bigint product_id FK
        int quantity_ordered
        int quantity_received
        decimal unit_cost
    }
    sales {
        bigint id PK
        string transaction_number UK
        uuid idempotency_key UK
        bigint user_id FK
        bigint voided_by FK
        enum status
        datetime sold_at
        decimal total
        enum age_check_status
    }
    sale_items {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        int quantity
        decimal unit_price
        decimal unit_cost
        decimal net_total
    }
    payments {
        bigint id PK
        bigint sale_id FK
        enum method
        decimal amount
    }
    inventory_movements {
        bigint id PK
        bigint product_id FK
        bigint stock_batch_id FK
        bigint user_id FK
        enum type
        int quantity
        int quantity_after
    }
    stock_adjustments {
        bigint id PK
        string reference UK
        bigint product_id FK
        int difference
    }
    forecasts {
        bigint id PK
        bigint product_id FK
        int horizon_days
        enum status
        decimal forecast_quantity
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        string action
    }
```

`settings`, `document_sequences`, `sessions`, `cache`, `cache_locks`, `jobs`,
`job_batches`, `failed_jobs` and `password_reset_tokens` stand alone.

## Integrity rules

| Rule | Enforced by |
|---|---|
| Stock never negative | `UNSIGNED` columns, row locks and checks in `InventoryService` |
| `products.quantity` = sum of `inventory_movements.quantity` | Only `InventoryService` writes stock, inside transactions |
| Expiry-tracked products: `quantity` = sum of lot quantities | Same |
| Ledger and audit log are append-only | Model guards reject update and delete |
| History cannot be orphaned | `RESTRICT` foreign keys on products, users and suppliers used by transactions |
| One sale per submitted cart | Unique `sales.idempotency_key` |
| Unique document numbers | `document_sequences` row locked while numbering |

Run `php artisan vshop:verify-stock` to check the two quantity rules.

`inventory_movements.reference_type` / `reference_id` point to a `Sale`, `Purchase` or
`StockAdjustment`. This polymorphic link has no foreign key.

## Tables

Every table has an auto-increment `id` and `created_at` / `updated_at` unless noted.

### Access control

| Table | Columns | Keys and indexes |
|---|---|---|
| `roles` | `name`, `slug`, `description`, `max_discount_percent` | unique `slug` |
| `permissions` | `name`, `slug`, `group` | unique `slug` |
| `permission_role` | `permission_id`, `role_id` (no id or timestamps) | composite primary key; cascade delete |
| `users` | `role_id`, `name`, `email`, `password` (bcrypt), `is_active`, `last_login_at`, `remember_token` | unique `email`; index `is_active` |
| `sessions` | `id`, `user_id`, `ip_address`, `user_agent`, `payload` (encrypted), `last_activity` | indexes `user_id`, `last_activity` |

### Catalog

| Table | Columns | Keys and indexes |
|---|---|---|
| `categories` | `name`, `slug`, `description`, `age_restricted` (default for new products), `is_active` | unique `name`, `slug` |
| `brands` | `name`, `description`, `is_active` | unique `name` |
| `suppliers` | `name`, `contact_person`, `email`, `phone`, `address`, `notes`, `lead_time_days`, `is_active` | unique `name`; index `is_active` |
| `products` | `sku`, `barcode`, `name`, `description`, `category_id`, `brand_id`, `supplier_id`, `cost_price` (weighted average), `selling_price`, `quantity` (cached stock on hand), `min_stock_level`, `status` (active, inactive, archived), `tracks_expiry`, `age_restricted`, `image_path` | unique `sku`, `barcode`; indexes `name`, `status`, (`category_id`,`status`), (`status`,`quantity`) |

### Purchasing and stock

| Table | Columns | Keys and indexes |
|---|---|---|
| `purchases` | `reference`, `supplier_id`, `status` (draft, ordered, partial, received, cancelled), `order_date`, `expected_date`, `received_at`, `total`, `notes`, `created_by` | unique `reference`; indexes `status`, `order_date` |
| `purchase_items` | `purchase_id`, `product_id`, `quantity_ordered`, `quantity_received`, `unit_cost` | unique (`purchase_id`,`product_id`) |
| `stock_batches` | `product_id`, `batch_code`, `expiry_date`, `quantity` | unique (`product_id`,`batch_code`,`expiry_date`); indexes `expiry_date`, (`product_id`,`quantity`,`expiry_date`) |
| `inventory_movements` | `product_id`, `stock_batch_id`, `user_id`, `type` (opening, stock_in, stock_out, purchase_receipt, sale, sale_void, adjustment), `quantity` (signed), `quantity_before`, `quantity_after`, `unit_cost`, `reason`, `notes`, `reference_type`, `reference_id`, `occurred_at` | (`product_id`,`occurred_at`), (`type`,`occurred_at`), `occurred_at`, (`reference_type`,`reference_id`) |
| `stock_adjustments` | `reference`, `product_id`, `stock_batch_id`, `user_id`, `quantity_before`, `quantity_after`, `difference`, `reason`, `notes` | unique `reference`; (`product_id`,`created_at`) |

### Sales

| Table | Columns | Keys and indexes |
|---|---|---|
| `sales` | `transaction_number`, `idempotency_key`, `user_id`, `status` (completed, voided), `sold_at`, `subtotal`, `discount_type`, `discount_value`, `discount_amount`, `discount_reason`, `tax_rate`, `tax_amount`, `total`, `cost_total`, `age_check_status`, `age_check_id_type`, `min_age_applied`, `notes`, `voided_at`, `voided_by`, `void_reason` | unique `transaction_number`, `idempotency_key`; (`status`,`sold_at`), (`user_id`,`sold_at`) |
| `sale_items` | `sale_id`, `product_id`, `product_name` and `sku` (snapshots), `quantity`, `unit_price`, `unit_cost`, `line_subtotal`, `discount_amount`, `net_total`, `cost_total` | unique (`sale_id`,`product_id`); (`product_id`,`sale_id`) |
| `payments` | `sale_id`, `method` (cash, card, ewallet, bank_transfer), `amount` (applied), `tendered`, `change_given`, `reference` | index `method` |

### Analytics and system

| Table | Columns | Keys and indexes |
|---|---|---|
| `forecasts` | `product_id` (NULL = whole store), `horizon_days`, `status`, `message`, `method`, history counts, `forecast_quantity`, `forecast_lower`, `forecast_upper`, `forecast_revenue`, `error_wape`, `confidence`, `trend`, `change_percent`, `recent_units`, `previous_units`, `current_stock`, `on_order`, `safety_stock`, `reorder_point`, `suggested_order_quantity`, `needs_restock`, `daily_forecast` (JSON), `generated_at` | unique (`product_id`,`horizon_days`); (`horizon_days`,`status`) |
| `audit_logs` | `user_id`, `action`, `auditable_type`, `auditable_id`, `description`, `old_values`, `new_values`, `ip_address`, `user_agent`, `created_at` | indexes `action`, `created_at`, (`auditable_type`,`auditable_id`) |
| `settings` | `key` (primary key), `value` | |
| `document_sequences` | `key` (e.g. `SAL-20260131`), `last_number` | primary key `key` |

## Sample data

| Seeder | Contents |
|---|---|
| `RolePermissionSeeder` | Three roles and all permissions (required; safe to re-run) |
| `UserSeeder` | One account per role |
| `CatalogSeeder` | Six categories, four brands, three suppliers, 24 products (all fictional) |
| `DemoHistorySeeder` | Purchase orders, deliveries, daily sales, adjustments and forecasts for `SEED_HISTORY_DAYS` days |
