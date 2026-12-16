import { useCallback, useEffect, useRef, useState } from 'react'
import { CanceledError } from '@/api/http'
import { recommendationErrorMessage } from '@/lib/recommendation'
import { sendRecommendationMessage } from '@/services/recommendation'
import type { RecommendationChatMessage } from '@/types/recommendation'

let messageSequence = 0

function messageId(): string {
  messageSequence += 1
  return `recommendation-message-${Date.now()}-${messageSequence}`
}

export function useRecommendationChat(storeId: string) {
  const [messages, setMessages] = useState<RecommendationChatMessage[]>([])
  const [conversationId, setConversationId] = useState<string | null>(null)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const storeRef = useRef(storeId)
  const conversationRef = useRef<string | null>(null)
  const pendingRef = useRef(false)
  const abortRef = useRef<AbortController | null>(null)
  const lastPromptRef = useRef<string | null>(null)

  useEffect(() => {
    storeRef.current = storeId
  }, [storeId])

  useEffect(() => {
    return () => abortRef.current?.abort()
  }, [])

  useEffect(() => {
    abortRef.current?.abort()
    abortRef.current = null
    conversationRef.current = null
    pendingRef.current = false
    lastPromptRef.current = null
    setMessages([])
    setConversationId(null)
    setPending(false)
    setError(null)
  }, [storeId])

  const run = useCallback(async (rawMessage: string, appendUserMessage: boolean) => {
    const message = rawMessage.trim()
    const requestStoreId = storeRef.current
    if (!message || !requestStoreId || pendingRef.current) return

    abortRef.current?.abort()
    const controller = new AbortController()
    abortRef.current = controller
    pendingRef.current = true
    lastPromptRef.current = message

    if (appendUserMessage) {
      setMessages((current) => [...current, { id: messageId(), role: 'user', content: message }])
    }
    setPending(true)
    setError(null)

    try {
      const result = await sendRecommendationMessage({
        message,
        storeId: requestStoreId,
        conversationId: conversationRef.current ?? undefined,
        signal: controller.signal,
      })

      if (controller.signal.aborted || storeRef.current !== requestStoreId) return

      conversationRef.current = result.conversationId
      setConversationId(result.conversationId)
      setMessages((current) => [
        ...current,
        {
          id: messageId(),
          role: 'assistant',
          content: result.answer,
          products: result.products,
          filters: result.extractedFilters,
        },
      ])
    } catch (requestError) {
      if (controller.signal.aborted || requestError instanceof CanceledError) return
      setError(recommendationErrorMessage(requestError))
    } finally {
      if (abortRef.current === controller) {
        abortRef.current = null
        pendingRef.current = false
        setPending(false)
      }
    }
  }, [])

  const send = useCallback((message: string) => {
    void run(message, true)
  }, [run])

  const retry = useCallback(() => {
    if (lastPromptRef.current) void run(lastPromptRef.current, false)
  }, [run])

  const reset = useCallback(() => {
    abortRef.current?.abort()
    abortRef.current = null
    conversationRef.current = null
    pendingRef.current = false
    lastPromptRef.current = null
    setMessages([])
    setConversationId(null)
    setPending(false)
    setError(null)
  }, [])

  return { messages, conversationId, pending, error, send, retry, reset }
}
