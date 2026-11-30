<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

/** Integrity check: stock on hand must equal the ledger (and the batches). */
class VerifyStock extends Command
{
    protected $signature = 'vshop:verify-stock';

    protected $description = 'Check that product quantities match the movement ledger and batch totals';

    public function handle(): int
    {
        $problems = [];

        Product::query()
            ->withSum('movements as ledger', 'quantity')
            ->withSum('batches as batched', 'quantity')
            ->orderBy('id')
            ->each(function (Product $product) use (&$problems) {
                if ((int) $product->ledger !== $product->quantity) {
                    $problems[] = [$product->sku, $product->quantity, (int) $product->ledger, 'ledger'];
                }

                if ($product->tracks_expiry && (int) $product->batched !== $product->quantity) {
                    $problems[] = [$product->sku, $product->quantity, (int) $product->batched, 'batches'];
                }
            });

        if ($problems) {
            $this->table(['SKU', 'On hand', 'Expected', 'Mismatch with'], $problems);

            return self::FAILURE;
        }

        $this->info('Stock is consistent for '.Product::query()->count().' products.');

        return self::SUCCESS;
    }
}
