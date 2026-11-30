import { useState } from 'react';
import { api } from '../lib/api';
import { useApi, useForm, useSave } from '../lib/hooks';
import { date, number, titleCase } from '../lib/format';
import { useAuth } from '../context/AuthContext';
import { Modal, ModalActions } from './Modal';
import { ProductPicker } from './ProductPicker';
import { Input, Select, Textarea } from './ui';

const MODES = {
  in: {
    title: 'Stock in',
    path: 'inventory/stock-in',
    reasons: ['supplier_delivery', 'customer_return', 'found', 'other'],
    done: 'Stock added.',
  },
  out: {
    title: 'Stock out',
    path: 'inventory/stock-out',
    reasons: ['damaged', 'expired', 'lost', 'returned_to_supplier', 'sample', 'other'],
    done: 'Stock removed.',
  },
  adjust: {
    title: 'Stock adjustment',
    path: 'inventory/adjustments',
    reasons: ['count_correction', 'damaged', 'lost', 'expired', 'found', 'other'],
    done: 'Stock adjusted.',
  },
};

/** Record stock in, stock out or a counted adjustment. */
export function StockModal({ mode, product: initial, onClose }) {
  const config = MODES[mode];
  const { can } = useAuth();
  const [product, setProduct] = useState(initial || null);
  const form = useForm({
    quantity: '',
    counted_quantity: '',
    unit_cost: '',
    reason: config.reasons[0],
    notes: '',
    stock_batch_id: '',
    batch_code: '',
    expiry_date: '',
  });
  const { values } = form;

  // Batches are needed for expiry-tracked products.
  const detail = useApi(`products/${product?.id}`, undefined, { enabled: Boolean(product) });
  // Nothing is loaded until a product is chosen, and cached data may belong to another one.
  const current = product && detail.data?.data.id === product.id ? detail.data.data : null;
  const tracks = product?.tracks_expiry;
  const batches = current?.batches || [];
  const batch = batches.find((b) => String(b.id) === String(values.stock_batch_id));
  const newBatch = values.stock_batch_id === 'new';
  const recorded = tracks ? (batch ? batch.quantity : newBatch ? 0 : null) : (current ?? product)?.quantity;
  const difference = values.counted_quantity === '' || recorded === null ? null : Number(values.counted_quantity) - recorded;

  const save = useSave(
    () => {
      const body = { product_id: product.id, reason: values.reason, notes: values.notes || null };

      if (mode === 'in') {
        Object.assign(body, { quantity: values.quantity });
        if (values.unit_cost !== '') body.unit_cost = values.unit_cost;
        if (tracks) Object.assign(body, { batch_code: values.batch_code || null, expiry_date: values.expiry_date || null });
      } else if (mode === 'out') {
        body.quantity = values.quantity;
        if (values.stock_batch_id) body.stock_batch_id = values.stock_batch_id;
      } else {
        body.counted_quantity = values.counted_quantity;
        if (tracks && newBatch) Object.assign(body, { batch_code: values.batch_code || null, expiry_date: values.expiry_date || null });
        else if (tracks) body.stock_batch_id = values.stock_batch_id || null;
      }

      return api.post(config.path, body);
    },
    {
      success: config.done,
      onSuccess: onClose,
      quiet: false,
    },
  );

  const batchOptions = batches.map((b) => ({
    value: b.id,
    label: `${b.batch_code} · expires ${date(b.expiry_date)} · ${b.quantity} units${b.expired ? ' (expired)' : ''}`,
  }));

  return (
    <Modal
      title={config.title}
      description={mode === 'adjust' ? 'Enter the quantity you physically counted. The difference is recorded.' : 'The movement is saved to the stock history.'}
      onClose={onClose}
      onSubmit={() => product && save.mutate(undefined, { onError: form.fail })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} disabled={!product} label="Record" />}
    >
      <div className="space-y-4">
        <ProductPicker
          value={product}
          onChange={(p) => {
            setProduct(p);
            form.set('stock_batch_id', '');
          }}
          error={form.error('product_id')}
        />

        {mode === 'adjust' ? (
          <>
            {tracks && (
              <Select label="Batch counted" required {...form.bind('stock_batch_id')} placeholder="Select a batch" options={[...batchOptions, { value: 'new', label: 'A batch that is not listed' }]} error={form.error('stock_batch_id')} />
            )}
            <Input
              label={tracks ? 'Counted quantity in this batch' : 'Counted quantity'}
              type="number"
              min="0"
              step="1"
              required
              {...form.bind('counted_quantity')}
              error={form.error('counted_quantity') || form.error('quantity')}
              hint={
                recorded === null || recorded === undefined
                  ? undefined
                  : `Recorded: ${number(recorded)}${difference === null ? '' : ` · Difference: ${difference > 0 ? '+' : ''}${number(difference)}`}`
              }
            />
          </>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Quantity" type="number" min="1" step="1" required {...form.bind('quantity')} error={form.error('quantity')} />
            {mode === 'in' && can('costs.view') && (
              <Input label="Unit cost" type="number" min="0" step="0.01" {...form.bind('unit_cost')} error={form.error('unit_cost')} hint="Blank keeps the current average cost." />
            )}
            {mode === 'out' && tracks && (
              <Select label="Batch" {...form.bind('stock_batch_id')} placeholder="Oldest expiry first" options={batchOptions} error={form.error('stock_batch_id')} />
            )}
          </div>
        )}

        {tracks && (mode === 'in' || (mode === 'adjust' && newBatch)) && (
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Batch / lot code" {...form.bind('batch_code')} error={form.error('batch_code')} hint="Optional" />
            <Input label="Expiry date" type="date" required {...form.bind('expiry_date')} error={form.error('expiry_date')} />
          </div>
        )}

        <Select label="Reason" required {...form.bind('reason')} options={config.reasons.map((r) => ({ value: r, label: titleCase(r) }))} error={form.error('reason')} />
        <Textarea label="Notes" required={values.reason === 'other'} maxLength={255} {...form.bind('notes')} error={form.error('notes')} />
      </div>
    </Modal>
  );
}
