import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Minus, Plus, ShieldAlert, ShieldCheck, ShoppingCart, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useSave } from '../lib/hooks';
import { idType, money, number, paymentMethods, today, uuid } from '../lib/format';
import { ProductImage } from '../components/ProductImage';
import { Button, Card, Checkbox, EmptyState, IconButton, Input, PageHeader, Pagination, Query, SearchInput, Select, cx } from '../components/ui';

const cents = (value) => Math.round(Number(value || 0) * 100);
const available = (p) => p.sellable_quantity ?? p.quantity;

/** Whole years between two YYYY-MM-DD dates. */
const ageOn = (birth, on) => {
  const [by, bm, bd] = birth.split('-').map(Number);
  const [y, m, d] = on.split('-').map(Number);
  return y - by - (m < bm || (m === bm && d < bd) ? 1 : 0);
};

const newPayment = () => ({ key: uuid(), method: 'cash', amount: '', reference: '' });
const noVerification = { id_type: '', date_of_birth: '', confirmed: false };

function Picker({ cart, onAdd }) {
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState('');
  const [page, setPage] = useState(1);
  const term = useDebounced(search);
  const options = useApi('options');
  const query = useApi('products', { search: term, category_id: category, status: 'active', page, per_page: 12 });

  useEffect(() => setPage(1), [term, category]);

  return (
    <Card bodyClass="p-4">
      <SearchInput
        value={search}
        onChange={setSearch}
        placeholder="Search or scan a barcode, then press Enter"
        autoFocus
        onKeyDown={async (e) => {
          if (e.key !== 'Enter' || !search.trim()) return;
          const found = await api.get('products', { search: search.trim(), status: 'active', per_page: 5 }).catch(() => null);
          const code = search.trim().toLowerCase();
          const match = found?.data.find((p) => p.barcode?.toLowerCase() === code || p.sku.toLowerCase() === code) || (found?.data.length === 1 ? found.data[0] : null);
          if (match) {
            onAdd(match);
            setSearch('');
          }
        }}
      />
      <div className="mt-3 flex gap-2 overflow-x-auto pb-1">
        {[{ id: '', name: 'All' }, ...(options.data?.categories || [])].map((c) => (
          <button
            key={c.id || 'all'}
            type="button"
            onClick={() => setCategory(c.id)}
            className={cx('rounded-full border px-3 py-1 text-xs font-medium whitespace-nowrap', category === c.id ? 'border-accent bg-accent/20 text-ink' : 'border-line text-muted hover:text-ink')}
          >
            {c.name}
          </button>
        ))}
      </div>

      <div className="mt-3">
        <Query query={query}>
          {(result) =>
            !result.data.length ? (
              <EmptyState title="No sellable products found" />
            ) : (
              <>
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-4">
                  {result.data.map((p) => {
                    const inCart = cart.find((l) => l.product.id === p.id)?.quantity || 0;
                    const left = available(p) - inCart;
                    return (
                      <button
                        key={p.id}
                        type="button"
                        disabled={left <= 0}
                        onClick={() => onAdd(p)}
                        className="flex flex-col overflow-hidden rounded-xl border border-line bg-canvas text-left transition-colors hover:border-accent/60 disabled:cursor-not-allowed disabled:opacity-45"
                      >
                        <ProductImage src={p.image_url} name={p.name} category={p.category?.name} className="aspect-[4/3] w-full" />
                        <span className="flex flex-1 flex-col p-2.5">
                          <span className="line-clamp-2 text-xs leading-snug font-medium">{p.name}</span>
                          <span className="mt-auto flex items-end justify-between gap-1 pt-2">
                            <span className="text-sm font-semibold">{money(p.selling_price)}</span>
                            <span className={cx('text-[11px]', left <= 0 ? 'text-bad' : 'text-faint')}>{left <= 0 ? 'None left' : `${number(left)} left`}</span>
                          </span>
                        </span>
                      </button>
                    );
                  })}
                </div>
                <div className="-mx-4 mt-3 -mb-4">
                  <Pagination page={result} onChange={setPage} />
                </div>
              </>
            )
          }
        </Query>
      </div>
    </Card>
  );
}

