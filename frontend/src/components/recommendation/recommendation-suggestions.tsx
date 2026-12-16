import { Sparkles } from 'lucide-react'

const DEFAULT_SUGGESTIONS = [
  'A camera for a weekend trip',
  'A drill for a small renovation',
  'An e-bike for city commutes',
  'A tent for two people',
]

export function RecommendationSuggestions({
  disabled,
  suggestions = DEFAULT_SUGGESTIONS,
  onSelect,
}: {
  disabled: boolean
  suggestions?: string[]
  onSelect: (suggestion: string) => void
}) {
  return (
    <div>
      <p className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-[0.12em] text-muted-foreground">
        <Sparkles className="size-3.5" aria-hidden="true" />
        Try asking
      </p>
      <div className="mt-2 flex flex-wrap gap-2">
        {suggestions.map((suggestion) => (
          <button
            key={suggestion}
            type="button"
            disabled={disabled}
            onClick={() => onSelect(suggestion)}
            className="rounded-full border bg-background px-3 py-1.5 text-left text-xs font-semibold transition-colors hover:border-primary hover:bg-accent disabled:cursor-not-allowed disabled:opacity-50"
          >
            {suggestion}
          </button>
        ))}
      </div>
    </div>
  )
}
