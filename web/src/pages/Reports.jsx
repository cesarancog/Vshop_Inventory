import { useEffect, useState } from 'react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import { download } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { useApi, useFilters } from '../lib/hooks';
import { byFormat, shiftDays, today } from '../lib/format';
import { BarChart, ChartCard, DoughnutChart, LineChart } from '../components/charts';
import { Button, Card, DataTable, Filter, PageHeader, Pagination, Query, StatCard, Tabs, cx } from '../components/ui';

const REPORTS = [
  { value: 'sales', label: 'Sales', grouped: true },
  { value: 'products', label: 'Product performance' },
  { value: 'best-sellers', label: 'Best sellers' },
  { value: 'least-sellers', label: 'Least sellers' },
  { value: 'revenue', label: 'Total revenue', grouped: true },
  { value: 'profit', label: 'COGS & gross profit', grouped: true },
  { value: 'inventory-valuation', label: 'Inventory valuation', undated: true },
];

/** Each grouping comes with a date range that shows a useful number of periods. */
const GROUPS = [
  { value: 'daily', label: 'Daily', days: 29 },
  { value: 'weekly', label: 'Weekly', days: 83 },
  { value: 'monthly', label: 'Monthly', days: 364 },
  { value: 'yearly', label: 'Yearly', days: 364 * 3 },
];

const presets = () => {
  const now = today();
  return [
    { label: 'Today', from: now },
    { label: '7 days', from: shiftDays(now, -6) },
    { label: '30 days', from: shiftDays(now, -29) },
    { label: 'This month', from: `${now.slice(0, 7)}-01` },
    { label: 'This year', from: `${now.slice(0, 4)}-01-01` },
  ].map((p) => ({ ...p, to: now }));
};

const PAGE = 20;

/** Column classes by number of summary figures, so rows fill evenly. */
const SUMMARY_COLUMNS = {
  3: 'sm:grid-cols-3',
  4: 'sm:grid-cols-2 xl:grid-cols-4',
  5: 'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5',
  6: 'sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6',
};

function ReportTable({ table }) {
  const [page, setPage] = useState(1);
  useEffect(() => setPage(1), [table]);
  const last = Math.max(1, Math.ceil(table.rows.length / PAGE));
  const rows = table.rows.slice((page - 1) * PAGE, page * PAGE);

  return (
    <Card title={table.title} bodyClass="">
      <DataTable
        rows={rows}
        rowKey={(row, i) => i}
        empty={{ title: 'No data for this period' }}
        columns={table.columns.map((c) => ({
          key: c.key,
          label: c.label,
          align: c.format === 'text' ? 'left' : 'right',
          render: (row) => <span className="whitespace-nowrap">{byFormat(row[c.key], c.format)}</span>,
        }))}
      />
      {table.rows.length > PAGE && (
        <Pagination
          page={{ current_page: page, last_page: last, from: (page - 1) * PAGE + 1, to: Math.min(page * PAGE, table.rows.length), total: table.rows.length }}
          onChange={setPage}
        />
      )}
    </Card>
  );
}

function ReportChart({ report }) {
  const { chart } = report;
  const props = { labels: chart.labels, datasets: chart.datasets, format: chart.format };
  // Horizontal bars need a row of space for every label.
  const height = chart.horizontal ? Math.max(260, chart.labels.length * 30 + 50) : 320;

  return (
    <ChartCard title="Chart" {...props} height={height}>
      {chart.type === 'line' ? (
        <LineChart {...props} fill />
      ) : chart.type === 'doughnut' ? (
        <DoughnutChart labels={chart.labels} data={chart.datasets[0].data} format={chart.format} />
      ) : (
        <BarChart {...props} stacked={chart.stacked} horizontal={chart.horizontal} />
      )}
    </ChartCard>
  );
}

export default function Reports() {
  const { can } = useAuth();
  const toast = useToast();
  const [filters, setFilters] = useFilters({ type: 'sales', group: 'daily', from: shiftDays(today(), -29), to: today() });
  const [exporting, setExporting] = useState(null);
  const config = REPORTS.find((r) => r.value === filters.type) || REPORTS[0];
  const params = { from: filters.from, to: filters.to, group: filters.group };
  const invalid = filters.from > filters.to;
  const query = useApi(`reports/${config.value}`, params, { enabled: !invalid });

  const exportAs = async (format) => {
    setExporting(format);
    try {
      await download(`reports/${config.value}/export`, { ...params, format });
    } catch (error) {
      toast.error(error.message);
    } finally {
      setExporting(null);
    }
  };

  const chooseGroup = (group) => {
    const days = GROUPS.find((g) => g.value === group).days;
    setFilters({ group, from: shiftDays(today(), -days), to: today() });
  };

  return (
    <>
      <PageHeader title="Reports" description="Completed sales only. Revenue excludes tax and is net of discounts.">
        {can('reports.export') && (
          <>
            <Button variant="secondary" icon={FileText} loading={exporting === 'pdf'} disabled={invalid} onClick={() => exportAs('pdf')}>
              Export PDF
            </Button>
            <Button variant="secondary" icon={FileSpreadsheet} loading={exporting === 'xlsx'} disabled={invalid} onClick={() => exportAs('xlsx')}>
              Export Excel
            </Button>
          </>
        )}
      </PageHeader>

      <Tabs tabs={REPORTS} value={config.value} onChange={(type) => setFilters({ type })} />

      {config.undated ? (
        <p className="mb-4 text-sm text-muted">A snapshot of the stock you hold right now.</p>
      ) : (
        <div className="mb-4 flex flex-wrap items-center gap-2">
          {config.grouped && <Filter label="Group by" options={GROUPS} value={filters.group} onChange={chooseGroup} />}
          <label className="flex items-center gap-2 text-xs text-muted">
            From
            <input type="date" className="control w-auto" value={filters.from} max={filters.to} onChange={(e) => e.target.value && setFilters({ from: e.target.value })} />
          </label>
          <label className="flex items-center gap-2 text-xs text-muted">
            To
            <input type="date" className="control w-auto" value={filters.to} min={filters.from} onChange={(e) => e.target.value && setFilters({ to: e.target.value })} />
          </label>
          <div className="flex flex-wrap gap-1">
            {presets().map((p) => (
              <Button key={p.label} size="sm" variant={filters.from === p.from && filters.to === p.to ? 'secondary' : 'ghost'} onClick={() => setFilters({ from: p.from, to: p.to })}>
                {p.label}
              </Button>
            ))}
          </div>
        </div>
      )}

      {invalid ? (
        <p className="text-sm text-bad" role="alert">
          The start date must be on or before the end date.
        </p>
      ) : (
        <Query query={query}>
          {(report) => (
            <div className="space-y-4">
              <div className={cx('grid gap-4', SUMMARY_COLUMNS[report.summary.length] || SUMMARY_COLUMNS[6])}>
                {report.summary.map((stat) => (
                  <StatCard key={stat.label} label={stat.label} value={byFormat(stat.value, stat.format)} />
                ))}
              </div>
              <ReportChart report={report} />
              {report.tables.map((table) => (
                <ReportTable key={`${report.type}-${table.title}`} table={table} />
              ))}
            </div>
          )}
        </Query>
      )}
    </>
  );
}
