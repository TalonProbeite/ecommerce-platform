import { isMockApi } from '@/api/client'
import { CanceledError } from '@/api/http'
import { sendRecommendationChat } from '@/api/recommendation-client'
import { mockRecommendationReply } from '@/data/recommendation'
import type { RecommendationChatPayload, RecommendationChatResult } from '@/types/recommendation'

export const AI_FINDER_LIVE = !isMockApi

function waitForPreview(signal?: AbortSignal): Promise<void> {
  return new Promise((resolve, reject) => {
    if (signal?.aborted) {
      reject(new CanceledError())
      return
    }
    const timer = window.setTimeout(() => {
      signal?.removeEventListener('abort', abort)
      resolve()
    }, 650)
    const abort = () => {
      window.clearTimeout(timer)
      reject(new CanceledError())
    }
    signal?.addEventListener('abort', abort, { once: true })
  })
}

export async function sendRecommendationMessage(payload: RecommendationChatPayload): Promise<RecommendationChatResult> {
  if (!isMockApi) return sendRecommendationChat(payload)

  await waitForPreview(payload.signal)
  if (payload.signal?.aborted) throw new CanceledError()

  return mockRecommendationReply(
    payload.storeId,
    payload.message,
    payload.limit,
    payload.conversationId,
  )
}
