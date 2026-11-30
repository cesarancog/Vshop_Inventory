import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Ban, PackageCheck, Pencil, Send } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useSave } from '../lib/hooks';
import { date, dateTime, money, number } from '../lib/format';
import { ConfirmDialog, Modal, ModalActions } from '../components/Modal';
import { MovementTable } from '../components/MovementTable';
import { Button, Card, DataTable, Input, PageHeader, Query, StatCard, StatusBadge } from '../components/ui';

function ReceiveModal({ purchase, onClose }) {
  const [note, setNote] = useState('');
  const [error, setError] = useState('');
  const [lines, setLines] = useState(() =>
    purchase.items
      .filter((i) => i.quantity_received < i.quantity_ordered)
      .map((i) => ({ item: i, quantity: i.quantity_ordered - i.quantity_received, batch_code: '', expiry_date: '' })),
  );
  const update = (id, key, value) => setLines((list) => list.map((l) => (l.item.id === id ? { ...l, [key]: value } : l)));

  const save = useSave(
    () =>
      api.post(`purchases/${purchase.id}/receive`, {
        delivery_note: note || null,
        items: lines.map((l) => ({ purchase_item_id: l.item.id, quantity: Number(l.quantity || 0), batch_code: l.batch_code || null, expiry_date: l.expiry_date || null })),
      }),
    { success: 'Delivery recorded and stock updated.', onSuccess: onClose },
  );

  return (
    <Modal
      title="Receive delivery"
      description="Enter what actually arrived. Leave a line at 0 if it was not delivered."
      size="lg"
      onClose={onClose}
      onSubmit={() => save.mutate(undefined, { onError: (e) => setError(Object.values(e.errors || {})[0]?.[0] || e.message) })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} label="Record delivery" />}
    >
      <Input label="Supplier delivery note / invoice number" maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} />
      <ul className="mt-4 divide-y divide-line">
        {lines.map(({ item, quantity, batch_code, expiry_date }) => {
          const outstanding = item.quantity_ordered - item.quantity_received;
          return (
            <li key={item.id} className="grid gap-3 py-3 sm:grid-cols-[1fr_7rem]">
              <div className="self-center">
                <p className="text-sm font-medium">{item.product.name}</p>
                <p className="text-xs text-faint">
                  {item.product.sku} · {number(outstanding)} outstanding
                </p>
              </div>
              <Input label="Delivered" type="number" min="0" max={outstanding} step="1" value={quantity} onChange={(e) => update(item.id, 'quantity', e.target.value)} />
              {item.product.tracks_expiry && Number(quantity) > 0 && (
                <div className="grid grid-cols-2 gap-3 sm:col-span-2">
                  <Input label="Lot code" maxLength={60} value={batch_code} onChange={(e) => update(item.id, 'batch_code', e.target.value)} />
                  <Input label="Expiry date" type="date" required value={expiry_date} onChange={(e) => update(item.id, 'expiry_date', e.target.value)} />
                </div>
              )}
            </li>
          );
        })}
      </ul>
      {error && <p className="mt-2 text-sm text-bad" role="alert">{error}</p>}
    </Modal>
  );
}

const ACTIONS = {
  order: { title: 'Place this order?', message: 'The order is marked as sent to the supplier and can then receive deliveries.', label: 'Place order', danger: false, done: 'Order placed.' },
  cancel: { title: 'Cancel this order?', message: 'No stock changes. A cancelled order cannot be reopened.', label: 'Cancel order', danger: true, done: 'Order cancelled.' },
  close: { title: 'Close with items undelivered?', message: 'The remaining quantities will no longer be expected.', label: 'Close order', danger: false, done: 'Order closed.' },
};

