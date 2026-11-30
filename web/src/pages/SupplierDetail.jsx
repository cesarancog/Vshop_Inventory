import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useSave } from '../lib/hooks';
import { date, dateTime, money, number } from '../lib/format';
import { ConfirmDialog } from '../components/Modal';
import { Button, Card, DataTable, PageHeader, Query, StatCard, StatusBadge } from '../components/ui';
import { SupplierForm } from './Suppliers';

export default function SupplierDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const navigate = useNavigate();
  const query = useApi(`suppliers/${id}`);
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const remove = useSave(() => api.delete(`suppliers/${id}`), {
    success: 'Supplier deleted.',
    onSuccess: () => navigate('/suppliers', { replace: true }),
  });

  return (
    <Query query={query}>
      {({ data: supplier, summary, purchases, deliveries, products }) => (
        <>
          <PageHeader title={supplier.name} back={{ to: '/suppliers', label: 'Suppliers' }} description={supplier.is_active ? 'Active supplier' : 'Inactive supplier'}>
            {can('suppliers.manage') && summary.orders === 0 && !purchases.length && (
              <Button variant="danger" icon={Trash2} onClick={() => setDeleting(true)}>
                Delete
              </Button>
            )}
            {can('suppliers.manage') && (
              <Button variant="secondary" icon={Pencil} onClick={() => setEditing(true)}>
                Edit
              </Button>
            )}
            {can('purchases.manage') && supplier.is_active && (
              <Button icon={Plus} to={`/purchases/new?supplier=${supplier.id}`}>
                New purchase order
              </Button>
            )}
          </PageHeader>

          <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Purchase orders" value={number(summary.orders)} hint={`${summary.open_orders} open`} />
            <StatCard label="Units delivered" value={number(summary.units_delivered)} />
            {summary.ordered_value !== null && <StatCard label="Total ordered" value={money(summary.ordered_value)} hint="excluding drafts" />}
            <StatCard label="Lead time" value={`${supplier.lead_time_days} days`} />
          </div>

          <div className="grid items-start gap-4 xl:grid-cols-[22rem_1fr]">
            <div className="space-y-4">
              <Card title="Contact details">
                <dl className="space-y-3 text-sm">
                  {[
                    ['Contact person', supplier.contact_person],
                    ['Email', supplier.email && <a className="text-accent-soft hover:underline" href={`mailto:${supplier.email}`}>{supplier.email}</a>],
                    ['Phone', supplier.phone],
                    ['Address', supplier.address],
                    ['Notes', supplier.notes],
                  ].map(([label, value]) => (
                    <div key={label}>
                      <dt className="text-xs text-faint">{label}</dt>
                      <dd className="break-words whitespace-pre-line">{value || '—'}</dd>
                    </div>
                  ))}
                </dl>
              </Card>
              <Card title="Products supplied" bodyClass="">
                <DataTable
                  rows={products}
                  empty={{ title: 'No linked products', message: 'Set this supplier on a product to link it.' }}
                  columns={[
                    { key: 'name', label: 'Product', render: (p) => <Link to={`/products/${p.id}`} className="hover:underline">{p.name}</Link> },
                    { key: 'quantity', label: 'Stock', align: 'right' },
                  ]}
                />
              </Card>
            </div>

            <div className="min-w-0 space-y-4">
              {can('purchases.view') && (
                <Card title="Transaction history" subtitle="Latest 25 purchase orders" bodyClass="">
                  <DataTable
                    rows={purchases}
                    onRowClick={(row) => navigate(`/purchases/${row.id}`)}
                    empty={{ title: 'No purchase orders yet' }}
                    columns={[
                      { key: 'reference', label: 'Reference', render: (p) => <Link to={`/purchases/${p.id}`} className="font-medium whitespace-nowrap hover:underline">{p.reference}</Link> },
                      { key: 'order_date', label: 'Ordered', render: (p) => date(p.order_date) },
                      ...(summary.ordered_value !== null ? [{ key: 'total', label: 'Total', align: 'right', render: (p) => money(p.total) }] : []),
                      { key: 'status', label: 'Status', render: (p) => <StatusBadge value={p.status} /> },
                    ]}
                  />
                </Card>
              )}
              <Card title="Product deliveries" subtitle="Latest 50 received lines" bodyClass="">
                <DataTable
                  rows={deliveries}
                  empty={{ title: 'No deliveries recorded' }}
                  columns={[
                    { key: 'occurred_at', label: 'Received', render: (d) => dateTime(d.occurred_at) },
                    { key: 'product', label: 'Product', render: (d) => d.product?.name },
                    { key: 'quantity', label: 'Units', align: 'right' },
                    { key: 'purchase_reference', label: 'Order', className: 'hidden md:table-cell', render: (d) => <Link to={`/purchases/${d.reference_id}`} className="text-accent-soft hover:underline">{d.purchase_reference}</Link> },
                    { key: 'notes', label: 'Delivery note', className: 'hidden lg:table-cell' },
                    { key: 'user', label: 'Received by', render: (d) => d.user?.name, className: 'hidden lg:table-cell' },
                  ]}
                />
              </Card>
            </div>
          </div>

          {editing && <SupplierForm supplier={supplier} onClose={() => setEditing(false)} />}
          {deleting && (
            <ConfirmDialog title={`Delete ${supplier.name}?`} message="This cannot be undone." confirmLabel="Delete" loading={remove.isPending} onConfirm={() => remove.mutate()} onClose={() => setDeleting(false)} />
          )}
        </>
      )}
    </Query>
  );
}
