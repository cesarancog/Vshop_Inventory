import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Info, RefreshCw, Sparkles } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useFilters, useSave } from '../lib/hooks';
import { date, dateTime, money, number, percent, shiftDays, titleCase, today } from '../lib/format';
import { BarChart, ChartCard, LineChart, SERIES } from '../components/charts';
import { Modal } from '../components/Modal';
import { ProductImage } from '../components/ProductImage';
import { Badge, Button, Card, DataTable, EmptyState, Filter, PageHeader, Query, StatCard, StatusBadge, Tabs, cx } from '../components/ui';

const shortDate = (value) => date(value).replace(/,? \d{4}/, '');

/**
 * Join actual history and the forecast on one time axis. Weekly totals use
 * complete 7 day blocks, so a partial week never looks like a drop.
 */
function timeline(history, forecast, key, weekly) {
  let past = history.map((h) => ({ date: h.date, value: h[key] }));
  let future = forecast.map((f) => ({ date: f.date, value: f[key] }));

  if (weekly) {
    const blocks = (days, fromEnd) => {
      const offset = fromEnd ? days.length % 7 : 0;
      const out = [];
      for (let i = offset; i + 7 <= days.length; i += 7) {
        out.push({ date: days[i].date, value: Math.round(days.slice(i, i + 7).reduce((s, d) => s + Number(d.value), 0) * 100) / 100 });
      }
      return out;
    };
    past = blocks(past, true);
    future = blocks(future, false);
  }

  const labels = [...past, ...future].map((p) => shortDate(p.date));
  const actual = [...past.map((p) => p.value), ...future.map(() => null)];
  const estimate = [...past.map(() => null), ...future.map((f) => f.value)];

  return {
    labels,
    datasets: [
      { label: 'Actual sales', data: actual },
      { label: 'Estimated (forecast)', data: estimate, borderDash: [6, 5], borderColor: SERIES[1], backgroundColor: SERIES[1], pointBackgroundColor: SERIES[1], pointRadius: future.length === 1 ? 4 : 0 },
    ],
  };
}

function ForecastChart({ title, history, forecast, field, format }) {
  const [interval, setInterval] = useState('weekly');
  const weekly = interval === 'weekly';
  const { labels, datasets } = timeline(history, forecast || [], field, weekly);

  return (
    <ChartCard
      title={title}
      subtitle={`Solid line: recorded sales. Dashed line: estimate. ${weekly ? 'Totals per 7 days.' : 'Daily values.'}`}
      labels={labels}
      datasets={datasets}
      format={format}
      height={300}
      actions={<Filter label="Interval" className="py-1 text-xs" value={interval} onChange={setInterval} options={[{ value: 'weekly', label: 'Weekly' }, { value: 'daily', label: 'Daily' }]} />}
    >
      <LineChart labels={labels} datasets={datasets} format={format} />
    </ChartCard>
  );
}

const Confidence = ({ row }) =>
  row?.confidence ? (
    <span title={row.error_wape === null ? '' : `Backtest error ${row.error_wape}% of weekly volume`}>
      <StatusBadge value={row.confidence} />
    </span>
  ) : (
    '—'
  );

const nameColumn = (onOpen) => ({
  key: 'name',
  label: 'Product',
  render: (r) => (
    <div className="flex items-center gap-3">
      <ProductImage src={r.image_url} name={r.name} category={r.category} className="hidden size-9 shrink-0 rounded-lg sm:flex" />
      <div className="min-w-40">
        <button type="button" className="text-left font-medium hover:underline" onClick={() => onOpen(r.product_id)}>
          {r.name}
        </button>
        <p className="text-xs text-faint">{r.sku}</p>
      </div>
    </div>
  ),
});