export default function PurchaseDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const query = useApi(`purchases/${id}`);
  const [receiving, setReceiving] = useState(false);
  const [action, setAction] = useState(null);
  const run = useSave(() => api.post(`purchases/${id}/${action}`), {
    success: () => ACTIONS[action].done,
    onSuccess: () => setAction(null),
  });

  return (
    <Query query={query}>
      {({ data: purchase, deliveries }) => {
        const ordered = purchase.items.reduce((s, i) => s + i.quantity_ordered, 0);
        const received = purchase.items.reduce((s, i) => s + i.quantity_received, 0);
        const open = ['ordered', 'partial'].includes(purchase.status);

        return (
          <>
            <PageHeader title={purchase.reference} back={{ to: '/purchases', label: 'Purchase orders' }} description={`Created by ${purchase.creator?.name}`}>
              {can('purchases.manage') && purchase.status === 'draft' && (
                <>
                  <Button variant="secondary" icon={Pencil} to={`/purchases/${id}/edit`}>Edit</Button>
                  <Button icon={Send} onClick={() => setAction('order')}>Place order</Button>
                </>
              )}
              {can('purchases.manage') && ['draft', 'ordered'].includes(purchase.status) && (
                <Button variant="danger" icon={Ban} onClick={() => setAction('cancel')}>Cancel order</Button>
              )}
              {can('purchases.manage') && purchase.status === 'partial' && (
                <Button variant="secondary" onClick={() => setAction('close')}>Close short</Button>
              )}
              {can('purchases.receive') && open && (
                <Button icon={PackageCheck} onClick={() => setReceiving(true)}>Receive delivery</Button>
              )}
            </PageHeader>

            <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <StatCard label="Supplier" value={<Link to={`/suppliers/${purchase.supplier_id}`} className="text-lg hover:underline">{purchase.supplier.name}</Link>} hint={purchase.supplier.contact_person} />
              <StatCard label="Status" value={<StatusBadge value={purchase.status} />} hint={purchase.received_at ? `Completed ${dateTime(purchase.received_at)}` : `Expected ${date(purchase.expected_date)}`} />
              <StatCard label="Units received" value={`${number(received)} / ${number(ordered)}`} hint={`Ordered ${date(purchase.order_date)}`} />
              {purchase.total !== undefined && <StatCard label="Order total" value={money(purchase.total)} />}
            </div>

            <div className="space-y-4">
              <Card title="Ordered products" bodyClass="">
                <DataTable
                  rows={purchase.items}
                  columns={[
                    { key: 'product', label: 'Product', render: (i) => <div><Link to={`/products/${i.product_id}`} className="font-medium hover:underline">{i.product.name}</Link><p className="text-xs text-faint">{i.product.sku}</p></div> },
                    { key: 'quantity_ordered', label: 'Ordered', align: 'right' },
                    { key: 'quantity_received', label: 'Received', align: 'right' },
                    ...(purchase.total !== undefined
                      ? [
                          { key: 'unit_cost', label: 'Unit cost', align: 'right', render: (i) => money(i.unit_cost), className: 'hidden sm:table-cell' },
                          { key: 'line', label: 'Line total', align: 'right', render: (i) => money(i.unit_cost * i.quantity_ordered), className: 'hidden sm:table-cell' },
                        ]
                      : []),
                  ]}
                />
                {purchase.notes && <p className="border-t border-line p-4 text-sm whitespace-pre-line text-muted">{purchase.notes}</p>}
              </Card>
              <Card title="Delivery history" bodyClass="">
                <MovementTable rows={deliveries} showCost={purchase.total !== undefined} />
              </Card>
            </div>

            {receiving && <ReceiveModal purchase={purchase} onClose={() => setReceiving(false)} />}
            {action && (
              <ConfirmDialog
                title={ACTIONS[action].title}
                message={ACTIONS[action].message}
                confirmLabel={ACTIONS[action].label}
                danger={ACTIONS[action].danger}
                loading={run.isPending}
                onConfirm={() => run.mutate()}
                onClose={() => setAction(null)}
              />
            )}
          </>
        );
      }}
    </Query>
  );
}
