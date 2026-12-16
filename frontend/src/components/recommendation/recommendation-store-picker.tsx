import { AlertCircle, MapPin, RefreshCw, Store as StoreIcon } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import type { Store } from '@/types/catalog'

export function RecommendationStorePicker({
  stores,
  loading,
  error,
  value,
  preview,
  onChange,
  onRetry,
}: {
  stores: Store[]
  loading: boolean
  error: string | null
  value: string
  preview: boolean
  onChange: (storeId: string) => void
  onRetry: () => void
}) {
  const selected = stores.find((store) => store.id === value)
  const items = stores.map((store) => ({ value: store.id, label: store.name }))

  return (
    <div className="rounded-3xl border bg-background/80 p-5 shadow-sm backdrop-blur">
      <div className="flex items-center justify-between gap-3">
        <p className="inline-flex items-center gap-2 text-sm font-bold">
          <span className="grid size-8 place-items-center rounded-xl bg-secondary text-primary">
            <StoreIcon className="size-4" aria-hidden="true" />
          </span>
          Shopping at
        </p>
        {preview ? <Badge variant="secondary">Preview data</Badge> : null}
      </div>

      {loading ? (
        <Skeleton className="mt-4 h-11 rounded-full" />
      ) : error ? (
        <div className="mt-4 rounded-2xl border border-destructive/30 bg-destructive/5 p-3" role="alert">
          <p className="flex items-center gap-2 text-sm font-semibold text-destructive">
            <AlertCircle className="size-4" aria-hidden="true" /> Stores unavailable
          </p>
          <p className="mt-1 text-xs text-muted-foreground">{error}</p>
          <Button type="button" variant="outline" size="sm" className="mt-3 rounded-full" onClick={onRetry}>
            <RefreshCw className="size-3.5" aria-hidden="true" /> Try again
          </Button>
        </div>
      ) : stores.length === 0 ? (
        <p className="mt-4 rounded-2xl border border-dashed p-3 text-sm text-muted-foreground">
          No active stores are available right now. Try again later.
        </p>
      ) : (
        <Select items={items} value={value} onValueChange={(next) => { if (next) onChange(next) }}>
          <SelectTrigger
            className="mt-4 h-11 w-full rounded-full px-4"
            aria-label="Store to search"
            aria-describedby="ai-finder-store-hint"
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {items.map((item) => <SelectItem key={item.value} value={item.value}>{item.label}</SelectItem>)}
          </SelectContent>
        </Select>
      )}

      <div id="ai-finder-store-hint" className="mt-3 text-xs text-muted-foreground">
        {selected?.location ? (
          <p className="flex items-center gap-1.5">
            <MapPin className="size-3.5" aria-hidden="true" /> {selected.location}
          </p>
        ) : null}
        <p className="mt-1">The AI searches this store&apos;s catalog only. Change the store to start a new chat.</p>
      </div>
    </div>
  )
}
