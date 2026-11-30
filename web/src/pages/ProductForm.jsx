import { useEffect, useMemo, useState } from 'react';
import { ImagePlus, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useApi, useForm, useSave } from '../lib/hooks';
import { money, number } from '../lib/format';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { Modal, ModalActions } from '../components/Modal';
import { ProductImage } from '../components/ProductImage';
import { Button, Checkbox, Input, Query, Select, Textarea } from '../components/ui';

const blank = {
  sku: '', barcode: '', name: '', description: '', category_id: '', brand_id: '', supplier_id: '', cost_price: '',
  selling_price: '', min_stock_level: 5, status: 'active', tracks_expiry: false, age_restricted: true,
  initial_quantity: '', batch_code: '', expiry_date: '',
};

const MAX_IMAGE = 4 * 1024 * 1024;

function Form({ product, options, onClose, onSaved }) {
  const { can } = useAuth();
  const toast = useToast();
  const editing = Boolean(product);
  const form = useForm(
    editing
      ? Object.fromEntries(Object.keys(blank).map((key) => [key, product[key] ?? blank[key]]))
      : blank,
  );
  const [file, setFile] = useState(null);
  const [removeImage, setRemoveImage] = useState(false);
  const preview = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

  const { values } = form;
  const margin = Number(values.selling_price) - Number(values.cost_price);

  const save = useSave(
    async () => {
      const body = { ...values };
      ['barcode', 'brand_id', 'supplier_id', 'description'].forEach((key) => {
        if (body[key] === '') body[key] = null;
      });
      if (editing) ['initial_quantity', 'batch_code', 'expiry_date'].forEach((key) => delete body[key]);
      else {
        body.initial_quantity = body.initial_quantity || 0;
        body.batch_code = body.batch_code || null;
        body.expiry_date = body.expiry_date || null;
      }

      let saved = (editing ? await api.put(`products/${product.id}`, body) : await api.post('products', body)).data;

      // The product is saved even if the picture is rejected.
      try {
        if (file) {
          const data = new FormData();
          data.append('image', file);
          saved = (await api.post(`products/${saved.id}/image`, data)).data;
        } else if (removeImage) {
          saved = (await api.delete(`products/${saved.id}/image`)).data;
        }
      } catch (error) {
        toast.error(`Product saved, but the image was not: ${error.errors?.image?.[0] || error.message}`);
      }

      return saved;
    },
    {
      success: editing ? 'Product updated.' : 'Product added.',
      onSuccess: (saved) => {
        onClose();
        onSaved?.(saved);
      },
    },
  );

  const select = (list) => list.filter((o) => o.is_active !== false).map((o) => ({ value: o.id, label: o.name }));
  const chooseCategory = (event) => {
    const category = options.categories.find((c) => String(c.id) === event.target.value);
    form.set('category_id', event.target.value);
    if (!editing && category) form.set('age_restricted', category.age_restricted);
  };

  return (
    <Modal
      title={editing ? 'Edit product' : 'Add product'}
      size="lg"
      onClose={onClose}
      onSubmit={() => save.mutate(undefined, { onError: form.fail })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} label={editing ? 'Save changes' : 'Add product'} />}
    >
      <div className="grid gap-5 sm:grid-cols-[11rem_1fr]">
        <div>
          <p className="mb-1.5 text-xs font-medium text-muted">Product image</p>
          <ProductImage
            src={preview || (removeImage ? null : product?.image_url)}
            name={values.name || 'New product'}
            category={options.categories.find((c) => String(c.id) === String(values.category_id))?.name}
            className="aspect-square w-full max-w-44 rounded-xl border border-line"
          />
          <label className="mt-2 flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-line-strong px-3 py-2 text-xs font-medium hover:border-accent/60">
            <ImagePlus className="size-4" />
            Choose image
            <input
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="sr-only"
              onChange={(e) => {
                const chosen = e.target.files[0];
                e.target.value = '';
                if (!chosen) return;
                if (chosen.size > MAX_IMAGE) return toast.error('The image must be 4 MB or smaller.');
                setFile(chosen);
                setRemoveImage(false);
              }}
            />
          </label>
          {(file || (product?.image_url && !removeImage)) && (
            <Button
              variant="ghost"
              size="sm"
              icon={Trash2}
              className="mt-1 w-full"
              onClick={() => {
                if (file) setFile(null);
                else setRemoveImage(true);
              }}
            >
              Remove image
            </Button>
          )}
          <p className="mt-1 text-[11px] text-faint">JPEG, PNG or WebP, up to 4 MB.</p>
        </div>

        <div className="grid content-start gap-4 sm:grid-cols-2">
          <Input className="sm:col-span-2" label="Product name" required maxLength={150} {...form.bind('name')} error={form.error('name')} />
          <Input label="SKU / product code" required maxLength={64} {...form.bind('sku')} error={form.error('sku')} />
          <Input label="Barcode" maxLength={64} {...form.bind('barcode')} error={form.error('barcode')} />
          <Select label="Category" required {...form.bind('category_id')} onChange={chooseCategory} placeholder="Select a category" options={select(options.categories)} error={form.error('category_id')} />
          <Select label="Brand" {...form.bind('brand_id')} placeholder="No brand" options={select(options.brands)} error={form.error('brand_id')} />
          <Select label="Preferred supplier" {...form.bind('supplier_id')} placeholder="None" options={select(options.suppliers)} error={form.error('supplier_id')} />
          <Select
            label="Status"
            required
            {...form.bind('status')}
            options={[
              { value: 'active', label: 'Active (can be sold)' },
              { value: 'inactive', label: 'Inactive' },
              { value: 'archived', label: 'Archived' },
            ]}
            error={form.error('status')}
          />
          <Input label="Purchase price" type="number" min="0" step="0.01" required {...form.bind('cost_price')} error={form.error('cost_price')} hint={editing ? 'Average cost. Deliveries update it automatically.' : undefined} />
          <Input
            label="Selling price"
            type="number"
            min="0.01"
            step="0.01"
            required
            {...form.bind('selling_price')}
            error={form.error('selling_price')}
            hint={can('costs.view') && values.selling_price && values.cost_price !== '' ? `Margin ${money(margin)} (${number((margin / Number(values.selling_price)) * 100, 1)}%)` : undefined}
          />
          <Input label="Minimum stock level" type="number" min="0" step="1" required {...form.bind('min_stock_level')} error={form.error('min_stock_level')} />
          {editing ? (
            <Input label="Available quantity" value={product.quantity} disabled readOnly hint="Change stock with Stock in, Stock out or Adjust." />
          ) : (
            <Input label="Opening quantity" type="number" min="0" step="1" {...form.bind('initial_quantity')} error={form.error('initial_quantity')} />
          )}
          {!editing && values.tracks_expiry && Number(values.initial_quantity) > 0 && (
            <>
              <Input label="Batch / lot code" {...form.bind('batch_code')} error={form.error('batch_code')} />
              <Input label="Expiry date" type="date" required {...form.bind('expiry_date')} error={form.error('expiry_date')} />
            </>
          )}
          <Textarea className="sm:col-span-2" label="Description" maxLength={5000} {...form.bind('description')} error={form.error('description')} />
          <Checkbox label="Track expiry dates" hint="Stock is held in dated lots." {...form.check('tracks_expiry')} />
          <Checkbox label="Age restricted" hint="Sales require ID verification." {...form.check('age_restricted')} />
          {form.error('tracks_expiry') && <p className="text-xs text-bad sm:col-span-2">{form.error('tracks_expiry')}</p>}
        </div>
      </div>
    </Modal>
  );
}

export default function ProductForm({ product, onClose, onSaved }) {
  const options = useApi('options');

  if (!options.data) {
    return (
      <Modal title="Product" onClose={onClose}>
        <Query query={options}>{() => null}</Query>
      </Modal>
    );
  }

  return <Form product={product} options={options.data} onClose={onClose} onSaved={onSaved} />;
}
