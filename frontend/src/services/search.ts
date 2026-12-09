import { serviceRequest } from '@/api/catalog-client'
import { SEARCH_API } from '@/api/endpoints'
import { toCatalogSearchQuery, toSearchPage } from '@/lib/catalog/search'
import type {
  CatalogSearchParams,
  PaginatedResponse,
  Product,
  SearchResponse,
} from '@/types/catalog'

/**
 * Public Meilisearch-backed catalog search. The response is mapped onto the
 * same paginated product shape the catalog endpoints return, so the catalog
 * page can switch transports without changing its rendering logic.
 */
export async function searchCatalogProducts(
  params: CatalogSearchParams,
  signal?: AbortSignal,
): Promise<PaginatedResponse<Product>> {
  const response = await serviceRequest<SearchResponse>(SEARCH_API, {
    url: '/search',
    method: 'get',
    params: toCatalogSearchQuery(params),
    signal,
  })

  return toSearchPage(response.data)
}
