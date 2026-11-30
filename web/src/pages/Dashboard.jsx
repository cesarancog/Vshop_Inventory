import { Link, useNavigate } from 'react-router-dom';
import { AlertTriangle, Boxes, CalendarClock, CircleSlash, DollarSign, Package, ShoppingCart, TrendingUp, Wallet } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi } from '../lib/hooks';
import { date, dateTime, money, number } from '../lib/format';
import { BarChart, ChartCard, LineChart, SERIES } from '../components/charts';
import { ProductImage } from '../components/ProductImage';
import { Button, Card, DataTable, EmptyState, PageHeader, Query, Skeleton, StatCard, StatusBadge } from '../components/ui';

const change = (now, before) => (before > 0 ? ((now - before) / before) * 100 : null);

const monthLabel = (period) => {
  const [y, m] = period.split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString(undefined, { month: 'short', year: '2-digit', timeZone: 'UTC' });
};

const dayLabel = (period) => date(period).replace(/,? \d{4}/, '');

function AlertList({ title, items, empty }) {
  return (
    <Card title={title} bodyClass="p-2" actions={<Link to="/inventory?tab=alerts" className="text-xs text-accent-soft hover:underline">View all</Link>}>
      {!items.length ? (
        <EmptyState title="All clear" message={empty} />
      ) : (
        <ul>
          {items.map((p) => (
            <li key={p.id}>
              <Link to={`/products/${p.id}`} className="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-raised">
                <ProductImage src={p.image_url} name={p.name} category={p.category} className="size-10 shrink-0 rounded-lg" />
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-medium">{p.name}</span>
                  <span className="block text-xs text-faint">{p.sku}</span>
                </span>
                <span className="text-right text-xs">
                  <span className={p.quantity === 0 ? 'font-semibold text-bad' : 'font-semibold text-warn'}>{number(p.quantity)} left</span>
                  <span className="block text-faint">min {number(p.min_stock_level)}</span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

export default function Dashboard() {
  const { user, can } = useAuth();
  const navigate = useNavigate();
  const query = useApi('dashboard', undefined, { refetchInterval: 60_000 });

  return (
    <>
      <PageHeader title="Dashboard" description={`Welcome back, ${user.name.split(' ')[0]}. Live figures from your store.`}>
        {can('sales.create') && (
          <Button to="/sales/new" icon={ShoppingCart}>
            New sale
          </Button>
        )}
      </PageHeader>

      <Query
        query={query}
        skeleton={
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {Array.from({ length: 8 }, (_, i) => (
              <Skeleton key={i} className="h-28" />
            ))}
          </div>
        }
      >
        {({ stats, charts, low_stock: low, out_of_stock: out, best_sellers: best, recent_transactions: recent }) => {
          const daily = charts.daily.map((d) => dayLabel(d.period));
          const showProfit = charts.daily.some((d) => d.profit !== null);
          const dailySets = [
            { label: 'Revenue', data: charts.daily.map((d) => d.revenue) },
            ...(showProfit ? [{ label: 'Gross profit', data: charts.daily.map((d) => d.profit) }] : []),
          ];

          return (
            <div className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Sales today" icon={DollarSign} value={money(stats.sales_today.revenue)} delta={change(stats.sales_today.revenue, stats.sales_yesterday.revenue)} hint={`${number(stats.sales_today.transactions)} transaction(s)`} to="/sales" />
                <StatCard label="Monthly revenue" icon={TrendingUp} value={money(stats.month_revenue.revenue)} delta={change(stats.month_revenue.revenue, stats.last_month_revenue.revenue)} hint="vs. same period last month" />
                <StatCard label="Registered products" icon={Package} value={number(stats.total_products)} hint="excluding archived" to={can('products.view') ? '/products' : undefined} />
                <StatCard label="Total available stock" icon={Boxes} value={number(stats.total_stock)} hint="units on hand" to={can('inventory.view') ? '/inventory' : undefined} />
                <StatCard
                  label={stats.inventory_value === null ? 'Inventory retail value' : 'Inventory value (cost)'}
                  icon={Wallet}
                  value={money(stats.inventory_value ?? stats.retail_value)}
                  hint={stats.inventory_value === null ? 'at selling prices' : `${money(stats.retail_value)} at retail`}
                />
                <StatCard label="Low-stock products" icon={AlertTriangle} tone="warn" value={number(stats.low_stock_count)} hint="at or below minimum" to={can('products.view') ? '/products?stock=low_stock&status=active' : undefined} />
                <StatCard label="Out-of-stock products" icon={CircleSlash} tone="bad" value={number(stats.out_of_stock_count)} hint="need restocking" to={can('products.view') ? '/products?stock=out_of_stock&status=active' : undefined} />
                <StatCard label="Expiring or expired lots" icon={CalendarClock} tone="warn" value={number(stats.expiring_count)} hint="within the warning window" to={can('inventory.view') ? '/inventory?tab=expiry' : undefined} />
              </div>

              <ChartCard title="Sales performance" subtitle="Last 30 days" labels={daily} datasets={dailySets} format="money" height={300}>
                <LineChart labels={daily} datasets={dailySets} format="money" fill />
              </ChartCard>

              <div className="grid gap-4 xl:grid-cols-2">
                <ChartCard title="Monthly revenue" subtitle="Last 12 months" labels={charts.monthly.map((m) => monthLabel(m.period))} datasets={[{ label: 'Revenue', data: charts.monthly.map((m) => m.revenue) }]} format="money">
                  <BarChart labels={charts.monthly.map((m) => monthLabel(m.period))} datasets={[{ label: 'Revenue', data: charts.monthly.map((m) => m.revenue) }]} format="money" />
                </ChartCard>
                <ChartCard title="Revenue by category" subtitle="Last 30 days" labels={charts.categories.map((c) => c.category)} datasets={[{ label: 'Revenue', data: charts.categories.map((c) => c.revenue) }]} format="money">
                  <BarChart horizontal labels={charts.categories.map((c) => c.category)} datasets={[{ label: 'Revenue', data: charts.categories.map((c) => c.revenue), backgroundColor: SERIES[2], hoverBackgroundColor: SERIES[2] }]} format="money" />
                </ChartCard>
              </div>

              <div className="grid gap-4 xl:grid-cols-3">
                <Card title="Best-selling products" subtitle="Last 30 days" bodyClass="p-2">
                  {!best.length ? (
                    <EmptyState title="No sales yet" />
                  ) : (
                    <ol>
                      {best.map((p, i) => (
                        <li key={p.product_id}>
                          <Link to={`/products/${p.product_id}`} className="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-raised">
                            <span className="w-4 text-xs font-semibold text-faint">{i + 1}</span>
                            <ProductImage src={p.image_url} name={p.name} category={p.category} className="size-10 shrink-0 rounded-lg" />
                            <span className="min-w-0 flex-1">
                              <span className="block truncate text-sm font-medium">{p.name}</span>
                              <span className="block text-xs text-faint">{money(p.revenue)}</span>
                            </span>
                            <span className="text-sm font-semibold tabular-nums">{number(p.units)}</span>
                          </Link>
                        </li>
                      ))}
                    </ol>
                  )}
                </Card>
                <AlertList title="Low stock" items={low} empty="No product is running low." />
                <AlertList title="Out of stock" items={out} empty="Every active product is available." />
              </div>

              <Card title="Recent transactions" bodyClass="" actions={<Link to="/sales" className="text-xs text-accent-soft hover:underline">All transactions</Link>}>
                <DataTable
                  rows={recent}
                  empty={{ title: 'No transactions yet' }}
                  onRowClick={can('sales.view') ? (row) => navigate(`/sales/${row.id}`) : undefined}
                  columns={[
                    { key: 'transaction_number', label: 'Transaction', render: (r) => <span className="font-medium whitespace-nowrap">{r.transaction_number}</span> },
                    { key: 'sold_at', label: 'Date', render: (r) => dateTime(r.sold_at), className: 'hidden sm:table-cell' },
                    { key: 'cashier', label: 'Cashier', className: 'hidden md:table-cell' },
                    { key: 'units', label: 'Units', align: 'right', className: 'hidden sm:table-cell' },
                    { key: 'total', label: 'Total', align: 'right', render: (r) => money(r.total) },
                    { key: 'status', label: 'Status', render: (r) => <StatusBadge value={r.status} /> },
                  ]}
                />
              </Card>
            </div>
          );
        }}
      </Query>
    </>
  );
}
