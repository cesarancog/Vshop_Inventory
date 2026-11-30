<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Purchase;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{supplier_id:int, order_date:string, expected_date?:?string, notes?:?string, status?:string, items:array} $data */
    public function create(array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($data, $user) {
            $purchase = Purchase::create([
                'reference' => $this->sequences->next('PO', Carbon::parse($data['order_date'])),
                'supplier_id' => $data['supplier_id'],
                'status' => $data['status'] ?? 'draft',
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $this->syncItems($purchase, $data['items']);
            $this->audit->log('purchase.created', "Created purchase order {$purchase->reference}", $purchase, userId: $user->id);

            return $purchase;
        });
    }

    public function update(Purchase $purchase, array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $user) {
            $purchase = $this->lock($purchase->id);

            if ($purchase->status !== 'draft') {
                throw new BusinessRuleException('Only draft purchase orders can be edited.');
            }

            $purchase->update(collect($data)->only(['supplier_id', 'order_date', 'expected_date', 'notes', 'status'])->all());
            $this->syncItems($purchase, $data['items']);
            $this->audit->log('purchase.updated', "Updated purchase order {$purchase->reference}", $purchase, userId: $user->id);

            return $purchase;
        });
    }

    public function markOrdered(Purchase $purchase, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $user) {
            $purchase = $this->lock($purchase->id);

            if ($purchase->status !== 'draft') {
                throw new BusinessRuleException('Only draft purchase orders can be marked as ordered.');
            }

            $purchase->update(['status' => 'ordered']);
            $this->audit->log('purchase.ordered', "Sent purchase order {$purchase->reference}", $purchase, userId: $user->id);

            return $purchase;
        });
    }

    public function cancel(Purchase $purchase, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $user) {
            $purchase = $this->lock($purchase->id);

            if (! in_array($purchase->status, ['draft', 'ordered'], true)) {
                throw new BusinessRuleException('Orders with received goods, or already closed, cannot be cancelled.');
            }

            $purchase->update(['status' => 'cancelled']);
            $this->audit->log('purchase.cancelled', "Cancelled purchase order {$purchase->reference}", $purchase, userId: $user->id);

            return $purchase;
        });
    }

    /** Close a partially delivered order when the rest will never arrive. */
    public function closeShort(Purchase $purchase, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $user) {
            $purchase = $this->lock($purchase->id);

            if ($purchase->status !== 'partial') {
                throw new BusinessRuleException('Only partially received orders can be closed short.');
            }

            $purchase->update(['status' => 'received', 'received_at' => now()]);
            $this->audit->log('purchase.closed_short', "Closed {$purchase->reference} with undelivered items", $purchase, userId: $user->id);

            return $purchase;
        });
    }

    /**
     * Record a supplier delivery against an order.
     *
     * @param  array<int, array{purchase_item_id:int, quantity:int, batch_code?:?string, expiry_date?:?string}>  $lines
     */
    public function receive(Purchase $purchase, array $lines, ?string $deliveryNote, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $lines, $deliveryNote, $user) {
            $purchase = $this->lock($purchase->id);

            if (! in_array($purchase->status, Purchase::OPEN_STATUSES, true)) {
                throw new BusinessRuleException('Goods can only be received against ordered or partially received orders.');
            }

            $items = $purchase->items()->with('product')->get()->keyBy('id');
            $received = 0;

            // Lock products in a stable order to avoid deadlocks with sales.
            $lines = collect($lines)
                ->filter(fn ($line) => (int) $line['quantity'] > 0)
                ->sortBy(fn ($line) => $items->get($line['purchase_item_id'])?->product_id);

            foreach ($lines as $line) {
                $item = $items->get($line['purchase_item_id']);

                if (! $item) {
                    throw new BusinessRuleException('A delivery line does not belong to this order.', 'items');
                }

                $quantity = (int) $line['quantity'];
                $outstanding = $item->quantity_ordered - $item->quantity_received;

                if ($quantity > $outstanding) {
                    throw new BusinessRuleException(
                        "Cannot receive {$quantity} of {$item->product->name}: only {$outstanding} outstanding.",
                        'items',
                    );
                }

                $this->inventory->receive($item->product_id, $quantity, [
                    'user_id' => $user->id,
                    'type' => 'purchase_receipt',
                    'unit_cost' => $item->unit_cost,
                    'batch_code' => $line['batch_code'] ?? null,
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'notes' => $deliveryNote,
                    'reference_type' => 'Purchase',
                    'reference_id' => $purchase->id,
                ]);

                $item->increment('quantity_received', $quantity);
                $received += $quantity;
            }

            if ($received === 0) {
                throw new BusinessRuleException('Enter the quantity delivered for at least one line.', 'items');
            }

            $complete = ! $purchase->items()->whereColumn('quantity_received', '<', 'quantity_ordered')->exists();

            $purchase->update([
                'status' => $complete ? 'received' : 'partial',
                'received_at' => $complete ? now() : null,
            ]);

            $this->audit->log('purchase.received', "Received {$received} unit(s) for {$purchase->reference}", $purchase, userId: $user->id);

            return $purchase;
        }, 3);
    }

    private function lock(int $id): Purchase
    {
        return Purchase::query()->lockForUpdate()->findOrFail($id);
    }

    private function syncItems(Purchase $purchase, array $items): void
    {
        $purchase->items()->delete();
        $total = 0;

        foreach ($items as $item) {
            $purchase->items()->create([
                'product_id' => $item['product_id'],
                'quantity_ordered' => $item['quantity'],
                'unit_cost' => $item['unit_cost'],
            ]);
            $total += (int) $item['quantity'] * Money::cents($item['unit_cost']);
        }

        $purchase->update(['total' => Money::decimal($total)]);
    }
}
