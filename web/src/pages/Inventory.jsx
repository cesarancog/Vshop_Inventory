import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, ArrowDownToLine, ArrowUpFromLine, Boxes, CalendarClock, CircleSlash, SlidersHorizontal, Wallet, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters } from '../lib/hooks';
import { date, dateTime, money, number, titleCase } from '../lib/format';
import { MovementTable } from '../components/MovementTable';
import { StockModal } from '../components/StockModal';
import { Badge, Button, Card, DataTable, Filter, PageHeader, Pagination, Query, SearchInput, StatCard, StatusBadge, Tabs, cx } from '../components/ui';

const TYPES = ['opening', 'stock_in', 'stock_out', 'purchase_receipt', 'sale', 'sale_void', 'adjustment'];

function useSearch(filters, setFilters) {
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps
  return [search, setSearch];
}

const productCell = (idKey = 'id') => ({
  key: 'name',
  label: 'Product',
  render: (r) => (
    <div className="min-w-40">
      <Link to={`/products/${r[idKey]}`} className="font-medium hover:underline">
        {r.name}
      </Link>
      <p className="text-xs text-faint">{r.sku}</p>
    </div>
  ),
});

function StockLevels({ filters, setFilters, onAction }) {
  const { can } = useAuth();
  const [search, setSearch] = useSearch(filters, setFilters);
  const query = useApi('products', { search: filters.search, stock: filters.stock, page: filters.page, sort: 'quantity', per_page: 15 });

  return (
    <Card bodyClass="">
      <div className="flex flex-wrap gap-2 border-b border-line p-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Search products" />
        <Filter
          label="Stock level"
          placeholder="Any stock level"
          value={filters.stock}
          onChange={(v) => setFilters({ stock: v })}
          options={[
            { value: 'in_stock', label: 'In stock' },
            { value: 'low_stock', label: 'Low stock' },
            { value: 'out_of_stock', label: 'Out of stock' },
          ]}
        />
      </div>
      <Query query={query}>
        {(page) => (
          <>
            <DataTable
              rows={page.data}
              columns={[
                productCell(),
                { key: 'quantity', label: 'On hand', align: 'right', render: (p) => number(p.quantity) },
                { key: 'min', label: 'Minimum', align: 'right', render: (p) => number(p.min_stock_level), className: 'hidden sm:table-cell' },
                ...(can('costs.view') ? [{ key: 'value', label: 'Value (cost)', align: 'right', render: (p) => money(p.quantity * p.cost_price), className: 'hidden md:table-cell' }] : []),
                { key: 'retail', label: 'Value (retail)', align: 'right', render: (p) => money(p.quantity * p.selling_price), className: 'hidden lg:table-cell' },
                { key: 'state', label: 'State', render: (p) => <StatusBadge value={p.stock_state} /> },
                {
                  key: 'actions',
                  label: '',
                  align: 'right',
                  render: (p) => (
                    <div className="flex justify-end gap-1">
                      {can('inventory.stock_in') && <Button variant="ghost" size="sm" onClick={() => onAction('in', p)}>In</Button>}
                      {can('inventory.stock_out') && <Button variant="ghost" size="sm" onClick={() => onAction('out', p)}>Out</Button>}
                      {can('inventory.adjust') && <Button variant="ghost" size="sm" onClick={() => onAction('adjust', p)}>Adjust</Button>}
                    </div>
                  ),
                },
              ]}
            />
            <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
          </>
        )}
      </Query>
    </Card>
  );
}

function Valuation({ rows }) {
  const { can } = useAuth();
  return (
    <Card title="Inventory valuation by category" bodyClass="">
      <DataTable
        rows={rows}
        rowKey={(r) => r.category}
        columns={[
          { key: 'category', label: 'Category', render: (r) => <span className="font-medium">{r.category}</span> },
          { key: 'products', label: 'Products', align: 'right', className: 'hidden sm:table-cell' },
          { key: 'units', label: 'Units', align: 'right', render: (r) => number(r.units) },
          ...(can('costs.view') ? [{ key: 'cost_value', label: 'Value at cost', align: 'right', render: (r) => money(r.cost_value) }] : []),
          { key: 'retail_value', label: 'Value at retail', align: 'right', render: (r) => money(r.retail_value) },
        ]}
      />
    </Card>
  );
}