export default function NewSale() {
  const { user, settings, options, can } = useAuth();
  const navigate = useNavigate();
  const [cart, setCart] = useState([]);
  const [discount, setDiscount] = useState({ type: 'percent', value: '', reason: '' });
  const [payments, setPayments] = useState(() => [newPayment()]);
  const [verification, setVerification] = useState(noVerification);
  const [saleKey, setSaleKey] = useState(uuid);
  const [errors, setErrors] = useState({});

  const canDiscount = can('sales.discount') && settings.discounts_enabled && user.max_discount_percent > 0;
  const items = useMemo(() => cart.map((l) => ({ product_id: l.product.id, quantity: l.quantity })), [cart]);
  const appliedDiscount = canDiscount && Number(discount.value) > 0 ? { type: discount.type, value: Number(discount.value), reason: discount.reason.trim() } : null;

  // Totals always come from the server, which prices from the database.
  const request = useDebounced(JSON.stringify({ items, discount: appliedDiscount && { type: appliedDiscount.type, value: appliedDiscount.value } }), 250);
  const quote = useQuery({
    queryKey: ['quote', request],
    queryFn: () => {
      const body = JSON.parse(request);
      return api.post('sales/quote', body.discount ? body : { items: body.items });
    },
    enabled: items.length > 0 && JSON.parse(request).items.length > 0,
    retry: false,
  });
  const current = request === JSON.stringify({ items, discount: appliedDiscount && { type: appliedDiscount.type, value: appliedDiscount.value } });
  const totals = items.length && current && !quote.isError ? quote.data : null;

  const add = (product) => {
    setErrors({});
    setCart((lines) => {
      const line = lines.find((l) => l.product.id === product.id);
      if (line) return lines.map((l) => (l === line ? { product, quantity: Math.min(l.quantity + 1, available(product)) } : l));
      return available(product) > 0 ? [...lines, { product, quantity: 1 }] : lines;
    });
  };

  const setQuantity = (id, quantity) =>
    setCart((lines) => lines.map((l) => (l.product.id === id ? { ...l, quantity: Math.max(1, Math.min(Math.floor(quantity) || 1, available(l.product))) } : l)));

  const reset = () => {
    setCart([]);
    setDiscount({ type: 'percent', value: '', reason: '' });
    setPayments([newPayment()]);
    setVerification(noVerification);
    setSaleKey(uuid());
    setErrors({});
  };

  // A single payment left blank means "exact amount".
  const exact = payments.length === 1 && payments[0].amount === '';
  const paid = exact ? cents(totals?.total) : payments.reduce((sum, p) => sum + cents(p.amount), 0);
  const cashPaid = payments.filter((p) => p.method === 'cash').reduce((sum, p) => sum + cents(p.amount), 0);
  const balance = totals ? paid - cents(totals.total) : 0;
  const paymentProblem = !totals
    ? null
    : balance < 0
      ? `${money(-balance / 100)} still due`
      : balance > cashPaid && balance > 0
        ? 'Only cash can exceed the amount due'
        : !exact && payments.some((p) => cents(p.amount) <= 0)
          ? 'Enter an amount for every payment'
          : null;

  const restricted = totals?.age_restricted ?? cart.some((l) => l.product.age_restricted);
  const age = verification.date_of_birth.length === 10 ? ageOn(verification.date_of_birth, today()) : null;
  const underage = age !== null && age >= 0 && age < settings.minimum_age;
  const verified = !restricted || (verification.id_type && age !== null && age >= settings.minimum_age && verification.confirmed);
  const needsReason = appliedDiscount && !appliedDiscount.reason;
  const ready = totals && verified && !paymentProblem && !needsReason;

  const save = useSave(
    () =>
      api.post('sales', {
        idempotency_key: saleKey,
        items,
        discount: appliedDiscount,
        payments: payments.map((p) => ({ method: p.method, amount: exact ? totals.total : Number(p.amount), reference: p.reference || null })),
        age_verification: restricted ? verification : null,
      }),
    {
      success: (result) => `Sale ${result.data.transaction_number} completed.`,
      onSuccess: (result) => {
        reset();
        navigate(`/sales/${result.data.id}`, { state: { justCompleted: true } });
      },
    },
  );

  const submit = () => save.mutate(undefined, { onError: (error) => setErrors(error.errors || {}) });

  // The refusal is recorded by the server for the audit trail.
  const refuse = () =>
    api
      .post('sales', { idempotency_key: uuid(), items, payments: [{ method: 'cash', amount: totals?.total || 1 }], age_verification: { ...verification, confirmed: true, id_type: verification.id_type || options.id_types[0] } })
      .catch((error) => setErrors(error.errors || { age_verification: [error.message] }));

  const setPayment = (key, changes) => setPayments((list) => list.map((p) => (p.key === key ? { ...p, ...changes } : p)));
  const error = (key) => errors[key]?.[0];
  const units = cart.reduce((sum, line) => sum + line.quantity, 0);

  return (
    <>
      <PageHeader title="New sale" description="Add products, verify age where required and take payment.">
        {cart.length > 0 && (
          <Button variant="ghost" icon={Trash2} onClick={reset}>
            Clear sale
          </Button>
        )}
      </PageHeader>

      <div className="grid items-start gap-4 xl:grid-cols-[1fr_26rem]">
        <Picker cart={cart} onAdd={add} />

        <div className="space-y-4">
          <Card title={`Cart (${number(units)} ${units === 1 ? 'item' : 'items'})`} bodyClass="">
            {!cart.length ? (
              <EmptyState icon={ShoppingCart} title="The cart is empty" message="Select a product to start the sale." />
            ) : (
              <ul className="divide-y divide-line">
                {cart.map(({ product, quantity }) => (
                  <li key={product.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3">
                    <p className="w-full text-sm leading-snug font-medium">{product.name}</p>
                    <p className="min-w-0 flex-1 text-xs text-faint">{money(product.selling_price)} each</p>
                    <div className="flex items-center rounded-lg border border-line">
                      <IconButton icon={Minus} label="Decrease quantity" disabled={quantity <= 1} onClick={() => setQuantity(product.id, quantity - 1)} />
                      <input
                        aria-label={`Quantity of ${product.name}`}
                        className="w-11 bg-transparent text-center text-sm tabular-nums focus:outline-none"
                        inputMode="numeric"
                        value={quantity}
                        onChange={(e) => setQuantity(product.id, Number(e.target.value.replace(/\D/g, '')))}
                      />
                      <IconButton icon={Plus} label="Increase quantity" disabled={quantity >= available(product)} onClick={() => setQuantity(product.id, quantity + 1)} />
                    </div>
                    <span className="w-20 text-right text-sm font-semibold tabular-nums">{money((cents(product.selling_price) * quantity) / 100)}</span>
                    <IconButton icon={Trash2} label={`Remove ${product.name}`} onClick={() => setCart((l) => l.filter((x) => x.product.id !== product.id))} />
                  </li>
                ))}
              </ul>
            )}
            {error('items') && <p className="px-4 pb-3 text-xs text-bad">{error('items')}</p>}
          </Card>

          {cart.length > 0 && (
            <>
              {canDiscount && (
                <Card title="Discount" subtitle={`Your limit is ${number(user.max_discount_percent)}% of the subtotal`} bodyClass="p-4">
                  <div className="grid grid-cols-2 gap-3">
                    <Select label="Type" value={discount.type} onChange={(e) => setDiscount({ ...discount, type: e.target.value })} options={[{ value: 'percent', label: 'Percent' }, { value: 'amount', label: 'Fixed amount' }]} />
                    <Input label={discount.type === 'percent' ? 'Percent off' : 'Amount off'} type="number" min="0" step="0.01" value={discount.value} onChange={(e) => setDiscount({ ...discount, value: e.target.value })} />
                    {Number(discount.value) > 0 && (
                      <Input className="col-span-2" label="Reason" required maxLength={255} value={discount.reason} onChange={(e) => setDiscount({ ...discount, reason: e.target.value })} />
                    )}
                  </div>
                  {(error('discount') || (quote.isError && appliedDiscount)) && <p className="mt-2 text-xs text-bad">{error('discount') || quote.error.message}</p>}
                </Card>
              )}

              {restricted && (
                <Card bodyClass="p-4" className={cx(underage ? 'border-bad/60' : verified ? 'border-good/50' : 'border-warn/50')}>
                  <div className="mb-3 flex items-center gap-2">
                    {verified ? <ShieldCheck className="size-5 text-good" /> : <ShieldAlert className={cx('size-5', underage ? 'text-bad' : 'text-warn')} />}
                    <div>
                      <h2 className="text-sm font-semibold">{verified ? 'Age verified' : 'Age verification required'}</h2>
                      <p className="text-xs text-faint">Customer must be {settings.minimum_age} or older. The birth date is checked, not stored.</p>
                    </div>
                  </div>
                  <div className="grid grid-cols-2 gap-3">
                    <Select label="ID checked" value={verification.id_type} onChange={(e) => setVerification({ ...verification, id_type: e.target.value })} placeholder="Select ID" options={options.id_types.map((t) => ({ value: t, label: idType(t) }))} />
                    <Input label="Date of birth on ID" type="date" min="1900-01-01" max={today()} value={verification.date_of_birth} onChange={(e) => setVerification({ ...verification, date_of_birth: e.target.value, confirmed: false })} />
                  </div>
                  {underage ? (
                    <div className="mt-3 rounded-lg bg-bad/10 p-3 text-sm text-bad" role="alert">
                      <p className="font-semibold">Do not sell. The customer is {age}.</p>
                      <Button variant="danger" size="sm" className="mt-2" onClick={async () => { await refuse(); reset(); }}>
                        Record refusal and clear sale
                      </Button>
                    </div>
                  ) : (
                    <div className="mt-3">
                      <Checkbox
                        label="I checked the physical ID and it matches the customer"
                        checked={verification.confirmed}
                        onChange={(e) => setVerification({ ...verification, confirmed: e.target.checked })}
                      />
                    </div>
                  )}
                  {error('age_verification') && <p className="mt-2 text-xs text-bad">{error('age_verification')}</p>}
                </Card>
              )}

              <Card title="Payment" bodyClass="p-4">
                <dl className="space-y-1.5 text-sm">
                  <div className="flex justify-between text-muted">
                    <dt>Subtotal</dt>
                    <dd className="tabular-nums">{totals ? money(totals.subtotal) : '…'}</dd>
                  </div>
                  {totals?.discount > 0 && (
                    <div className="flex justify-between text-good">
                      <dt>Discount</dt>
                      <dd className="tabular-nums">−{money(totals.discount)}</dd>
                    </div>
                  )}
                  {totals?.tax_rate > 0 && (
                    <div className="flex justify-between text-muted">
                      <dt>Tax ({number(totals.tax_rate, 2)}%)</dt>
                      <dd className="tabular-nums">{money(totals.tax)}</dd>
                    </div>
                  )}
                  <div className="flex items-baseline justify-between border-t border-line pt-2">
                    <dt className="font-semibold">Total</dt>
                    <dd className="text-2xl font-semibold tabular-nums">{totals ? money(totals.total) : '…'}</dd>
                  </div>
                </dl>
                {quote.isError && !appliedDiscount && <p className="mt-2 text-xs text-bad">{quote.error.message}</p>}

                <div className="mt-4 space-y-3">
                  {payments.map((p, index) => (
                    <div key={p.key} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
                      <Select label={index ? `Payment ${index + 1}` : 'Method'} value={p.method} onChange={(e) => setPayment(p.key, { method: e.target.value })} options={Object.entries(paymentMethods).map(([value, label]) => ({ value, label }))} />
                      <Input label={p.method === 'cash' ? 'Cash received' : 'Amount'} type="number" min="0" step="0.01" placeholder={payments.length === 1 && totals ? totals.total.toFixed(2) : '0.00'} value={p.amount} onChange={(e) => setPayment(p.key, { amount: e.target.value })} />
                      <IconButton icon={Trash2} label="Remove payment" className="mb-0.5" disabled={payments.length === 1} onClick={() => setPayments((l) => l.filter((x) => x.key !== p.key))} />
                      {p.method !== 'cash' && (
                        <Input className="col-span-3" label="Reference number" maxLength={100} value={p.reference} onChange={(e) => setPayment(p.key, { reference: e.target.value })} />
                      )}
                    </div>
                  ))}
                  {payments.length < 5 && (
                    <Button
                      variant="ghost"
                      size="sm"
                      icon={Plus}
                      onClick={() => setPayments((l) => [...l.map((p, i) => (exact && i === 0 ? { ...p, amount: totals ? String(totals.total) : '' } : p)), { ...newPayment(), method: 'card' }])}
                    >
                      Split payment
                    </Button>
                  )}
                </div>

                {totals && (
                  <p className={cx('mt-3 flex justify-between text-sm font-medium', paymentProblem ? 'text-warn' : 'text-good')}>
                    <span>{paymentProblem || 'Change due'}</span>
                    {!paymentProblem && <span className="tabular-nums">{money(Math.max(0, balance) / 100)}</span>}
                  </p>
                )}
                {error('payments') && <p className="mt-2 text-xs text-bad">{error('payments')}</p>}

                <Button className="mt-4 w-full py-3" disabled={!ready} loading={save.isPending} onClick={submit}>
                  Complete sale {totals && `· ${money(totals.total)}`}
                </Button>
                {totals && !ready && (
                  <p className="mt-2 text-center text-xs text-faint">
                    {!verified ? 'Complete the age verification to continue.' : needsReason ? 'Give a reason for the discount.' : paymentProblem}
                  </p>
                )}
              </Card>
            </>
          )}
        </div>
      </div>
    </>
  );
}
