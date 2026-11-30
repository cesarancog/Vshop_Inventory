import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Plus } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters } from '../lib/hooks';
import { date, money, number } from '../lib/format';
import { Button, Card, DataTable, Filter, PageHeader, Pagination, Query, SearchInput, StatusBadge } from '../components/ui';

export default function Purchases() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const [filters, setFilters] = useFilters();
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const query = useApi('purchases', filters);
  const options = useApi('options');

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      <PageHeader title="Purchase orders" description="Orders to suppliers and the deliveries received against them.">
        {can('purchases.manage') && (
          <Button icon={Plus} to="/purchases/new">
            New purchase order
          </Button>
        )}
      </PageHeader>

      <Card bodyClass="">
        <div className="flex flex-wrap gap-2 border-b border-line p-4">
          <SearchInput value={search} onChange={setSearch} placeholder="Order reference" />
          <Filter label="Supplier" placeholder="All suppliers" value={filters.supplier_id} onChange={(v) => setFilters({ supplier_id: v })} options={(options.data?.suppliers || []).map((s) => ({ value: s.id, label: s.name }))} />
          <Filter
            label="Status"
            placeholder="All statuses"
            value={filters.status}
            onChange={(v) => setFilters({ status: v })}
            options={[
              { value: 'open', label: 'Awaiting delivery' },
              { value: 'draft', label: 'Draft' },
              { value: 'ordered', label: 'Ordered' },
              { value: 'partial', label: 'Partially received' },
              { value: 'received', label: 'Received' },
              { value: 'cancelled', label: 'Cancelled' },
            ]}
          />
        </div>
        <Query query={query}>
          {(page) => (
            <>
              <DataTable
                rows={page.data}
                onRowClick={(row) => navigate(`/purchases/${row.id}`)}
                empty={{ title: 'No purchase orders found' }}
                columns={[
                  { key: 'reference', label: 'Reference', render: (p) => <Link to={`/purchases/${p.id}`} className="font-medium whitespace-nowrap hover:underline">{p.reference}</Link> },
                  { key: 'supplier', label: 'Supplier', render: (p) => p.supplier?.name },
                  { key: 'order_date', label: 'Ordered', render: (p) => date(p.order_date), className: 'hidden md:table-cell' },
                  { key: 'expected_date', label: 'Expected', render: (p) => date(p.expected_date), className: 'hidden lg:table-cell' },
                  { key: 'units', label: 'Received', align: 'right', className: 'hidden sm:table-cell', render: (p) => `${number(p.units_received)} / ${number(p.units_ordered)}` },
                  ...(can('costs.view') ? [{ key: 'total', label: 'Total', align: 'right', render: (p) => money(p.total), className: 'hidden sm:table-cell' }] : []),
                  { key: 'status', label: 'Status', render: (p) => <StatusBadge value={p.status} /> },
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
