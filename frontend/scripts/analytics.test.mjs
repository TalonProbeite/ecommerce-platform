import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createServer } from 'vite'
import { createElement } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'

const setup = () => createServer({
  configFile: false,
  envDir: false,
  resolve: { alias: { '@': new URL('../src', import.meta.url).pathname } },
  define: {
    'import.meta.env.VITE_API_MODE': '"real"',
    'import.meta.env.VITE_API_URL': '"https://shop.test"',
    'import.meta.env.VITE_USE_MOCKS': '"false"',
  },
  server: { middlewareMode: true, watch: null, ws: false },
  appType: 'custom',
})

const UUID = '11111111-1111-4111-8111-111111111111'
const FILTERS = { from: '2026-12-01', to: '2026-12-07', group: 'day', storeId: UUID }

test('analytics endpoint configuration resolves global, local and override bases', async () => {
  const server = await setup()
  try {
    const endpoints = await server.ssrLoadModule('/src/api/endpoints.ts')
    assert.equal(endpoints.ANALYTICS_API, 'https://shop.test/analytics/api')
    assert.equal(endpoints.resolveApiEndpoints({ VITE_API_MODE: 'global' }).analyticsApi, 'https://localhost/analytics/api')
    assert.equal(endpoints.resolveApiEndpoints({ VITE_API_MODE: 'local' }).analyticsApi, 'https://localhost:8448/api/v1/analytics')
    assert.equal(
      endpoints.resolveApiEndpoints({
        VITE_API_MODE: 'global',
        NEXT_PUBLIC_ANALYTICS_BASE_URL: 'https://analytics.example/base/',
      }).analyticsApi,
      'https://analytics.example/base',
    )
  } finally {
    await server.close()
  }
})

test('analytics service calls the three API endpoints with filters and credentials', async () => {
  const server = await setup()
  const originalFetch = globalThis.fetch
  const requests = []
  try {
    const { loadAnalyticsDashboard, fetchUserGrowth } = await server.ssrLoadModule('/src/services/analytics.ts')
    const orders = {
      funnel: { created: 10, paid: 4, cancelled: 1 },
      conversion_rate: 40,
      revenue: 56000,
      paid_orders: 4,
      average_order_value: 14000,
      revenue_by_period: [{ period: '2026-12-01', revenue: 56000, paid_orders: 4 }],
      currency: 'EUR',
    }
    const search = {
      top_queries: [{ query: 'drill', searches: 5 }],
      zero_result_queries: [{ query: 'hammer', searches: 2 }],
    }
    const users = [{ period: '2026-12-01', count: 2 }]
    globalThis.fetch = async (url, options) => {
      const parsed = new URL(String(url))
      requests.push({ parsed, options })
      const body = parsed.pathname.endsWith('/users') ? users : parsed.pathname.endsWith('/orders') ? orders : search
      return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } })
    }

    const controller = new AbortController()
    const data = await loadAnalyticsDashboard(FILTERS, controller.signal)
    assert.equal(requests.length, 3)
    assert.deepEqual(requests.map((request) => request.parsed.pathname).sort(), [
      '/analytics/api/orders',
      '/analytics/api/search',
      '/analytics/api/users',
    ])
    for (const request of requests) {
      assert.equal(request.parsed.origin, 'https://shop.test')
      assert.equal(request.parsed.searchParams.get('from'), '2026-12-01')
      assert.equal(request.parsed.searchParams.get('to'), '2026-12-07')
      assert.equal(request.parsed.searchParams.get('group'), 'day')
      assert.equal(request.parsed.searchParams.get('store_id'), UUID)
      assert.equal(request.options.credentials, 'include')
      assert.equal(request.options.method, 'GET')
      assert.equal(request.options.signal, controller.signal)
    }
    assert.deepEqual(data.users, users)
    assert.equal(data.orders.averageOrderValue, 14000)
    assert.equal(data.orders.revenueByPeriod[0].averageOrderValue, 14000)
    assert.deepEqual(data.search.zeroResultQueries, search.zero_result_queries)

    await fetchUserGrowth({ ...FILTERS, storeId: '' })
    assert.equal(requests.at(-1).parsed.searchParams.has('store_id'), false)

    globalThis.fetch = async () => new Response(JSON.stringify({ bad: true }), { status: 200 })
    await assert.rejects(loadAnalyticsDashboard(FILTERS), /Invalid analytics response/)

    globalThis.fetch = async () => new Response(JSON.stringify({ detail: 'Role denied' }), { status: 403 })
    await assert.rejects(fetchUserGrowth(FILTERS), (error) => error.response.status === 403)
  } finally {
    globalThis.fetch = originalFetch
    await server.close()
  }
})

test('analytics components render mocked API data and role without access sees forbidden', async () => {
  const server = await setup()
  try {
    const { parseOrderAnalytics, parseSearchAnalytics } = await server.ssrLoadModule('/src/lib/analytics.ts')
    const { AnalyticsDashboardContent } = await server.ssrLoadModule('/src/components/analytics/analytics-dashboard.tsx')
    const orders = parseOrderAnalytics({
      funnel: { created: 10, paid: 4, cancelled: 1 },
      conversion_rate: 40,
      revenue: 56000,
      paid_orders: 4,
      average_order_value: 14000,
      revenue_by_period: [{ period: '2026-12-01', revenue: 56000, paid_orders: 4 }],
      currency: 'EUR',
    })
    const markup = renderToStaticMarkup(createElement(AnalyticsDashboardContent, {
      data: {
        users: [{ period: '2026-12-01', count: 2 }],
        orders,
        search: parseSearchAnalytics({
          top_queries: [{ query: 'drill', searches: 5 }],
          zero_result_queries: [{ query: 'hammer', searches: 2 }],
        }),
      },
    }))
    assert.match(markup, /Registration growth/)
    assert.match(markup, /Conversion 40%/)
    assert.match(markup, /€560\.00/)
    assert.match(markup, /hammer/)

    const { useAuthStore } = await server.ssrLoadModule('/src/store/auth-store.ts')
    const { AnalyticsPage } = await server.ssrLoadModule('/src/pages/analytics-page.tsx')
    const { NAV_BY_ROLE } = await server.ssrLoadModule('/src/lib/roles.ts')
    for (const role of ['customer', 'store_manager', 'analyst', 'admin']) {
      useAuthStore.setState({
        status: 'authenticated',
        user: { id: 'test', email: 'user@rentify.dev', firstName: 'Test', role },
      })
      Object.assign(useAuthStore.getInitialState(), useAuthStore.getState())
      const page = renderToStaticMarkup(createElement(AnalyticsPage))
      const allowed = role === 'analyst' || role === 'admin'
      assert.match(page, allowed ? /Loading analytics/ : /Forbidden/)
      assert.equal(/user-growth-heading/.test(page), false)
      assert.equal(/Loading analytics/.test(page), allowed)
      assert.equal(NAV_BY_ROLE[role].some((link) => link.to === '/analytics'), allowed)
    }
  } finally {
    await server.close()
  }
})
