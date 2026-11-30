<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ForecastService;
use App\Services\InventoryService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Simulates months of trading through the same services the application uses,
 * so stock levels, the ledger, batches, purchases and sales all reconcile.
 *
 * The data is random but repeatable, and it is SAMPLE data only.
 */
class DemoHistorySeeder extends Seeder
{
    /** Sales volume by weekday, Monday = 1. */
    private const WEEKDAY = [1 => 0.8, 0.85, 0.9, 1.0, 1.3, 1.5, 0.75];

    /** Left to run short so the alert screens have something to show. */
    private const NO_REORDER = ['DEV-002', 'POD-004', 'COL-003', 'KIT-004'];

    /** Added to the catalog recently: not enough history to forecast. */
    private const NEW_PRODUCTS = ['OTH-002' => 12];

    private PurchaseService $purchases;

    private SaleService $sales;

    private InventoryService $inventory;

    public function run(
        PurchaseService $purchases,
        SaleService $sales,
        InventoryService $inventory,
        ForecastService $forecasts,
        AuditLogger $audit,
    ): void {
        if (DB::table('sales')->exists() || DB::table('inventory_movements')->exists()) {
            $this->command?->warn('Demo history skipped: the database already has transactions.');

            return;
        }

        $this->purchases = $purchases;
        $this->sales = $sales;
        $this->inventory = $inventory;
        mt_srand(20260101);

        $days = (int) config('vshop.seed.history_days');
        $realNow = Carbon::now();

        $this->command?->info("Generating {$days} days of sample trading history. This takes a minute or more.");

        try {
            $audit->withoutLogging(fn () => $this->simulate($realNow, $days));
        } finally {
            Carbon::setTestNow();
            mt_srand();
        }

        foreach (ForecastService::HORIZONS as $horizon) {
            $forecasts->generate($horizon);
        }

        $audit->log('system.demo_data', "Loaded {$days} days of sample trading history");
    }

    private function simulate(Carbon $realNow, int $days): void
    {
        $users = User::query()->with('role')->get()->keyBy(fn (User $u) => $u->role->slug);
        $manager = $users['manager'];
        $cashiers = [$users['staff'], $users['staff'], $manager, $users['administrator']];
        $profile = collect(CatalogSeeder::PRODUCTS)->keyBy(0);
        $start = $realNow->copy()->subDays($days)->startOfDay();

        Carbon::setTestNow($start->copy()->setTime(8, 0));
        $products = Product::query()->orderBy('id')->get();
        $opening = $products->reject(fn (Product $p) => isset(self::NEW_PRODUCTS[$p->sku]));
        $this->deliver($opening, $manager, fn (Product $p) => (int) ceil($profile[$p->sku][10] * 35) + $p->min_stock_level, $start);

        /** @var array<int, array{0:int, 1:Carbon}> $incoming purchase id => arrival date */
        $incoming = [];

        // One transaction per day: much faster than one per statement, without
        // the slowdown of a single transaction spanning months of updates.
        for ($offset = 0; $offset <= $days; $offset++) {
            DB::beginTransaction();
            $day = $start->copy()->addDays($offset);
            $isToday = $day->isSameDay($realNow);

            foreach (self::NEW_PRODUCTS as $sku => $age) {
                if ($offset === $days - $age) {
                    Carbon::setTestNow($day->copy()->setTime(8, 30));
                    $this->deliver($products->where('sku', $sku), $manager, fn () => 14, $day);
                }
            }

            foreach ($incoming as $id => [$purchaseId, $arrival]) {
                if ($arrival->lte($day)) {
                    Carbon::setTestNow($day->copy()->setTime(8, 45));
                    $this->receive(Purchase::with('items.product')->findOrFail($purchaseId), $manager, $day);
                    unset($incoming[$id]);
                }
            }

            $this->sellDay($day, $offset / max(1, $days), $products, $profile, $cashiers, $realNow, $isToday);

            if ($offset > 0 && $offset % 30 === 0) {
                $this->command?->line("  {$offset} of {$days} days done");
            }

            if ($offset % 4 === 0 && $offset < $days) {
                Carbon::setTestNow($this->notAfter($day->copy()->setTime(21, 0), $realNow));
                $pending = DB::table('purchase_items')
                    ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->whereIn('status', ['ordered', 'partial'])->pluck('product_id')->all();

                $low = Product::query()->orderBy('id')->get()
                    ->reject(fn (Product $p) => in_array($p->id, $pending, true)
                        || isset(self::NEW_PRODUCTS[$p->sku])
                        || (in_array($p->sku, self::NO_REORDER, true) && $offset > $days - 45)
                        || $p->quantity > (int) ceil($profile[$p->sku][10] * 14) + $p->min_stock_level);

                foreach ($low->groupBy('supplier_id') as $supplierId => $group) {
                    $purchase = $this->order($supplierId, $group, $manager, fn (Product $p) => (int) ceil($profile[$p->sku][10] * 32) + $p->min_stock_level, $day);
                    $lead = Supplier::query()->whereKey($supplierId)->value('lead_time_days');
                    $incoming[] = [$purchase->id, $day->copy()->addDays($lead + mt_rand(0, 2))];
                }
            }

            DB::commit();
        }

        DB::transaction(fn () => $this->createAlertExamples($realNow, $manager));
    }

