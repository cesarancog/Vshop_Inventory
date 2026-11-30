import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useForm, useSave } from '../lib/hooks';
import { Button, Card, Checkbox, Input, PageHeader } from '../components/ui';

export default function Settings() {
  const { settings, refresh } = useAuth();
  const form = useForm(settings);
  const save = useSave(() => api.put('settings', { ...form.values, currency_code: String(form.values.currency_code).toUpperCase() }), {
    success: 'Settings saved.',
    onSuccess: refresh,
  });

  return (
    <form
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        save.mutate(undefined, { onError: form.fail });
      }}
      className="max-w-3xl"
    >
      <PageHeader title="Settings" description="Store details and sales rules.">
        <Button type="submit" loading={save.isPending}>
          Save settings
        </Button>
      </PageHeader>

      <div className="space-y-4">
        <Card title="Store" subtitle="Shown on receipts and reports">
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Store name" required maxLength={100} {...form.bind('store_name')} error={form.error('store_name')} />
            <Input label="Phone" maxLength={40} {...form.bind('store_phone')} error={form.error('store_phone')} />
            <Input className="sm:col-span-2" label="Address" maxLength={255} {...form.bind('store_address')} error={form.error('store_address')} />
            <Input className="sm:col-span-2" label="Receipt footer" maxLength={255} {...form.bind('receipt_footer')} error={form.error('receipt_footer')} />
            <Input label="Currency code" required maxLength={3} {...form.bind('currency_code')} error={form.error('currency_code')} hint="Three letters, e.g. USD, PHP, EUR. Amounts are not converted." />
          </div>
        </Card>

        <Card title="Sales rules" subtitle="Check the laws that apply where you trade">
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Minimum purchase age" type="number" min="18" max="99" required {...form.bind('minimum_age')} error={form.error('minimum_age')} hint="Enforced on every age-restricted sale." />
            <Input label="Tax rate (%)" type="number" min="0" max="100" step="0.01" required {...form.bind('tax_rate')} error={form.error('tax_rate')} hint="Added to the discounted subtotal. 0 hides tax." />
            <Input label="Expiry warning (days)" type="number" min="1" max="365" required {...form.bind('expiry_warning_days')} error={form.error('expiry_warning_days')} />
            <div className="self-center">
              <Checkbox label="Allow discounts" hint="Turn off where discounting these products is not permitted." {...form.check('discounts_enabled')} />
            </div>
          </div>
        </Card>
      </div>
    </form>
  );
}
