import { Component, Suspense, lazy } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { Lock, ServerOff } from 'lucide-react';
import { useAuth } from './context/AuthContext';
import { Layout, allowedLinks } from './components/Layout';
import { Button, EmptyState, Spinner } from './components/ui';
import Login from './pages/Login';

const Dashboard = lazy(() => import('./pages/Dashboard'));
const Products = lazy(() => import('./pages/Products'));
const ProductDetail = lazy(() => import('./pages/ProductDetail'));
const Catalog = lazy(() => import('./pages/Catalog'));
const Inventory = lazy(() => import('./pages/Inventory'));
const NewSale = lazy(() => import('./pages/NewSale'));
const Sales = lazy(() => import('./pages/Sales'));
const SaleDetail = lazy(() => import('./pages/SaleDetail'));
const Reports = lazy(() => import('./pages/Reports'));
const Analytics = lazy(() => import('./pages/Analytics'));
const Suppliers = lazy(() => import('./pages/Suppliers'));
const SupplierDetail = lazy(() => import('./pages/SupplierDetail'));
const Purchases = lazy(() => import('./pages/Purchases'));
const PurchaseForm = lazy(() => import('./pages/PurchaseForm'));
const PurchaseDetail = lazy(() => import('./pages/PurchaseDetail'));
const Users = lazy(() => import('./pages/Users'));
const AuditLog = lazy(() => import('./pages/AuditLog'));
const Settings = lazy(() => import('./pages/Settings'));
const Account = lazy(() => import('./pages/Account'));

/** Hides screens the role cannot use. The API enforces the same rules. */
function Require({ any, children }) {
  const { can } = useAuth();

  if (!can(...any)) {
    return <EmptyState icon={Lock} title="Access restricted" message="Your role does not include this section. Ask an administrator if you need it." />;
  }

  return children;
}

function Home() {
  const { can } = useAuth();
  if (can('dashboard.view')) return <Dashboard />;
  const first = allowedLinks(can).find((link) => link.to !== '/');
  return first ? <Navigate to={first.to} replace /> : <EmptyState icon={Lock} title="No access" message="Your role has no permissions yet." />;
}

class ErrorBoundary extends Component {
  state = { failed: false };

  static getDerivedStateFromError() {
    return { failed: true };
  }

  render() {
    if (!this.state.failed) return this.props.children;
    return (
      <EmptyState title="Something went wrong on this screen" message="Reload the page to continue. Nothing you saved has been lost.">
        <Button onClick={() => window.location.reload()}>Reload</Button>
      </EmptyState>
    );
  }
}

const routes = [
  ['products', ['products.view'], <Products />],
  ['products/:id', ['products.view'], <ProductDetail />],
  ['catalog', ['catalog.manage'], <Catalog />],
  ['inventory', ['inventory.view'], <Inventory />],
  ['sales/new', ['sales.create'], <NewSale />],
  ['sales', ['sales.create', 'sales.view'], <Sales />],
  ['sales/:id', ['sales.create', 'sales.view'], <SaleDetail />],
  ['reports', ['reports.view'], <Reports />],
  ['analytics', ['analytics.view'], <Analytics />],
  ['suppliers', ['suppliers.view'], <Suppliers />],
  ['suppliers/:id', ['suppliers.view'], <SupplierDetail />],
  ['purchases', ['purchases.view'], <Purchases />],
  ['purchases/new', ['purchases.manage'], <PurchaseForm />],
  ['purchases/:id', ['purchases.view'], <PurchaseDetail />],
  ['purchases/:id/edit', ['purchases.manage'], <PurchaseForm />],
  ['users', ['users.manage'], <Users />],
  ['audit', ['audit.view'], <AuditLog />],
  ['settings', ['settings.manage'], <Settings />],
];

export default function App() {
  const { status, signedOut, refresh } = useAuth();
  const location = useLocation();

  if (status === 'loading') return <Spinner label="Starting…" />;

  if (status === 'offline') {
    return (
      <EmptyState icon={ServerOff} title="The server is not responding" message="Start the API (php artisan serve) and the database, then try again.">
        <Button onClick={refresh}>Try again</Button>
      </EmptyState>
    );
  }

  if (status === 'guest') {
    return (
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="*" element={<Navigate to="/login" replace state={signedOut ? null : { from: location }} />} />
      </Routes>
    );
  }

  return (
    <Routes>
      <Route path="/login" element={<Navigate to={location.state?.from?.pathname || '/'} replace />} />
      <Route element={<Layout />}>
        {[['', null, <Home />], ...routes, ['account', null, <Account />]].map(([path, any, element]) => (
          <Route
            key={path || 'home'}
            path={path}
            element={
              // Keyed by path so an error on one screen does not stick to the next.
              <ErrorBoundary key={location.pathname}>
                <Suspense fallback={<Spinner />}>{any ? <Require any={any}>{element}</Require> : element}</Suspense>
              </ErrorBoundary>
            }
          />
        ))}
        <Route path="*" element={<EmptyState title="Page not found" message="The address does not match any screen."><Button to="/">Go home</Button></EmptyState>} />
      </Route>
    </Routes>
  );
}
