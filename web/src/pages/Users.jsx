import { useEffect, useState } from 'react';
import { Pencil, Plus } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useApi, useDebounced, useFilters, useForm, useSave } from '../lib/hooks';
import { dateTime, number } from '../lib/format';
import { Modal, ModalActions } from '../components/Modal';
import { Badge, Button, Card, Checkbox, DataTable, Filter, IconButton, Input, PageHeader, Pagination, Query, SearchInput, Select, StatusBadge, Tabs } from '../components/ui';

function UserForm({ account, roles, onClose }) {
  const { user: me, refresh } = useAuth();
  const self = account?.id === me.id;
  const form = useForm({
    name: account?.name || '',
    email: account?.email || '',
    password: '',
    role_id: account?.role_id || '',
    is_active: account?.is_active ?? true,
  });

  const save = useSave(
    () => {
      const body = { ...form.values, password: form.values.password || null };
      return account ? api.put(`users/${account.id}`, body) : api.post('users', body);
    },
    {
      success: account ? 'User updated.' : 'User created.',
      onSuccess: () => {
        onClose();
        if (self) refresh();
      },
    },
  );

  return (
    <Modal
      title={account ? 'Edit user' : 'Add user'}
      onClose={onClose}
      onSubmit={() => save.mutate(undefined, { onError: form.fail })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} />}
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <Input label="Full name" required autoFocus maxLength={100} {...form.bind('name')} error={form.error('name')} />
        <Input label="Email" type="email" required autoComplete="off" maxLength={150} {...form.bind('email')} error={form.error('email')} />
        <Select label="Role" required disabled={self} {...form.bind('role_id')} placeholder="Select a role" options={roles.map((r) => ({ value: r.id, label: r.name }))} error={form.error('role_id')} hint={self ? 'You cannot change your own role.' : undefined} />
        <Input
          label={account ? 'New password' : 'Password'}
          type="password"
          autoComplete="new-password"
          required={!account}
          {...form.bind('password')}
          error={form.error('password')}
          hint={account ? 'Leave blank to keep the current one.' : 'At least 10 characters with letters and numbers.'}
        />
        <Checkbox label="Account is active" hint="Inactive users cannot sign in." disabled={self} {...form.check('is_active')} />
      </div>
    </Modal>
  );
}

function Accounts({ roles }) {
  const [filters, setFilters] = useFilters();
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const query = useApi('users', { search: filters.search, role_id: filters.role_id, page: filters.page });
  const [editing, setEditing] = useState(null);

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <Card bodyClass="">
      <div className="flex flex-wrap gap-2 border-b border-line p-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Search name or email" />
        <Filter label="Role" placeholder="All roles" options={roles.map((r) => ({ value: r.id, label: r.name }))} value={filters.role_id} onChange={(v) => setFilters({ role_id: v })} />
        <Button icon={Plus} onClick={() => setEditing({})}>
          Add user
        </Button>
      </div>
      <Query query={query}>
        {(page) => (
          <>
            <DataTable
              rows={page.data}
              columns={[
                { key: 'name', label: 'User', render: (u) => <div className="min-w-40"><p className="font-medium">{u.name}</p><p className="text-xs text-faint">{u.email}</p></div> },
                { key: 'role', label: 'Role', render: (u) => <Badge tone="accent">{u.role?.name}</Badge> },
                { key: 'is_active', label: 'Status', render: (u) => <StatusBadge value={u.is_active ? 'active' : 'inactive'} /> },
                { key: 'last_login_at', label: 'Last sign-in', render: (u) => (u.last_login_at ? dateTime(u.last_login_at) : 'Never'), className: 'hidden md:table-cell' },
                { key: 'actions', label: '', align: 'right', render: (u) => <IconButton icon={Pencil} label={`Edit ${u.name}`} onClick={() => setEditing(u)} /> },
              ]}
            />
            <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
          </>
        )}
      </Query>
      {editing && <UserForm account={editing.id ? editing : null} roles={roles} onClose={() => setEditing(null)} />}
    </Card>
  );
}

const ADMIN_ONLY = ['users.manage', 'settings.manage'];

function RoleCard({ role, permissions }) {
  const locked = role.slug === 'administrator';
  const [selected, setSelected] = useState(role.permissions);
  const [limit, setLimit] = useState(role.max_discount_percent);
  const save = useSave(() => api.put(`roles/${role.id}`, { permissions: selected, max_discount_percent: limit }), {
    success: `${role.name} permissions saved.`,
  });

  const dirty = Number(limit) !== role.max_discount_percent || [...selected].sort().join() !== [...role.permissions].sort().join();
  const groups = Object.entries(Object.groupBy ? Object.groupBy(permissions, (p) => p.group) : permissions.reduce((all, p) => ({ ...all, [p.group]: [...(all[p.group] || []), p] }), {}));
  const toggle = (slug) => setSelected((list) => (list.includes(slug) ? list.filter((s) => s !== slug) : [...list, slug]));

  return (
    <Card
      title={role.name}
      subtitle={`${number(role.users_count)} user(s) · ${role.description}`}
      actions={
        !locked && (
          <Button size="sm" disabled={!dirty} loading={save.isPending} onClick={() => save.mutate()}>
            Save changes
          </Button>
        )
      }
    >
      {locked ? (
        <p className="text-sm text-muted">Administrators always have every permission and can discount up to 100%.</p>
      ) : (
        <Input className="mb-5 max-w-52" label="Maximum discount (%)" type="number" min="0" max="100" step="0.01" value={limit} onChange={(e) => setLimit(e.target.value)} />
      )}
      <div className="mt-4 space-y-5">
        {groups.map(([group, list]) => (
          <fieldset key={group}>
            <legend className="mb-2 text-xs font-semibold tracking-wider text-faint uppercase">{group}</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {list.map((p) => (
                <Checkbox key={p.slug} label={p.name} checked={selected.includes(p.slug)} disabled={locked || ADMIN_ONLY.includes(p.slug)} onChange={() => toggle(p.slug)} />
              ))}
            </div>
          </fieldset>
        ))}
      </div>
    </Card>
  );
}

export default function Users() {
  const [tab, setTab] = useState('users');
  const roles = useApi('roles');

  return (
    <>
      <PageHeader title="Users & roles" description="Accounts and what each role may do." />
      <Tabs value={tab} onChange={setTab} tabs={[{ value: 'users', label: 'Users' }, { value: 'roles', label: 'Roles & permissions' }]} />
      <Query query={roles}>
        {(data) =>
          tab === 'users' ? (
            <Accounts roles={data.roles} />
          ) : (
            <div className="grid items-start gap-4 xl:grid-cols-3">
              {data.roles.map((role) => (
                // Remount when the saved permissions change.
                <RoleCard key={`${role.id}-${role.permissions.join()}-${role.max_discount_percent}`} role={role} permissions={data.permissions} />
              ))}
            </div>
          )
        }
      </Query>
    </>
  );
}
