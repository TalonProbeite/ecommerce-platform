import { useEffect, useState } from 'react'
import { analyticsErrorMessage } from '@/lib/analytics'
import { loadAnalyticsDashboard } from '@/services/analytics'
import type { AnalyticsDashboardData, AnalyticsFilters } from '@/types/analytics'

export type AnalyticsDashboardState =
  | { status: 'loading' }
  | { status: 'success'; data: AnalyticsDashboardData }
  | { status: 'error'; error: string }

interface StoredResult {
  key: string
  attempt: number
  state: AnalyticsDashboardState
}

function filtersKey(filters: AnalyticsFilters): string {
  return `${filters.from}|${filters.to}|${filters.group}|${filters.storeId}`
}

export function useAnalyticsDashboard(filters: AnalyticsFilters) {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<StoredResult | null>(null)
  const key = filtersKey(filters)
  const { from, to, group, storeId } = filters

  useEffect(() => {
    const controller = new AbortController()
    const currentKey = filtersKey({ from, to, group, storeId })
    loadAnalyticsDashboard({ from, to, group, storeId }, controller.signal).then(
      (data) => {
        if (!controller.signal.aborted) {
          setResult({ key: currentKey, attempt, state: { status: 'success', data } })
        }
      },
      (error: unknown) => {
        if (!controller.signal.aborted) {
          setResult({ key: currentKey, attempt, state: { status: 'error', error: analyticsErrorMessage(error) } })
        }
      },
    )
    return () => controller.abort()
  }, [from, to, group, storeId, attempt])

  const state: AnalyticsDashboardState =
    result && result.key === key && result.attempt === attempt ? result.state : { status: 'loading' }

  return {
    state,
    reload: () => setAttempt((value) => value + 1),
  }
}
