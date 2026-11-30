import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Pencil, Plus } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters, useForm, useSave } from '../lib/hooks';
import { number } from '../lib/format';
import { Modal, ModalActions } from '../components/Modal';
import { Button, Card, Checkbox, DataTable, Filter, IconButton, Input, PageHeader, Pagination, Query, SearchInput, StatusBadge, Textarea } from '../components/ui';

export function SupplierForm({ supplier, onClose, onSaved }) {
  const form = useForm({
    name: supplier?.name || '',
    contact_person: supplier?.contact_person || '',
    email: supplier?.email || '',
    phone: supplier?.phone || '',
    address: supplier?.address || '',
    notes: supplier?.notes || '',
    lead_time_days: supplier?.lead_time_days ?? 7,
    is_active: supplier?.is_active ?? true,
  });

  const save = useSave(
    () => {
      const body = Object.fromEntries(Object.entries(form.values).map(([k, v]) => [k, v === '' ? null : v]));
      return supplier ? api.put(`suppliers/${supplier.id}`, body) : api.post('suppliers', body);
    },
    {
      success: supplier ? 'Supplier updated.' : 'Supplier registered.',
      onSuccess: (result) => {
        onClose();
        onSaved?.(result.data);
      },
    },
  );

  return (
    <Modal
      title={supplier ? 'Edit supplier' : 'Register supplier'}
      onClose={onClose}
      onSubmit={() => save.mutate(undefined, { onError: form.fail })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} />}
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <Input className="sm:col-span-2" label="Company name" required autoFocus maxLength={150} {...form.bind('name')} error={form.error('name')} />
        <Input label="Contact person" maxLength={100} {...form.bind('contact_person')} error={form.error('contact_person')} />
        <Input label="Phone" type="tel" maxLength={40} {...form.bind('phone')} error={form.error('phone')} />
        <Input label="Email" type="email" maxLength={150} {...form.bind('email')} error={form.error('email')} />
        <Input label="Delivery lead time (days)" type="number" min="0" max="365" required {...form.bind('lead_time_days')} error={form.error('lead_time_days')} hint="Used for restock suggestions." />
        <Input className="sm:col-span-2" label="Address" maxLength={255} {...form.bind('address')} error={form.error('address')} />
        <Textarea className="sm:col-span-2" label="Notes" maxLength={2000} {...form.bind('notes')} error={form.error('notes')} />
        <Checkbox label="Active supplier" {...form.check('is_active')} />
      </div>
    </Modal>
  );
}

export default function Suppliers() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const [filters, setFilters] = useFilters();
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const query = useApi('suppliers', filters);
  const [editing, setEditing] = useState(null);

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      <PageHeader title="Suppliers" description="Who you buy from, and their order history.">
        {can('suppliers.manage') && (
          <Button icon={Plus} onClick={() => setEditing({})}>
            Register supplier
          </Button>
        )}
      </PageHeader>

      <Card bodyClass="">
        <div className="flex flex-wrap gap-2 border-b border-line p-4">
          <SearchInput value={search} onChange={setSearch} placeholder="Search suppliers" />
          <Filter label="Status" placeholder="All statuses" value={filters.status} onChange={(v) => setFilters({ status: v })} options={[{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]} />
        </div>
        <Query query={query}>
          {(page) => (
            <>
              <DataTable
                rows={page.data}
                onRowClick={(row) => navigate(`/suppliers/${row.id}`)}
                empty={{ title: 'No suppliers found' }}
                columns={[
                  {
                    key: 'name',
                    label: 'Supplier',
                    render: (s) => (
                      <div className="min-w-44">
                        <Link to={`/suppliers/${s.id}`} className="font-medium hover:underline">{s.name}</Link>
                        <p className="text-xs text-faint">{s.contact_person}</p>
                      </div>
                    ),
                  },
                  { key: 'email', label: 'Contact', className: 'hidden md:table-cell', render: (s) => <div className="text-xs text-muted"><p>{s.email}</p><p>{s.phone}</p></div> },
                  { key: 'lead_time_days', label: 'Lead time', align: 'right', render: (s) => `${s.lead_time_days} d`, className: 'hidden lg:table-cell' },
                  { key: 'products_count', label: 'Products', align: 'right', render: (s) => number(s.products_count), className: 'hidden sm:table-cell' },
                  { key: 'purchases_count', label: 'Orders', align: 'right', render: (s) => number(s.purchases_count) },
                  { key: 'is_active', label: 'Status', render: (s) => <StatusBadge value={s.is_active ? 'active' : 'inactive'} /> },
                  ...(can('suppliers.manage')
                    ? [{ key: 'actions', label: '', align: 'right', render: (s) => <IconButton icon={Pencil} label={`Edit ${s.name}`} onClick={(e) => { e.stopPropagation(); setEditing(s); }} /> }]
                    : []),
                ]}
              />
              <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
            </>
          )}
        </Query>
      </Card>

      {editing && <SupplierForm supplier={editing.id ? editing : null} onClose={() => setEditing(null)} />}
    </>
  );
}
