/**
 * Formatting helpers. Currency and time zone come from the server so the
 * screen agrees with reports and receipts.
 */
let currency = 'USD';
let timeZone;

export function configureFormats(options) {
  currency = options.currency || currency;
  timeZone = options.timeZone || timeZone;
}

export const money = (value) => {
  try {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(Number(value || 0));
  } catch {
    return `${currency} ${Number(value || 0).toFixed(2)}`;
  }
};

export const compactMoney = (value) => {
  try {
    return new Intl.NumberFormat(undefined, {
      style: 'currency',
      currency,
      notation: Math.abs(value) >= 10000 ? 'compact' : 'standard',
      maximumFractionDigits: Math.abs(value) >= 10000 ? 1 : 0,
    }).format(Number(value || 0));
  } catch {
    return String(Math.round(value));
  }
};

export const number = (value, digits = 0) =>
  new Intl.NumberFormat(undefined, { maximumFractionDigits: digits }).format(Number(value || 0));

export const percent = (value) => `${number(value, 1)}%`;

export const byFormat = (value, format) => {
  if (value === null || value === undefined) return '—';
  if (format === 'money') return money(value);
  if (format === 'percent') return percent(value);
  if (format === 'number') return number(value, 2);
  return value;
};

/** A calendar date such as 2026-03-14, shown without any time zone shifting. */
export const date = (value) => {
  if (!value) return '—';
  const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString(undefined, {
    timeZone: 'UTC',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
};

export const dateTime = (value) =>
  value
    ? new Date(value).toLocaleString(undefined, { timeZone, dateStyle: 'medium', timeStyle: 'short' })
    : '—';

/** Today in the store's time zone as YYYY-MM-DD. */
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone }).format(new Date());

export const shiftDays = (isoDate, days) => {
  const next = new Date(`${isoDate}T00:00:00Z`);
  next.setUTCDate(next.getUTCDate() + days);
  return next.toISOString().slice(0, 10);
};

export const titleCase = (text) =>
  String(text || '')
    .replace(/[._]/g, ' ')
    .replace(/^\w|\s\w/g, (c) => c.toUpperCase());

export const paymentMethods = {
  cash: 'Cash',
  card: 'Card',
  ewallet: 'E-wallet',
  bank_transfer: 'Bank transfer',
};

const idTypes = {
  national_id: 'National ID',
  drivers_license: "Driver's license",
  passport: 'Passport',
  other_government_id: 'Other government ID',
};

export const idType = (value) => idTypes[value] || titleCase(value);

export const uuid = () =>
  crypto.randomUUID
    ? crypto.randomUUID()
    : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
        (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
      );
