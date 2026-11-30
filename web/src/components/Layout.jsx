import { useEffect, useRef, useState } from 'react';
import { NavLink, Outlet, useLocation, Link } from 'react-router-dom';
import {
  BarChart3, Bell, Boxes, ChevronDown, ClipboardList, KeyRound, LayoutDashboard, LogOut, Menu, Package, ReceiptText,
  ScrollText, Settings, ShoppingCart, Tags, TrendingUp, Truck, Users, X,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useApi } from '../lib/hooks';
import { number } from '../lib/format';
import { IconButton, cx } from './ui';

const NAVIGATION = [
  { items: [{ to: '/', label: 'Dashboard', icon: LayoutDashboard, permission: 'dashboard.view' }] },
  {
    title: 'Sales',
    items: [
      { to: '/sales/new', label: 'New sale', icon: ShoppingCart, permission: 'sales.create' },
      { to: '/sales', label: 'Transactions', icon: ReceiptText, permission: ['sales.create', 'sales.view'], end: true },
    ],
  },
  {
    title: 'Stock',
    items: [
      { to: '/products', label: 'Products', icon: Package, permission: 'products.view' },
      { to: '/catalog', label: 'Categories & brands', icon: Tags, permission: 'catalog.manage' },
      { to: '/inventory', label: 'Inventory', icon: Boxes, permission: 'inventory.view' },
    ],
  },
  {
    title: 'Purchasing',
    items: [
      { to: '/suppliers', label: 'Suppliers', icon: Truck, permission: 'suppliers.view' },
      { to: '/purchases', label: 'Purchase orders', icon: ClipboardList, permission: 'purchases.view' },
    ],
  },
  {
    title: 'Insights',
    items: [
      { to: '/reports', label: 'Reports', icon: BarChart3, permission: 'reports.view' },
      { to: '/analytics', label: 'Sales forecast', icon: TrendingUp, permission: 'analytics.view' },
    ],
  },
  {
    title: 'Administration',
    items: [
      { to: '/users', label: 'Users & roles', icon: Users, permission: 'users.manage' },
      { to: '/audit', label: 'Audit log', icon: ScrollText, permission: 'audit.view' },
      { to: '/settings', label: 'Settings', icon: Settings, permission: 'settings.manage' },
    ],
  },
];

export const allowedLinks = (can) =>
  NAVIGATION.flatMap((section) => section.items).filter((item) => can(...[item.permission].flat()));

function Sidebar({ onNavigate }) {
  const { can, settings } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <div className="flex h-16 shrink-0 items-center gap-3 border-b border-line px-5">
        <img src={`${import.meta.env.BASE_URL}favicon.svg`} alt="" className="size-8" />
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold">{settings.store_name}</p>
          <p className="text-[11px] text-faint">Inventory management</p>
        </div>
      </div>
      <nav className="flex-1 overflow-y-auto px-3 py-4" aria-label="Main">
        {NAVIGATION.map((section, index) => {
          const items = section.items.filter((item) => can(...[item.permission].flat()));
          if (!items.length) return null;
          return (
            <div key={section.title || index} className="mb-4">
              {section.title && <p className="mb-1 px-3 text-[10px] font-semibold tracking-wider text-faint uppercase">{section.title}</p>}
              {items.map(({ to, label, icon: Icon, end }) => (
                <NavLink
                  key={to}
                  to={to}
                  end={end || to === '/'}
                  onClick={onNavigate}
                  className={({ isActive }) =>
                    cx(
                      'mb-0.5 flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                      isActive ? 'bg-accent/15 text-ink ring-1 ring-accent/30 ring-inset' : 'text-muted hover:bg-raised hover:text-ink',
                    )
                  }
                >
                  <Icon className="size-4 shrink-0" />
                  {label}
                </NavLink>
              ))}
            </div>
          );
        })}
      </nav>
    </div>
  );
}

/** A button that opens a small panel and closes on outside click or Escape. */
function Dropdown({ button, children, label }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);
  const location = useLocation();

  useEffect(() => setOpen(false), [location.pathname, location.search]);

  useEffect(() => {
    if (!open) return undefined;
    const outside = (e) => !ref.current.contains(e.target) && setOpen(false);
    const escape = (e) => e.key === 'Escape' && setOpen(false);
    document.addEventListener('pointerdown', outside);
    document.addEventListener('keydown', escape);
    return () => {
      document.removeEventListener('pointerdown', outside);
      document.removeEventListener('keydown', escape);
    };
  }, [open]);

  return (
    <div ref={ref} className="relative">
      <button type="button" aria-label={label} aria-expanded={open} onClick={() => setOpen(!open)} className="flex items-center gap-2 rounded-lg p-1.5 text-muted hover:bg-raised hover:text-ink">
        {button}
      </button>
      {open && (
        <div className="animate-rise absolute right-0 z-40 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-xl border border-line-strong bg-raised p-1.5 shadow-2xl">
          {children}
        </div>
      )}
    </div>
  );
}

