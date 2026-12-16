import type { FormEvent } from 'react'
import { Filter, RotateCcw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { isAnalyticsGroup, type AnalyticsFilterErrors } from '@/lib/analytics'
import type { AnalyticsFilters } from '@/types/analytics'

interface AnalyticsFiltersProps {
  value: AnalyticsFilters
  errors: AnalyticsFilterErrors
  loading: boolean
  onChange: (value: AnalyticsFilters) => void
  onApply: () => void
  onReset: () => void
}

export function AnalyticsFilterForm({
  value,
  errors,
  loading,
  onChange,
  onApply,
  onReset,
}: AnalyticsFiltersProps) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    onApply()
  }

  return (
    <form onSubmit={submit} className="mt-8 rounded-3xl border bg-card p-5 sm:p-6" noValidate>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto] lg:items-end">
        <div>
          <Label htmlFor="analytics-from">From</Label>
          <Input
            id="analytics-from"
            type="date"
            value={value.from}
            onChange={(event) => onChange({ ...value, from: event.target.value })}
            aria-invalid={Boolean(errors.from)}
            aria-describedby={errors.from ? 'analytics-from-error' : undefined}
            className="mt-2 h-10"
          />
          {errors.from ? <p id="analytics-from-error" className="mt-1 text-xs text-destructive">{errors.from}</p> : null}
        </div>
        <div>
          <Label htmlFor="analytics-to">To</Label>
          <Input
            id="analytics-to"
            type="date"
            value={value.to}
            onChange={(event) => onChange({ ...value, to: event.target.value })}
            aria-invalid={Boolean(errors.to)}
            aria-describedby={errors.to ? 'analytics-to-error' : undefined}
            className="mt-2 h-10"
          />
          {errors.to ? <p id="analytics-to-error" className="mt-1 text-xs text-destructive">{errors.to}</p> : null}
        </div>
        <div>
          <Label htmlFor="analytics-group">Group by</Label>
          <select
            id="analytics-group"
            value={value.group}
            onChange={(event) => {
              if (isAnalyticsGroup(event.target.value)) onChange({ ...value, group: event.target.value })
            }}
            aria-invalid={Boolean(errors.group)}
            className="mt-2 h-10 w-full rounded-lg border border-input bg-transparent px-3 text-sm focus-visible:border-ring focus-visible:outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
          >
            <option value="day">Day</option>
            <option value="week">Week</option>
            <option value="month">Month</option>
          </select>
          {errors.group ? <p className="mt-1 text-xs text-destructive">{errors.group}</p> : null}
        </div>
        <div>
          <Label htmlFor="analytics-store">Store ID <span className="font-normal text-muted-foreground">(optional)</span></Label>
          <Input
            id="analytics-store"
            type="text"
            value={value.storeId}
            placeholder="UUID"
            autoComplete="off"
            spellCheck={false}
            onChange={(event) => onChange({ ...value, storeId: event.target.value })}
            aria-invalid={Boolean(errors.storeId)}
            aria-describedby={errors.storeId ? 'analytics-store-error' : undefined}
            className="mt-2 h-10 font-mono text-xs"
          />
          {errors.storeId ? <p id="analytics-store-error" className="mt-1 text-xs text-destructive">{errors.storeId}</p> : null}
        </div>
        <div className="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-1">
          <Button type="submit" className="h-10 rounded-full px-4" disabled={loading}>
            <Filter aria-hidden="true" />
            {loading ? 'Updating…' : 'Apply'}
          </Button>
          <Button type="button" variant="outline" className="h-10 rounded-full px-4" onClick={onReset} disabled={loading}>
            <RotateCcw aria-hidden="true" />
            Reset
          </Button>
        </div>
      </div>
      {errors.from || errors.to || errors.group || errors.storeId ? (
        <p role="alert" className="mt-3 text-sm text-destructive">Fix the highlighted filters before applying.</p>
      ) : null}
    </form>
  )
}
