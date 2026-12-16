import test from 'node:test'
import assert from 'node:assert/strict'
import { createElement } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { AnalyticsDashboardContent } from '@/components/analytics/analytics-dashboard'
import { AnalyticsFilterForm } from '@/components/analytics/analytics-filters'
import {
  analyticsErrorMessage,
  averageOrderValueMinor,
  buildAnalyticsQuery,
  defaultAnalyticsFilters,
  formatConversionRate,
  formatMoney,
  parseOrderAnalytics,
  parseSearchAnalytics,
  parseUserGrowth,
  validateAnalyticsFilters,
} from '@/lib/analytics'
import { HttpError } from '@/api/http'
import type { AnalyticsDashboardData, AnalyticsFilters } from '@/types/analytics'

const FILTERS: AnalyticsFilters = {
  from: '2026-12-01',
  to: '2026-12-07',
  group: 'day',
  storeId: '',
}

const RAW_ORDERS = {
  funnel: { created: 10, paid: 4, cancelled: 1 },
  conversion_rate: 40,
  revenue: 56000,
  paid_orders: 4,
  average_order_value: 14000,
  revenue_by_period: [
    { period: '2026-12-01', revenue: 56000, paid_orders: 4 },
    { period: '2026-12-02', revenue: 0, paid_orders: 0 },
  ],
  currency: 'EUR',
}

const RAW_SEARCH = {
  top_queries: [{ query: 'drill', searches: 5 }],
  zero_result_queries: [{ query: 'hammer', searches: 2 }],
}

function dashboardData(rawOrders: unknown = RAW_ORDERS, rawSearch: unknown = RAW_SEARCH): AnalyticsDashboardData {
  return {
    users: parseUserGrowth([
      { period: '2026-12-01', count: 2 },
      { period: '2026-12-02', count: 0 },
    ]),
    orders: parseOrderAnalytics(rawOrders),
    search: parseSearchAnalytics(rawSearch),
  }
}

test('analytics filters validate dates, group and optional store UUID', () => {
  assert.deepEqual(buildAnalyticsQuery({ ...FILTERS, from: ' 2026-12-01 ', storeId: '  ' }), {
    from: '2026-12-01',
    to: '2026-12-07',
    group: 'day',
  })
  assert.deepEqual(
    buildAnalyticsQuery({ ...FILTERS, storeId: '11111111-1111-4111-8111-111111111111' }),
    {
      from: '2026-12-01',
      to: '2026-12-07',
      group: 'day',
      store_id: '11111111-1111-4111-8111-111111111111',
    },
  )
  assert.equal(validateAnalyticsFilters({ ...FILTERS, from: '' }).from, 'From date is required.')
  assert.equal(validateAnalyticsFilters({ ...FILTERS, to: '2026-02-30' }).to, 'Enter a valid to date.')
  assert.match(validateAnalyticsFilters({ ...FILTERS, from: '2026-12-08', to: '2026-12-07' }).to ?? '', /on or after/)
  assert.equal(validateAnalyticsFilters({ ...FILTERS, storeId: 'not-a-uuid' }).storeId, 'Store ID must be a valid UUID.')
  assert.throws(() => buildAnalyticsQuery({ ...FILTERS, from: '' }), /From date is required/)
  const defaults = defaultAnalyticsFilters(new Date(2026, 11, 16, 12))
  assert.deepEqual(defaults, { from: '2026-12-10', to: '2026-12-16', group: 'day', storeId: '' })
  assert.deepEqual(validateAnalyticsFilters(defaults), {})
})

test('analytics responses are parsed and averages are derived per period', () => {
  const orders = parseOrderAnalytics(RAW_ORDERS)
  assert.deepEqual(orders.funnel, { created: 10, paid: 4, cancelled: 1 })
  assert.equal(orders.conversionRate, 40)
  assert.equal(orders.revenue, 56000)
  assert.equal(orders.currency, 'EUR')
  assert.equal(orders.revenueByPeriod[0]?.averageOrderValue, 14000)
  assert.equal(orders.revenueByPeriod[1]?.averageOrderValue, 0)
  assert.equal(averageOrderValueMinor(1000, 3), 333)
  assert.equal(averageOrderValueMinor(1000, 0), 0)

  const search = parseSearchAnalytics(RAW_SEARCH)
  assert.deepEqual(search.topQueries, [{ query: 'drill', searches: 5 }])
  assert.deepEqual(search.zeroResultQueries, [{ query: 'hammer', searches: 2 }])

  assert.throws(() => parseUserGrowth([{ period: '2026-12-01', count: -1 }]), /Invalid analytics response/)
  assert.throws(() => parseOrderAnalytics({ ...RAW_ORDERS, revenue: '56.00' }), /Invalid analytics response/)
  assert.throws(() => parseOrderAnalytics({ ...RAW_ORDERS, currency: 'EURO' }), /currency/)
  assert.throws(() => parseSearchAnalytics({ top_queries: null, zero_result_queries: [] }), /Invalid analytics response/)
})