function Alerts({ onAction }) {
  const { can } = useAuth();
  const query = useApi('inventory/alerts');
  const columns = [
    productCell(),
    { key: 'quantity', label: 'On hand', align: 'right' },
    { key: 'min_stock_level', label: 'Minimum', align: 'right' },
    { key: 'supplier', label: 'Supplier', className: 'hidden md:table-cell', render: (r) => r.supplier || '—' },
    ...(can('inventory.stock_in')
      ? [{ key: 'actions', label: '', align: 'right', render: (r) => <Button variant="secondary" size="sm" onClick={() => onAction('in', { ...r, tracks_expiry: undefined })}>Stock in</Button> }]
      : []),
  ];

  return (
    <Query query={query}>
      {(data) => (
        <div className="space-y-4">
          <Card title={`Out of stock (${data.out_of_stock.length})`} bodyClass="">
            <DataTable rows={data.out_of_stock} columns={columns} empty={{ title: 'Nothing is out of stock' }} />
          </Card>
          <Card title={`Low stock (${data.low_stock.length})`} bodyClass="">
            <DataTable rows={data.low_stock} columns={columns} empty={{ title: 'Nothing is running low' }} />
          </Card>
          <Card title={`Expired or expiring soon (${data.expiring.length})`} bodyClass="">
            <DataTable
              rows={data.expiring}
              empty={{ title: 'No lots are close to expiry' }}
              columns={[
                productCell('product_id'),
                { key: 'batch_code', label: 'Lot' },
                { key: 'expiry_date', label: 'Expiry', render: (r) => date(r.expiry_date) },
                { key: 'quantity', label: 'Units', align: 'right' },
                { key: 'days', label: 'State', render: (r) => <Badge tone={r.days_left < 0 ? 'bad' : 'warn'}>{r.days_left < 0 ? 'Expired' : `${r.days_left} days left`}</Badge> },
              ]}
            />
          </Card>
        </div>
      )}
    </Query>
  );
}

function Movements({ filters, setFilters }) {
  const { can } = useAuth();
  const [search, setSearch] = useSearch(filters, setFilters);
  const query = useApi('inventory/movements', {
    search: filters.search, type: filters.type, from: filters.from, to: filters.to, product_id: filters.product_id, page: filters.page,
  });

  return (
    <Card bodyClass="">
      <div className="flex flex-wrap items-center gap-2 border-b border-line p-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Search products" />
        <Filter label="Movement type" placeholder="All types" options={TYPES.map((t) => ({ value: t, label: titleCase(t) }))} value={filters.type} onChange={(v) => setFilters({ type: v })} />
        <input type="date" aria-label="From date" className="control w-auto" value={filters.from || ''} onChange={(e) => setFilters({ from: e.target.value })} />
        <input type="date" aria-label="To date" className="control w-auto" value={filters.to || ''} onChange={(e) => setFilters({ to: e.target.value })} />
        {filters.product_id && (
          <Button variant="secondary" size="sm" icon={X} onClick={() => setFilters({ product_id: '' })}>
            One product only
          </Button>
        )}
      </div>
      <Query query={query}>
        {(page) => (
          <>
            <MovementTable rows={page.data} showCost={can('costs.view')} />
            <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
          </>
        )}
      </Query>
    </Card>
  );
}

function Adjustments({ filters, setFilters }) {
  const query = useApi('inventory/adjustments', { page: filters.page });

  return (
    <Card bodyClass="">
      <Query query={query}>
        {(page) => (
          <>
            <DataTable
              rows={page.data}
              empty={{ title: 'No adjustments recorded' }}
              columns={[
                { key: 'reference', label: 'Reference', render: (r) => <span className="font-medium whitespace-nowrap">{r.reference}</span> },
                { key: 'created_at', label: 'Date', render: (r) => dateTime(r.created_at), className: 'hidden md:table-cell' },
                { key: 'product', label: 'Product', render: (r) => <Link to={`/products/${r.product_id}`} className="hover:underline">{r.product?.name}</Link> },
                { key: 'quantity_before', label: 'Before', align: 'right', className: 'hidden sm:table-cell' },
                { key: 'quantity_after', label: 'After', align: 'right' },
                { key: 'difference', label: 'Difference', align: 'right', render: (r) => <span className={cx('font-semibold', r.difference > 0 ? 'text-good' : 'text-bad')}>{r.difference > 0 ? '+' : ''}{r.difference}</span> },
                { key: 'reason', label: 'Reason', render: (r) => <span title={r.notes || ''}>{titleCase(r.reason)}</span>, className: 'hidden lg:table-cell' },
                { key: 'user', label: 'By', render: (r) => r.user?.name, className: 'hidden lg:table-cell' },
              ]}
            />
            <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
          </>
        )}
      </Query>
    </Card>
  );
}

