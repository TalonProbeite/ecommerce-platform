import { createBrowserRouter, Navigate, useLocation } from 'react-router-dom'
import { ProtectedRoute } from '@/components/auth/protected-route'
import { AppLayout } from '@/components/layout/app-layout'
import { RouteError } from '@/components/common/route-error'
import { CATALOG_PATH } from '@/lib/catalog/routes'
import { ROUTES } from './routes'

function LegacyCatalogRedirect() {
  const location = useLocation()
  return <Navigate to={{ pathname: CATALOG_PATH, search: location.search }} replace />
}

export const router = createBrowserRouter([
  {
    element: <AppLayout />,
    errorElement: <AppLayout><RouteError /></AppLayout>,
    children: [
      { path: ROUTES.home, lazy: async () => ({ Component: (await import('@/pages/root-page')).RootPage }) },
      { path: ROUTES.login, lazy: async () => ({ Component: (await import('@/pages/login-page')).LoginPage }) },
      { path: ROUTES.register, lazy: async () => ({ Component: (await import('@/pages/register-page')).RegisterPage }) },
      { path: ROUTES.oauthSuccess, lazy: async () => ({ Component: (await import('@/pages/oauth-success-page')).OAuthSuccessPage }) },
      { path: ROUTES.oauthComplete, lazy: async () => ({ Component: (await import('@/pages/oauth-complete-page')).OAuthCompletePage }) },
      { path: ROUTES.verifyEmail, lazy: async () => ({ Component: (await import('@/pages/verify-email-page')).VerifyEmailPage }) },
      // The catalog is public on the backend; guests may browse it.
      { path: CATALOG_PATH, lazy: async () => ({ Component: (await import('@/pages/catalog-page')).CatalogPage }) },
      { path: `${CATALOG_PATH}/:id`, lazy: async () => ({ Component: (await import('@/pages/equipment-page')).EquipmentPage }) },
      // The old SPA path collides with the /catalog API prefix; keep a client-side redirect.
      { path: '/catalog', element: <LegacyCatalogRedirect /> },
      { path: '/catalog/*', element: <LegacyCatalogRedirect /> },
      {
        element: <ProtectedRoute />,
        children: [
          { path: ROUTES.aiFinder, lazy: async () => ({ Component: (await import('@/pages/ai-finder-page')).AiFinderPage }) },
          { path: `${ROUTES.checkout}/*`, lazy: async () => ({ Component: (await import('@/pages/checkout-page')).CheckoutPage }) },
          { path: ROUTES.orders, lazy: async () => ({ Component: (await import('@/pages/orders-page')).OrdersPage }) },
          { path: `${ROUTES.orders}/:id`, lazy: async () => ({ Component: (await import('@/pages/order-detail-page')).OrderDetailPage }) },
          { path: `${ROUTES.orders}/:id/pay`, lazy: async () => ({ Component: (await import('@/pages/order-payment-page')).OrderPaymentPage }) },
        ],
      },
      {
        element: <ProtectedRoute />,
        children: [
          { path: ROUTES.manageOrders, lazy: async () => ({ Component: (await import('@/pages/manage-orders-page')).ManageOrdersPage }) },
          { path: `${ROUTES.manageOrders}/:id`, lazy: async () => ({ Component: (await import('@/pages/manage-order-detail-page')).ManageOrderDetailPage }) },
          { path: ROUTES.manageCatalog, lazy: async () => ({ Component: (await import('@/pages/manage-catalog-page')).ManageCatalogPage }) },
        ],
      },
      {
        element: <ProtectedRoute />,
        children: [
          { path: ROUTES.profile, lazy: async () => ({ Component: (await import('@/pages/profile-page')).ProfilePage }) },
        ],
      },
      {
        element: <ProtectedRoute roles={['admin', 'store_manager']} />,
        children: [
          { path: ROUTES.admin, lazy: async () => ({ Component: (await import('@/pages/admin-page')).AdminPage }) },
        ],
      },
      {
        element: <ProtectedRoute feature="orders.manage.all" />,
        children: [
          { path: ROUTES.adminOrders, lazy: async () => ({ Component: (await import('@/pages/admin-orders-page')).AdminOrdersPage }) },
          { path: `${ROUTES.adminOrders}/:id`, lazy: async () => ({ Component: (await import('@/pages/admin-order-detail-page')).AdminOrderDetailPage }) },
        ],
      },
      {
        element: <ProtectedRoute feature="orders.read.all" />,
        children: [
          { path: ROUTES.analyticsOrders, lazy: async () => ({ Component: (await import('@/pages/analytics-orders-page')).AnalyticsOrdersPage }) },
          { path: `${ROUTES.analyticsOrders}/:id`, lazy: async () => ({ Component: (await import('@/pages/analytics-order-detail-page')).AnalyticsOrderDetailPage }) },
        ],
      },
      {
        element: <ProtectedRoute feature="overdue.read" />,
        children: [
          { path: ROUTES.analyticsOverdue, lazy: async () => ({ Component: (await import('@/pages/analytics-overdue-page')).AnalyticsOverduePage }) },
        ],
      },
      {
        element: <ProtectedRoute roles={['admin', 'analyst']} />,
        children: [
          { path: ROUTES.notifications, lazy: async () => ({ Component: (await import('@/pages/notifications-page')).NotificationsPage }) },
        ],
      },
      {
        element: <ProtectedRoute roles={['admin', 'analyst']} />,
        children: [
          { path: ROUTES.analytics, lazy: async () => ({ Component: (await import('@/pages/analytics-page')).AnalyticsPage }) },
        ],
      },
      { path: '*', lazy: async () => ({ Component: (await import('@/pages/not-found-page')).NotFoundPage }) },
    ],
  },
])
