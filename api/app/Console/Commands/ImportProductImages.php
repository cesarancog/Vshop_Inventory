<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\ProductImageService;
use Illuminate\Console\Command;

class ImportProductImages extends Command
{
    protected $signature = 'products:import-images {directory : Folder with images named after the product SKU, e.g. DEV-001.jpg}';

    protected $description = 'Attach a folder of product pictures to the catalog by SKU';

    public function handle(ProductImageService $images, AuditLogger $audit): int
    {
        $directory = rtrim($this->argument('directory'), '/\\');

        if (! is_dir($directory)) {
            $this->error("Folder not found: {$directory}");

            return self::FAILURE;
        }

        $imported = 0;

        foreach (new \FilesystemIterator($directory) as $file) {
            if (! $file->isFile() || ! in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $sku = pathinfo($file->getFilename(), PATHINFO_FILENAME);
            $product = Product::query()->where('sku', $sku)->first();

            if (! $product) {
                $this->warn("Skipped {$file->getFilename()}: no product with SKU {$sku}.");

                continue;
            }

            try {
                $images->store($product, $file->getPathname());
                $audit->log('product.image_updated', "Imported an image for {$product->sku}", $product);
                $this->line("Imported {$file->getFilename()} -> {$product->name}");
                $imported++;
            } catch (BusinessRuleException $e) {
                $this->warn("Skipped {$file->getFilename()}: {$e->getMessage()}");
            }
        }

        $this->info("{$imported} image(s) imported.");

        return self::SUCCESS;
    }
}
