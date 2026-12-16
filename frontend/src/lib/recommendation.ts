import { isHttpError } from '@/api/http'
import type { RecommendationChatResult, RecommendationFilters, RecommendationProduct } from '@/types/recommendation'

function asRecord(value: unknown, context: string): Record<string, unknown> {
  if (!value || typeof value !== 'object' || Array.isArray(value)) {
    throw new Error(`The Recommendation service returned an invalid ${context}.`)
  }
  return value as Record<string, unknown>
}

function requiredString(value: unknown, field: string): string {
  if (typeof value !== 'string' || !value.trim()) {
    throw new Error(`The Recommendation service returned an invalid ${field}.`)
  }
  return value
}

function nonNegativeInteger(value: unknown, field: string): number {
  if (typeof value !== 'number' || !Number.isSafeInteger(value) || value < 0) {
    throw new Error(`The Recommendation service returned an invalid ${field}.`)
  }
  return value
}

function requiredBoolean(value: unknown, field: string): boolean {
  if (typeof value !== 'boolean') {
    throw new Error(`The Recommendation service returned an invalid ${field}.`)
  }
  return value
}

function optionalNullableString(value: unknown, field: string): string | null {
  if (value === null || value === undefined) return null
  if (typeof value !== 'string') {
    throw new Error(`The Recommendation service returned an invalid ${field}.`)
  }
  return value
}

export function parseRecommendationFilters(value: unknown): RecommendationFilters {
  // PHP serializes an empty associative array as [].
  if (value === null || value === undefined || (Array.isArray(value) && value.length === 0)) return {}
  const raw = asRecord(value, 'filters')
  const filters: RecommendationFilters = {}
  if (raw.price_min !== undefined && raw.price_min !== null) {
    filters.priceMin = nonNegativeInteger(raw.price_min, 'minimum price filter')
  }
  if (raw.price_max !== undefined && raw.price_max !== null) {
    filters.priceMax = nonNegativeInteger(raw.price_max, 'maximum price filter')
  }
  return filters
}

export function parseRecommendationProduct(value: unknown, index: number): RecommendationProduct {
  const raw = asRecord(value, `product at position ${index + 1}`)
  return {
    productId: requiredString(raw.product_id, 'product id'),
    storeId: requiredString(raw.store_id, 'product store id'),
    name: requiredString(raw.name, 'product name'),
    description: optionalNullableString(raw.description, 'product description'),
    pricePerHour: nonNegativeInteger(raw.price_per_hour, 'product hourly price'),
    depositAmount: nonNegativeInteger(raw.deposit_amount, 'product deposit'),
    available: requiredBoolean(raw.available, 'product availability'),
    link: requiredString(raw.link, 'product link'),
  }
}

export function parseRecommendationChat(value: unknown): RecommendationChatResult {
  const raw = asRecord(value, 'chat response')
  if (!Array.isArray(raw.products)) {
    throw new Error('The Recommendation service returned an invalid product list.')
  }

  return {
    conversationId: requiredString(raw.conversation_id, 'conversation id'),
    answer: requiredString(raw.answer, 'answer'),
    extractedFilters: parseRecommendationFilters(raw.extracted_filters),
    products: raw.products.map(parseRecommendationProduct),
  }
}

function firstValidationError(value: unknown): string | undefined {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return undefined
  for (const messages of Object.values(value)) {
    if (Array.isArray(messages)) {
      const first = messages.find((message) => typeof message === 'string' && message.trim())
      if (typeof first === 'string') return first
    }
  }
  return undefined
}

export function recommendationErrorMessage(
  error: unknown,
  fallback = 'The AI finder could not answer right now. Please try again.',
): string {
  if (!isHttpError(error)) return error instanceof Error ? error.message : fallback

  const status = error.response?.status
  if (status === 401) return 'Your session expired. Sign in again to use the AI finder.'
  if (status === 403) return 'You do not have access to the AI finder.'
  if (status === 429) return 'You are asking a little too quickly. Wait a moment and try again.'

  const data = error.response?.data
  if (data && typeof data === 'object' && !Array.isArray(data)) {
    const body = data as Record<string, unknown>
    const validation = firstValidationError(body.errors)
    if (validation) return validation
    for (const field of ['detail', 'error', 'message'] as const) {
      const message = body[field]
      if (typeof message === 'string' && message.trim()) return message
    }
  }

  if (status === 422) return 'Please rephrase your request and try again.'

  if (data && typeof data === 'object' && !Array.isArray(data)) {
    const title = (data as Record<string, unknown>).title
    if (typeof title === 'string' && title.trim()) return title
  }
  return fallback
}
