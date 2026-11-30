import { Link } from 'react-router-dom';
import { date, dateTime, money, number, titleCase } from '../lib/format';
import { Badge, DataTable, cx } from './ui';

const references = { Sale: 'sales', Purchase: 'purchases' };

/** Rows of the stock ledger. */
export function MovementTable({ rows, hideProduct, showCost }) {
  return (
    <DataTable
      rows={rows}
      empty={{ title: 'No stock movements', message: 'Deliveries, sales and adjustments appear here.' }}
      columns={[
        { key: 'occurred_at', label: 'Date', render: (m) => <span className="whitespace-nowrap">{dateTime(m.occurred_at)}</span> },
        ...(hideProduct
          ? []
          : [
              {
                key: 'product',
                label: 'Product',
                render: (m) => (
                  <div className="min-w-40">
                    <Link to={`/products/${m.product_id}`} className="font-medium hover:underline">
                      {m.product?.name}
                    </Link>
                    <p className="text-xs text-faint">{m.product?.sku}</p>
                  </div>
                ),
              },
            ]),
        { key: 'type', label: 'Type', render: (m) => <Badge tone={m.quantity > 0 ? 'good' : 'accent'}>{titleCase(m.type)}</Badge> },
        {
          key: 'quantity',
          label: 'Change',
          align: 'right',
          render: (m) => (
            <span className={cx('font-semibold', m.quantity > 0 ? 'text-good' : 'text-bad')}>
              {m.quantity > 0 ? '+' : ''}
              {number(m.quantity)}
            </span>
          ),
        },
        { key: 'quantity_after', label: 'Balance', align: 'right', render: (m) => number(m.quantity_after) },
        ...(showCost ? [{ key: 'unit_cost', label: 'Unit cost', align: 'right', render: (m) => money(m.unit_cost), className: 'hidden xl:table-cell' }] : []),
        {
          key: 'details',
          label: 'Details',
          className: 'hidden lg:table-cell',
          render: (m) => {
            const path = references[m.reference_type];
            const parts = [m.reason && titleCase(m.reason), m.batch && `Lot ${m.batch.batch_code} (exp. ${date(m.batch.expiry_date)})`, m.notes].filter(Boolean);
            return (
              <div className="max-w-72 text-xs text-muted">
                {parts.join(' · ')}
                {path && (
                  <Link to={`/${path}/${m.reference_id}`} className="block text-accent-soft hover:underline">
                    View {m.reference_type.toLowerCase()}
                  </Link>
                )}
              </div>
            );
          },
        },
        { key: 'user', label: 'By', render: (m) => m.user?.name, className: 'hidden md:table-cell' },
      ]}
    />
  );
}
