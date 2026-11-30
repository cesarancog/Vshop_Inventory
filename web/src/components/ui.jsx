import { useId } from 'react';
import { ArrowDownRight, ArrowUpRight, ChevronLeft, ChevronRight, CircleAlert, Inbox, LoaderCircle, Search } from 'lucide-react';
import { Link } from 'react-router-dom';
import { number } from '../lib/format';

export const cx = (...classes) => classes.filter(Boolean).join(' ');

const buttonStyles = {
  primary: 'bg-accent text-white hover:bg-accent-hover shadow-lg shadow-accent/20',
  secondary: 'border border-line-strong bg-raised text-ink hover:border-accent/60',
  ghost: 'text-muted hover:bg-raised hover:text-ink',
  danger: 'border border-bad/40 bg-bad/10 text-bad hover:bg-bad/20',
};

export function Button({ variant = 'primary', size = 'md', loading, icon: Icon, to, className, children, ...props }) {
  const classes = cx(
    'inline-flex items-center justify-center gap-2 rounded-lg font-medium whitespace-nowrap transition-colors disabled:cursor-not-allowed disabled:opacity-50',
    size === 'sm' ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2 text-sm',
    buttonStyles[variant],
    className,
  );
  const content = (
    <>
      {loading ? <LoaderCircle className="size-4 animate-spin" /> : Icon && <Icon className="size-4" />}
      {children}
    </>
  );

  if (to) {
    return (
      <Link to={to} className={classes} {...props}>
        {content}
      </Link>
    );
  }

  return (
    <button type="button" className={classes} {...props} disabled={props.disabled || loading}>
      {content}
    </button>
  );
}

export function IconButton({ icon: Icon, label, className, ...props }) {
  return (
    <button
      type="button"
      title={label}
      aria-label={label}
      className={cx('inline-flex size-8 items-center justify-center rounded-lg text-muted hover:bg-raised hover:text-ink disabled:opacity-40', className)}
      {...props}
    >
      <Icon className="size-4" />
    </button>
  );
}

/** Label, control and validation message. Pass a render function to receive the id. */
export function Field({ label, error, hint, required, className, children }) {
  const id = useId();
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-xs font-medium text-muted">
        {label}
        {required && <span className="text-bad"> *</span>}
      </label>
      {children(id)}
      {error ? (
        <p className="mt-1 text-xs text-bad" role="alert">
          {error}
        </p>
      ) : (
        hint && <p className="mt-1 text-xs text-faint">{hint}</p>
      )}
    </div>
  );
}

export function Input({ label, error, hint, className, required, ...props }) {
  return (
    <Field label={label} error={error} hint={hint} required={required} className={className}>
      {(id) => <input id={id} className={cx('control', error && 'border-bad')} required={required} {...props} />}
    </Field>
  );
}

export function Textarea({ label, error, hint, className, required, ...props }) {
  return (
    <Field label={label} error={error} hint={hint} required={required} className={className}>
      {(id) => <textarea id={id} rows={3} className={cx('control', error && 'border-bad')} required={required} {...props} />}
    </Field>
  );
}