function Notifications() {
  const alerts = useApi('inventory/alerts', undefined, { refetchInterval: 60_000 });
  const data = alerts.data;
  const items = data
    ? [
        ...data.out_of_stock.map((p) => ({ key: `o${p.id}`, to: `/products/${p.id}`, tone: 'bg-bad', title: p.name, text: 'Out of stock' })),
        ...data.expiring.map((b) => ({
          key: `e${b.id}`,
          to: `/products/${b.product_id}`,
          tone: b.days_left < 0 ? 'bg-bad' : 'bg-warn',
          title: b.name,
          text: b.days_left < 0 ? `${b.quantity} expired unit(s) in lot ${b.batch_code}` : `Lot ${b.batch_code} expires in ${b.days_left} day(s)`,
        })),
        ...data.low_stock.map((p) => ({ key: `l${p.id}`, to: `/products/${p.id}`, tone: 'bg-warn', title: p.name, text: `Low stock: ${p.quantity} left (minimum ${p.min_stock_level})` })),
      ]
    : [];

  return (
    <Dropdown
      label={`Stock alerts: ${items.length}`}
      button={
        <span className="relative flex size-6 items-center justify-center">
          <Bell className="size-5" />
          {items.length > 0 && (
            <span className="absolute -top-1.5 -right-2 min-w-4 rounded-full bg-bad px-1 text-center text-[10px] leading-4 font-bold text-canvas">{items.length > 99 ? '99+' : items.length}</span>
          )}
        </span>
      }
    >
      <p className="px-3 py-2 text-xs font-semibold">Stock alerts ({number(items.length)})</p>
      {!items.length && <p className="px-3 pb-3 text-xs text-muted">{alerts.isError ? 'Alerts could not be loaded.' : 'All stock levels look healthy.'}</p>}
      <ul className="max-h-80 overflow-y-auto">
        {items.slice(0, 12).map((item) => (
          <li key={item.key}>
            <Link to={item.to} className="flex gap-2.5 rounded-lg px-3 py-2 hover:bg-surface">
              <span className={cx('mt-1.5 size-2 shrink-0 rounded-full', item.tone)} />
              <span className="min-w-0">
                <span className="block truncate text-sm">{item.title}</span>
                <span className="block text-xs text-muted">{item.text}</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
      {items.length > 0 && (
        <Link to="/inventory?tab=alerts" className="block rounded-lg px-3 py-2 text-center text-xs font-medium text-accent-soft hover:bg-surface">
          View all alerts
        </Link>
      )}
    </Dropdown>
  );
}

export function Layout() {
  const { user, can, logout } = useAuth();
  const [drawer, setDrawer] = useState(false);
  const location = useLocation();

  useEffect(() => {
    setDrawer(false);
    window.scrollTo(0, 0);
  }, [location.pathname]);

  return (
    <div className="min-h-screen lg:pl-64">
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-64 border-r border-line bg-surface lg:block print:hidden">
        <Sidebar />
      </aside>

      {drawer && (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation">
          <button type="button" className="absolute inset-0 bg-black/60" aria-label="Close navigation" onClick={() => setDrawer(false)} />
          <aside className="animate-rise absolute inset-y-0 left-0 w-72 max-w-[85vw] border-r border-line bg-surface">
            <IconButton icon={X} label="Close navigation" className="absolute top-4 right-3" onClick={() => setDrawer(false)} />
            <Sidebar onNavigate={() => setDrawer(false)} />
          </aside>
        </div>
      )}

      <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-line bg-canvas/85 px-4 backdrop-blur sm:px-6 print:hidden">
        <div className="flex items-center gap-2">
          <IconButton icon={Menu} label="Open navigation" className="lg:hidden" onClick={() => setDrawer(true)} />
          {can('sales.create') && location.pathname !== '/sales/new' && (
            <Link to="/sales/new" className="hidden items-center gap-2 rounded-lg border border-line-strong px-3 py-1.5 text-xs font-medium text-muted hover:border-accent/60 hover:text-ink sm:inline-flex">
              <ShoppingCart className="size-3.5" /> New sale
            </Link>
          )}
        </div>
        <div className="flex items-center gap-2">
          {can('inventory.view') && <Notifications />}
          <Dropdown
            label="Account menu"
            button={
              <>
                <span className="flex size-8 items-center justify-center rounded-full bg-accent/25 text-xs font-semibold text-accent-soft">
                  {user.name.split(' ').map((n) => n[0]).slice(0, 2).join('')}
                </span>
                <span className="hidden text-left sm:block">
                  <span className="block text-sm leading-4 font-medium text-ink">{user.name}</span>
                  <span className="block text-[11px] text-faint">{user.role.name}</span>
                </span>
                <ChevronDown className="size-4" />
              </>
            }
          >
            <p className="truncate px-3 py-2 text-xs text-muted">{user.email}</p>
            <Link to="/account" className="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface">
              <KeyRound className="size-4" /> Change password
            </Link>
            <button type="button" onClick={logout} className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-bad hover:bg-surface">
              <LogOut className="size-4" /> Sign out
            </button>
          </Dropdown>
        </div>
      </header>

      <main className="mx-auto w-full max-w-[1500px] p-4 sm:p-6">
        <Outlet />
      </main>
    </div>
  );
}
