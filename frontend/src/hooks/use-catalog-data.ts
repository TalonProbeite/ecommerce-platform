import { useCallback, useEffect, useState } from 'react'
import { IS_CATALOG_LIVE } from '@/api/endpoints'
import { CatalogError, catalogErrorMessage } from '@/lib/catalog/api'
import { getProduct, getStore, listProducts, listStoreCategories, listStores } from '@/services/catalog'
import { searchCatalogProducts } from '@/services/search'
import type { CatalogSearchParams, Category, Product, ProductListParams, Store } from '@/types/catalog'

export const LIVE_CATALOG = IS_CATALOG_LIVE

export type AsyncState<T> =
  | { status: 'loading' }
  | { status: 'error'; error: string; httpStatus?: number }
  | { status: 'success'; data: T }

export function useAsyncResource<T>(loader: (signal: AbortSignal) => Promise<T>, deps: unknown[], enabled = true) {
  const [state, setState] = useState<AsyncState<T>>({ status: 'loading' })
  const [attempt, setAttempt] = useState(0)
  const reload = useCallback(() => setAttempt((value) => value + 1), [])

  useEffect(() => {
    if (!enabled) return
    const controller = new AbortController()
    setState({ status: 'loading' })
    loader(controller.signal).then(
      (data) => {
        if (!controller.signal.aborted) setState({ status: 'success', data })
      },
      (error: unknown) => {
        if (!controller.signal.aborted) {
          setState({
            status: 'error',
            error: catalogErrorMessage(error),
            httpStatus: error instanceof CatalogError ? error.status : undefined,
          })
        }
      },
    )
    return () => controller.abort()
  }, [...deps, attempt, enabled])

  return { state, reload }
}

export function useCatalogStores(enabled = LIVE_CATALOG) {
  return useAsyncResource(
    (signal) => listStores({ active: true, per_page: 100 }, signal).then((page) => page.data),
    [],
    enabled,
  )
}

export function useStoreCategories(storeId: string | undefined, enabled = LIVE_CATALOG) {
  return useAsyncResource<Category[]>(
    (signal) => listStoreCategories(storeId ?? '', signal),
    [storeId],
    enabled && Boolean(storeId),
  )
}

export function useCatalogStore(storeId: string | undefined, enabled = LIVE_CATALOG) {
  return useAsyncResource<Store>(
    (signal) => getStore(storeId ?? '', signal),
    [storeId],
    enabled && Boolean(storeId),
  )
}

export function useCatalogProducts(params: ProductListParams, enabled = LIVE_CATALOG) {
  return useAsyncResource(
    (signal) => listProducts(params, signal),
    [JSON.stringify(params)],
    enabled,
  )
}

export function useCatalogSearch(params: CatalogSearchParams, enabled = LIVE_CATALOG) {
  return useAsyncResource(
    (signal) => searchCatalogProducts(params, signal),
    [JSON.stringify(params)],
    enabled,
  )
}

export function useStoreCategoriesForStores(stores: Store[], enabled = LIVE_CATALOG) {
  const storeIds = stores.map((store) => store.id).join('|')
  return useAsyncResource(
    async (signal) => {
      const lists = await Promise.all(stores.map((store) => listStoreCategories(store.id, signal)))
      return lists.flat()
    },
    [storeIds],
    enabled && stores.length > 0,
  )
}

export function useCatalogProduct(productId: string, enabled = LIVE_CATALOG) {
  return useAsyncResource<Product>(
    (signal) => getProduct(productId, signal),
    [productId],
    enabled && Boolean(productId),
  )
}