    /** Leaves a few products out, low or close to expiry so every alert has an example. */
    private function createAlertExamples(Carbon $realNow, User $manager): void
    {
        Carbon::setTestNow($realNow);
        $counts = ['DEV-002' => 0, 'COL-003' => 0, 'KIT-004' => 2, 'DEV-004' => 3, 'COL-004' => 4];

        foreach (Product::query()->whereIn('sku', array_keys($counts))->get() as $product) {
            if ($product->quantity !== $counts[$product->sku]) {
                $this->inventory->adjust($product->id, $counts[$product->sku], [
                    'user_id' => $manager->id, 'reason' => 'count_correction', 'notes' => 'Sample stock count',
                ]);
            }
        }

        $this->inventory->receive(Product::query()->where('sku', 'POD-003')->value('id'), 6, [
            'user_id' => $manager->id,
            'type' => 'stock_in',
            'reason' => 'other',
            'notes' => 'Sample short-dated lot',
            'batch_code' => 'SHORT-DATE',
            'expiry_date' => $realNow->copy()->addDays(21)->toDateString(),
        ]);
    }

    private function sellDay(Carbon $day, float $progress, $products, $profile, array $cashiers, Carbon $realNow, bool $isToday): void
    {
        // Draw each product's demand for the day, then group units into receipts.
        $demand = [];

        foreach ($products as $product) {
            [$base, $trend] = [$profile[$product->sku][10], $profile[$product->sku][11]];

            // The trend applies over the last third of the history.
            $drift = $progress > 0.66 ? 1 + ($trend - 1) * (($progress - 0.66) / 0.34) : 1;
            $units = $this->poisson($base * $drift * self::WEEKDAY[$day->dayOfWeekIso]);

            for ($i = 0; $i < $units; $i++) {
                $demand[] = $product->id;
            }
        }

        shuffle($demand);
        $baskets = [];

        while ($demand) {
            $baskets[] = array_count_values(array_splice($demand, 0, mt_rand(1, 3)));
        }

        $times = array_map(fn () => $day->copy()->setTime(mt_rand(9, 20), mt_rand(0, 59), mt_rand(0, 59)), $baskets);

        if ($isToday) {
            $elapsed = max(1, (int) $day->copy()->startOfDay()->diffInSeconds($realNow) - 60);
            $times = array_map(fn () => $day->copy()->startOfDay()->addSeconds(mt_rand((int) ($elapsed * 0.4), $elapsed)), $baskets);
        }

        sort($times);

        foreach ($baskets as $i => $basket) {
            Carbon::setTestNow($times[$i]);
            $stock = Product::query()->whereIn('id', array_keys($basket))->pluck('quantity', 'id');
            $items = [];

            foreach ($basket as $productId => $quantity) {
                $quantity = min($quantity, (int) $stock[$productId]);

                if ($quantity > 0) {
                    $items[] = ['product_id' => $productId, 'quantity' => $quantity];
                }
            }

            if (! $items) {
                continue;
            }

            $cashier = $cashiers[array_rand($cashiers)];
            $discount = $cashier->role->slug !== 'staff' && mt_rand(1, 100) <= 12
                ? ['type' => 'percent', 'value' => [5, 10][mt_rand(0, 1)], 'reason' => 'Loyalty customer']
                : null;
            $total = $this->sales->quote($items, $discount, $cashier)['total'] / 100;
            $method = $this->pick(['cash' => 55, 'card' => 25, 'ewallet' => 17, 'bank_transfer' => 3]);

            $this->sales->create([
                'idempotency_key' => (string) Str::uuid(),
                'items' => $items,
                'discount' => $discount,
                'payments' => [[
                    'method' => $method,
                    // Cash customers often hand over a rounder figure.
                    'amount' => number_format($method === 'cash' ? ceil($total / 5) * 5 : $total, 2, '.', ''),
                    'reference' => $method === 'cash' ? null : 'REF'.mt_rand(100000, 999999),
                ]],
                'age_verification' => [
                    'date_of_birth' => $day->copy()->subYears(mt_rand(25, 55))->toDateString(),
                    'id_type' => config('vshop.id_types')[mt_rand(0, 2)],
                    'confirmed' => true,
                ],
            ], $cashier);
        }
    }

