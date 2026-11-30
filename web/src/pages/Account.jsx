import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useForm, useSave } from '../lib/hooks';
import { Button, Card, Input, PageHeader } from '../components/ui';

const empty = { current_password: '', password: '', password_confirmation: '' };

export default function Account() {
  const { user } = useAuth();
  const form = useForm(empty);
  const save = useSave(() => api.put('password', form.values), {
    success: 'Password changed. Other sessions were signed out.',
    onSuccess: () => form.setValues(empty),
  });

  return (
    <div className="max-w-md">
      <PageHeader title="Change password" description={`${user.name} · ${user.email}`} />
      <Card>
        <form
          noValidate
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            save.mutate(undefined, { onError: form.fail });
          }}
        >
          <Input label="Current password" type="password" autoComplete="current-password" required {...form.bind('current_password')} error={form.error('current_password')} />
          <Input label="New password" type="password" autoComplete="new-password" required {...form.bind('password')} error={form.error('password')} hint="At least 10 characters with letters and numbers." />
          <Input label="Confirm new password" type="password" autoComplete="new-password" required {...form.bind('password_confirmation')} error={form.error('password_confirmation')} />
          <Button type="submit" loading={save.isPending}>
            Update password
          </Button>
        </form>
      </Card>
    </div>
  );
}
