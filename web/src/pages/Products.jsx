import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { LayoutGrid, List, Pencil, Plus } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters } from '../lib/hooks';
import { money, number } from '../lib/format';
import { ProductImage } from '../components/ProductImage';
import { Button, DataTable, EmptyState, Filter, IconButton, PageHeader, Pagination, Query, SearchInput, Skeleton, StatusBadge, cx } from '../components/ui';
import ProductForm from './ProductForm';

const SORTS = [
  { value: 'name:asc', label: 'Name A–Z' },
  { value: 'name:desc', label: 'Name Z–A' },
  { value: 'selling_price:asc', label: 'Price: low to high' },
  { value: 'selling_price:desc', label: 'Price: high to low' },
  { value: 'quantity:asc', label: 'Stock: low to high' },
  { value: 'quantity:desc', label: 'Stock: high to low' },
  { value: 'created_at:desc', label: 'Newest first' },
];

const savedView = () => {
  try {
    return localStorage.getItem('vshop.productView') || 'grid';
  } catch {
    return 'grid';
  }
};

function ProductCard({ product, onEdit }) {
  return (
    <article className="card animate-rise group relative flex flex-col overflow-hidden transition-colors hover:border-accent/50">
      <Link to={`/products/${product.id}`} className="flex flex-1 flex-col">
        <ProductImage src={product.image_url} name={product.name} category={product.category?.name} className="aspect-[4/3] w-full" />
        <div className="flex flex-1 flex-col gap-1 p-4">
          <p className="text-[11px] font-medium tracking-wide text-accent-soft uppercase">{product.category?.name}</p>
          <h2 className="line-clamp-2 text-sm leading-snug font-semibold">{product.name}</h2>
          <p className="text-xs text-faint">
            {product.sku}
            {product.brand && ` · ${product.brand.name}`}
          </p>
          <div className="mt-auto flex items-end justify-between gap-2 pt-3">
            <div>
              <p className="text-lg font-semibold">{money(product.selling_price)}</p>
              <p className="text-xs text-muted">{number(product.quantity)} in stock</p>
            </div>
            <StatusBadge value={product.status !== 'active' ? product.status : product.stock_state} />
          </div>
        </div>
      </Link>
      {onEdit && (
        <IconButton
          icon={Pencil}
          label={`Edit ${product.name}`}
          onClick={() => onEdit(product)}
          className="absolute top-2 right-2 bg-canvas/80 backdrop-blur sm:opacity-0 sm:group-hover:opacity-100 sm:focus-visible:opacity-100"
        />
      )}
    </article>
  );
}

