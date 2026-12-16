import { BadgeCheck, CalendarCheck, LockKeyhole, MessageSquareText, ShoppingBag, Sparkles, WandSparkles } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { AiFinderChat } from '@/components/recommendation/ai-finder-chat'
import { RecommendationStorePicker } from '@/components/recommendation/recommendation-store-picker'
import { useCatalogStores } from '@/hooks/use-catalog-data'
import { AI_FINDER_LIVE } from '@/services/recommendation'
import { useAuthStore } from '@/store/auth-store'
import { MOCK_RECOMMENDATION_STORES, mockRecommendationSuggestions } from '@/data/recommendation'

const STEPS = [
  {
    icon: MessageSquareText,
    title: 'Describe it naturally',
    text: 'Say what you need, what for, and any budget or style details.',
  },
  {
    icon: WandSparkles,
    title: 'AI matches the catalog',
    text: 'We compare your request with real products from the selected store.',
  },
  {
    icon: ShoppingBag,
    title: 'Compare and book',
    text: 'Open a match to check availability, dates and the full price.',
  },
]

const TIPS = [
  'Mention the use case: a wedding, a renovation, a weekend trip.',
  'Add a budget per hour if you have one.',
  'Include quantity, size or colour when it matters.',
]

export function AiFinderPage() {
  const user = useAuthStore((state) => state.user)
  const catalogStores = useCatalogStores(AI_FINDER_LIVE)
  const [selectedStoreId, setSelectedStoreId] = useState('')

  const stores = AI_FINDER_LIVE
    ? (catalogStores.state.status === 'success' ? catalogStores.state.data : [])
    : MOCK_RECOMMENDATION_STORES
  const loading = AI_FINDER_LIVE && catalogStores.state.status === 'loading'
  const error = AI_FINDER_LIVE && catalogStores.state.status === 'error' ? catalogStores.state.error : null

  useEffect(() => {
    if (stores.length === 0) return
    setSelectedStoreId((current) => {
      if (current && stores.some((store) => store.id === current)) return current
      const preferred = user?.storeId && stores.some((store) => store.id === user.storeId)
        ? user.storeId
        : stores[0].id
      return preferred
    })
  }, [stores, user?.storeId])

  const selectedStore = useMemo(
    () => stores.find((store) => store.id === selectedStoreId),
    [stores, selectedStoreId],
  )

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-10">
      <section className="relative isolate overflow-hidden rounded-[2rem] border bg-brand-soft p-6 sm:p-9 lg:p-10">
        <div aria-hidden="true" className="absolute -right-24 -top-24 -z-10 size-72 rounded-full bg-primary/10 blur-3xl" />
        <div aria-hidden="true" className="absolute -bottom-28 left-1/3 -z-10 size-64 rounded-full bg-chart-2/10 blur-3xl" />

        <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_350px] lg:items-center">
          <div>
            <p className="inline-flex items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs font-bold uppercase tracking-[0.12em] text-primary backdrop-blur">
              <Sparkles className="size-3.5" aria-hidden="true" />
              AI gear finder
            </p>
            <h1 className="mt-4 text-balance text-4xl font-extrabold tracking-tight sm:text-5xl">
              Describe the job. We&apos;ll find the gear.
            </h1>
            <p className="mt-4 max-w-2xl text-pretty text-base leading-relaxed text-muted-foreground sm:text-lg">
              Skip the filters. Tell Rentify AI what you need in plain language and get a short, curated list of
              matches from one real store — with live prices and availability.
            </p>
            <div className="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold text-muted-foreground">
              <span className="inline-flex items-center gap-1.5"><BadgeCheck className="size-4 text-primary" aria-hidden="true" /> Real catalog prices</span>
              <span className="inline-flex items-center gap-1.5"><CalendarCheck className="size-4 text-primary" aria-hidden="true" /> Availability included</span>
              <span className="inline-flex items-center gap-1.5"><LockKeyhole className="size-4 text-primary" aria-hidden="true" /> Private to your account</span>
            </div>
          </div>

          <RecommendationStorePicker
            stores={stores}
            loading={loading}
            error={error}
            value={selectedStoreId}
            preview={!AI_FINDER_LIVE}
            onChange={setSelectedStoreId}
            onRetry={() => catalogStores.reload()}
          />
        </div>
      </section>

      <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
        <AiFinderChat
          storeId={selectedStoreId}
          storeName={selectedStore?.name ?? ''}
          firstName={user?.firstName ?? ''}
          suggestions={AI_FINDER_LIVE ? undefined : mockRecommendationSuggestions(selectedStoreId)}
        />

        <aside className="space-y-4 lg:sticky lg:top-24">
          <section className="rounded-3xl border bg-card p-5" aria-labelledby="ai-how-heading">
            <h2 id="ai-how-heading" className="font-bold">How it works</h2>
            <ol className="mt-4 space-y-4">
              {STEPS.map((step, index) => (
                <li key={step.title} className="flex gap-3">
                  <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-secondary text-primary">
                    <step.icon className="size-4" aria-hidden="true" />
                  </span>
                  <div>
                    <p className="text-sm font-bold">{index + 1}. {step.title}</p>
                    <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">{step.text}</p>
                  </div>
                </li>
              ))}
            </ol>
          </section>

          <section className="rounded-3xl border bg-card p-5" aria-labelledby="ai-tips-heading">
            <h2 id="ai-tips-heading" className="font-bold">Make it specific</h2>
            <ul className="mt-3 space-y-2 text-sm text-muted-foreground">
              {TIPS.map((tip) => (
                <li key={tip} className="flex gap-2">
                  <Sparkles className="mt-0.5 size-3.5 shrink-0 text-primary" aria-hidden="true" />
                  {tip}
                </li>
              ))}
            </ul>
          </section>

          <section className="rounded-3xl border bg-secondary/60 p-5">
            <p className="inline-flex items-center gap-2 text-sm font-bold">
              <LockKeyhole className="size-4 text-primary" aria-hidden="true" /> Private by default
            </p>
            <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
              The chat is tied to your account. Results only include active items from the store you choose.
            </p>
          </section>
        </aside>
      </div>
    </div>
  )
}
