<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/** Required reference data. Safe to run again after upgrades. */
class RolePermissionSeeder extends Seeder
{
    /** slug => [label, group] */
    public const PERMISSIONS = [
        'dashboard.view' => ['View dashboard', 'Dashboard'],
        'products.view' => ['View products', 'Products'],
        'products.manage' => ['Add and edit products', 'Products'],
        'products.delete' => ['Delete or archive products', 'Products'],
        'catalog.manage' => ['Manage categories and brands', 'Products'],
        'costs.view' => ['View purchase costs and profit', 'Products'],
        'inventory.view' => ['View inventory and history', 'Inventory'],
        'inventory.stock_in' => ['Record stock in', 'Inventory'],
        'inventory.stock_out' => ['Record stock out', 'Inventory'],
        'inventory.adjust' => ['Adjust stock counts', 'Inventory'],
        'suppliers.view' => ['View suppliers', 'Suppliers'],
        'suppliers.manage' => ['Manage suppliers', 'Suppliers'],
        'purchases.view' => ['View purchase orders', 'Purchasing'],
        'purchases.manage' => ['Create and manage purchase orders', 'Purchasing'],
        'purchases.receive' => ['Receive deliveries', 'Purchasing'],
        'sales.create' => ['Process sales', 'Sales'],
        'sales.view' => ['View all transactions', 'Sales'],
        'sales.discount' => ['Apply discounts', 'Sales'],
        'sales.void' => ['Void sales', 'Sales'],
        'reports.view' => ['View reports', 'Reports'],
        'reports.export' => ['Export reports', 'Reports'],
        'analytics.view' => ['View forecasts', 'Analytics'],
        'analytics.generate' => ['Recalculate forecasts', 'Analytics'],
        'users.manage' => ['Manage users and roles', 'Administration'],
        'audit.view' => ['View audit logs', 'Administration'],
        'settings.manage' => ['Change store settings', 'Administration'],
    ];

    private const ADMIN_ONLY = ['users.manage', 'audit.view', 'settings.manage'];

    private const STAFF = [
        'dashboard.view', 'products.view', 'inventory.view', 'inventory.stock_in', 'suppliers.view',
        'purchases.view', 'purchases.receive', 'sales.create',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $slug => [$name, $group]) {
            Permission::updateOrCreate(['slug' => $slug], ['name' => $name, 'group' => $group]);
        }

        $roles = [
            Role::ADMIN => ['Administrator', 'Full access, including users and settings', 100, array_keys(self::PERMISSIONS)],
            Role::MANAGER => ['Manager', 'Runs the shop: catalog, stock, purchasing, sales and reports', 20,
                array_values(array_diff(array_keys(self::PERMISSIONS), self::ADMIN_ONLY))],
            Role::STAFF => ['Staff', 'Sells and receives stock', 0, self::STAFF],
        ];

        foreach ($roles as $slug => [$name, $description, $maxDiscount, $permissions]) {
            $role = Role::query()->where('slug', $slug)->first();

            if (! $role) {
                $role = Role::create(['slug' => $slug, 'name' => $name, 'description' => $description, 'max_discount_percent' => $maxDiscount]);
                $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
            } elseif ($slug === Role::ADMIN) {
                // Keep customised manager and staff permissions; admin always gets all.
                $role->permissions()->sync(Permission::query()->pluck('id'));
            }
        }
    }
}