const forecastColumns = (onOpen, horizon) => [
  nameColumn(onOpen),
  {
    key: 'forecast_quantity',
    label: `Expected demand (${horizon}d)`,
    align: 'right',
    render: (r) =>
      r.status === 'ok' ? (
        <div>
          <span className="font-semibold">{number(r.forecast_quantity, 0)}</span>
          <span className="block text-xs whitespace-nowrap text-faint">
            likely {number(r.forecast_lower)}–{number(r.forecast_upper)}
          </span>
        </div>
      ) : (
        <span title={r.message}>
          <Badge>Insufficient data</Badge>
        </span>
      ),
  },
  { key: 'forecast_revenue', label: 'Estimated sales', align: 'right', render: (r) => (r.status === 'ok' ? money(r.forecast_revenue) : '—'), className: 'hidden md:table-cell' },
  { key: 'recent_units', label: 'Actual (28d)', align: 'right', className: 'hidden sm:table-cell' },
  { key: 'trend', label: 'Trend', render: (r) => <StatusBadge value={r.trend} />, className: 'hidden lg:table-cell' },
  { key: 'confidence', label: 'Confidence', render: (r) => <Confidence row={r} />, className: 'hidden lg:table-cell' },
];

function ProductForecast({ id, horizon, onClose }) {
  const query = useApi(`analytics/products/${id}`, { horizon });

  return (
    <Modal title={query.data?.product.name || 'Product forecast'} description={`Next ${horizon} days`} size="lg" onClose={onClose}>
      <Query query={query}>
        {({ product, history, forecast }) => (
          <div className="space-y-4">
            {forecast?.status === 'ok' ? (
              <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <StatCard label="Expected units" value={number(forecast.forecast_quantity)} hint={`likely ${number(forecast.forecast_lower)}–${number(forecast.forecast_upper)}`} />
                <StatCard label="Reorder point" value={number(forecast.reorder_point)} hint={`safety stock ${number(forecast.safety_stock)}`} />
                <StatCard label="Suggested order" value={number(forecast.suggested_order_quantity)} hint={`${number(forecast.current_stock)} sellable, ${number(forecast.on_order)} on order`} />
                <StatCard label="Confidence" value={titleCase(forecast.confidence)} hint={forecast.error_wape === null ? '' : `backtest error ${number(forecast.error_wape, 1)}%`} />
              </div>
            ) : (
              <p className="flex gap-2 rounded-lg border border-warn/40 bg-warn/10 p-3 text-sm">
                <Info className="mt-0.5 size-4 shrink-0 text-warn" />
                {forecast?.message || 'No forecast has been generated for this product yet.'}
              </p>
            )}
            <ForecastChart title="Units sold and expected" history={history} forecast={forecast?.status === 'ok' ? forecast.daily_forecast : []} field="quantity" format="number" />
            {forecast?.method && <p className="text-xs text-faint">Model chosen by backtest: {titleCase(forecast.method)}.</p>}
            <Link to={`/products/${product.id}`} className="text-sm text-accent-soft hover:underline">
              Open product
            </Link>
          </div>
        )}
      </Query>
    </Modal>
  );
}

