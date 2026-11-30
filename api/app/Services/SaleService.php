<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SequenceService $sequences,
        private readonly StoreSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Price a cart from database values. Client supplied prices are never used.
     *
     * @param  array<int, array{product_id:int, quantity:int}>  $items
     * @param  array{type:string, value:float, reason?:?string}|null  $discount
     */
    public function quote(array $items, ?array $discount, User $user, bool $lock = false): array
    {
        $quantities = collect($items)
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'))
            ->sortKeys();

        $products = Product::query()
            ->whereIn('id', $quantities->keys())
            ->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('id');

        $lines = [];
        $subtotal = 0;
        $ageRestricted = false;

        foreach ($quantities as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product || $product->status !== 'active') {
                throw new BusinessRuleException(($product?->name ?? 'A product in the cart').' is not available for sale.', 'items');
            }

            if ($quantity < 1) {
                throw new BusinessRuleException('Quantities must be at least 1.', 'items');
            }

            $price = Money::cents($product->selling_price);

            if ($price <= 0) {
                throw new BusinessRuleException("{$product->name} has no selling price.", 'items');
            }

            $lineSubtotal = $price * $quantity;
            $subtotal += $lineSubtotal;
            $ageRestricted = $ageRestricted || $product->age_restricted;
            $lines[] = ['product' => $product, 'quantity' => $quantity, 'unit_price' => $price, 'subtotal' => $lineSubtotal];
        }

        $discountCents = $this->discountCents($discount, $subtotal, $user);
        $lines = $this->allocateDiscount($lines, $discountCents, $subtotal);
        $taxRate = (float) $this->settings->get('tax_rate');
        $tax = Money::percentOf($subtotal - $discountCents, $taxRate);

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount' => $discountCents,
            'tax_rate' => $taxRate,
            'tax' => $tax,
            'total' => $subtotal - $discountCents + $tax,
            'age_restricted' => $ageRestricted,
        ];
    }

    /**
     * Complete a sale: verify age, price the cart, take payment and deduct stock,
     * all or nothing.
     */
    public function create(array $data, User $user): Sale
    {
        if ($existing = $this->findByKey($data['idempotency_key'] ?? null, $user)) {
            return $existing;
        }

        // Done before the transaction so that a refusal stays in the audit log.
        $age = $this->verifyAge($data, $user);

        try {
            return DB::transaction(function () use ($data, $user, $age) {
                $quote = $this->quote($data['items'], $data['discount'] ?? null, $user, lock: true);

                if ($quote['age_restricted'] && $age === null) {
                    throw new BusinessRuleException('Age verification is required for this sale.', 'age_verification');
                }

                $payments = $this->settlePayments($data['payments'], $quote['total']);
                $soldAt = now();

                $sale = Sale::create([
                    'transaction_number' => $this->sequences->next('SAL', $soldAt),
                    'idempotency_key' => $data['idempotency_key'] ?? null,
                    'user_id' => $user->id,
                    'status' => 'completed',
                    'sold_at' => $soldAt,
                    'subtotal' => Money::decimal($quote['subtotal']),
                    'discount_type' => $quote['discount'] > 0 ? $data['discount']['type'] : null,
                    'discount_value' => $quote['discount'] > 0 ? $data['discount']['value'] : 0,
                    'discount_amount' => Money::decimal($quote['discount']),
                    'discount_reason' => $quote['discount'] > 0 ? $data['discount']['reason'] : null,
                    'tax_rate' => $quote['tax_rate'],
                    'tax_amount' => Money::decimal($quote['tax']),
                    'total' => Money::decimal($quote['total']),
                    'age_check_status' => $quote['age_restricted'] ? 'verified' : 'not_required',
                    'age_check_id_type' => $quote['age_restricted'] ? $age['id_type'] : null,
                    'min_age_applied' => $quote['age_restricted'] ? $age['min_age'] : null,
                    'notes' => $data['notes'] ?? null,
                ]);

                $costTotal = 0;

                foreach ($quote['lines'] as $line) {
                    $product = $line['product'];
                    $unitCost = Money::cents($product->cost_price);
                    $lineCost = $unitCost * $line['quantity'];
                    $costTotal += $lineCost;

                    $sale->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'quantity' => $line['quantity'],
                        'unit_price' => Money::decimal($line['unit_price']),
                        'unit_cost' => Money::decimal($unitCost),
                        'line_subtotal' => Money::decimal($line['subtotal']),
                        'discount_amount' => Money::decimal($line['discount']),
                        'net_total' => Money::decimal($line['subtotal'] - $line['discount']),
                        'cost_total' => Money::decimal($lineCost),
                    ]);

                    $this->inventory->issue($product->id, $line['quantity'], [
                        'user_id' => $user->id,
                        'type' => 'sale',
                        'unit_cost' => Money::decimal($unitCost),
                        'reference_type' => 'Sale',
                        'reference_id' => $sale->id,
                    ]);
                }

                foreach ($payments as $payment) {
                    $sale->payments()->create($payment);
                }

                $sale->update(['cost_total' => Money::decimal($costTotal)]);

                $this->audit->log(
                    'sale.created',
                    "Sale {$sale->transaction_number} for {$sale->total}",
                    $sale,
                    new: ['total' => $sale->total, 'discount' => $sale->discount_amount, 'age_check' => $sale->age_check_status],
                    userId: $user->id,
                );

                return $sale;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Two submissions of the same cart raced; return the one that won.
            return $this->findByKey($data['idempotency_key'] ?? null, $user) ?? throw $e;
        }
    }

    /** Cancel a completed sale and put its stock back where it came from. */
    public function void(Sale $sale, string $reason, User $user): Sale
    {
        return DB::transaction(function () use ($sale, $reason, $user) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($sale->status === 'voided') {
                throw new BusinessRuleException('This sale has already been voided.');
            }

            $movements = InventoryMovement::query()
                ->where('reference_type', 'Sale')
                ->where('reference_id', $sale->id)
                ->where('type', 'sale')
                ->orderBy('product_id')
                ->get();

            foreach ($movements as $movement) {
                $this->inventory->receive($movement->product_id, abs($movement->quantity), [
                    'user_id' => $user->id,
                    'type' => 'sale_void',
                    'unit_cost' => $movement->unit_cost,
                    'stock_batch_id' => $movement->stock_batch_id,
                    'notes' => $reason,
                    'reference_type' => 'Sale',
                    'reference_id' => $sale->id,
                ]);
            }

            $sale->update(['status' => 'voided', 'voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);
            $this->audit->log('sale.voided', "Voided sale {$sale->transaction_number}: {$reason}", $sale, userId: $user->id);

            return $sale;
        }, 3);
    }

    private function findByKey(?string $key, User $user): ?Sale
    {
        return $key ? Sale::query()->where('idempotency_key', $key)->where('user_id', $user->id)->first() : null;
    }

    /** @return array{id_type:string, min_age:int}|null */
    private function verifyAge(array $data, User $user): ?array
    {
        $restricted = Product::query()
            ->whereIn('id', collect($data['items'])->pluck('product_id'))
            ->where('age_restricted', true)
            ->exists();

        if (! $restricted) {
            return null;
        }

        $check = $data['age_verification'] ?? null;

        if (empty($check['date_of_birth']) || empty($check['id_type']) || empty($check['confirmed'])) {
            throw new BusinessRuleException(
                'This cart contains age-restricted products. Check a government ID and record the verification.',
                'age_verification',
            );
        }

        $minimum = (int) $this->settings->get('minimum_age');
        $age = (int) Carbon::parse($check['date_of_birth'])->startOfDay()->diffInYears(now()->startOfDay());

        if ($age < $minimum) {
            $this->audit->log('sale.age_refused', "Sale refused: customer below the minimum age of {$minimum}", userId: $user->id);

            throw new BusinessRuleException("Sale refused. The customer must be at least {$minimum} years old.", 'age_verification');
        }

        return ['id_type' => $check['id_type'], 'min_age' => $minimum];
    }

    private function discountCents(?array $discount, int $subtotal, User $user): int
    {
        if (! $discount || (float) ($discount['value'] ?? 0) <= 0) {
            return 0;
        }

        if (! $this->settings->get('discounts_enabled')) {
            throw new BusinessRuleException('Discounts are disabled for this store.', 'discount');
        }

        if (! $user->hasPermission('sales.discount')) {
            throw new BusinessRuleException('You are not authorized to apply discounts.', 'discount', 403);
        }

        if (blank($discount['reason'] ?? null)) {
            throw new BusinessRuleException('A reason is required for every discount.', 'discount');
        }

        $amount = $discount['type'] === 'percent'
            ? Money::percentOf($subtotal, (float) $discount['value'])
            : Money::cents($discount['value']);

        $limit = $user->isAdmin() ? 100.0 : (float) $user->role->max_discount_percent;

        if ($amount > $subtotal || $amount > Money::percentOf($subtotal, $limit)) {
            throw new BusinessRuleException(
                'The discount exceeds your limit of '.rtrim(rtrim(number_format($limit, 2), '0'), '.').'% of the subtotal.',
                'discount',
            );
        }

        return $amount;
    }

    /** Spread the order discount over lines so product reports reconcile to the cent. */
    private function allocateDiscount(array $lines, int $discount, int $subtotal): array
    {
        $cumulativeSubtotal = 0;
        $allocated = 0;

        foreach ($lines as &$line) {
            $cumulativeSubtotal += $line['subtotal'];
            $target = $subtotal > 0 ? (int) round($discount * $cumulativeSubtotal / $subtotal) : 0;
            $line['discount'] = $target - $allocated;
            $allocated = $target;
        }

        return $lines;
    }

    /**
     * Validate tendered payments against the total. Change is only given from cash.
     *
     * @return array<int, array<string, mixed>>
     */
    private function settlePayments(array $payments, int $total): array
    {
        $tendered = 0;
        $cash = 0;

        foreach ($payments as $payment) {
            $amount = Money::cents($payment['amount']);
            $tendered += $amount;
            $cash += $payment['method'] === 'cash' ? $amount : 0;
        }

        if ($tendered < $total) {
            throw new BusinessRuleException('Payment is short by '.Money::decimal($total - $tendered).'.', 'payments');
        }

        $change = $tendered - $total;

        if ($change > $cash) {
            throw new BusinessRuleException('Non-cash payments cannot exceed the amount due.', 'payments');
        }

        $rows = [];

        foreach ($payments as $payment) {
            $given = Money::cents($payment['amount']);
            $back = $payment['method'] === 'cash' ? min($change, $given) : 0;
            $change -= $back;

            $rows[] = [
                'method' => $payment['method'],
                'tendered' => Money::decimal($given),
                'change_given' => Money::decimal($back),
                'amount' => Money::decimal($given - $back),
                'reference' => $payment['reference'] ?? null,
            ];
        }

        return $rows;
    }
}
