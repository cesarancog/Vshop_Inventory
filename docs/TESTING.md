# Testing

## Automated tests

70 PHPUnit tests cover the important database operations. By default they use an
in-memory SQLite database, so no setup is needed and your data is never touched.

```powershell
cd api; php artisan test
```

To run them against MySQL or MariaDB, as used in production, create an **empty
database only for tests** (its tables are dropped), then:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE vshop_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

```powershell
cd api; $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='vshop_testing'; php artisan test
```

```powershell
Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE
```

Remove the two variables as shown so later commands use your normal database.

Run one area with `php artisan test --filter=SalesTest`.

| File | Covers |
|---|---|
| `AuthAndAccessTest` | Sign-in, password hashing, rate limiting, deactivation, role permissions, hidden costs, security headers |
| `InventoryTest` | Opening stock, validation, search escaping, weighted cost, negative stock prevention, adjustments, append-only ledger, expiry lots, alerts, integrity check |
| `SalesTest` | Totals, rollback, age verification, discounts, tax, payments, duplicate submission, voiding, visibility, filters |
| `PurchaseAndSupplierTest` | Suppliers, partial and complete deliveries, over-receiving, rollback |
| `ReportTest` | Report figures, groupings, valuation, PDF and Excel export, spreadsheet formula safety, dashboard |
| `ForecastTest` | Insufficient data, accuracy on steady demand, decline detection, restock quantity |
| `AdministrationTest` | Users, last administrator, role editing, settings, categories, image upload safety |
| `DemandForecasterTest` | Forecasting models and money arithmetic |

There are no automated browser tests. The frontend is checked by building it:

```powershell
cd web; npm run build
```

## Data integrity check

Run after a restore, an upgrade or heavy use:

```powershell
cd api; php artisan vshop:verify-stock
```

## Manual acceptance checklist

Use the sample data (see the README).

1. Sign in as each role and confirm the menu differs. Staff must not see purchase prices.
2. **Products:** add a product with opening stock and a picture; search, filter, sort; delete one with history and confirm it is archived.
3. **Inventory:** record stock in, stock out and an adjustment; try removing more than is available.
4. **Purchasing:** create an order, place it, receive part of it, then the rest.
5. **Sales:** sell two products; confirm a customer under the minimum age is blocked; take split payment; print the receipt; void the sale and check stock returns.
6. **Reports:** change grouping and dates; export PDF and Excel.
7. **Forecast:** recalculate; open a product; check that a new product says data is insufficient.
8. **Administration:** create a user, change a role permission, change settings, review the audit log.
