<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Sample catalog. All brands and suppliers are fictional. */
class CatalogSeeder extends Seeder
{
    /**
     * [sku, name, category, brand, supplier index, cost, price, minimum, tracks expiry, description, demand per day, demand trend]
     * "demand" and "trend" only drive the generated demo sales history.
     */
    public const PRODUCTS = [
        ['DEV-001', 'Nimbus Core 80W Mod', 'Vape Devices', 'Nimbus', 0, 28.00, 49.90, 5, false, 'Single 18650 box mod with temperature control.', 0.45, 1.0],
        ['DEV-002', 'VoltCraft Titan 200W', 'Vape Devices', 'VoltCraft', 1, 41.50, 74.00, 4, false, 'Dual-battery device with colour display.', 0.25, 0.4],
        ['DEV-003', 'AeroPod Slim Battery', 'Vape Devices', 'AeroPod', 0, 12.00, 22.50, 6, false, 'Slim rechargeable pod battery, 650 mAh.', 0.90, 1.7],
        ['DEV-004', 'Halcyon Stick 1500', 'Vape Devices', 'Halcyon', 2, 14.75, 27.00, 6, false, 'Pen-style device with USB-C charging.', 0.35, 0.9],
        ['KIT-001', 'Nimbus Starter Kit', 'Vape Kits', 'Nimbus', 0, 24.00, 44.90, 5, false, 'Device, tank, two coils and cable.', 0.70, 1.1],
        ['KIT-002', 'VoltCraft Pro Kit', 'Vape Kits', 'VoltCraft', 1, 52.00, 94.00, 3, false, '200 W mod with sub-ohm tank.', 0.20, 1.0],
        ['KIT-003', 'AeroPod Pocket Kit', 'Vape Kits', 'AeroPod', 0, 15.00, 29.90, 8, false, 'Compact refillable pod system.', 1.30, 1.4],
        ['KIT-004', 'Halcyon Traveller Kit', 'Vape Kits', 'Halcyon', 2, 29.00, 52.00, 4, false, 'Device kit with hard carrying case.', 0.15, 0.7],
        ['POD-001', 'AeroPod Refillable Pods 0.8 ohm (4 pack)', 'Pods and Cartridges', 'AeroPod', 0, 4.20, 9.90, 25, true, 'Replacement refillable pods.', 3.40, 1.25],
        ['POD-002', 'AeroPod Refillable Pods 1.2 ohm (4 pack)', 'Pods and Cartridges', 'AeroPod', 0, 4.20, 9.90, 20, true, 'Higher resistance refillable pods.', 2.10, 1.0],
        ['POD-003', 'Nimbus Cartridge 2 ml (3 pack)', 'Pods and Cartridges', 'Nimbus', 0, 3.60, 8.50, 15, true, 'Cartridges for the Nimbus starter series.', 1.40, 0.85],
        ['POD-004', 'Halcyon Empty Pod 3 ml (2 pack)', 'Pods and Cartridges', 'Halcyon', 2, 2.40, 6.00, 12, true, 'Side-fill empty pods.', 0.60, 0.45],
        ['COL-001', 'Nimbus Mesh Coil 0.3 ohm (5 pack)', 'Replacement Coils', 'Nimbus', 0, 5.10, 12.50, 20, false, 'Mesh coils for sub-ohm tanks.', 2.20, 1.1],
        ['COL-002', 'Nimbus Coil 0.6 ohm (5 pack)', 'Replacement Coils', 'Nimbus', 0, 4.80, 11.90, 15, false, 'Everyday replacement coils.', 1.50, 1.0],
        ['COL-003', 'VoltCraft TF Coil 0.15 ohm (3 pack)', 'Replacement Coils', 'VoltCraft', 1, 4.40, 10.90, 12, false, 'High-wattage coils for Titan tanks.', 0.80, 0.55],
        ['COL-004', 'Halcyon Ceramic Coil 1.0 ohm (5 pack)', 'Replacement Coils', 'Halcyon', 2, 5.60, 13.00, 10, false, 'Ceramic coils.', 0.40, 1.0],
        ['ACC-001', '18650 Battery 3000 mAh', 'Accessories', 'VoltCraft', 1, 4.90, 10.50, 20, false, 'Protected flat-top cell.', 1.60, 1.0],
        ['ACC-002', 'Dual Bay Battery Charger', 'Accessories', 'VoltCraft', 1, 8.20, 17.90, 6, false, 'USB-C two-slot charger.', 0.35, 1.0],
        ['ACC-003', 'USB-C Charging Cable', 'Accessories', 'Halcyon', 2, 0.90, 3.50, 25, false, 'Braided 1 m cable.', 1.20, 1.0],
        ['ACC-004', 'Silicone Device Sleeve', 'Accessories', 'Halcyon', 2, 1.10, 4.50, 15, false, 'Protective sleeve, assorted colours.', 0.55, 0.8],
        ['ACC-005', 'Organic Cotton Pack', 'Accessories', 'Nimbus', 0, 1.30, 4.20, 12, false, 'Pre-cut cotton strips.', 0.45, 1.2],
        ['ACC-006', 'Replacement Glass Tube 5 ml', 'Accessories', 'Nimbus', 0, 1.00, 3.90, 10, false, 'Spare tank glass.', 0.30, 1.0],
        ['OTH-001', 'Zip Carry Case', 'Other', 'Halcyon', 2, 4.00, 11.00, 5, false, 'Padded case for a device and accessories.', 0.25, 1.0],
        ['OTH-002', 'Coil Building Tool Set', 'Other', 'VoltCraft', 1, 9.50, 21.00, 4, false, 'Pliers, screwdriver, coil jig and scissors.', 0.10, 1.0],
    ];