test('analytics money formatting uses Intl currency from the response', () => {
  assert.equal(formatMoney(56000, 'EUR'), '€560.00')
  assert.equal(formatMoney(1250, 'USD'), 'US$12.50')
  assert.equal(formatConversionRate(40), '40%')
  assert.equal(formatConversionRate(33.333), '33.33%')
})

test('analytics API errors map to clear messages', () => {
  assert.equal(
    analyticsErrorMessage(new HttpError('forbidden', '403', undefined, { status: 403, data: { detail: 'Role denied' } })),
    'You do not have access to analytics.',
  )
  assert.equal(
    analyticsErrorMessage(new HttpError('expired', '401', undefined, { status: 401, data: { detail: 'Expired' } })),
    'Your session has expired. Please sign in again.',
  )
  assert.equal(
    analyticsErrorMessage(new HttpError('invalid', '422', undefined, { status: 422, data: { errors: { from: ['The from field is required.'] } } })),
    'The from field is required.',
  )
  assert.equal(analyticsErrorMessage(new Error('Invalid analytics response')), 'Invalid analytics response')
})

test('dashboard renders charts, funnel conversion, currency and zero-result queries', () => {
  const html = renderToStaticMarkup(createElement(AnalyticsDashboardContent, { data: dashboardData() }))
  assert.match(html, /Registration growth/)
  assert.match(html, /Order funnel/)
  assert.match(html, /Conversion 40%/)
  assert.match(html, /Revenue and average order value/)
  assert.match(html, /€560\.00/)
  assert.match(html, /€140\.00/)
  assert.match(html, /Top search queries/)
  assert.match(html, /Zero-result queries/)
  assert.match(html, /drill/)
  assert.match(html, /hammer/)
})

test('dashboard and panels render empty states instead of errors when there is no data', () => {
  const emptyOrders = {
    ...RAW_ORDERS,
    funnel: { created: 0, paid: 0, cancelled: 0 },
    conversion_rate: 0,
    revenue: 0,
    paid_orders: 0,
    average_order_value: 0,
    revenue_by_period: [],
  }
  const html = renderToStaticMarkup(createElement(AnalyticsDashboardContent, {
    data: {
      users: [{ period: '2026-12-01', count: 0 }],
      orders: parseOrderAnalytics(emptyOrders),
      search: { topQueries: [], zeroResultQueries: [] },
    },
  }))
  assert.match(html, /No analytics data/)
  assert.match(html, /Try widening the date range/)
  assert.doesNotMatch(html, /role="alert"/)

  const partial = renderToStaticMarkup(createElement(AnalyticsDashboardContent, {
    data: {
      users: [{ period: '2026-12-01', count: 0 }],
      orders: parseOrderAnalytics(emptyOrders),
      search: parseSearchAnalytics(RAW_SEARCH),
    },
  }))
  assert.match(partial, /No registration data/)
  assert.match(partial, /No order activity/)
  assert.match(partial, /No revenue data/)
  assert.match(partial, /hammer/)
})

test('filter form exposes labelled controls and validation feedback', () => {
  const html = renderToStaticMarkup(createElement(AnalyticsFilterForm, {
    value: FILTERS,
    errors: { from: 'From date is required.', storeId: 'Store ID must be a valid UUID.' },
    loading: false,
    onChange: () => {},
    onApply: () => {},
    onReset: () => {},
  }))
  for (const id of ['analytics-from', 'analytics-to', 'analytics-group', 'analytics-store']) {
    assert.match(html, new RegExp(`for="${id}"`))
  }
  assert.match(html, /From date is required\./)
  assert.match(html, /Store ID must be a valid UUID\./)
  assert.match(html, /Fix the highlighted filters before applying\./)
  assert.match(html, /role="alert"/)
  assert.match(html, /Apply/)
})
