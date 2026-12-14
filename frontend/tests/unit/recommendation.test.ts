import test from 'node:test'
import assert from 'node:assert/strict'
import { HttpError } from '@/api/http'
import { MOCK_RECOMMENDATION_STORES, mockRecommendationReply, mockRecommendationSuggestions } from '@/data/recommendation'
import {
  parseRecommendationChat,
  parseRecommendationFilters,
  recommendationErrorMessage,
} from '@/lib/recommendation'
import { loginDestination } from '@/lib/roles'

function problem(status: number, body: Record<string, unknown>): HttpError {
  return new HttpError(`HTTP ${status}`, String(status), {}, {
    status,
    data: { type: 'https://example.test/problem', title: 'Problem', status, ...body },
    headers: {},
    config: {},
  })
}

const validResponse = {
  conversation_id: 'c-1',
  answer: 'Here are two options.',
  extracted_filters: [],
  products: [
    {
      product_id: 'p-1',
      store_id: 's-1',
      name: 'Sony A7 IV',
      description: 'Full-frame camera',
      price_per_hour: 813,
      deposit_amount: 30000,
      available: true,
      link: 'https://example.test/equipment/p-1',
    },
  ],
}

test('parses chat responses including PHP empty filters', () => {
  const result = parseRecommendationChat(validResponse)
  assert.equal(result.conversationId, 'c-1')
  assert.deepEqual(result.extractedFilters, {})
  assert.equal(result.products[0].pricePerHour, 813)
  assert.equal(result.products[0].available, true)
})

test('parses filter bounds without inventing values', () => {
  assert.deepEqual(parseRecommendationFilters({ price_min: 500, price_max: 1500 }), {
    priceMin: 500,
    priceMax: 1500,
  })
  assert.deepEqual(parseRecommendationFilters([]), {})
})

test('rejects malformed responses instead of rendering partial products', () => {
  assert.throws(
    () => parseRecommendationChat({ ...validResponse, products: [{ ...validResponse.products[0], price_per_hour: -1 }] }),
    /invalid product hourly price/i,
  )
  assert.throws(
    () => parseRecommendationChat({ ...validResponse, extracted_filters: { price_max: 'cheap' } }),
    /invalid maximum price filter/i,
  )
  assert.throws(() => parseRecommendationChat({ ...validResponse, answer: '' }), /invalid answer/i)
})

test('maps recommendation API errors to actionable messages', () => {
  assert.match(recommendationErrorMessage(problem(401, {})), /session expired/i)
  assert.match(recommendationErrorMessage(problem(403, {})), /do not have access/i)
  assert.match(recommendationErrorMessage(problem(429, {})), /wait a moment/i)
  assert.equal(
    recommendationErrorMessage(problem(422, { errors: { message: ['The message field is required.'] } })),
    'The message field is required.',
  )
  assert.equal(recommendationErrorMessage(problem(422, {})), 'Please rephrase your request and try again.')
  assert.equal(recommendationErrorMessage(new Error('Network down')), 'Network down')
})

test('login keeps an AI finder destination for signed-in roles', () => {
  assert.equal(loginDestination('customer', '/ai-finder'), '/ai-finder')
  assert.equal(loginDestination('store_manager', '/ai-finder'), '/ai-finder')
  assert.equal(loginDestination(undefined, '/ai-finder'), '/ai-finder')
})

test('mock suggestions reflect the selected store catalog', () => {
  const toolStore = MOCK_RECOMMENDATION_STORES.find((item) => item.name === 'ToolShed Local')
  assert.ok(toolStore)
  assert.deepEqual(mockRecommendationSuggestions(toolStore.id), ['A drill for a small renovation'])

  const lensStore = MOCK_RECOMMENDATION_STORES.find((item) => item.name === 'Lens & Light Co.')
  assert.ok(lensStore)
  assert.deepEqual(mockRecommendationSuggestions(lensStore.id), ['A camera for a weekend trip'])
})

test('mock replies stay inside the selected store and derive product data', () => {
  const store = MOCK_RECOMMENDATION_STORES.find((item) => item.name === 'Lens & Light Co.')
  assert.ok(store)

  const result = mockRecommendationReply(store.id, 'I need a camera for a hiking weekend', 5)
  assert.ok(result.products.length > 0)
  assert.ok(result.products.every((product) => product.storeId === store.id))
  assert.ok(result.products.every((product) => product.pricePerHour > 0))
  assert.equal(result.conversationId, `mock-conversation-${store.id}`)
})

test('mock replies can return an empty result without crossing stores', () => {
  const store = MOCK_RECOMMENDATION_STORES.find((item) => item.name === 'ToolShed Local')
  assert.ok(store)

  const result = mockRecommendationReply(store.id, 'I need a camera for a wedding', 5)
  assert.equal(result.products.length, 0)
  assert.match(result.answer, /could not find an exact match/i)
})