function Report({ data, horizon, tab, setTab, open }) {
  const { store, seasonality } = data;
  const ok = store.status === 'ok';

  return (
    <>
      <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label={`Estimated sales, next ${horizon} days`} icon={Sparkles} value={ok ? money(store.forecast_revenue) : 'Not enough data'} hint={ok ? `likely ${money(store.forecast_lower)} – ${money(store.forecast_upper)}` : undefined} />
        <StatCard label="Expected units" value={ok ? number(store.forecast_quantity) : '—'} hint={ok ? 'estimate, all products' : undefined} />
        <StatCard label="Forecast confidence" value={ok ? titleCase(store.confidence) : '—'} hint={ok ? `${number(store.history_days)} days of history${store.error_wape === null ? '' : `, error ${number(store.error_wape, 1)}%`}` : store.message} />
        <StatCard label="Need restocking" tone="warn" value={number(data.restock.length)} hint={`${data.declining.length} declining · ${data.insufficient_count} without enough data`} />
      </div>

      <div className="mb-5">
        <ForecastChart title="Store revenue: actual and estimated" history={data.history} forecast={ok ? store.daily_forecast : []} field="revenue" format="money" />
      </div>

      <Tabs
        value={tab}
        onChange={setTab}
        tabs={[
          { value: 'best', label: 'Predicted best sellers' },
          { value: 'restock', label: 'Restock suggestions', count: data.restock.length, tone: 'warn' },
          { value: 'declining', label: 'Declining sales', count: data.declining.length, tone: 'bad' },
          { value: 'all', label: 'All forecasts' },
          { value: 'demand', label: 'Actual demand' },
          { value: 'season', label: 'Patterns' },
        ]}
      />

      {tab === 'best' && (
        <Card title="Predicted best-selling products" subtitle={`Estimates for the next ${horizon} days`} bodyClass="">
          <DataTable rows={data.predicted_best_sellers} rowKey={(r) => r.product_id} columns={forecastColumns(open, horizon)} empty={{ title: 'No predictions yet', message: 'Products need more sales history before they can be ranked.' }} />
        </Card>
      )}

      {tab === 'restock' && (
        <Card title="Products that may require restocking" subtitle="Covers supplier lead time plus a 14 day review period, with safety stock" bodyClass="">
          <DataTable
            rows={data.restock}
            rowKey={(r) => r.product_id}
            empty={{ title: 'No restocking suggested' }}
            columns={[
              nameColumn(open),
              { key: 'current_stock', label: 'Sellable stock', align: 'right' },
              { key: 'on_order', label: 'On order', align: 'right', className: 'hidden sm:table-cell' },
              { key: 'reorder_point', label: 'Reorder point', align: 'right', render: (r) => r.reorder_point ?? '—', className: 'hidden md:table-cell' },
              { key: 'safety_stock', label: 'Safety stock', align: 'right', render: (r) => r.safety_stock ?? '—', className: 'hidden lg:table-cell' },
              {
                key: 'suggested_order_quantity',
                label: 'Suggested order',
                align: 'right',
                render: (r) =>
                  r.suggested_order_quantity === null ? (
                    <span title={r.message}>
                      <Badge tone="warn">Check manually</Badge>
                    </span>
                  ) : (
                    <span className="font-semibold">{number(r.suggested_order_quantity)}</span>
                  ),
              },
              { key: 'confidence', label: 'Confidence', render: (r) => <Confidence row={r} />, className: 'hidden lg:table-cell' },
            ]}
          />
        </Card>
      )}

      {tab === 'declining' && (
        <Card title="Products with declining sales" subtitle="Last 28 days compared with the 28 days before (recorded sales)" bodyClass="">
          <DataTable
            rows={data.declining}
            rowKey={(r) => r.product_id}
            empty={{ title: 'No product shows a clear decline' }}
            columns={[
              nameColumn(open),
              { key: 'previous_units', label: 'Previous 28 days', align: 'right' },
              { key: 'recent_units', label: 'Last 28 days', align: 'right' },
              { key: 'change_percent', label: 'Change', align: 'right', render: (r) => <span className="font-semibold text-bad">{percent(r.change_percent)}</span> },
              { key: 'current_stock', label: 'Stock', align: 'right', className: 'hidden sm:table-cell' },
            ]}
          />
        </Card>
      )}

      {tab === 'all' && (
        <Card title="Expected demand for every active product" bodyClass="">
          <DataTable rows={data.products} rowKey={(r) => r.product_id} columns={forecastColumns(open, horizon)} />
        </Card>
      )}

      {tab === 'demand' && (
        <Card title="Recorded demand, last 90 days" subtitle="Actual sales, not predictions" bodyClass="">
          <DataTable
            rows={data.demand}
            rowKey={(r) => r.product_id}
            empty={{ title: 'No sales in the last 90 days' }}
            columns={[
              { key: 'product', label: 'Product', render: (r) => <button type="button" className="text-left font-medium hover:underline" onClick={() => open(r.product_id)}>{r.product}</button> },
              { key: 'category', label: 'Category', className: 'hidden md:table-cell' },
              { key: 'units', label: 'Units sold', align: 'right' },
              { key: 'transactions', label: 'Sales frequency', align: 'right', render: (r) => `${number(r.transactions)} sales` },
              { key: 'units_per_week', label: 'Units per week', align: 'right', className: 'hidden sm:table-cell' },
              { key: 'revenue', label: 'Revenue', align: 'right', render: (r) => money(r.revenue), className: 'hidden sm:table-cell' },
            ]}
          />
        </Card>
      )}

      {tab === 'season' && (
        <div className="grid gap-4 xl:grid-cols-2">
          <ChartCard
            title="Day of week pattern"
            subtitle={`Average units per day, ${number(seasonality.history_days)} days of history`}
            labels={seasonality.weekday.map((d) => d.day)}
            datasets={[{ label: 'Average units', data: seasonality.weekday.map((d) => d.average_units) }]}
          >
            <BarChart labels={seasonality.weekday.map((d) => d.day)} datasets={[{ label: 'Average units', data: seasonality.weekday.map((d) => d.average_units) }]} />
          </ChartCard>
          <ChartCard
            title="Monthly pattern"
            subtitle="Average units per day in each month"
            labels={seasonality.monthly.map((m) => m.month)}
            datasets={[{ label: 'Average daily units', data: seasonality.monthly.map((m) => m.average_daily_units) }]}
          >
            <BarChart labels={seasonality.monthly.map((m) => m.month)} datasets={[{ label: 'Average daily units', data: seasonality.monthly.map((m) => m.average_daily_units), backgroundColor: SERIES[2], hoverBackgroundColor: SERIES[2] }]} />
          </ChartCard>
          {!seasonality.annual_pattern_reliable && (
            <p className="flex gap-2 text-sm text-muted xl:col-span-2">
              <Info className="mt-0.5 size-4 shrink-0" />
              Yearly seasonality cannot be separated from growth with less than two years of history, so the monthly figures are shown as observed and are not used to predict seasonal peaks.
            </p>
          )}
        </div>
      )}
    </>
  );
}

