import { useState } from 'react';
import { useLocation, useParams } from 'react-router-dom';
import { Ban, CheckCircle2, Printer, ShoppingCart } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useSave } from '../lib/hooks';
import { dateTime, idType, money, number, paymentMethods } from '../lib/format';
import { ConfirmDialog } from '../components/Modal';
import { Button, Card, PageHeader, Query, StatusBadge, cx } from '../components/ui';

const Row = ({ label, value, strong }) => (
  <div className={cx('flex justify-between gap-3', strong && 'text-base font-bold')}>
    <span>{label}</span>
    <span className="text-right tabular-nums">{value}</span>
  </div>
);

const Divider = () => <div className="my-3 border-t border-dashed border-line-strong" />;

const changeGiven = (sale) => sale.payments.reduce((sum, p) => sum + Number(p.change_given), 0);

/** The only part of the page that is sent to the printer (see index.css). */
function Receipt({ sale, store }) {
  return (
    <article className="print-area card mx-auto w-full max-w-sm p-6 font-mono text-xs leading-relaxed">
      <header className="text-center">
        <p className="text-base font-bold">{store.store_name}</p>
        {store.store_address && <p>{store.store_address}</p>}
        {store.store_phone && <p>{store.store_phone}</p>}
      </header>
      <Divider />
      <Row label="Receipt" value={sale.transaction_number} />
      <Row label="Date" value={dateTime(sale.sold_at)} />
      <Row label="Cashier" value={sale.user?.name} />
      {sale.status === 'voided' && <p className="mt-2 border border-bad py-1 text-center text-sm font-bold text-bad">*** VOIDED ***</p>}
      <Divider />
      <ul className="space-y-2">
        {sale.items.map((item) => (
          <li key={item.id}>
            <p className="font-semibold">{item.product_name}</p>
            <Row label={`${number(item.quantity)} × ${money(item.unit_price)}`} value={money(item.line_subtotal)} />
          </li>
        ))}
      </ul>
      <Divider />
      <Row label="Subtotal" value={money(sale.subtotal)} />
      {Number(sale.discount_amount) > 0 && <Row label="Discount" value={`-${money(sale.discount_amount)}`} />}
      {Number(sale.tax_rate) > 0 && <Row label={`Tax (${number(sale.tax_rate, 2)}%)`} value={money(sale.tax_amount)} />}
      <div className="mt-1">
        <Row strong label="TOTAL" value={money(sale.total)} />
      </div>
      <Divider />
      {sale.payments.map((p) => (
        <Row key={p.id} label={`${paymentMethods[p.method]}${p.reference ? ` (${p.reference})` : ''}`} value={money(p.tendered)} />
      ))}
      <Row label="Change" value={money(changeGiven(sale))} />
      <Divider />
      <footer className="text-center">
        {sale.age_check_status === 'verified' && <p>Age verified ({sale.min_age_applied}+)</p>}
        {store.receipt_footer && <p className="mt-1">{store.receipt_footer}</p>}
      </footer>
    </article>
  );
}

const Item = ({ label, children, className }) => (
  <div className={className}>
    <dt className="text-xs text-faint">{label}</dt>
    <dd className="mt-1">{children}</dd>
  </div>
);

export default function SaleDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const location = useLocation();
  const query = useApi(`sales/${id}`);
  const [voiding, setVoiding] = useState(false);
  const [reasonError, setReasonError] = useState('');

  const voidSale = useSave((reason) => api.post(`sales/${id}/void`, { reason }), {
    success: 'Sale voided and stock restored.',
    onSuccess: () => setVoiding(false),
  });

  return (
    <Query query={query}>
      {({ data: sale, store }) => (
        <>
          <PageHeader title={sale.transaction_number} back={{ to: '/sales', label: 'Transactions' }} description={dateTime(sale.sold_at)}>
            {can('sales.void') && sale.status === 'completed' && (
              <Button variant="danger" icon={Ban} onClick={() => setVoiding(true)}>
                Void sale
              </Button>
            )}
            {can('sales.create') && (
              <Button variant="secondary" to="/sales/new" icon={ShoppingCart}>
                New sale
              </Button>
            )}
            <Button icon={Printer} onClick={() => window.print()}>
              Print receipt
            </Button>
          </PageHeader>

          {location.state?.justCompleted && (
            <p className="mb-4 flex items-center gap-2 rounded-xl border border-good/40 bg-good/10 px-4 py-3 text-sm print:hidden" role="status">
              <CheckCircle2 className="size-5 text-good" />
              Sale completed. Change due: <strong>{money(changeGiven(sale))}</strong>
            </p>
          )}

          <div className="grid items-start gap-4 lg:grid-cols-[24rem_1fr]">
            <Receipt sale={sale} store={store} />
            <Card title="Transaction details" className="print:hidden">
              <dl className="grid gap-4 text-sm sm:grid-cols-2">
                <Item label="Status">
                  <StatusBadge value={sale.status} />
                </Item>
                <Item label="Age verification">
                  {sale.age_check_status === 'verified' ? `Verified, ${idType(sale.age_check_id_type)} (minimum ${sale.min_age_applied})` : 'Not required'}
                </Item>
                {Number(sale.discount_amount) > 0 && <Item label="Discount reason">{sale.discount_reason}</Item>}
                {sale.cost_total !== undefined && (
                  <Item label="Gross profit">
                    {sale.status === 'voided' ? '—' : money(Number(sale.subtotal) - Number(sale.discount_amount) - Number(sale.cost_total))}
                  </Item>
                )}
                {sale.status === 'voided' && (
                  <Item label="Voided" className="sm:col-span-2">
                    {dateTime(sale.voided_at)} by {sale.voider?.name}: {sale.void_reason}
                  </Item>
                )}
              </dl>
            </Card>
          </div>

          {voiding && (
            <ConfirmDialog
              title={`Void ${sale.transaction_number}?`}
              message="The sale is removed from revenue and its items return to stock. This cannot be undone."
              confirmLabel="Void sale"
              reason="Reason for voiding"
              loading={voidSale.isPending}
              error={reasonError}
              onConfirm={(reason) => voidSale.mutate(reason, { onError: (e) => setReasonError(e.errors?.reason?.[0] || e.message) })}
              onClose={() => setVoiding(false)}
            />
          )}
        </>
      )}
    </Query>
  );
}
