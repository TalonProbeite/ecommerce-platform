import { Sparkles } from 'lucide-react'
import { formatEurCents } from '@/lib/money'
import { cn } from '@/lib/utils'
import type { RecommendationChatMessage, RecommendationFilters } from '@/types/recommendation'
import { RecommendationProductCard } from './recommendation-product-card'

function FilterChips({ filters }: { filters: RecommendationFilters }) {
  const chips: string[] = []
  if (filters.priceMin !== undefined) chips.push(`Min ${formatEurCents(filters.priceMin)}/hr`)
  if (filters.priceMax !== undefined) chips.push(`Max ${formatEurCents(filters.priceMax)}/hr`)
  if (chips.length === 0) return null

  return (
    <div className="mt-3 flex flex-wrap gap-1.5">
      {chips.map((chip) => (
        <span key={chip} className="rounded-full border bg-background/70 px-2.5 py-1 text-[11px] font-semibold text-muted-foreground">
          {chip}
        </span>
      ))}
    </div>
  )
}

export function RecommendationMessage({ message }: { message: RecommendationChatMessage }) {
  const assistant = message.role === 'assistant'
  const products = message.products ?? []

  return (
    <article className={cn('flex gap-3', assistant ? 'items-start' : 'justify-end')}>
      {assistant ? (
        <span className="mt-0.5 grid size-9 shrink-0 place-items-center rounded-2xl bg-brand-gradient text-primary-foreground shadow-md shadow-primary/20">
          <Sparkles className="size-4" aria-hidden="true" />
        </span>
      ) : null}

      <div className={cn('min-w-0', assistant ? 'flex-1' : 'max-w-[85%] sm:max-w-[75%]')}>
        <div className={cn(
          'rounded-3xl px-4 py-3 text-sm leading-relaxed',
          assistant
            ? 'rounded-tl-md bg-secondary/70 text-foreground'
            : 'rounded-br-md bg-primary text-primary-foreground',
        )}>
          <p className="whitespace-pre-line text-pretty">{message.content}</p>
          {message.filters ? <FilterChips filters={message.filters} /> : null}
        </div>

        {assistant && products.length > 0 ? (
          <div className="mt-3 grid gap-3 sm:grid-cols-2">
            {products.map((product, index) => (
              <RecommendationProductCard key={product.productId} product={product} index={index} />
            ))}
          </div>
        ) : null}
      </div>
    </article>
  )
}
