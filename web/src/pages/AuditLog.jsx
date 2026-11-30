import { useEffect, useState } from 'react';
import { useApi, useDebounced, useFilters } from '../lib/hooks';
import { dateTime, titleCase } from '../lib/format';
import { Modal } from '../components/Modal';
import { Badge, Button, Card, DataTable, Filter, PageHeader, Pagination, Query, SearchInput } from '../components/ui';

const AREAS = ['auth', 'sale', 'stock', 'product', 'category', 'brand', 'supplier', 'purchase', 'user', 'role', 'settings', 'report', 'forecast'];

const tone = (action) => (/failed|refused|voided|deleted/.test(action) ? 'bad' : /created|login/.test(action) ? 'good' : 'accent');

const Values = ({ title, values }) =>
  values && (
    <div>
      <p className="mb-1 text-xs font-medium text-muted">{title}</p>
      <pre className="overflow-x-auto rounded-lg border border-line bg-canvas p-3 text-xs">{JSON.stringify(values, null, 2)}</pre>
    </div>
  );

export default function AuditLog() {
  const [filters, setFilters] = useFilters();
  const [search, setSearch] = useState(filters.search || '');
  const term = useDebounced(search);
  const query = useApi('audit-logs', filters);
  const [entry, setEntry] = useState(null);

  useEffect(() => {
    if (term !== (filters.search || '')) setFilters({ search: term });
  }, [term]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      <PageHeader title="Audit log" description="A permanent record of important activity. Entries cannot be edited." />
      <Card bodyClass="">
        <div className="flex flex-wrap gap-2 border-b border-line p-4">
          <SearchInput value={search} onChange={setSearch} placeholder="Search descriptions" />
          <Filter label="Area" placeholder="All activity" value={filters.action} onChange={(v) => setFilters({ action: v })} options={AREAS.map((a) => ({ value: a, label: titleCase(a) }))} />
          <input type="date" aria-label="From date" className="control w-auto" value={filters.from || ''} onChange={(e) => setFilters({ from: e.target.value })} />
          <input type="date" aria-label="To date" className="control w-auto" value={filters.to || ''} onChange={(e) => setFilters({ to: e.target.value })} />
        </div>
        <Query query={query}>
          {(page) => (
            <>
              <DataTable
                rows={page.data}
                empty={{ title: 'No activity found' }}
                columns={[
                  { key: 'created_at', label: 'Time', render: (l) => <span className="whitespace-nowrap">{dateTime(l.created_at)}</span> },
                  { key: 'user', label: 'User', render: (l) => l.user?.name || 'System', className: 'hidden sm:table-cell' },
                  { key: 'action', label: 'Action', render: (l) => <Badge tone={tone(l.action)}>{titleCase(l.action)}</Badge>, className: 'hidden md:table-cell' },
                  { key: 'description', label: 'Description', render: (l) => <span className="block min-w-52">{l.description}</span> },
                  { key: 'ip_address', label: 'IP address', className: 'hidden xl:table-cell' },
                  { key: 'view', label: '', align: 'right', render: (l) => <Button variant="ghost" size="sm" onClick={() => setEntry(l)}>Details</Button> },
                ]}
              />
              <Pagination page={page} onChange={(p) => setFilters({ page: p })} />
            </>
          )}
        </Query>
      </Card>

      {entry && (
        <Modal title={titleCase(entry.action)} description={dateTime(entry.created_at)} onClose={() => setEntry(null)}>
          <div className="space-y-4 text-sm">
            <p>{entry.description}</p>
            <p className="text-xs text-muted">
              {entry.user?.name || 'System'}
              {entry.ip_address && ` · ${entry.ip_address}`}
              {entry.auditable_type && ` · ${entry.auditable_type} #${entry.auditable_id ?? ''}`}
            </p>
            {entry.user_agent && <p className="text-xs break-words text-faint">{entry.user_agent}</p>}
            <Values title="Before" values={entry.old_values} />
            <Values title="After" values={entry.new_values} />
          </div>
        </Modal>
      )}
    </>
  );
}
