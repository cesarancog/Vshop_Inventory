<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ReportExport implements WithMultipleSheets
{
    public function __construct(private readonly array $report, private readonly array $store) {}

    public function sheets(): array
    {
        $summary = [
            [$this->store['store_name']],
            [$this->report['title']],
            ['Period', $this->report['from'].' to '.$this->report['to']],
            ['Currency', $this->store['currency_code']],
            ['Generated', $this->report['generated_at']],
            [],
            ['Measure', 'Value'],
        ];

        foreach ($this->report['summary'] as $stat) {
            $summary[] = [$stat['label'].($stat['format'] === 'percent' ? ' (%)' : ''), $stat['value']];
        }

        $sheets = [new ReportSheet('Summary', $summary, 7)];

        foreach ($this->report['tables'] as $table) {
            $rows = [array_map(fn ($c) => $c['label'].($c['format'] === 'percent' ? ' (%)' : ''), $table['columns'])];

            foreach ($table['rows'] as $row) {
                $rows[] = array_map(fn ($c) => $row[$c['key']] ?? null, $table['columns']);
            }

            $sheets[] = new ReportSheet($table['title'], $rows, 1);
        }

        return $sheets;
    }
}
