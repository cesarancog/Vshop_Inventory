<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\DashboardService;
use App\Services\StoreSettings;
use Illuminate\Http\Request;

/** Dashboard, store settings and the audit trail. */
class SystemController extends Controller
{
    public function dashboard(Request $request, DashboardService $dashboard)
    {
        return response()->json($dashboard->build($request->user()));
    }

    public function auditLogs(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $page = AuditLog::query()->with('user:id,name')
            ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['description']))
            // "sale" matches every sale.* action.
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->whereRaw("action LIKE ? ESCAPE '!'", [ltrim($this->like($action), '%')]))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate($this->perPage($request, 25));

        return response()->json($page);
    }

    public function settings(StoreSettings $settings)
    {
        return response()->json(['data' => $settings->all()]);
    }

    public function updateSettings(Request $request, StoreSettings $settings, AuditLogger $audit)
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'store_address' => ['nullable', 'string', 'max:255'],
            'store_phone' => ['nullable', 'string', 'max:40'],
            'currency_code' => ['required', 'string', 'size:3', 'alpha:ascii', 'uppercase'],
            'minimum_age' => ['required', 'integer', 'min:18', 'max:99'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'discounts_enabled' => ['required', 'boolean'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'expiry_warning_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $before = $settings->all();
        $settings->update(array_map(fn ($v) => $v ?? '', $data));
        $after = $settings->all();
        $changed = array_keys(array_filter($after, fn ($v, $k) => $v !== $before[$k], ARRAY_FILTER_USE_BOTH));

        if ($changed) {
            $audit->log('settings.updated', 'Changed settings: '.implode(', ', $changed),
                old: array_intersect_key($before, array_flip($changed)), new: array_intersect_key($after, array_flip($changed)));
        }

        return response()->json(['data' => $after]);
    }
}
