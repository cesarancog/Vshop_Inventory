<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The only code path that changes stock.
 *
 * Every method runs in a database transaction, locks the product row
 * (SELECT ... FOR UPDATE), refuses to go below zero and appends one or more
 * rows to the inventory_movements ledger.
 */
class InventoryService
{
    private const ATTEMPTS = 3;

    public function __construct(private readonly AuditLogger $audit, private readonly SequenceService $sequences) {}

    /**
     * Add stock.
     *
     * @param  array{user_id:int, type:string, unit_cost?:string|float|null, batch_code?:?string, expiry_date?:?string,
     *               stock_batch_id?:?int, reason?:?string, notes?:?string, reference_type?:?string, reference_id?:?int,
     *               allow_expired?:bool}  $context
     */
    public function receive(int $productId, int $quantity, array $context): InventoryMovement
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($productId, $quantity, $context) {
            $product = $this->lock($productId);
            $unitCost = $context['unit_cost'] ?? $product->cost_price;
            $batch = null;

            if (! empty($context['stock_batch_id'])) {
                // Returning stock to the lot it came from (sale void).
                $batch = $this->lockBatch($product, (int) $context['stock_batch_id']);
            } elseif ($product->tracks_expiry) {
                $batch = $this->findOrCreateBatch($product, $context);
            }

            $this->applyAverageCost($product, $quantity, $unitCost);

            if ($batch) {
                $batch->quantity += $quantity;
                $batch->save();
            }

            return $this->record($product, $quantity, $batch, ['unit_cost' => $unitCost] + $context);
        }, self::ATTEMPTS);
    }

    /**
     * Remove stock. Expiry-tracked products are consumed first-expired-first-out,
     * which can produce one ledger row per batch touched.
     *
     * @return array<int, InventoryMovement>
     */
    public function issue(int $productId, int $quantity, array $context): array
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($productId, $quantity, $context) {
            $product = $this->lock($productId);
            $allowExpired = $context['allow_expired'] ?? false;

            if ($quantity > $product->quantity) {
                throw new BusinessRuleException(
                    "Insufficient stock for {$product->name}: {$product->quantity} available, {$quantity} requested.",
                    'quantity',
                );
            }

            if (! $product->tracks_expiry) {
                return [$this->record($product, -$quantity, null, $context)];
            }

            $batches = StockBatch::query()
                ->where('product_id', $product->id)
                ->where('quantity', '>', 0)
                ->when($context['stock_batch_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->when(! $allowExpired, fn ($q) => $q->whereDate('expiry_date', '>=', now()->toDateString()))
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = (int) $batches->sum('quantity');

            if ($quantity > $available) {
                $why = $allowExpired ? 'in the selected batch' : 'that has not expired';

                throw new BusinessRuleException(
                    "Insufficient stock for {$product->name}: only {$available} unit(s) {$why}.",
                    'quantity',
                );
            }

            $movements = [];
            $remaining = $quantity;

            foreach ($batches as $batch) {
                if ($remaining === 0) {
                    break;
                }

                $take = min($remaining, $batch->quantity);
                $batch->quantity -= $take;
                $batch->save();
                $movements[] = $this->record($product, -$take, $batch, $context);
                $remaining -= $take;
            }

            return $movements;
        }, self::ATTEMPTS);
    }

    /**
     * Set the stock of a product (or of one batch) to a counted figure.
     *
     * @param  array{user_id:int, reason:string, notes?:?string, stock_batch_id?:?int, batch_code?:?string, expiry_date?:?string}  $context
     */
    public function adjust(int $productId, int $countedQuantity, array $context): StockAdjustment
    {
        if ($countedQuantity < 0) {
            throw new BusinessRuleException('Stock cannot be negative.', 'quantity');
        }

        return DB::transaction(function () use ($productId, $countedQuantity, $context) {
            $product = $this->lock($productId);
            $batch = null;

            if ($product->tracks_expiry) {
                if (! empty($context['stock_batch_id'])) {
                    $batch = $this->lockBatch($product, (int) $context['stock_batch_id']);
                } elseif (! empty($context['expiry_date'])) {
                    $batch = $this->findOrCreateBatch($product, $context);
                } else {
                    throw new BusinessRuleException('Select the batch you counted, or enter the expiry date of a new batch.', 'stock_batch_id');
                }
            }

            $current = $batch ? $batch->quantity : $product->quantity;
            $difference = $countedQuantity - $current;

            if ($difference === 0) {
                throw new BusinessRuleException('The counted quantity matches the recorded stock; nothing to adjust.', 'quantity');
            }

            if ($batch) {
                $batch->quantity = $countedQuantity;
                $batch->save();
            }

            $before = $product->quantity;

            $adjustment = StockAdjustment::create([
                'reference' => $this->sequences->next('ADJ', now()),
                'product_id' => $product->id,
                'stock_batch_id' => $batch?->id,
                'user_id' => $context['user_id'],
                'quantity_before' => $before,
                'quantity_after' => $before + $difference,
                'difference' => $difference,
                'reason' => $context['reason'],
                'notes' => $context['notes'] ?? null,
            ]);

            $this->record($product, $difference, $batch, [
                'user_id' => $context['user_id'],
                'type' => 'adjustment',
                'reason' => $context['reason'],
                'notes' => $context['notes'] ?? null,
                'reference_type' => 'StockAdjustment',
                'reference_id' => $adjustment->id,
            ]);

            $this->audit->log(
                'stock.adjusted',
                "Adjusted {$product->sku} from {$before} to {$adjustment->quantity_after} ({$context['reason']})",
                $adjustment,
                ['quantity' => $before],
                ['quantity' => $adjustment->quantity_after],
                $context['user_id'],
            );

            return $adjustment;
        }, self::ATTEMPTS);
    }

    private function lock(int $productId): Product
    {
        return Product::query()->lockForUpdate()->findOrFail($productId);
    }

    private function lockBatch(Product $product, int $batchId): StockBatch
    {
        $batch = StockBatch::query()->where('product_id', $product->id)->lockForUpdate()->find($batchId);

        if (! $batch) {
            throw new BusinessRuleException('That batch does not belong to this product.', 'stock_batch_id');
        }

        return $batch;
    }

    private function findOrCreateBatch(Product $product, array $context): StockBatch
    {
        $expiry = $context['expiry_date'] ?? null;

        if (! $expiry) {
            throw new BusinessRuleException("{$product->name} tracks expiry: an expiry date is required.", 'expiry_date');
        }

        $expiry = \Illuminate\Support\Carbon::parse($expiry)->toDateString();

        if ($expiry < now()->toDateString() && ($context['type'] ?? '') !== 'opening') {
            throw new BusinessRuleException('Expired stock cannot be added to inventory.', 'expiry_date');
        }

        $code = trim((string) ($context['batch_code'] ?? '')) ?: 'LOT-'.str_replace('-', '', $expiry);

        $batch = StockBatch::query()
            ->where('product_id', $product->id)
            ->where('batch_code', $code)
            ->whereDate('expiry_date', $expiry)
            ->lockForUpdate()
            ->first();

        return $batch ?? StockBatch::create([
            'product_id' => $product->id, 'batch_code' => $code, 'expiry_date' => $expiry, 'quantity' => 0,
        ]);
    }

    /** Weighted average cost keeps valuation and cost of goods sold consistent. */
    private function applyAverageCost(Product $product, int $incoming, string|float $unitCost): void
    {
        $onHand = $product->quantity;
        $total = $onHand * Money::cents($product->cost_price) + $incoming * Money::cents($unitCost);
        $product->cost_price = Money::decimal((int) round($total / ($onHand + $incoming)));
    }

    private function record(Product $product, int $delta, ?StockBatch $batch, array $context): InventoryMovement
    {
        $before = $product->quantity;
        $after = $before + $delta;

        if ($after < 0) {
            throw new BusinessRuleException("Stock for {$product->name} cannot go below zero.", 'quantity');
        }

        $product->quantity = $after;
        $product->save();

        return InventoryMovement::create([
            'product_id' => $product->id,
            'stock_batch_id' => $batch?->id,
            'user_id' => $context['user_id'],
            'type' => $context['type'],
            'quantity' => $delta,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'unit_cost' => $context['unit_cost'] ?? $product->cost_price,
            'reason' => $context['reason'] ?? null,
            'notes' => $context['notes'] ?? null,
            'reference_type' => $context['reference_type'] ?? null,
            'reference_id' => $context['reference_id'] ?? null,
            'occurred_at' => now(),
        ]);
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('Quantity must be greater than zero.', 'quantity');
        }
    }
}
