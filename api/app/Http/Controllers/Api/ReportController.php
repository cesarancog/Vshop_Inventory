<?php

namespace App\Http\Controllers\Api;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\ReportService;
use App\Services\StoreSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    private const MAX_RANGE_DAYS = 3660;

    public function __construct(
        private readonly ReportService $reports,
        private readonly StoreSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request, string $type)
    {
        return response()->json($this->build($request, $type));
    }

    public function export(Request $request, string $type)
    {
        $format = $request->validate(['format' => ['required', 'in:pdf,xlsx']])['format'];
        $report = $this->build($request, $type);
        $store = $this->settings->all();
        $filename = "{$type}-{$report['from']}-to-{$report['to']}.{$format}";

        $this->audit->log('report.exported', "Exported {$report['title']} as ".strtoupper($format));

        if ($format === 'xlsx') {
            return Excel::download(new ReportExport($report, $store), $filename);
        }

        $landscape = collect($report['tables'])->max(fn ($t) => count($t['columns'])) > 6;

        return Pdf::loadView('reports.pdf', ['report' => $report, 'store' => $store])
            // Embed only the glyphs used, which keeps files small.
            ->setOption(['isFontSubsettingEnabled' => true])
            ->setPaper('a4', $landscape ? 'landscape' : 'portrait')
            ->download($filename);
    }

    private function build(Request $request, string $type): array
    {
        abort_unless(in_array($type, ReportService::TYPES, true), 404);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(ReportService::GROUPS)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to']) : now();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(29);

        if ($from->gt($to) || $from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choose a start date before the end date, at most ten years apart.']);
        }

        return $this->reports->build($type, $from, $to, $data['group'] ?? 'daily', (int) ($data['limit'] ?? 20));
    }
}
