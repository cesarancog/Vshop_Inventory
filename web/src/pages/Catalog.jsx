import { useState } from 'react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import { useApi, useForm, useSave } from '../lib/hooks';
import { number } from '../lib/format';
import { ConfirmDialog, Modal, ModalActions } from '../components/Modal';
import { Badge, Button, Card, Checkbox, DataTable, IconButton, Input, PageHeader, Query, StatusBadge, Textarea } from '../components/ui';

const KINDS = {
  categories: { one: 'category', title: 'Categories', hint: 'Group products, e.g. Vape Kits or Replacement Coils.', restricted: true },
  brands: { one: 'brand', title: 'Brands', hint: 'Manufacturers and labels you stock.' },
};

function Editor({ kind, record, onClose }) {
  const config = KINDS[kind];
  const form = useForm({
    name: record?.name || '',
    description: record?.description || '',
    is_active: record?.is_active ?? true,
    ...(config.restricted ? { age_restricted: record?.age_restricted ?? true } : {}),
  });
  const save = useSave(() => (record ? api.put(`${kind}/${record.id}`, form.values) : api.post(kind, form.values)), {
    success: `Saved the ${config.one}.`,
    onSuccess: onClose,
  });

  return (
    <Modal
      title={`${record ? 'Edit' : 'Add'} ${config.one}`}
      size="sm"
      onClose={onClose}
      onSubmit={() => save.mutate(undefined, { onError: form.fail })}
      footer={<ModalActions onClose={onClose} loading={save.isPending} />}
    >
      <div className="space-y-4">
        <Input label="Name" required maxLength={100} autoFocus {...form.bind('name')} error={form.error('name')} />
        <Textarea label="Description" maxLength={255} {...form.bind('description')} error={form.error('description')} />
        {config.restricted && <Checkbox label="Age restricted by default" hint="Applied to new products in this category." {...form.check('age_restricted')} />}
        <Checkbox label="Active" hint="Inactive entries are hidden when adding products." {...form.check('is_active')} />
      </div>
    </Modal>
  );
}

function Section({ kind }) {
  const config = KINDS[kind];
  const query = useApi(kind);
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const remove = useSave(() => api.delete(`${kind}/${deleting.id}`), {
    success: `Deleted the ${config.one}.`,
    onSuccess: () => setDeleting(null),
  });

  return (
    <Card
      title={config.title}
      subtitle={config.hint}
      bodyClass=""
      actions={
        <Button size="sm" icon={Plus} onClick={() => setEditing({})}>
          Add {config.one}
        </Button>
      }
    >
      <Query query={query}>
        {({ data }) => (
          <DataTable
            rows={data}
            columns={[
              {
                key: 'name',
                label: 'Name',
                render: (r) => (
                  <div>
                    <p className="font-medium">{r.name}</p>
                    {r.description && <p className="text-xs text-faint">{r.description}</p>}
                  </div>
                ),
              },
              { key: 'products_count', label: 'Products', align: 'right', render: (r) => number(r.products_count) },
              ...(config.restricted
                ? [{ key: 'age', label: 'Age rule', render: (r) => <Badge tone={r.age_restricted ? 'accent' : 'neutral'}>{r.age_restricted ? 'Restricted' : 'Open'}</Badge>, className: 'hidden sm:table-cell' }]
                : []),
              { key: 'status', label: 'Status', render: (r) => <StatusBadge value={r.is_active ? 'active' : 'inactive'} /> },
              {
                key: 'actions',
                label: '',
                align: 'right',
                render: (r) => (
                  <div className="flex justify-end">
                    <IconButton icon={Pencil} label={`Edit ${r.name}`} onClick={() => setEditing(r)} />
                    <IconButton
                      icon={Trash2}
                      label={r.products_count ? 'Has products, cannot be deleted' : `Delete ${r.name}`}
                      disabled={r.products_count > 0}
                      onClick={() => setDeleting(r)}
                    />
                  </div>
                ),
              },
            ]}
          />
        )}
      </Query>

      {editing && <Editor kind={kind} record={editing.id ? editing : null} onClose={() => setEditing(null)} />}
      {deleting && (
        <ConfirmDialog
          title={`Delete ${deleting.name}?`}
          message="This cannot be undone."
          confirmLabel="Delete"
          loading={remove.isPending}
          onConfirm={() => remove.mutate()}
          onClose={() => setDeleting(null)}
        />
      )}
    </Card>
  );
}

export default function Catalog() {
  return (
    <>
      <PageHeader title="Categories & brands" description="Organise the product catalog." />
      <div className="grid items-start gap-4 xl:grid-cols-2">
        <Section kind="categories" />
        <Section kind="brands" />
      </div>
    </>
  );
}
