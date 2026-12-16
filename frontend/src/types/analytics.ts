export type AnalyticsGroup = 'day' | 'week' | 'month'

export interface AnalyticsFilters {
  from: string
  to: string
  group: AnalyticsGroup
  storeId: string
}

export interface UserGrowthPoint {
  period: string
  count: number
}

export interface OrderFunnel {
  created: number
  paid: number
  cancelled: number
}

export interface OrderRevenuePoint {
  period: string
  revenue: number
  paidOrders: number
  averageOrderValue: number
}

export interface OrderAnalytics {
  funnel: OrderFunnel
  conversionRate: number
  revenue: number
  paidOrders: number
  averageOrderValue: number
  revenueByPeriod: OrderRevenuePoint[]
  currency: string
}

export interface SearchQueryStat {
  query: string
  searches: number
}

export interface SearchAnalytics {
  topQueries: SearchQueryStat[]
  zeroResultQueries: SearchQueryStat[]
}

export interface AnalyticsDashboardData {
  users: UserGrowthPoint[]
  orders: OrderAnalytics
  search: SearchAnalytics
}
