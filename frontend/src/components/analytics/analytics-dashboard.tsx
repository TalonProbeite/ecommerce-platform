import { BarChart3 } from 'lucide-react'
import { EmptyState } from '@/components/common/empty-state'
import { Skeleton } from '@/components/ui/skeleton'
import { hasOrderData, hasSearchData, hasUserGrowthData } from '@/lib/analytics'
import type { AnalyticsDashboardData } from '@/types/analytics'
import { OrderFunnelPanel } from './order-funnel-panel'
import { RevenuePanel } from './revenue-panel'
import { SearchPanel } from './search-panel'
import { UserGrowthPanel } from './user-growth-panel'

export function AnalyticsDashboardContent({ data }: { data: AnalyticsDashboardData }) {
  const hasAnyData =
    hasUserGrowthData(data.users) || hasOrderData(data.orders) || hasSearchData(data.search)

  if (!hasAnyData) {
    return (
      <EmptyState
        icon={BarChart3}
        title="No analytics data"
        description="No events match the selected filters. Try widening the date range or clearing the store filter."
      />
    )
  }

  return (
    <div className="space-y-6">
      <div className="grid gap-6 lg:grid-cols-2">
        <UserGrowthPanel points={data.users} />
        <OrderFunnelPanel orders={data.orders} />
      </div>
      <RevenuePanel orders={data.orders} />
      <SearchPanel search={data.search} />
    </div>
  )
}

export function AnalyticsDashboardSkeleton() {
  return (
    <div className="space-y-6" role="status" aria-live="polite">
      <span className="sr-only">Loading analytics</span>
      <div className="grid gap-6 lg:grid-cols-2">
        <Skeleton className="h-96 rounded-3xl" />
        <Skeleton className="h-96 rounded-3xl" />
      </div>
      <Skeleton className="h-96 rounded-3xl" />
      <Skeleton className="h-80 rounded-3xl" />
    </div>
  )
}
