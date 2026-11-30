<?php

namespace Tests\Feature;

use App\Services\ReportService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function trade(): array
    {
        $a = $this->product(['name' => '=1+1 Device', 'selling_price' => 20, 'cost_price' => 8], stock: 20);
        $b = $this->product(['selling_price' => 5, 'cost_price' => 2], stock: 20);
        $idle = $this->product(stock: 4);
        $this->actingAs($this->admin());

        $this->postJson('/api/sales', $this->salePayload([[$a, 2], [$b, 4]], 60))->assertCreated();
        $voided = $this->postJson('/api/sales', $this->salePayload([[$a, 1]], 20))->json('data.id');
        $this->postJson("/api/sales/{$voided}/void", ['reason' => 'Cancelled order'])->assertOk();

        return [$a, $b, $idle];
    }

    public function test_sales_and_profit_exclude_voided_sales(): void
    {
        $this->trade();

        $summary = fn (string $type) => collect($this->getJson("/api/reports/{$type}")->assertOk()->json('summary'))->pluck('value', 'label');

        $sales = $summary('sales');
        $this->assertEquals(1, $sales['Transactions']);
        $this->assertEquals(6, $sales['Units sold']);
        $this->assertEquals(60, $sales['Revenue']);

        $profit = $summary('profit');
        $this->assertEquals(24, $profit['Cost of goods sold']);
        $this->assertEquals(36, $profit['Gross profit']);
        $this->assertEquals(60, $profit['Gross margin']);
    }

    public function test_every_grouping_adds_up_to_the_same_revenue(): void
    {
        $this->trade();

        foreach (ReportService::GROUPS as $group) {
            $rows = $this->getJson("/api/reports/sales?group={$group}")->assertOk()->json('tables.0.rows');
            $this->assertEquals(60, collect($rows)->sum('revenue'), $group);
        }
    }

    public function test_best_and_least_selling_products(): void
    {
        [$a, $b, $idle] = $this->trade();

        $this->getJson('/api/reports/best-sellers')->assertJsonPath('tables.0.rows.0.sku', $b->sku);
        $this->getJson('/api/reports/least-sellers')->assertJsonPath('tables.0.rows.0.sku', $idle->sku);
    }

    public function test_inventory_valuation_matches_stock(): void
    {
        $this->trade();

        $summary = collect($this->getJson('/api/reports/inventory-valuation')->json('summary'))->pluck('value', 'label');
        // 18 x 8 + 16 x 2 + 4 x 4
        $this->assertEquals(192, $summary['Value at cost']);
        $this->assertEquals(38, $summary['Units on hand']);
    }

    public function test_every_report_exports_to_pdf_and_excel(): void
    {
        $this->trade();

        foreach (ReportService::TYPES as $type) {
            $pdf = $this->get("/api/reports/{$type}/export?format=pdf")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), $type);

            $this->get("/api/reports/{$type}/export?format=xlsx")->assertOk()->assertDownload();
        }
    }

    public function test_excel_text_is_never_treated_as_a_formula(): void
    {
        $this->trade();

        $response = $this->get('/api/reports/products/export?format=xlsx')->assertOk();
        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $found = false;

        foreach ($book->getSheet(1)->getRowIterator() as $row) {
            $cell = $book->getSheet(1)->getCell('B'.$row->getRowIndex());

            if ($cell->getValue() === '=1+1 Device') {
                $this->assertSame('s', $cell->getDataType());
                $found = true;
            }
        }

        $this->assertTrue($found);
    }

    public function test_report_input_is_validated(): void
    {
        $this->actingAs($this->admin());

        $this->getJson('/api/reports/unknown')->assertNotFound();
        $this->getJson('/api/reports/sales?from=2026-02-01&to=2026-01-01')->assertUnprocessable();
        $this->getJson('/api/reports/sales?group=hourly')->assertUnprocessable();
        $this->getJson('/api/reports/sales/export?format=csv')->assertUnprocessable();
    }

    public function test_dashboard_figures_come_from_the_database(): void
    {
        $this->trade();

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('stats.total_products', 3)
            ->assertJsonPath('stats.total_stock', 38)
            ->assertJsonPath('stats.inventory_value', 192)
            ->assertJsonPath('stats.sales_today.transactions', 1)
            ->assertJsonPath('stats.sales_today.revenue', 60)
            ->assertJsonPath('stats.month_revenue.revenue', 60)
            ->assertJsonCount(2, 'best_sellers')
            ->assertJsonCount(2, 'recent_transactions')
            ->assertJsonCount(30, 'charts.daily');
    }
}