export default function Analytics() {
  const { can } = useAuth();
  const [filters, setFilters] = useFilters({ horizon: '30', tab: 'best' });
  const query = useApi('analytics', { horizon: filters.horizon });
  const generate = useSave(() => api.post('analytics/generate', { horizon: Number(filters.horizon) }), { success: 'Forecasts recalculated.' });
  const generated = query.data?.generated_at;
  const stale = generated && new Date(generated).toISOString().slice(0, 10) < shiftDays(today(), -1);

  return (
    <>
      <PageHeader title="Sales forecast" description="Statistical estimates from your sales history. They are guidance, not guarantees.">
        <Filter
          label="Forecast horizon"
          value={filters.horizon}
          onChange={(horizon) => setFilters({ horizon })}
          options={[{ value: '7', label: 'Next 7 days' }, { value: '30', label: 'Next 30 days' }, { value: '90', label: 'Next 90 days' }]}
        />
        {can('analytics.generate') && (
          <Button icon={RefreshCw} loading={generate.isPending} onClick={() => generate.mutate()}>
            Recalculate
          </Button>
        )}
      </PageHeader>

      <Query query={query}>
        {(data) =>
          !data.store ? (
            <div className="card">
              <EmptyState icon={Sparkles} title="No forecast for this period yet" message={can('analytics.generate') ? 'Calculate it from the sales recorded so far.' : 'Ask a manager to calculate the forecast.'}>
                {can('analytics.generate') && (
                  <Button loading={generate.isPending} onClick={() => generate.mutate()}>
                    Calculate forecast
                  </Button>
                )}
              </EmptyState>
            </div>
          ) : (
            <>
              <p className={cx('mb-4 text-xs', stale ? 'text-warn' : 'text-faint')}>
                Calculated {dateTime(data.generated_at)} from sales up to the previous day.{stale && ' Recalculate to include recent sales.'}
              </p>
              <Report data={data} horizon={data.horizon} tab={filters.tab} setTab={(tab) => setFilters({ tab })} open={(id) => setFilters({ product: id })} />
            </>
          )
        }
      </Query>

      {filters.product && <ProductForecast id={filters.product} horizon={filters.horizon} onClose={() => setFilters({ product: '' })} />}
    </>
  );
}
