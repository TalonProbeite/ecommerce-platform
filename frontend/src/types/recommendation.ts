export type RecommendationMessageRole = 'user' | 'assistant'

export interface RecommendationFilters {
  priceMin?: number
  priceMax?: number
}

export interface RecommendationProduct {
  productId: string
  storeId: string
  name: string
  description: string | null
  pricePerHour: number
  depositAmount: number
  available: boolean
  link: string
}

export interface RecommendationChatResult {
  conversationId: string
  answer: string
  extractedFilters: RecommendationFilters
  products: RecommendationProduct[]
}

export interface RecommendationChatPayload {
  message: string
  storeId: string
  conversationId?: string
  limit?: number
  signal?: AbortSignal
}

export interface RecommendationChatMessage {
  id: string
  role: RecommendationMessageRole
  content: string
  products?: RecommendationProduct[]
  filters?: RecommendationFilters
}
