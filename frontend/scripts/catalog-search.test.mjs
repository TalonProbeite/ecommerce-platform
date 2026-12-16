import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createServer } from 'vite'

async function loadSearchService() {
  const server = await createServer({
    configFile: false,
    envDir: false,
    resolve: { alias: { '@': new URL('../src', import.meta.url).pathname } },
    define: {
      'import.meta.env.VITE_API_MODE': JSON.stringify('real'),
      'import.meta.env.VITE_API_URL': JSON.stringify('https://api.test'),
      'import.meta.env.VITE_USE_MOCKS': JSON.stringify('false'),
    },
    server: { middlewareMode: true, watch: null, ws: false },
    appType: 'custom',
  })
  const service = await server.ssrLoadModule('/src/services/search.ts')
  return { server, service }
}

test('search service calls the gateway search endpoint and maps the response', async () => {
  const originalFetch = globalThis.fetch
  const requests = []
  globalThis.fetch = async (url, init) => {
    requests.push({
      url: String(url),
      method: init?.method,
      credentials: init?.credentials,
      headers: init?.headers,
    })
    return new Response(JSON.stringify({
      items: [{
        id: 'product-id',
        name: 'DEMO Drill',
        category_id: 'category-id',
        store_id: 'store-id',
        price_per_hour: 1500,
        deposit_amount: 5000,
        available: true,
        is_active: true,
        created_at: 1_700_000_000,
      }],
      page: 3,
      per_page: 24,
      total_pages: 5,
      total_hits: 100,
    }), { status: 200, headers: { 'Content-Type': 'application/json' } })
  }

  const { server, service } = await loadSearchService()
  try {
    const page = await service.searchCatalogProducts({
      q: '  drill  ',
      store_id: 'store-id',
      category_id: 'category-id',
      price_min: 1000,
      price_max: 2000,
      deposit_max: 5000,
      available: true,
      sort: 'price_per_hour',
      sort_direction: 'asc',
      page: 3,
      per_page: 24,
    })

    assert.equal(requests.length, 1)
    const request = requests[0]
    assert.equal(request.method, 'GET')
    assert.equal(request.credentials, 'include')
    const url = new URL(request.url)
    assert.equal(url.origin, 'https://api.test')
    assert.equal(url.pathname, '/search/api/v1/search')
    assert.deepEqual(Object.fromEntries(url.searchParams), {
      q: '  drill  ',
      store_id: 'store-id',
      category_id: 'category-id',
      price_min: '1000',
      price_max: '2000',
      deposit_max: '5000',
      available: 'true',
      sort: 'price_per_hour',
      sort_direction: 'asc',
      page: '3',
      per_page: '24',
    })

    assert.equal(page.data.length, 1)
    assert.equal(page.data[0].name, 'DEMO Drill')
    assert.equal(page.data[0].price_per_hour, 1500)
    assert.equal(page.meta?.current_page, 3)
    assert.equal(page.meta?.last_page, 5)
    assert.equal(page.meta?.total, 100)
  } finally {
    globalThis.fetch = originalFetch
    await server.close()
  }
})

test('search service does not swallow backend errors', async () => {
  const originalFetch = globalThis.fetch
  globalThis.fetch = async () => new Response(JSON.stringify({ error: 'failed to search' }), {
    status: 500,
    headers: { 'Content-Type': 'application/json' },
  })

  const { server, service } = await loadSearchService()
  try {
    await assert.rejects(service.searchCatalogProducts({ q: 'drill' }), (error) => {
      assert.equal(error.response.status, 500)
      assert.deepEqual(error.response.data, { error: 'failed to search' })
      return true
    })
  } finally {
    globalThis.fetch = originalFetch
    await server.close()
  }
})
