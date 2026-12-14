import { serviceRequest } from '@/api/catalog-client'
import { RECOMMENDATION_API } from '@/api/endpoints'
import { parseRecommendationChat } from '@/lib/recommendation'
import type { RecommendationChatPayload, RecommendationChatResult } from '@/types/recommendation'

export async function sendRecommendationChat(payload: RecommendationChatPayload): Promise<RecommendationChatResult> {
  const body: Record<string, unknown> = {
    message: payload.message,
    store_id: payload.storeId,
    limit: payload.limit ?? 6,
  }
  if (payload.conversationId) body.conversation_id = payload.conversationId

  const { data } = await serviceRequest<unknown>(RECOMMENDATION_API, {
    url: '/chat',
    method: 'post',
    data: body,
    signal: payload.signal,
  })

  return parseRecommendationChat(data)
}
