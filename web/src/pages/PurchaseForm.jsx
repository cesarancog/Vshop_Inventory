import { useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useForm, useSave } from '../lib/hooks';
import { money, number, today } from '../lib/format';
import { ProductPicker } from '../components/ProductPicker';
import { Button, Card, EmptyState, IconButton, Input, PageHeader, Query, Select, Textarea } from '../components/ui';

function Form({ purchase, options }) {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const { can } = useAuth();
  const form = useForm({
    supplier_id: purchase?.supplier_id || params.get('supplier') || '',
    order_date: purchase?.order_date || today(),
    expected_date: purchase?.expected_date || '',
    notes: purchase?.notes || '',
  });
  const [lines, setLines] = useState(
    () => purchase?.items.map((i) => ({ product_id: i.product_id, name: i.product.name, sku: i.product.sku, quantity: i.quantity_ordered, unit_cost: i.unit_cost })) || [],
  );
  const [target, setTarget] = useState('draft');
  const total = lines.reduce((sum, l) => sum + Number(l.quantity || 0) * Number(l.unit_cost || 0), 0);

  const save = useSave(
    (status) => {
      const body = {
        ...form.values,
        expected_date: form.values.expected_date || null,
        status,
        items: lines.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_cost: l.unit_cost })),
      };
      return purchase ? api.put(`purchases/${purchase.id}`, body) : api.post('purchases', body);
    },
    {
      success: (result) => `${result.data.reference} saved.`,
      onSuccess: (result) => navigate(`/purchases/${result.data.id}`, { replace: true }),
    },
  );

  const submit = (status) => {
    setTarget(status);
    save.mutate(status, { onError: form.fail });
  };

  const add = (product) => {
    if (!product) return;
    setLines((list) => [
      ...list,
      { product_id: product.id, name: product.name, sku: product.sku, quantity: Math.max(1, product.min_stock_level * 2 - product.quantity), unit_cost: product.cost_price ?? 0 },
    ]);
  };

  const update = (id, key, value) => setLines((list) => list.map((l) => (l.product_id === id ? { ...l, [key]: value } : l)));
  const supplier = options.suppliers.find((s) => String(s.id) === String(form.values.supplier_id));
  const lineError = Object.entries(form.errors).find(([key, v]) => key.startsWith('items') && v)?.[1]?.[0];

  return (
    <>
      <PageHeader title={purchase ? `Edit ${purchase.reference}` : 'New purchase order'} back={{ to: '/purchases', label: 'Purchase orders' }} />

      <div className="grid items-start gap-4 xl:grid-cols-[1fr_22rem]">
        <Card title="Order lines" bodyClass="">
          <div className="border-b border-line p-4">
            <ProductPicker label="Add a product" required={false} value={null} onChange={add} exclude={lines.map((l) => l.product_id)} />
          </div>
          {!lines.length ? (
            <EmptyState title="No products on this order" />
          ) : (
            <ul className="divide-y divide-line">
              {lines.map((line) => (
                <li key={line.product_id} className="grid grid-cols-[1fr_auto] items-end gap-3 p-4 md:grid-cols-[1fr_7rem_9rem_7rem_auto]">
                  <div className="col-span-2 min-w-0 self-center md:col-span-1">
                    <p className="truncate text-sm font-medium">{line.name}</p>
                    <p className="text-xs text-faint">{line.sku}</p>
                  </div>
                  <Input label="Quantity" type="number" min="1" step="1" value={line.quantity} onChange={(e) => update(line.product_id, 'quantity', e.target.value)} />
                  <Input label="Unit cost" type="number" min="0" step="0.01" value={line.unit_cost} onChange={(e) => update(line.product_id, 'unit_cost', e.target.value)} />
                  <p className="pb-2 text-right text-sm font-semibold tabular-nums">{money(Number(line.quantity || 0) * Number(line.unit_cost || 0))}</p>
                  <IconButton icon={Trash2} label={`Remove ${line.name}`} className="mb-0.5" onClick={() => setLines((l) => l.filter((x) => x.product_id !== line.product_id))} />
                </li>
              ))}
            </ul>
          )}
          {lineError && <p className="p-4 text-xs text-bad" role="alert">{lineError}</p>}
        </Card>

        <Card title="Order details">
          <div className="space-y-4">
            <Select label="Supplier" required {...form.bind('supplier_id')} placeholder="Select a supplier" options={options.suppliers.filter((s) => s.is_active || String(s.id) === String(form.values.supplier_id)).map((s) => ({ value: s.id, label: s.name }))} error={form.error('supplier_id')} />
            <Input label="Order date" type="date" required max={today()} {...form.bind('order_date')} error={form.error('order_date')} />
            <Input label="Expected delivery" type="date" min={form.values.order_date} {...form.bind('expected_date')} error={form.error('expected_date')} hint={supplier ? `Usual lead time: ${supplier.lead_time_days} days` : undefined} />
            <Textarea label="Notes" maxLength={2000} {...form.bind('notes')} error={form.error('notes')} />
            <div className="flex items-baseline justify-between border-t border-line pt-3">
              <span className="text-sm text-muted">{number(lines.length)} line(s)</span>
              {can('costs.view') && <span className="text-xl font-semibold tabular-nums">{money(total)}</span>}
            </div>
            <div className="grid grid-cols-2 gap-2">
              <Button variant="secondary" disabled={!lines.length} loading={save.isPending && target === 'draft'} onClick={() => submit('draft')}>
                Save draft
              </Button>
              <Button disabled={!lines.length} loading={save.isPending && target === 'ordered'} onClick={() => submit('ordered')}>
                Place order
              </Button>
            </div>
          </div>
        </Card>
      </div>
    </>
  );
}

function Edit({ id, options }) {
  const query = useApi(`purchases/${id}`);
  return (
    <Query query={query}>
      {({ data }) =>
        data.status === 'draft' ? (
          <Form purchase={data} options={options} />
        ) : (
          <EmptyState title="This order can no longer be edited" message="Only drafts are editable.">
            <Button to={`/purchases/${id}`}>View order</Button>
          </EmptyState>
        )
      }
    </Query>
  );
}

export default function PurchaseForm() {
  const { id } = useParams();
  const options = useApi('options');

  if (!options.data) return <Query query={options}>{() => null}</Query>;

  return id ? <Edit id={id} options={options.data} /> : <Form options={options.data} />;
}
