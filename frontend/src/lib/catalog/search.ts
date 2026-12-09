import { amountToCents } from '@/lib/pricing'
import type { CatalogFilterState } from './filters'
import type {
  CatalogSearchParams,
  PaginatedResponse,
  Product,
  SearchProduct,
  SearchResponse,
} from '@/types/catalog'

export const SEARCH_MIN_CHARACTERS = 3

const WHITESPACE = /\s/g

/** Trim the value used for the API query, but keep meaningful word spacing. */
export function normalizeSearchQuery(value: string): string {
  return value.trim()
}

/** Count characters that are not whitespace, matching the "3 characters" rule. */
export function countSearchCharacters(value: string): number {
  return value.replace(WHITESPACE, '').length
}

/** Search is enabled from three non-whitespace characters. */
export function shouldUseCatalogSearch(value: string): boolean {
  return countSearchCharacters(value) >= SEARCH_MIN_CHARACTERS
}

export function toCatalogSearchParams(
  filters: CatalogFilterState,
  rawQuery: string,
): CatalogSearchParams {
  const params: CatalogSearchParams = {
    q: normalizeSearchQuery(rawQuery),
    page: filters.page,
    per_page: filters.perPage,
  }

  if (filters.storeId) params.store_id = filters.storeId
  if (filters.categoryId) params.category_id = filters.categoryId
  // The search service uses price_min/price_max/deposit_max. These are not
  // the catalog names (min_price/max_price/max_deposit) and are not
  // interchangeable: unknown query parameters are silently ignored.
  if (filters.minPrice !== undefined) params.price_min = amountToCents(filters.minPrice)
  if (filters.maxPrice !== undefined) params.price_max = amountToCents(filters.maxPrice)
  if (filters.maxDeposit !== undefined) params.deposit_max = amountToCents(filters.maxDeposit)
  if (filters.availableOnly) params.available = true

  // The search index only exposes price_per_hour as a sortable attribute.
  // "Newest first" therefore falls back to Meilisearch relevance ordering.
  if (filters.sort === 'price_asc') {
    params.sort = 'price_per_hour'
    params.sort_direction = 'asc'
  } else if (filters.sort === 'price_desc') {
    params.sort = 'price_per_hour'
    params.sort_direction = 'desc'
  }

  return params
}

export function toCatalogSearchQuery(params: CatalogSearchParams): Record<string, string> {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === '') continue
    query[key] = String(value)
  }
  return query
}

function toSearchProduct(item: SearchProduct): Product {
  return {
    id: item.id,
    store_id: item.store_id,
    category_id: item.category_id,
    name: item.name,
    slug: '',
    description: null,
    price_per_hour: item.price_per_hour,
    deposit_amount: item.deposit_amount,
    is_active: item.is_active,
    main_image_url: item.main_image_url ?? null,
    created_at: item.created_at > 0 ? new Date(item.created_at * 1000).toISOString() : null,
  }
}

export function toSearchPage(response: SearchResponse): PaginatedResponse<Product> {
  const data = (response.items ?? []).map(toSearchProduct)
  const page = Math.max(1, response.page)
  const perPage = Math.max(1, response.per_page)
  const from = data.length > 0 ? (page - 1) * perPage + 1 : null
  const to = data.length > 0 ? (page - 1) * perPage + data.length : null

  return {
    data,
    meta: {
      current_page: page,
      from,
      last_page: response.total_pages,
      per_page: perPage,
      total: response.total_hits,
      to,
    },
  }
}