function Expiry({ filters, setFilters }) {
  const [search, setSearch] = useSearch(filters, setFilters);
  const query = useApi('inventory/batches', { search: filters.search, state: filters.state, page: filters.page });
  const todayUtc = new Date().toISOString().slice(0, 10);

  return (
    <Card bodyClass="">
      <div className="flex flex-wrap gap-2 border-b border-line p-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Search product or lot" />
        <Filter
          label="Expiry state"
          placeholder="All lots with stock"
          value={filters.state}
          onChange={(v) => setFilters({ state: v })}
          options={[
            { value: 'expired', label: 'Expired' },
            { value: 'expiring', label: 'Expiring soon' },
            { value: 'ok', label: 'Later' },
          ]}
        />
      </div>
      <Query query={query}>
        {(page) => (
          <>
            <DataTable
              rows={page.data}
              empty={{ title: 'No lots found', message: 'Lots appear for products that track expiry dates.' }}
              columns={[
                { key: 'product', label: 'Product', render: (r) => <Link to={`/products/${r.product_id}`} className="font-medium hover:underline">{r.product?.name}</Link> },
                { key: 'batch_code', label: 'Lot' },
                { key: 'expiry_date', label: 'Expiry date', render: (r) => date(r.expiry_date) },
                { key: 'quantity', label: 'Units', align: 'right' },
                { key: 'state', label: '', render: (r) => (r.expiry_date < todayUtc ? <Badge tone="bad">Expired</Badge> : null) },
              ]}
            />
            <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
          </>
        )}
      </Query>
    </Card>
  );
}

export default function Inventory() {
  const { can } = useAuth();
  const [filters, setFilters] = useFilters({ tab: 'stock' });
  const [action, setAction] = useState(null); // { mode, product }
  const summary = useApi('inventory/summary');
  const data = summary.data;

  // The alert rows carry limited data, so the modal fetches the full product.
  const open = (mode, product) => setAction({ mode, product: product && product.tracks_expiry !== undefined ? product : null, hint: product });

  return (
    <>
      <PageHeader title="Inventory" description="Stock levels, movements, adjustments and expiry.">
        {can('inventory.stock_in') && <Button variant="secondary" icon={ArrowDownToLine} onClick={() => open('in')}>Stock in</Button>}
        {can('inventory.stock_out') && <Button variant="secondary" icon={ArrowUpFromLine} onClick={() => open('out')}>Stock out</Button>}
        {can('inventory.adjust') && <Button icon={SlidersHorizontal} onClick={() => open('adjust')}>Adjust stock</Button>}
      </PageHeader>

      <Query query={summary}>
        {(s) => (
          <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Units on hand" icon={Boxes} value={number(s.units)} />
            <StatCard
              label={s.cost_value === null ? 'Retail value' : 'Inventory value (cost)'}
              icon={Wallet}
              value={money(s.cost_value ?? s.retail_value)}
              hint={s.cost_value === null ? undefined : `${money(s.retail_value)} at retail`}
            />
            <StatCard label="Low / out of stock" icon={s.out_of_stock_count ? CircleSlash : AlertTriangle} tone={s.out_of_stock_count ? 'bad' : 'warn'} value={`${number(s.low_stock_count)} / ${number(s.out_of_stock_count)}`} />
            <StatCard label="Lots expiring / expired" icon={CalendarClock} tone={s.expired_count ? 'bad' : 'warn'} value={`${number(s.expiring_count)} / ${number(s.expired_count)}`} />
          </div>
        )}
      </Query>

      <Tabs
        value={filters.tab}
        onChange={(tab) => setFilters({ tab, search: '', stock: '', type: '', state: '', from: '', to: '', product_id: '', page: '' })}
        tabs={[
          { value: 'stock', label: 'Stock levels' },
          { value: 'alerts', label: 'Alerts', count: data ? data.low_stock_count + data.out_of_stock_count + data.expired_count + data.expiring_count : 0, tone: 'warn' },
          { value: 'movements', label: 'Movement history' },
          { value: 'adjustments', label: 'Adjustments' },
          { value: 'expiry', label: 'Expiry tracking' },
        ]}
      />

      {/* Keyed so that search boxes reset when switching tabs. */}
      <div key={filters.tab} className="space-y-4">
        {filters.tab === 'stock' && (
          <>
            <StockLevels filters={filters} setFilters={setFilters} onAction={open} />
            {data && <Valuation rows={data.valuation} />}
          </>
        )}
        {filters.tab === 'alerts' && <Alerts onAction={open} />}
        {filters.tab === 'movements' && <Movements filters={filters} setFilters={setFilters} />}
        {filters.tab === 'adjustments' && <Adjustments filters={filters} setFilters={setFilters} />}
        {filters.tab === 'expiry' && <Expiry filters={filters} setFilters={setFilters} />}
      </div>

      {action && <ActionModal action={action} onClose={() => setAction(null)} />}
    </>
  );
}

/** Opens the stock modal, loading the product first when only its id is known. */
function ActionModal({ action, onClose }) {
  const partial = !action.product && action.hint?.id;
  const query = useApi(`products/${action.hint?.id}`, undefined, { enabled: Boolean(partial) });

  if (partial && !query.data) return null;

  return <StockModal mode={action.mode} product={partial ? query.data.data : action.product} onClose={onClose} />;
}