export default function Products() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const [filters, setFilters] = useFilters({ sort: 'name:asc' });
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const [view, setView] = useState(savedView);
  const [editing, setEditing] = useState(null); // null | 'new' | product
  const options = useApi('options');

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  const [sort, direction] = filters.sort.split(':');
  const query = useApi('products', { ...filters, sort, direction, per_page: view === 'grid' ? 12 : 20 });

  const chooseView = (next) => {
    setView(next);
    try {
      localStorage.setItem('vshop.productView', next);
    } catch {
      // The preference is optional.
    }
  };

  const toOptions = (list = []) => list.map((o) => ({ value: o.id, label: o.name }));
  const filtered = ['search', 'category_id', 'brand_id', 'status', 'stock'].some((key) => filters[key]);

  return (
    <>
      <PageHeader title="Products" description="Catalog, pricing and availability.">
        {can('products.manage') && (
          <Button icon={Plus} onClick={() => setEditing('new')}>
            Add product
          </Button>
        )}
      </PageHeader>

      <div className="mb-4 flex flex-wrap gap-2">
        <SearchInput value={search} onChange={setSearch} placeholder="Search name, SKU or barcode" />
        <Filter label="Category" placeholder="All categories" options={toOptions(options.data?.categories)} value={filters.category_id} onChange={(v) => setFilters({ category_id: v })} />
        <Filter label="Brand" placeholder="All brands" options={toOptions(options.data?.brands)} value={filters.brand_id} onChange={(v) => setFilters({ brand_id: v })} />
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
        <Filter
          label="Status"
          placeholder="Active & inactive"
          value={filters.status}
          onChange={(v) => setFilters({ status: v })}
          options={[
            { value: 'active', label: 'Active' },
            { value: 'inactive', label: 'Inactive' },
            { value: 'archived', label: 'Archived' },
            { value: 'all', label: 'All statuses' },
          ]}
        />
        <Filter label="Sort by" options={SORTS} value={filters.sort} onChange={(v) => setFilters({ sort: v })} />
        <div className="flex rounded-lg border border-line p-0.5">
          <IconButton icon={LayoutGrid} label="Grid view" onClick={() => chooseView('grid')} className={cx(view === 'grid' && 'bg-raised text-ink')} />
          <IconButton icon={List} label="Table view" onClick={() => chooseView('table')} className={cx(view === 'table' && 'bg-raised text-ink')} />
        </div>
      </div>

      <Query
        query={query}
        skeleton={
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            {Array.from({ length: 8 }, (_, i) => (
              <Skeleton key={i} className="h-80" />
            ))}
          </div>
        }
      >
        {(page) => {
          if (!page.data.length) {
            return (
              <div className="card">
                <EmptyState title="No products found" message={filtered ? 'Try different search words or filters.' : 'Add your first product to build the catalog.'} />
              </div>
            );
          }

          if (view === 'grid') {
            return (
              <>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                  {page.data.map((p) => (
                    <ProductCard key={p.id} product={p} onEdit={can('products.manage') ? setEditing : null} />
                  ))}
                </div>
                <div className="card mt-4 [&>div]:border-0">
                  <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
                </div>
              </>
            );
          }

          return (
            <div className="card">
              <DataTable
                rows={page.data}
                onRowClick={(row) => navigate(`/products/${row.id}`)}
                columns={[
                  {
                    key: 'name',
                    label: 'Product',
                    render: (p) => (
                      <div className="flex items-center gap-3">
                        <ProductImage src={p.image_url} name={p.name} category={p.category?.name} className="size-10 shrink-0 rounded-lg" />
                        <div className="min-w-40">
                          <Link to={`/products/${p.id}`} className="font-medium hover:underline">
                            {p.name}
                          </Link>
                          <p className="text-xs text-faint">{p.sku}</p>
                        </div>
                      </div>
                    ),
                  },
                  { key: 'category', label: 'Category', render: (p) => p.category?.name, className: 'hidden md:table-cell' },
                  { key: 'brand', label: 'Brand', render: (p) => p.brand?.name || '—', className: 'hidden xl:table-cell' },
                  ...(can('costs.view') ? [{ key: 'cost_price', label: 'Cost', align: 'right', render: (p) => money(p.cost_price), className: 'hidden lg:table-cell' }] : []),
                  { key: 'selling_price', label: 'Price', align: 'right', render: (p) => money(p.selling_price) },
                  { key: 'quantity', label: 'Stock', align: 'right', render: (p) => number(p.quantity) },
                  { key: 'state', label: 'Availability', render: (p) => <StatusBadge value={p.stock_state} />, className: 'hidden sm:table-cell' },
                  { key: 'status', label: 'Status', render: (p) => <StatusBadge value={p.status} />, className: 'hidden lg:table-cell' },
                  ...(can('products.manage')
                    ? [
                        {
                          key: 'actions',
                          label: '',
                          align: 'right',
                          render: (p) => (
                            <IconButton
                              icon={Pencil}
                              label={`Edit ${p.name}`}
                              onClick={(e) => {
                                e.stopPropagation();
                                setEditing(p);
                              }}
                            />
                          ),
                        },
                      ]
                    : []),
                ]}
              />
              <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
            </div>
          );
        }}
      </Query>

      {editing && <ProductForm product={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={editing === 'new' ? (p) => navigate(`/products/${p.id}`) : undefined} />}
    </>
  );
}
