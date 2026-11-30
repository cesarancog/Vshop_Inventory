<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Categories and brands. */
class CatalogController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Lists used to fill drop-downs. */
    public function options()
    {
        return response()->json([
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'age_restricted', 'is_active']),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'is_active', 'lead_time_days']),
        ]);
    }

    public function categories()
    {
        return response()->json(['data' => Category::query()->withCount('products')->orderBy('name')->get()]);
    }

    public function storeCategory(Request $request)
    {
        $data = $this->validateCategory($request);
        $category = Category::create($data + ['slug' => $this->slug($data['name'])]);
        $this->audit->log('category.created', "Created category {$category->name}", $category, new: $data);

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(Request $request, Category $category)
    {
        $data = $this->validateCategory($request, $category);
        $original = $category->getOriginal();
        $category->update($data + ['slug' => $this->slug($data['name'], $category->id)]);
        $this->audit->logChanges('category.updated', "Updated category {$category->name}", $category, $original);

        return response()->json(['data' => $category]);
    }

    public function destroyCategory(Category $category)
    {
        return $this->remove($category, 'category');
    }

    public function brands()
    {
        return response()->json(['data' => Brand::query()->withCount('products')->orderBy('name')->get()]);
    }

    public function storeBrand(Request $request)
    {
        $data = $this->validateBrand($request);
        $brand = Brand::create($data);
        $this->audit->log('brand.created', "Created brand {$brand->name}", $brand, new: $data);

        return response()->json(['data' => $brand], 201);
    }

    public function updateBrand(Request $request, Brand $brand)
    {
        $data = $this->validateBrand($request, $brand);
        $original = $brand->getOriginal();
        $brand->update($data);
        $this->audit->logChanges('brand.updated', "Updated brand {$brand->name}", $brand, $original);

        return response()->json(['data' => $brand]);
    }

    public function destroyBrand(Brand $brand)
    {
        return $this->remove($brand, 'brand');
    }

    private function remove(Model $model, string $kind)
    {
        if ($model->products()->exists()) {
            throw new BusinessRuleException("This {$kind} still has products. Reassign them or mark the {$kind} inactive.");
        }

        $this->audit->log("{$kind}.deleted", "Deleted {$kind} {$model->name}", $model);
        $model->delete();

        return response()->noContent();
    }

    private function validateCategory(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($category)],
            'description' => ['nullable', 'string', 'max:255'],
            'age_restricted' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function validateBrand(Request $request, ?Brand $brand = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('brands')->ignore($brand)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function slug(string $name, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;

        for ($i = 2; Category::query()->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
