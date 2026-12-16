import { isHttpError } from '@/api/http'
import type {
  AnalyticsFilters,
  AnalyticsGroup,
  OrderAnalytics,
  OrderRevenuePoint,
  SearchAnalytics,
  SearchQueryStat,
  UserGrowthPoint,
} from '@/types/analytics'

export type AnalyticsFilterErrors = Partial<Record<'from' | 'to' | 'group' | 'storeId', string>>

const ANALYTICS_GROUPS: readonly AnalyticsGroup[] = ['day', 'week', 'month']
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

function localDateISO(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${month}-${day}`
}

function isValidDateInput(value: string): boolean {
  if (!DATE_PATTERN.test(value)) return false
  const date = new Date(`${value}T00:00:00Z`)
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value
}

export function isAnalyticsGroup(value: unknown): value is AnalyticsGroup {
  return typeof value === 'string' && ANALYTICS_GROUPS.includes(value as AnalyticsGroup)
}

export function defaultAnalyticsFilters(now = new Date()): AnalyticsFilters {
  const from = new Date(now)
  from.setDate(from.getDate() - 6)
  return {
    from: localDateISO(from),
    to: localDateISO(now),
    group: 'day',
    storeId: '',
  }
}

export function normalizeAnalyticsFilters(filters: AnalyticsFilters): AnalyticsFilters {
  return {
    from: filters.from.trim(),
    to: filters.to.trim(),
    group: filters.group,
    storeId: filters.storeId.trim(),
  }
}

export function validateAnalyticsFilters(filters: AnalyticsFilters): AnalyticsFilterErrors {
  const errors: AnalyticsFilterErrors = {}
  const fromValid = isValidDateInput(filters.from)
  const toValid = isValidDateInput(filters.to)

  if (!filters.from) errors.from = 'From date is required.'
  else if (!fromValid) errors.from = 'Enter a valid from date.'
  if (!filters.to) errors.to = 'To date is required.'
  else if (!toValid) errors.to = 'Enter a valid to date.'
  if (fromValid && toValid && filters.from > filters.to) errors.to = 'To date must be on or after the from date.'
  if (!isAnalyticsGroup(filters.group)) errors.group = 'Choose day, week or month.'
  if (filters.storeId && !UUID_PATTERN.test(filters.storeId)) errors.storeId = 'Store ID must be a valid UUID.'

  return errors
}

export function buildAnalyticsQuery(filters: AnalyticsFilters): Record<string, string> {
  const normalized = normalizeAnalyticsFilters(filters)
  const errors = validateAnalyticsFilters(normalized)
  const firstError = Object.values(errors).find(Boolean)
  if (firstError) throw new Error(firstError)

  const query: Record<string, string> = {
    from: normalized.from,
    to: normalized.to,
    group: normalized.group,
  }
  if (normalized.storeId) query.store_id = normalized.storeId
  return query
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function requiredRecord(value: unknown, field: string): Record<string, unknown> {
  if (!isRecord(value)) throw new Error(`Invalid analytics response: ${field} must be an object.`)
  return value
}

function requiredArray(value: unknown, field: string): unknown[] {
  if (!Array.isArray(value)) throw new Error(`Invalid analytics response: ${field} must be an array.`)
  return value
}

function requiredString(value: unknown, field: string): string {
  if (typeof value !== 'string' || value.trim() === '') {
    throw new Error(`Invalid analytics response: ${field} must be a non-empty string.`)
  }
  return value
}

function requiredNumber(value: unknown, field: string): number {
  if (typeof value !== 'number' || !Number.isFinite(value)) {
    throw new Error(`Invalid analytics response: ${field} must be a number.`)
  }
  return value
}

function requiredCount(value: unknown, field: string): number {
  const number = requiredNumber(value, field)
  if (!Number.isInteger(number) || number < 0) {
    throw new Error(`Invalid analytics response: ${field} must be a non-negative integer.`)
  }
  return number
}

export function parseUserGrowth(value: unknown): UserGrowthPoint[] {
  return requiredArray(value, 'users').map((entry, index) => {
    const row = requiredRecord(entry, `users[${index}]`)
    return {
      period: requiredString(row.period, `users[${index}].period`),
      count: requiredCount(row.count, `users[${index}].count`),
    }
  })
}

export function averageOrderValueMinor(revenue: number, paidOrders: number): number {
  if (paidOrders <= 0) return 0
  return Math.round(revenue / paidOrders)
}

function parseRevenuePoint(value: unknown, index: number): OrderRevenuePoint {
  const row = requiredRecord(value, `orders.revenue_by_period[${index}]`)
  const revenue = requiredCount(row.revenue, `orders.revenue_by_period[${index}].revenue`)
  const paidOrders = requiredCount(row.paid_orders, `orders.revenue_by_period[${index}].paid_orders`)
  return {
    period: requiredString(row.period, `orders.revenue_by_period[${index}].period`),
    revenue,
    paidOrders,
    averageOrderValue: averageOrderValueMinor(revenue, paidOrders),
  }
}

export function parseOrderAnalytics(value: unknown): OrderAnalytics {
  const data = requiredRecord(value, 'orders')
  const funnel = requiredRecord(data.funnel, 'orders.funnel')
  const currency = requiredString(data.currency, 'orders.currency').toUpperCase()
  if (!/^[A-Z]{3}$/.test(currency)) {
    throw new Error('Invalid analytics response: orders.currency must be a 3-letter currency code.')
  }

  return {
    funnel: {
      created: requiredCount(funnel.created, 'orders.funnel.created'),
      paid: requiredCount(funnel.paid, 'orders.funnel.paid'),
      cancelled: requiredCount(funnel.cancelled, 'orders.funnel.cancelled'),
    },
    conversionRate: requiredNumber(data.conversion_rate, 'orders.conversion_rate'),
    revenue: requiredCount(data.revenue, 'orders.revenue'),
    paidOrders: requiredCount(data.paid_orders, 'orders.paid_orders'),
    averageOrderValue: requiredCount(data.average_order_value, 'orders.average_order_value'),
    revenueByPeriod: requiredArray(data.revenue_by_period, 'orders.revenue_by_period').map(parseRevenuePoint),
    currency,
  }
}

function parseSearchStats(value: unknown, field: string): SearchQueryStat[] {
  return requiredArray(value, field).map((entry, index) => {
    const row = requiredRecord(entry, `${field}[${index}]`)
    return {
      query: requiredString(row.query, `${field}[${index}].query`),
      searches: requiredCount(row.searches, `${field}[${index}].searches`),
    }
  })
}

export function parseSearchAnalytics(value: unknown): SearchAnalytics {
  const data = requiredRecord(value, 'search')
  return {
    topQueries: parseSearchStats(data.top_queries, 'search.top_queries'),
    zeroResultQueries: parseSearchStats(data.zero_result_queries, 'search.zero_result_queries'),
  }
}

export function hasUserGrowthData(points: UserGrowthPoint[]): boolean {
  return points.some((point) => point.count > 0)
}

export function hasOrderData(orders: OrderAnalytics): boolean {
  return orders.funnel.created > 0 || orders.funnel.paid > 0 || orders.funnel.cancelled > 0 || orders.paidOrders > 0
}

export function hasRevenueData(orders: OrderAnalytics): boolean {
  return orders.revenue > 0 || orders.paidOrders > 0 || orders.revenueByPeriod.some((point) => point.revenue > 0 || point.paidOrders > 0)
}

export function hasSearchData(search: SearchAnalytics): boolean {
  return search.topQueries.length > 0 || search.zeroResultQueries.length > 0
}

export function analyticsErrorMessage(error: unknown, fallback = 'The Analytics Service request failed. Please try again.'): string {
  if (isHttpError(error)) {
    const status = error.response?.status
    if (status === 401) return 'Your session has expired. Please sign in again.'
    if (status === 403) return 'You do not have access to analytics.'
    const data = error.response?.data
    if (isRecord(data)) {
      if (isRecord(data.errors)) {
        const messages = Object.values(data.errors)
          .flatMap((value) => (Array.isArray(value) ? value : [value]))
          .filter((value): value is string => typeof value === 'string' && value.trim() !== '')
        if (messages.length > 0) return messages.join(' ')
      }
      if (typeof data.detail === 'string' && data.detail.trim() !== '') return data.detail
    }
    if (status === 422) return 'Check the selected filters and try again.'
    if (status === 429) return 'Too many requests. Please wait a moment and try again.'
    return fallback
  }
  return error instanceof Error && error.message ? error.message : fallback
}

const currencyFormatters = new Map<string, Intl.NumberFormat>()
const compactCurrencyFormatters = new Map<string, Intl.NumberFormat>()
const numberFormatter = new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 })

function formatterFor(cache: Map<string, Intl.NumberFormat>, currency: string, compact: boolean): Intl.NumberFormat {
  const code = currency.trim().toUpperCase()
  const key = `${code}:${compact ? 'compact' : 'full'}`
  const existing = cache.get(key)
  if (existing) return existing
  const formatter = new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: code,
    compactDisplay: compact ? 'short' : undefined,
    notation: compact ? 'compact' : 'standard',
    minimumFractionDigits: compact ? 0 : 2,
    maximumFractionDigits: compact ? 1 : 2,
  })
  cache.set(key, formatter)
  return formatter
}

export function formatMoney(minorUnits: number, currency: string): string {
  const safeMinor = Number.isFinite(minorUnits) ? minorUnits : 0
  return formatterFor(currencyFormatters, currency, false).format(safeMinor / 100)
}

export function formatCompactMoney(minorUnits: number, currency: string): string {
  const safeMinor = Number.isFinite(minorUnits) ? minorUnits : 0
  return formatterFor(compactCurrencyFormatters, currency, true).format(safeMinor / 100)
}

export function formatConversionRate(rate: number): string {
  const safeRate = Number.isFinite(rate) ? rate : 0
  return `${numberFormatter.format(safeRate)}%`
}

export function formatCount(count: number): string {
  return numberFormatter.format(Number.isFinite(count) ? count : 0)
}

export function formatPeriodLabel(period: string): string {
  if (!DATE_PATTERN.test(period)) return period
  const date = new Date(`${period}T00:00:00`)
  if (Number.isNaN(date.getTime())) return period
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}