    public const SUPPLIERS = [
        ['Pacific Vapor Distribution', 'Rina Flores', 'orders@pacificvapor.example', '+1 555 0101', '18 Harbor Road, Bay District', 5],
        ['Summit Electronics Wholesale', 'Daniel Kim', 'sales@summitwholesale.example', '+1 555 0145', '402 Summit Avenue', 10],
        ['Halcyon Direct Supply', 'Priya Nair', 'trade@halcyondirect.example', '+1 555 0188', '7 Meridian Park', 7],
    ];

    public function run(): void
    {
        $categories = [
            'Vape Devices' => true,
            'Vape Kits' => true,
            'Pods and Cartridges' => true,
            'Replacement Coils' => true,
            'Accessories' => true,
            'Other' => true,
        ];

        foreach ($categories as $name => $restricted) {
            Category::updateOrCreate(['name' => $name], ['slug' => Str::slug($name), 'age_restricted' => $restricted]);
        }

        $suppliers = [];

        foreach (self::SUPPLIERS as [$name, $contact, $email, $phone, $address, $lead]) {
            $suppliers[] = Supplier::updateOrCreate(['name' => $name], [
                'contact_person' => $contact, 'email' => $email, 'phone' => $phone, 'address' => $address, 'lead_time_days' => $lead,
            ]);
        }

        foreach (self::PRODUCTS as [$sku, $name, $category, $brand, $supplier, $cost, $price, $minimum, $expiry, $description]) {
            Product::firstOrCreate(['sku' => $sku], [
                'name' => $name,
                'description' => $description,
                'category_id' => Category::query()->where('name', $category)->value('id'),
                'brand_id' => Brand::firstOrCreate(['name' => $brand])->id,
                'supplier_id' => $suppliers[$supplier]->id,
                'cost_price' => $cost,
                'selling_price' => $price,
                'min_stock_level' => $minimum,
                'tracks_expiry' => $expiry,
                // Shops that may sell cables or cases to anyone can change this per product.
                'age_restricted' => true,
            ]);
        }
    }
}