export function Select({ label, error, hint, className, required, options, placeholder, children, ...props }) {
  return (
    <Field label={label} error={error} hint={hint} required={required} className={className}>
      {(id) => (
        <select id={id} className={cx('control', error && 'border-bad')} required={required} {...props}>
          {placeholder !== undefined && <option value="">{placeholder}</option>}
          {options?.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
          {children}
        </select>
      )}
    </Field>
  );
}

/** Compact filter drop-down labelled for screen readers. */
export function Filter({ label, options, value, onChange, placeholder, className }) {
  return (
    <select aria-label={label} className={cx('control w-auto', className)} value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
      {placeholder !== undefined && <option value="">{placeholder}</option>}
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  );
}

export function SearchInput({ value, onChange, placeholder = 'Search…', className, ...props }) {
  return (
    <div className={cx('relative min-w-48 flex-1', className)}>
      <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-faint" />
      <input
        type="search"
        aria-label={placeholder}
        className="control pl-9"
        placeholder={placeholder}
        value={value ?? ''}
        onChange={(e) => onChange(e.target.value)}
        {...props}
      />
    </div>
  );
}

export function Checkbox({ label, hint, ...props }) {
  return (
    <label className="flex cursor-pointer items-start gap-2.5 text-sm">
      <input type="checkbox" className="mt-0.5 size-4 accent-accent" {...props} />
      <span>
        {label}
        {hint && <span className="block text-xs text-faint">{hint}</span>}
      </span>
    </label>
  );
}

export function PageHeader({ title, description, children, back }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-4 print:hidden">
      <div className="min-w-0">
        {back && (
          <Link to={back.to} className="mb-1 inline-flex items-center gap-1 text-xs text-muted hover:text-ink">
            <ChevronLeft className="size-3.5" />
            {back.label}
          </Link>
        )}
        <h1 className="text-2xl font-semibold tracking-tight break-words">{title}</h1>
        {description && <p className="mt-1 text-sm text-muted">{description}</p>}
      </div>
      {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
    </div>
  );
}

export function Card({ title, subtitle, actions, className, bodyClass, children }) {
  return (
    <section className={cx('card animate-rise min-w-0', className)}>
      {(title || actions) && (
        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
          <div>
            <h2 className="text-sm font-semibold">{title}</h2>
            {subtitle && <p className="text-xs text-faint">{subtitle}</p>}
          </div>
          {actions}
        </header>
      )}
      <div className={bodyClass ?? 'p-5'}>{children}</div>
    </section>
  );
}

const tones = {
  neutral: 'bg-white/5 text-muted ring-white/10',
  good: 'bg-good/10 text-good ring-good/25',
  warn: 'bg-warn/10 text-warn ring-warn/25',
  bad: 'bg-bad/10 text-bad ring-bad/25',
  accent: 'bg-accent/15 text-accent-soft ring-accent/30',
};

export const Badge = ({ tone = 'neutral', children }) => (
  <span className={cx('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset', tones[tone])}>
    {children}
  </span>
);

const statuses = {
  in_stock: ['good', 'In stock'],
  low_stock: ['warn', 'Low stock'],
  out_of_stock: ['bad', 'Out of stock'],
  active: ['good', 'Active'],
  inactive: ['neutral', 'Inactive'],
  archived: ['neutral', 'Archived'],
  completed: ['good', 'Completed'],
  voided: ['bad', 'Voided'],
  draft: ['neutral', 'Draft'],
  ordered: ['accent', 'Ordered'],
  partial: ['warn', 'Partially received'],
  received: ['good', 'Received'],
  cancelled: ['bad', 'Cancelled'],
  rising: ['good', 'Rising'],
  stable: ['neutral', 'Stable'],
  declining: ['bad', 'Declining'],
  unknown: ['neutral', 'Not enough data'],
  high: ['good', 'High'],
  medium: ['warn', 'Medium'],
  low: ['bad', 'Low'],
};

export const StatusBadge = ({ value }) => {
  const [tone, label] = statuses[value] || ['neutral', value];
  return <Badge tone={tone}>{label}</Badge>;
};

export function StatCard({ label, value, icon: Icon, hint, delta, tone = 'accent', to }) {
  const body = (
    <div className={cx('card animate-rise h-full p-4', to && 'transition-colors hover:border-accent/50')}>
      <div className="flex items-start justify-between gap-3">
        <p className="text-xs font-medium text-muted">{label}</p>
        {Icon && (
          <span className={cx('flex size-8 shrink-0 items-center justify-center rounded-lg ring-1 ring-inset', tones[tone])}>
            <Icon className="size-4" />
          </span>
        )}
      </div>
      <p className="mt-1 text-2xl font-semibold tracking-tight break-words">{value}</p>
      <div className="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-faint">
        {delta !== undefined && delta !== null && (
          <span className={cx('inline-flex items-center gap-0.5 font-medium', delta >= 0 ? 'text-good' : 'text-bad')}>
            {delta >= 0 ? <ArrowUpRight className="size-3.5" /> : <ArrowDownRight className="size-3.5" />}
            {number(Math.abs(delta), 1)}%
          </span>
        )}
        {hint && <span>{hint}</span>}
      </div>
    </div>
  );
  return to ? <Link to={to}>{body}</Link> : body;
}

export const Spinner = ({ label = 'Loading…' }) => (
  <div className="flex items-center justify-center gap-2 py-16 text-sm text-muted" role="status">
    <LoaderCircle className="size-5 animate-spin" />
    {label}
  </div>
);

export const Skeleton = ({ className }) => <div className={cx('animate-pulse rounded-lg bg-raised', className)} />;

export const EmptyState = ({ title = 'Nothing here yet', message, icon: Icon = Inbox, children }) => (
  <div className="flex flex-col items-center gap-2 px-6 py-12 text-center">
    <Icon className="size-8 text-faint" />
    <p className="text-sm font-medium">{title}</p>
    {message && <p className="max-w-md text-sm text-muted">{message}</p>}
    {children}
  </div>
);

export const ErrorState = ({ error, onRetry }) => (
  <EmptyState title="Could not load this data" message={error?.message} icon={CircleAlert}>
    {onRetry && (
      <Button variant="secondary" size="sm" onClick={() => onRetry()}>
        Try again
      </Button>
    )}
  </EmptyState>
);

/** Renders loading and error states for a query, then its data. */
export function Query({ query, children, skeleton }) {
  if (query.isPending) return skeleton || <Spinner />;
  if (query.isError) return <ErrorState error={query.error} onRetry={query.refetch} />;
  return <div className={cx('transition-opacity', query.isPlaceholderData && 'opacity-60')}>{children(query.data)}</div>;
}

export function Tabs({ tabs, value, onChange }) {
  return (
    // The inset shadow draws the rule inside the scroll area, so no vertical scrollbar appears.
    <div className="mb-5 flex gap-1 overflow-x-auto shadow-[inset_0_-1px_0_var(--color-line)] print:hidden" role="tablist">
      {tabs.map((tab) => (
        <button
          key={tab.value}
          type="button"
          role="tab"
          aria-selected={value === tab.value}
          onClick={() => onChange(tab.value)}
          className={cx(
            'flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap',
            value === tab.value ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink',
          )}
        >
          {tab.label}
          {tab.count > 0 && <Badge tone={tab.tone || 'neutral'}>{tab.count}</Badge>}
        </button>
      ))}
    </div>
  );
}

/**
 * columns: [{ key, label, align, className, render(row) }]
 * Columns marked className="hidden md:table-cell" drop out on small screens.
 */
export function DataTable({ columns, rows, rowKey = (row) => row.id, empty, onRowClick }) {
  if (!rows?.length) return <EmptyState {...(empty || { title: 'No records found' })} />;

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-line text-left text-xs text-faint">
            {columns.map((c) => (
              <th key={c.key} scope="col" className={cx('px-4 py-2.5 font-medium whitespace-nowrap', c.align === 'right' && 'text-right', c.className)}>
                {c.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, index) => (
            <tr
              key={rowKey(row, index)}
              onClick={onRowClick ? () => onRowClick(row) : undefined}
              className={cx('border-b border-line/60 last:border-0 hover:bg-raised/60', onRowClick && 'cursor-pointer')}
            >
              {columns.map((c) => (
                <td key={c.key} className={cx('px-4 py-2.5 align-middle', c.align === 'right' && 'text-right tabular-nums', c.className)}>
                  {c.render ? c.render(row) : (row[c.key] ?? '—')}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** Accepts either a Laravel paginator or an API resource collection's meta. */
export function Pagination({ page, onChange }) {
  const meta = page?.meta || page;
  if (!meta || meta.total === 0) return null;

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-xs text-muted print:hidden">
      <span>
        {number(meta.from)}–{number(meta.to)} of {number(meta.total)}
      </span>
      <div className="flex items-center gap-2">
        <Button variant="secondary" size="sm" icon={ChevronLeft} disabled={meta.current_page <= 1} onClick={() => onChange(meta.current_page - 1)}>
          Previous
        </Button>
        <span>
          Page {meta.current_page} of {meta.last_page}
        </span>
        <Button variant="secondary" size="sm" disabled={meta.current_page >= meta.last_page} onClick={() => onChange(meta.current_page + 1)}>
          Next
          <ChevronRight className="size-4" />
        </Button>
      </div>
    </div>
  );
}
