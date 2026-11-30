import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ShoppingCart } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters } from '../lib/hooks';
import { dateTime, money, number, paymentMethods, shiftDays, today } from '../lib/format';
import { Button, Card, DataTable, Filter, PageHeader, Pagination, Query, SearchInput, StatusBadge } from '../components/ui';

export default function Sales() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const [filters, setFilters] = useFilters();
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const query = useApi('sales', filters);

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  const range = (days) => setFilters({ from: shiftDays(today(), -days), to: today() });

  return (
    <>
      <PageHeader title="Transactions" description={can('sales.view') ? 'Sales history for the whole store.' : 'Your own sales.'}>
        {can('sales.create') && (
          <Button to="/sales/new" icon={ShoppingCart}>
            New sale
          </Button>
        )}
      </PageHeader>

      <Card bodyClass="">
        <div className="flex flex-wrap items-center gap-2 border-b border-line p-4">
          <SearchInput value={search} onChange={setSearch} placeholder="Transaction number" />
          <input type="date" aria-label="From date" className="control w-auto" value={filters.from || ''} max={filters.to} onChange={(e) => setFilters({ from: e.target.value })} />
          <input type="date" aria-label="To date" className="control w-auto" value={filters.to || ''} min={filters.from} onChange={(e) => setFilters({ to: e.target.value })} />
          <Filter
            label="Payment method"
            placeholder="All payments"
            value={filters.payment_method}
            onChange={(v) => setFilters({ payment_method: v })}
            options={Object.entries(paymentMethods).map(([value, label]) => ({ value, label }))}
          />
          <Filter
            label="Status"
            placeholder="All statuses"
            value={filters.status}
            onChange={(v) => setFilters({ status: v })}
            options={[
              { value: 'completed', label: 'Completed' },
              { value: 'voided', label: 'Voided' },
            ]}
          />
          <div className="flex gap-1">
            <Button variant="ghost" size="sm" onClick={() => range(0)}>
              Today
            </Button>
            <Button variant="ghost" size="sm" onClick={() => range(6)}>
              7 days
            </Button>
            <Button variant="ghost" size="sm" onClick={() => range(29)}>
              30 days
            </Button>
            {(filters.from || filters.to) && (
              <Button variant="ghost" size="sm" onClick={() => setFilters({ from: '', to: '' })}>
                All time
              </Button>
            )}
          </div>
        </div>

        <Query query={query}>
          {(page) => (
            <>
              <p className="border-b border-line px-4 py-2.5 text-sm text-muted">
                <span className="font-semibold text-ink">{number(page.totals.transactions)}</span> completed sale(s) totalling{' '}
                <span className="font-semibold text-ink">{money(page.totals.total)}</span> for these filters
              </p>
              <DataTable
                rows={page.data}
                onRowClick={(row) => navigate(`/sales/${row.id}`)}
                empty={{ title: 'No transactions found' }}
                columns={[
                  {
                    key: 'transaction_number',
                    label: 'Transaction',
                    render: (r) => (
                      <Link to={`/sales/${r.id}`} onClick={(e) => e.stopPropagation()} className="font-medium whitespace-nowrap hover:underline">
                        {r.transaction_number}
                      </Link>
                    ),
                  },
                  { key: 'sold_at', label: 'Date', render: (r) => dateTime(r.sold_at), className: 'hidden sm:table-cell' },
                  { key: 'user', label: 'Cashier', render: (r) => r.user?.name, className: 'hidden lg:table-cell' },
                  { key: 'units', label: 'Units', align: 'right', render: (r) => number(r.units), className: 'hidden md:table-cell' },
                  { key: 'payments', label: 'Payment', render: (r) => [...new Set(r.payments.map((p) => paymentMethods[p.method]))].join(', '), className: 'hidden md:table-cell' },
                  { key: 'discount_amount', label: 'Discount', align: 'right', render: (r) => (Number(r.discount_amount) ? money(r.discount_amount) : '—'), className: 'hidden xl:table-cell' },
                  { key: 'total', label: 'Total', align: 'right', render: (r) => <span className="font-semibold">{money(r.total)}</span> },
                  { key: 'status', label: 'Status', render: (r) => <StatusBadge value={r.status} /> },
                ]}
              />
              <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
            </>
          )}
        </Query>
      </Card>
    </>
  );
}