    private function order(int $supplierId, $products, User $user, callable $quantity, Carbon $day): Purchase
    {
        return $this->purchases->create([
            'supplier_id' => $supplierId,
            'order_date' => $day->toDateString(),
            'expected_date' => $day->copy()->addDays(Supplier::query()->whereKey($supplierId)->value('lead_time_days'))->toDateString(),
            'status' => 'ordered',
            'items' => $products->map(fn (Product $p) => [
                'product_id' => $p->id, 'quantity' => max(1, $quantity($p)), 'unit_cost' => number_format((float) $p->cost_price, 2, '.', ''),
            ])->values()->all(),
        ], $user);
    }

    private function deliver($products, User $user, callable $quantity, Carbon $day): void
    {
        foreach ($products->groupBy('supplier_id') as $supplierId => $group) {
            $purchase = $this->order($supplierId, $group, $user, $quantity, $day);
            $this->receive($purchase->load('items.product'), $user, $day);
        }
    }

    private function receive(Purchase $purchase, User $user, Carbon $day): void
    {
        $lines = $purchase->items->map(fn ($item) => [
            'purchase_item_id' => $item->id,
            'quantity' => $item->quantity_ordered - $item->quantity_received,
            'batch_code' => $item->product->tracks_expiry ? 'B'.$day->format('ymd') : null,
            // Slow sellers get a shorter shelf life so some lots near expiry.
            'expiry_date' => $item->product->tracks_expiry
                ? $day->copy()->addDays($item->product->sku === 'POD-004' ? 300 : mt_rand(360, 540))->toDateString()
                : null,
        ])->all();

        $this->purchases->receive($purchase, $lines, 'DR-'.mt_rand(10000, 99999), $user);
    }

    private function notAfter(Carbon $time, Carbon $limit): Carbon
    {
        return $time->gt($limit) ? $limit->copy() : $time;
    }

    private function poisson(float $mean): int
    {
        $limit = exp(-$mean);
        $k = 0;
        $p = 1.0;

        do {
            $k++;
            $p *= mt_rand(1, mt_getrandmax()) / mt_getrandmax();
        } while ($p > $limit);

        return $k - 1;
    }

    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }
}
