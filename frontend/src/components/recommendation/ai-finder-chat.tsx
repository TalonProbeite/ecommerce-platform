import { AlertCircle, RotateCcw, Sparkles } from 'lucide-react'
import { useEffect, useRef } from 'react'
import { Button } from '@/components/ui/button'
import { useRecommendationChat } from '@/hooks/use-recommendation-chat'
import { cn } from '@/lib/utils'
import type { RecommendationChatMessage } from '@/types/recommendation'
import { RecommendationComposer } from './recommendation-composer'
import { RecommendationMessage } from './recommendation-message'
import { RecommendationSuggestions } from './recommendation-suggestions'

function ThinkingBubble() {
  return (
    <div className="flex items-start gap-3" role="status" aria-live="polite">
      <span className="mt-0.5 grid size-9 shrink-0 place-items-center rounded-2xl bg-brand-gradient text-primary-foreground shadow-md shadow-primary/20">
        <Sparkles className="size-4 animate-pulse" aria-hidden="true" />
      </span>
      <div className="rounded-3xl rounded-tl-md bg-secondary/70 px-4 py-3">
        <p className="text-sm font-semibold">Searching the catalog...</p>
        <span className="mt-2 flex gap-1" aria-hidden="true">
          {[0, 1, 2].map((index) => (
            <span
              key={index}
              className="size-1.5 animate-bounce rounded-full bg-primary"
              style={{ animationDelay: `${index * 120}ms` }}
            />
          ))}
        </span>
        <span className="sr-only">The AI is looking for matching equipment.</span>
      </div>
    </div>
  )
}

export function AiFinderChat({
  storeId,
  storeName,
  firstName,
  suggestions,
}: {
  storeId: string
  storeName: string
  firstName: string
  suggestions?: string[]
}) {
  const { messages, pending, error, send, retry, reset } = useRecommendationChat(storeId)
  const scrollRef = useRef<HTMLDivElement | null>(null)
  const hasConversation = messages.length > 0 || pending

  useEffect(() => {
    const container = scrollRef.current
    if (!container) return
    container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' })
  }, [messages, pending, error])

  const greeting: RecommendationChatMessage = {
    id: 'ai-finder-greeting',
    role: 'assistant',
    content: `Hi${firstName ? ` ${firstName}` : ''}. Tell me what you want to rent and what you will use it for. I will search ${storeName || 'the selected store'} and show you the closest matches with real prices.`,
  }

  return (
    <section className="flex min-h-[640px] flex-col overflow-hidden rounded-[2rem] border bg-card shadow-xl shadow-primary/5" aria-label="AI finder chat">
      <header className="flex items-center justify-between gap-3 border-b px-4 py-3 sm:px-5">
        <div className="flex min-w-0 items-center gap-3">
          <span className="relative grid size-10 shrink-0 place-items-center rounded-2xl bg-brand-gradient text-primary-foreground shadow-md shadow-primary/20">
            <Sparkles className="size-5" aria-hidden="true" />
            <span className={cn('absolute -bottom-0.5 -right-0.5 size-3 rounded-full border-2 border-card', pending ? 'animate-pulse bg-warning' : 'bg-success')} />
          </span>
          <div className="min-w-0">
            <h2 className="truncate font-bold">Rentify AI</h2>
            <p className="truncate text-xs text-muted-foreground">
              {pending ? 'Searching the catalog...' : storeName ? `Searching ${storeName}` : 'Choose a store to begin'}
            </p>
          </div>
        </div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          className="rounded-full"
          onClick={reset}
          disabled={!hasConversation}
        >
          <RotateCcw className="size-3.5" aria-hidden="true" /> New chat
        </Button>
      </header>

      <div
        ref={scrollRef}
        className="flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-5"
        role="log"
        aria-live="polite"
        aria-relevant="additions text"
        aria-label="Conversation"
      >
        <RecommendationMessage message={greeting} />

        {messages.length === 0 ? (
          <div className="pl-12">
            <RecommendationSuggestions disabled={pending || !storeId} suggestions={suggestions} onSelect={send} />
          </div>
        ) : null}

        {messages.map((message) => (
          <RecommendationMessage key={message.id} message={message} />
        ))}

        {pending ? <ThinkingBubble /> : null}

        {error ? (
          <div className="ml-12 rounded-2xl border border-destructive/30 bg-destructive/5 p-4" role="alert">
            <p className="flex items-center gap-2 text-sm font-semibold text-destructive">
              <AlertCircle className="size-4" aria-hidden="true" /> Could not get a recommendation
            </p>
            <p className="mt-1 text-sm text-muted-foreground">{error}</p>
            <Button type="button" variant="outline" size="sm" className="mt-3 rounded-full" onClick={retry}>
              Try again
            </Button>
          </div>
        ) : null}

      </div>

      <RecommendationComposer disabled={!storeId} pending={pending} onSend={send} />
    </section>
  )
}
