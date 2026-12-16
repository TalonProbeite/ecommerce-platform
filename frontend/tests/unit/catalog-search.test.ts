import test from 'node:test'
import assert from 'node:assert/strict'
import type { CatalogFilterState } from '@/lib/catalog/filters'
import {
  countSearchCharacters,
  normalizeSearchQuery,
  shouldUseCatalogSearch,
  toCatalogSearchParams,
  toCatalogSearchQuery,
  toSearchPage,
} from '@/lib/catalog/search'

const filters: CatalogFilterState = {
  storeId: '11111111-1111-4111-8111-111111111111',
  categoryId: '22222222-2222-4222-8222-222222222222',
  minPrice: 10,
  maxPrice: 25.5,
  maxDeposit: 100,
  availableOnly: true,
  sort: 'price_desc',
  page: 2,
  perPage: 48,
}

test('search starts at three non-whitespace characters', () => {
  assert.equal(countSearchCharacters(''), 0)
  assert.equal(countSearchCharacters('   '), 0)
  assert.equal(countSearchCharacters(' a b '), 2)
  assert.equal(shouldUseCatalogSearch(''), false)
  assert.equal(shouldUseCatalogSearch('   '), false)
  assert.equal(shouldUseCatalogSearch(' ab '), false)
  assert.equal(shouldUseCatalogSearch(' a b '), false)
  assert.equal(shouldUseCatalogSearch('abc'), true)
  assert.equal(shouldUseCatalogSearch(' a b c '), true)
})

test('search query keeps word spacing but trims the edges', () => {
  assert.equal(normalizeSearchQuery('  studio camera  '), 'studio camera')
})

test('catalog filters map onto the search API without inventing fields', () => {
  const params = toCatalogSearchParams(filters, '  drill  ')

  assert.deepEqual(params, {
    q: 'drill',
    store_id: filters.storeId,
    category_id: filters.categoryId,
    price_min: 1000,
    price_max: 2550,
    deposit_max: 10000,
    available: true,
    sort: 'price_per_hour',
    sort_direction: 'desc',
    page: 2,
    per_page: 48,
  })
})

test('newest sorting is omitted because the search index only sorts by price', () => {
  const params = toCatalogSearchParams({ ...filters, sort: 'newest', availableOnly: false }, 'drill')

  assert.equal(params.sort, undefined)
  assert.equal(params.sort_direction, undefined)
  assert.equal(params.available, undefined)
})

test('search query strings omit unset values and stringify the rest', () => {
  assert.deepEqual(
    toCatalogSearchQuery({
      q: 'drill',
      category_id: 'category-id',
      price_min: 1000,
      available: true,
      page: 1,
      per_page: 24,
      store_id: undefined,
    }),
    {
      q: 'drill',
      category_id: 'category-id',
      price_min: '1000',
      available: 'true',
      page: '1',
      per_page: '24',
    },
  )
})

test('search responses map onto catalog product pages', () => {
  const page = toSearchPage({
    items: [{
      id: 'product-id',
      name: 'DEMO Drill',
      category_id: 'category-id',
      store_id: 'store-id',
      price_per_hour: 1500,
      deposit_amount: 5000,
      available: true,
      is_active: true,
      main_image_url: 'https://cdn.test/main.png',
      created_at: 1_700_000_000,
    }],
    page: 2,
    per_page: 24,
    total_pages: 4,
    total_hits: 80,
  })

  assert.deepEqual(page.data, [{
    id: 'product-id',
    store_id: 'store-id',
    category_id: 'category-id',
    name: 'DEMO Drill',
    slug: '',
    description: null,
    price_per_hour: 1500,
    deposit_amount: 5000,
    is_active: true,
    main_image_url: 'https://cdn.test/main.png',
    created_at: '2023-11-14T22:13:20.000Z',
  }])
  assert.deepEqual(page.meta, {
    current_page: 2,
    from: 25,
    last_page: 4,
    per_page: 24,
    total: 80,
    to: 25,
  })
})

test('empty search pages still expose usable pagination metadata', () => {
  const page = toSearchPage({
    items: [],
    page: 1,
    per_page: 24,
    total_pages: 0,
    total_hits: 0,
  })

  assert.deepEqual(page.data, [])
  assert.equal(page.meta?.from, null)
  assert.equal(page.meta?.to, null)
  assert.equal(page.meta?.total, 0)
})
