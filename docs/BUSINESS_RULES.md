# Business rules and calculations

## Stock

- All stock changes go through `InventoryService`, in a database transaction that locks
  the product row. A change that would make stock negative is rejected.
- Every change adds a row to the movement ledger with the balance before and after.
- Quantity cannot be typed into a product after it is created. Use stock in, stock out
  or an adjustment, so there is always a reason and a name attached.
- **Expiry tracking:** stock is held in lots. Sales consume the earliest expiry first
  and never use expired lots. Expired stock can be written off with stock out.
  Expired stock cannot be received.
- **Cost:** each receipt updates the product's weighted average cost.

## Sales

- Totals are calculated on the server in whole cents.
- `total = subtotal - discount + tax`, with tax applied after the discount.
- A discount needs the `sales.discount` permission, a reason, discounts enabled in
  Settings, and an amount within the role's limit. It is split across lines so that
  product reports add up exactly.
- Only cash can exceed the amount due (the excess is change).
- A sale is all or nothing: if one line cannot be fulfilled, nothing is saved.
- Voiding restores stock to the original lots and removes the sale from revenue.
  Voided sales stay visible in history.

## Age verification

- Applies when any item is marked **age restricted** (the default for the sample
  catalog; change it per product).
- The cashier records the ID type, enters the date of birth from the ID and confirms
  the physical check. The server computes the age and refuses the sale below the
  configured minimum.
- Only the outcome, ID type, minimum age and cashier are stored. **The date of birth
  and ID number are not stored.**
- Refusals are written to the audit log.
- The software cannot confirm that an ID is genuine or belongs to the customer; staff
  remain responsible for that check.

## Report definitions

| Term | Definition |
|---|---|
| Revenue | Subtotal minus discounts, tax excluded, completed sales only |
| Cost of goods sold | Average cost captured at the moment of each sale × quantity |
| Gross profit | Revenue − cost of goods sold |
| Inventory valuation | Current quantity × average cost (and × selling price for retail value) |

Valuation is always "as of now"; the date range does not apply to it.

## Sales forecasting

Implemented in `ForecastService` and `Forecasting/DemandForecaster`. Parameters are in
`api/config/vshop.php` under `forecasting`.

**Input.** Units sold per day per product, up to yesterday, at most 365 days. Days on
which a product was out of stock all day are treated as missing, not as zero demand.

**No guessing.** Fewer than 28 days of history or fewer than 8 days with sales gives
"insufficient data": no predicted figures are produced. Such a product is flagged for
restock only if it is at or below its minimum level, and is labelled accordingly.

**Models.** Moving average, weekday average, exponential smoothing, damped Holt trend
and (with enough history) damped Holt-Winters with a weekly season.

**Selection.** Each model is fitted without the last 1 to 4 weeks and scored on how well
it predicts them (mainly weekly totals). The best one is refitted on all history.

**Outputs.**

| Output | Calculation |
|---|---|
| Expected demand | Sum of daily forecasts over the horizon (7, 30 or 90 days) |
| Likely range | ±1.28 × daily error × √horizon (about 80% if errors are independent) |
| Estimated sales | Expected units × current selling price (store total is forecast from revenue) |
| Confidence | High: error ≤ 25% and ≥ 90 days of history. Low: error > 50%, no measurable error, or horizon longer than half the history. Otherwise medium |
| Trend | Last 28 days against the previous 28; ±20% or more counts as rising or declining |
| Safety stock | 1.65 × daily error × √(lead time + 14) |
| Reorder point | Forecast demand during lead time + safety stock |
| Suggested order | Demand over lead time + 14 days + safety stock (at least the minimum level) − sellable stock − open orders |

**Limits.** Forecasts do not know about promotions, price changes, new regulations or
supply problems. The reported error is measured on the same weeks used to choose the
model, so real errors are likely to be somewhat larger. Yearly seasonality is not
modelled; monthly figures are shown as observed until two years of data exist.
