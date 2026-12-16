import { useState } from 'react'
import { OrderErrorPanel } from '@/components/orders/order-error-panel'
import { PageHeader } from '@/components/common/page-header'
import {
  AnalyticsDashboardContent,
  AnalyticsDashboardSkeleton,
} from '@/components/analytics/analytics-dashboard'
import { AnalyticsFilterForm } from '@/components/analytics/analytics-filters'
import { useAnalyticsDashboard } from '@/hooks/use-analytics-dashboard'
import {
  defaultAnalyticsFilters,
  normalizeAnalyticsFilters,
  validateAnalyticsFilters,
  type AnalyticsFilterErrors,
} from '@/lib/analytics'
import { useAuthStore } from '@/store/auth-store'
import type { AnalyticsFilters } from '@/types/analytics'

function AnalyticsForbidden() {
  return (
    <div className="mx-auto max-w-3xl px-4 py-16" role="alert">
      <h1 className="text-3xl font-bold">Forbidden</h1>
      <p className="mt-3 text-muted-foreground">Your account does not have permission to access this page.</p>
    </div>
  )
}

function AnalyticsDashboardView() {
  const [draft, setDraft] = useState<AnalyticsFilters>(() => defaultAnalyticsFilters())
  const [applied, setApplied] = useState<AnalyticsFilters>(() => defaultAnalyticsFilters())
  const [errors, setErrors] = useState<AnalyticsFilterErrors>({})
  const { state, reload } = useAnalyticsDashboard(applied)

  function apply() {
    const normalized = normalizeAnalyticsFilters(draft)
    const nextErrors = validateAnalyticsFilters(normalized)
    setErrors(nextErrors)
    if (Object.values(nextErrors).some(Boolean)) return
    setDraft(normalized)
    setApplied(normalized)
  }

  function reset() {
    const next = defaultAnalyticsFilters()
    setDraft(next)
    setApplied(next)
    setErrors({})
  }

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <PageHeader
        title="Analytics"
        description="Registration growth, order funnel, revenue and search insights."
      />
      <AnalyticsFilterForm
        value={draft}
        errors={errors}
        loading={state.status === 'loading'}
        onChange={setDraft}
        onApply={apply}
        onReset={reset}
      />
      <div className="mt-8">
        {state.status === 'loading' ? <AnalyticsDashboardSkeleton /> : null}
        {state.status === 'error' ? (
          <OrderErrorPanel title="Unable to load analytics" error={state.error} onRetry={reload} />
        ) : null}
        {state.status === 'success' ? <AnalyticsDashboardContent data={state.data} /> : null}
      </div>
    </div>
  )
}

export function AnalyticsPage() {
  const role = useAuthStore((state) => state.user?.role)
  if (role !== 'analyst' && role !== 'admin') return <AnalyticsForbidden />
  return <AnalyticsDashboardView />
}
