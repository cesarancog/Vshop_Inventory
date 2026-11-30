import { useState } from 'react';
import { BarChart3, Boxes, Eye, EyeOff, ShieldCheck } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useForm } from '../lib/hooks';
import { Button, Checkbox, Field, Input, cx } from '../components/ui';

const highlights = [
  { icon: Boxes, title: 'Accurate stock', text: 'Every movement recorded, with expiry and low-stock alerts.' },
  { icon: BarChart3, title: 'Clear reporting', text: 'Sales, profit and demand forecasts from your own data.' },
  { icon: ShieldCheck, title: 'Controlled access', text: 'Roles, age verification and a full audit trail.' },
];

export default function Login() {
  const { login } = useAuth();
  const form = useForm({ email: '', password: '', remember: false });
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [visible, setVisible] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setBusy(true);
    setMessage('');
    try {
      await login(form.values);
    } catch (error) {
      form.fail(error);
      if (!error.errors?.email) setMessage(error.message);
      setBusy(false);
    }
  };

  return (
    <div className="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">
      <section className="relative hidden flex-col justify-between overflow-hidden border-r border-line bg-surface p-12 lg:flex">
        <div className="pointer-events-none absolute -top-32 -left-32 size-[28rem] rounded-full bg-accent/20 blur-3xl" />
        <div className="pointer-events-none absolute -right-24 -bottom-24 size-96 rounded-full bg-[#3987e5]/15 blur-3xl" />
        <div className="relative flex items-center gap-3">
          <img src={`${import.meta.env.BASE_URL}favicon.svg`} alt="" className="size-10" />
          <span className="text-lg font-semibold">Vape Shop Inventory</span>
        </div>
        <div className="relative max-w-md">
          <h1 className="text-4xl leading-tight font-semibold tracking-tight">Stock, sales and insight in one place.</h1>
          <ul className="mt-10 space-y-6">
            {highlights.map(({ icon: Icon, title, text }) => (
              <li key={title} className="flex gap-4">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent/15 text-accent-soft ring-1 ring-accent/30">
                  <Icon className="size-5" />
                </span>
                <span>
                  <span className="block text-sm font-semibold">{title}</span>
                  <span className="block text-sm text-muted">{text}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
        <p className="relative text-xs text-faint">For authorised staff only. Sales of age-restricted products require ID verification.</p>
      </section>

      <section className="flex items-center justify-center p-6">
        <form onSubmit={submit} noValidate className="animate-rise w-full max-w-sm">
          <img src={`${import.meta.env.BASE_URL}favicon.svg`} alt="" className="mb-6 size-10 lg:hidden" />
          <h2 className="text-2xl font-semibold tracking-tight">Sign in</h2>
          <p className="mt-1 mb-8 text-sm text-muted">Use the account your administrator created for you.</p>

          {message && (
            <p className="mb-4 rounded-lg border border-bad/40 bg-bad/10 px-3 py-2 text-sm text-bad" role="alert">
              {message}
            </p>
          )}

          <div className="space-y-4">
            <Input label="Email" type="email" autoComplete="username" autoFocus required {...form.bind('email')} error={form.error('email')} />
            <Field label="Password" error={form.error('password')} required>
              {(id) => (
                <div className="relative">
                  <input id={id} className={cx('control pr-10', form.error('password') && 'border-bad')} type={visible ? 'text' : 'password'} autoComplete="current-password" required {...form.bind('password')} />
                  <button type="button" onClick={() => setVisible(!visible)} className="absolute top-1/2 right-3 -translate-y-1/2 text-faint hover:text-ink" aria-label={visible ? 'Hide password' : 'Show password'}>
                    {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                  </button>
                </div>
              )}
            </Field>
            <Checkbox label="Keep me signed in on this device" {...form.check('remember')} />
            <Button type="submit" loading={busy} className="w-full py-2.5">
              Sign in
            </Button>
          </div>
        </form>
      </section>
    </div>
  );
}
