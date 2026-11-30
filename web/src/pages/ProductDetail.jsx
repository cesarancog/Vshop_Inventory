import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowDownToLine, ArrowUpFromLine, Pencil, SlidersHorizontal, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { useApi, useSave } from '../lib/hooks';
import { date, money, number } from '../lib/format';
import { ConfirmDialog } from '../components/Modal';
import { MovementTable } from '../components/MovementTable';
import { ProductImage } from '../components/ProductImage';
import { StockModal } from '../components/StockModal';
import { Badge, Button, Card, DataTable, PageHeader, Query, StatCard, StatusBadge } from '../components/ui';
import ProductForm from './ProductForm';

const Detail = ({ label, children }) => (
  <div className="flex justify-between gap-4 border-b border-line/60 py-2 text-sm last:border-0">
    <dt className="text-muted">{label}</dt>
    <dd className="text-right font-medium break-words">{children}</dd>
  </div>
);

export default function ProductDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const query = useApi(`products/${id}`);
  const [editing, setEditing] = useState(false);
  const [stock, setStock] = useState(null);
  const [confirming, setConfirming] = useState(false);

  const remove = useSave(() => api.delete(`products/${id}`), {
    onSuccess: (result) => {
      toast.success(result.message);
      setConfirming(false);
      if (!result.archived) navigate('/products', { replace: true });
    },
  });

  return (
    <Query query={query}>
      {({ data: product, movements, sales_last_30_days: sales }) => (
        <>
          <PageHeader title={product.name} back={{ to: '/products', label: 'Products' }} description={`${product.sku} · ${product.category?.name}`}>
            {can('inventory.stock_in') && (
              <Button variant="secondary" icon={ArrowDownToLine} onClick={() => setStock('in')}>
                Stock in
              </Button>
            )}
            {can('inventory.stock_out') && (
              <Button variant="secondary" icon={ArrowUpFromLine} onClick={() => setStock('out')}>
                Stock out
              </Button>
            )}
            {can('inventory.adjust') && (
              <Button variant="secondary" icon={SlidersHorizontal} onClick={() => setStock('adjust')}>
                Adjust
              </Button>
            )}
            {can('products.manage') && (
              <Button icon={Pencil} onClick={() => setEditing(true)}>
                Edit
              </Button>
            )}
            {can('products.delete') && product.status !== 'archived' && (
              <Button variant="danger" icon={Trash2} onClick={() => setConfirming(true)}>
                Delete
              </Button>
            )}
          </PageHeader>

          <div className="grid gap-4 lg:grid-cols-[22rem_1fr]">
            <div className="space-y-4">
              <Card bodyClass="">
                <ProductImage src={product.image_url} name={product.name} category={product.category?.name} className="aspect-square w-full rounded-t-2xl" />
                <div className="p-5">
                  <div className="mb-3 flex flex-wrap gap-2">
                    <StatusBadge value={product.status} />
                    <StatusBadge value={product.stock_state} />
                    {product.age_restricted && <Badge tone="accent">Age restricted</Badge>}
                  </div>
                  {product.description && <p className="mb-3 text-sm whitespace-pre-line text-muted">{product.description}</p>}
                  <dl>
                    <Detail label="Brand">{product.brand?.name || '—'}</Detail>
                    <Detail label="Supplier">{product.supplier?.name || '—'}</Detail>
                    <Detail label="Barcode">{product.barcode || '—'}</Detail>
                    {product.cost_price !== undefined && <Detail label="Purchase price">{money(product.cost_price)}</Detail>}
                    <Detail label="Selling price">{money(product.selling_price)}</Detail>
                    <Detail label="Minimum stock">{number(product.min_stock_level)}</Detail>
                    <Detail label="Expiry tracking">{product.tracks_expiry ? 'Yes' : 'No'}</Detail>
                  </dl>
                </div>
              </Card>
            </div>

            <div className="min-w-0 space-y-4">
              <div className="grid gap-4 sm:grid-cols-3">
                <StatCard
                  label="Available quantity"
                  value={number(product.quantity)}
                  tone={product.stock_state === 'in_stock' ? 'good' : product.stock_state === 'low_stock' ? 'warn' : 'bad'}
                  hint={product.tracks_expiry && product.sellable_quantity !== undefined ? `${number(product.sellable_quantity)} sellable (not expired)` : 'units on hand'}
                />
                <StatCard label="Sold in 30 days" value={number(sales.units)} hint={money(sales.revenue)} />
                <StatCard
                  label={product.cost_price === undefined ? 'Stock retail value' : 'Stock value (cost)'}
                  value={money(product.quantity * (product.cost_price ?? product.selling_price))}
                  hint={product.cost_price === undefined ? undefined : `${money(product.quantity * product.selling_price)} at retail`}
                />
              </div>

              {product.tracks_expiry && (
                <Card title="Lots and expiry dates" subtitle="Sales use the earliest expiry first" bodyClass="">
                  <DataTable
                    rows={product.batches}
                    empty={{ title: 'No stock in any lot' }}
                    columns={[
                      { key: 'batch_code', label: 'Lot' },
                      { key: 'expiry_date', label: 'Expires', render: (b) => date(b.expiry_date) },
                      { key: 'quantity', label: 'Quantity', align: 'right' },
                      { key: 'state', label: 'State', render: (b) => <Badge tone={b.expired ? 'bad' : 'good'}>{b.expired ? 'Expired' : 'Sellable'}</Badge> },
                    ]}
                  />
                </Card>
              )}

              {can('inventory.view') && (
                <Card
                  title="Recent stock movements"
                  bodyClass=""
                  actions={
                    <Button variant="ghost" size="sm" to={`/inventory?tab=movements&product_id=${product.id}`}>
                      Full history
                    </Button>
                  }
                >
                  <MovementTable rows={movements} hideProduct />
                </Card>
              )}

              {can('analytics.view') && (
                <Button variant="secondary" to={`/analytics?product=${product.id}`}>
                  View demand forecast
                </Button>
              )}
            </div>
          </div>

          {editing && <ProductForm product={product} onClose={() => setEditing(false)} />}
          {stock && <StockModal mode={stock} product={product} onClose={() => setStock(null)} />}
          {confirming && (
            <ConfirmDialog
              title="Delete this product?"
              message="A product with sales, purchases or stock history is archived so that records stay intact. A product that was never used is deleted permanently."
              confirmLabel="Delete or archive"
              loading={remove.isPending}
              onConfirm={() => remove.mutate()}
              onClose={() => setConfirming(false)}
            />
          )}
        </>
      )}
    </Query>
  );
}
