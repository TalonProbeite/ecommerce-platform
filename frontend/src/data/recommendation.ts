import { CATEGORIES, EQUIPMENT } from '@/data/equipment'
import type { CategoryId, Equipment } from '@/types'
import type { Store } from '@/types/catalog'
import type { RecommendationChatResult, RecommendationProduct } from '@/types/recommendation'

const STORE_NAMES = [
  'Lens & Light Co.',
  'SkyRent',
  'ToolShed Local',
  'Pedal Pals',
  'Beat Lab Rentals',
  'Trailhead Gear',
  'Screen Time',
] as const

function storeId(name: string): string {
  return `mock-store-${name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')}`
}

// Preview fixtures for MOCK mode. They are shaped like the Recommendation API
// response so the same UI and mapping code can run without a backend.
export const MOCK_RECOMMENDATION_STORES: Store[] = STORE_NAMES.map((name) => {
  const storeEquipment = EQUIPMENT.filter((item) => item.provider === name)
  const locations = [...new Set(storeEquipment.map((item) => item.location))]
  return {
    id: storeId(name),
    name,
    description: storeEquipment[0]?.description ?? 'Equipment rental shop',
    location: locations.join(' · ') || null,
    active: true,
  }
})

const CATEGORY_PROMPTS: Record<CategoryId, string> = {
  cameras: 'A camera for a weekend trip',
  'audio-video': 'Audio gear for a party',
  tools: 'A drill for a small renovation',
  outdoor: 'A tent for a weekend outdoors',
  mobility: 'An e-bike for city commutes',
}

export function mockRecommendationSuggestions(storeId: string): string[] {
  const store = MOCK_RECOMMENDATION_STORES.find((item) => item.id === storeId)
  if (!store) return Object.values(CATEGORY_PROMPTS).slice(0, 4)

  const categories = [...new Set(
    EQUIPMENT
      .filter((item) => item.provider === store.name && item.status === 'active')
      .map((item) => item.category),
  )]
  return categories.map((category) => CATEGORY_PROMPTS[category]).slice(0, 4)
}

const STOP_WORDS = new Set([
  'a', 'an', 'and', 'are', 'for', 'from', 'i', 'in', 'is', 'it', 'need', 'of', 'on', 'or', 'the', 'to',
  'want', 'with', 'would', 'like', 'looking', 'some', 'something', 'my', 'me', 'we', 'you', 'can', 'have',
])

function terms(message: string): string[] {
  return [...new Set(message.toLowerCase().split(/[^a-z0-9]+/).filter((term) => term.length > 2 && !STOP_WORDS.has(term)))]
}

function score(equipment: Equipment, words: string[]): number {
  const category = CATEGORIES.find((item) => item.id === equipment.category)?.label ?? ''
  const searchable = [equipment.name, equipment.description, category, ...equipment.features].join(' ').toLowerCase()
  return words.reduce((total, word) => total + (searchable.includes(word) ? 1 : 0), 0)
}

function toProduct(equipment: Equipment): RecommendationProduct {
  return {
    productId: equipment.id,
    storeId: storeId(equipment.provider),
    name: equipment.name,
    description: equipment.description,
    // Preview prices are derived from the daily fixture so they stay in the
    // same integer-cents shape as the real API.
    pricePerHour: Math.max(100, Math.round((equipment.pricePerDay * 100) / 8)),
    depositAmount: equipment.deposit * 100,
    available: equipment.status === 'active',
    link: `https://rentify.local/equipment/${encodeURIComponent(equipment.id)}`,
  }
}

export function mockRecommendationReply(
  selectedStoreId: string,
  message: string,
  limit = 6,
  conversationId?: string,
): RecommendationChatResult {
  const store = MOCK_RECOMMENDATION_STORES.find((item) => item.id === selectedStoreId)
  const words = terms(message)
  const matches = (store ? EQUIPMENT.filter((item) => item.provider === store.name && item.status === 'active') : [])
    .map((item) => ({ item, score: score(item, words) }))
    .filter((entry) => entry.score > 0)
    .sort((left, right) => right.score - left.score || right.item.totalRentals - left.item.totalRentals)
    .slice(0, Math.min(20, Math.max(1, limit)))
    .map((entry) => toProduct(entry.item))

  const answer = matches.length > 0
    ? `I found ${matches.length} ${matches.length === 1 ? 'match' : 'matches'} in ${store?.name ?? 'this store'}. Compare them below and open the one that fits your plans.`
    : 'I could not find an exact match in this store. Try adding a use case, a material, a colour or a budget.'

  return {
    conversationId: conversationId ?? `mock-conversation-${selectedStoreId}`,
    answer,
    extractedFilters: {},
    products: matches,
  }
}
