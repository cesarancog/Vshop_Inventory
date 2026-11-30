import { useState } from 'react';
import { X } from 'lucide-react';
import { useApi, useDebounced } from '../lib/hooks';
import { number } from '../lib/format';
import { ProductImage } from './ProductImage';
import { Field, IconButton, Spinner } from './ui';

/** Type-ahead product search. `value` is the selected product object or null. */
export function ProductPicker({ label = 'Product', required = true, value, onChange, error, exclude = [] }) {
  const [term, setTerm] = useState('');
  const [open, setOpen] = useState(false);
  const search = useDebounced(term);
  const results = useApi('products', { search, per_page: 8 }, { enabled: open && !value });
  const matches = results.data?.data.filter((p) => !exclude.includes(p.id)) || [];
  // Results lag behind typing; Enter must not pick from the previous search.
  const settled = search === term && !results.isPlaceholderData;

  const choose = (product) => {
    onChange(product);
    setTerm('');
    setOpen(false);
  };

  return (
    <Field label={label} error={error} required={required}>
      {(id) =>
        value ? (
          <div className="flex items-center gap-3 rounded-lg border border-line bg-canvas p-2">
            <ProductImage src={value.image_url} name={value.name} category={value.category?.name} className="size-10 rounded-md" />
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium">{value.name}</p>
              <p className="text-xs text-faint">
                {value.sku} · {number(value.quantity)} on hand
              </p>
            </div>
            <IconButton icon={X} label="Choose another product" onClick={() => onChange(null)} />
          </div>
        ) : (
          <div
            onBlur={(e) => {
              if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false);
            }}
          >
            <input
              id={id}
              className="control"
              placeholder="Search by name, SKU or barcode"
              value={term}
              autoComplete="off"
              onFocus={() => setOpen(true)}
              onChange={(e) => {
                setTerm(e.target.value);
                setOpen(true);
              }}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  if (settled && matches[0]) choose(matches[0]);
                }
              }}
            />
            {open && (
              <ul className="mt-1 max-h-60 overflow-y-auto rounded-lg border border-line-strong bg-raised">
                {results.isPending && <Spinner />}
                {!results.isPending && !matches.length && <li className="p-3 text-xs text-muted">No matching products.</li>}
                {matches.map((product) => (
                  <li key={product.id}>
                    <button
                      type="button"
                      className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-accent/15"
                      onClick={() => choose(product)}
                    >
                      <span className="min-w-0 truncate">{product.name}</span>
                      <span className="shrink-0 text-xs text-faint">
                        {product.sku} · {number(product.quantity)}
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )
      }
    </Field>
  );
}
