import { serviceRequest } from '@/api/catalog-client'
import { ANALYTICS_API } from '@/api/endpoints'
import {
  buildAnalyticsQuery,
  parseOrderAnalytics,
  parseSearchAnalytics,
  parseUserGrowth,
} from '@/lib/analytics'
import type {
  AnalyticsDashboardData,
  AnalyticsFilters,
  OrderAnalytics,
  SearchAnalytics,
  UserGrowthPoint,
} from '@/types/analytics'

function get<T>(path: string, params: Record<string, string>, signal?: AbortSignal): Promise<T> {
  return serviceRequest<T>(ANALYTICS_API, { url: path, method: 'get', params, signal }).then((response) => response.data)
}

export async function fetchUserGrowth(filters: AnalyticsFilters, signal?: AbortSignal): Promise<UserGrowthPoint[]> {
  return parseUserGrowth(await get<unknown>('/users', buildAnalyticsQuery(filters), signal))
}

export async function fetchOrderAnalytics(filters: AnalyticsFilters, signal?: AbortSignal): Promise<OrderAnalytics> {
  return parseOrderAnalytics(await get<unknown>('/orders', buildAnalyticsQuery(filters), signal))
}

export async function fetchSearchAnalytics(filters: AnalyticsFilters, signal?: AbortSignal): Promise<SearchAnalytics> {
  return parseSearchAnalytics(await get<unknown>('/search', buildAnalyticsQuery(filters), signal))
}

export async function loadAnalyticsDashboard(
  filters: AnalyticsFilters,
  signal?: AbortSignal,
): Promise<AnalyticsDashboardData> {
  const params = buildAnalyticsQuery(filters)
  const [users, orders, search] = await Promise.all([
    get<unknown>('/users', params, signal),
    get<unknown>('/orders', params, signal),
    get<unknown>('/search', params, signal),
  ])
  return {
    users: parseUserGrowth(users),
    orders: parseOrderAnalytics(orders),
    search: parseSearchAnalytics(search),
  }
}
