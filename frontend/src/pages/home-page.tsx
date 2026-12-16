import { AlertCircle, ArrowRight, CalendarCheck, ShieldCheck, Sparkles, Truck } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ROUTES } from '@/app/routes'
import { CategoryIcon } from '@/components/common/category-icon'
import { EquipmentCard } from '@/components/common/equipment-card'
import { LinkButton } from '@/components/common/link-button'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { CATEGORIES, EQUIPMENT } from '@/data/equipment'
import { LIVE_CATALOG, useCatalogProducts, useCatalogStores } from '@/hooks/use-catalog-data'
import { storeFor, toEquipment } from '@/lib/catalog-mapping'

const STEPS = [
  { icon: ShieldCheck, title: 'Find verified gear', text: 'Every provider is vetted and every item is inspected before it ships.' },
  { icon: CalendarCheck, title: 'Pick your dates', text: 'Book for a day or a month with transparent pricing and no surprises.' },
  { icon: Truck, title: 'Pickup or delivery', text: 'Collect it nearby or have it delivered to your door, ready to use.' },
]

function Hero() {
  return (
    <section className="mx-auto max-w-7xl px-4 pt-8 sm:px-6 sm:pt-12">
      <div className="relative isolate overflow-hidden rounded-[2rem] bg-foreground text-background">
        <img src="/images/hero.png" alt="" className="absolute inset-0 -z-10 size-full object-cover opacity-60" />
        <div className="absolute inset-0 -z-10 bg-gradient-to-r from-foreground via-foreground/80 to-transparent" />
        <div className="max-w-2xl px-6 py-16 sm:px-12 sm:py-24">
          <p className="mb-4 inline-block rounded-full bg-background/15 px-4 py-1.5 text-sm font-semibold backdrop-blur">
            Rent it. Use it. Return it.
          </p>
          <h1 className="text-balance text-4xl font-extrabold tracking-tight sm:text-6xl">
            Premium gear, without the price tag.
          </h1>
          <p className="mt-5 max-w-lg text-pretty text-lg text-background/80">
            Cameras, tools, bikes and more from trusted providers near you. Book in minutes, pay only for the days you need.
          </p>
          <div className="mt-8 flex flex-wrap gap-3">
            <LinkButton to={ROUTES.catalog} size="lg" className="h-12 rounded-full px-7 text-base">
              Browse equipment <ArrowRight className="size-4" />
            </LinkButton>
            <LinkButton
              to={ROUTES.register}
              size="lg"
              variant="outline"
              className="h-12 rounded-full border-background/30 bg-transparent px-7 text-base text-background hover:bg-background/10 hover:text-background"
            >
              Create account
            </LinkButton>
          </div>
        </div>
      </div>
    </section>
  )
}

function AiFinderPromo() {
  return (
    <section className="mx-auto mt-8 max-w-7xl px-4 sm:px-6">
      <div className="relative isolate overflow-hidden rounded-[2rem] border bg-brand-soft p-6 sm:p-8">
        <div aria-hidden="true" className="absolute -right-16 -top-20 -z-10 size-56 rounded-full bg-primary/10 blur-3xl" />
        <div className="grid items-center gap-8 md:grid-cols-[minmax(0,1fr)_minmax(0,420px)]">
          <div>
            <p className="inline-flex items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs font-bold uppercase tracking-[0.12em] text-primary backdrop-blur">
              <Sparkles className="size-3.5" aria-hidden="true" />
              New · AI gear finder
            </p>
            <h2 className="mt-4 text-balance text-3xl font-extrabold tracking-tight sm:text-4xl">
              Can&apos;t find it? Just describe it.
            </h2>
            <p className="mt-3 max-w-xl text-pretty text-sm leading-relaxed text-muted-foreground sm:text-base">
              Tell Rentify AI what you need, what for and how long. Get a short list of real matches from a store near
              you — with prices and availability already checked.
            </p>
            <div className="mt-6 flex flex-wrap gap-3">
              <LinkButton to={ROUTES.aiFinder} className="rounded-full px-6">
                Try AI finder <ArrowRight className="size-4" />
              </LinkButton>
              <LinkButton to={ROUTES.catalog} variant="outline" className="rounded-full bg-background/60 px-6">
                Browse catalog
              </LinkButton>
            </div>
          </div>

          <div aria-hidden="true" className="rounded-3xl border bg-background/80 p-4 shadow-xl shadow-primary/5 backdrop-blur">
            <div className="flex justify-end">
              <p className="max-w-[88%] rounded-2xl rounded-br-sm bg-primary px-3 py-2 text-xs font-medium text-primary-foreground">
                Lightweight camera for a hiking weekend
              </p>
            </div>
            <div className="mt-3 flex gap-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-xl bg-brand-gradient text-primary-foreground">
                <Sparkles className="size-4" />
              </span>
              <div className="rounded-2xl rounded-tl-sm bg-secondary px-3 py-2">
                <p className="text-xs font-semibold">I found 3 matches with prices and availability.</p>
                <div className="mt-2 flex flex-wrap gap-1.5">
                  {['Mirrorless kit', 'Action camera', 'Travel tripod'].map((item) => (
                    <span key={item} className="rounded-full bg-background px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                      {item}
                    </span>
                  ))}
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  )
}

function HowItWorks() {
  return (
    <section className="mx-auto mt-20 max-w-7xl px-4 sm:px-6" aria-labelledby="how-heading">
      <h2 id="how-heading" className="text-center text-2xl font-extrabold tracking-tight sm:text-3xl">
        How Rentify works
      </h2>
      <ol className="mt-8 grid gap-4 md:grid-cols-3">
        {STEPS.map((step, index) => (
          <li key={step.title} className="rounded-3xl bg-secondary p-7">
            <span className="grid size-12 place-items-center rounded-2xl bg-background text-primary">
              <step.icon className="size-6" aria-hidden="true" />
            </span>
            <p className="mt-5 text-sm font-bold text-primary">Step {index + 1}</p>
            <h3 className="mt-1 text-lg font-bold">{step.title}</h3>
            <p className="mt-2 text-sm text-muted-foreground">{step.text}</p>
          </li>
        ))}
      </ol>
    </section>
  )
}

function MockHomePage() {
  const featured = EQUIPMENT.filter((item) => item.featured && item.status === 'active').slice(0, 4)

  return (
    <>
      <Hero />
      <AiFinderPromo />

      <section className="mx-auto mt-16 max-w-7xl px-4 sm:px-6" aria-labelledby="categories-heading">
        <h2 id="categories-heading" className="text-2xl font-extrabold tracking-tight sm:text-3xl">
          Shop by category
        </h2>
        <div className="mt-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-5">
          {CATEGORIES.map((category) => (
            <Link
              key={category.id}
              to={`${ROUTES.catalog}?category=${category.id}`}
              className="group flex flex-col items-start gap-3 rounded-3xl border bg-card p-5 transition-all hover:-translate-y-1 hover:border-primary hover:shadow-lg hover:shadow-primary/10"
            >
              <span className="grid size-12 place-items-center rounded-2xl bg-secondary text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground">
                <CategoryIcon category={category.id} className="size-6" />
              </span>
              <span>
                <span className="block font-bold">{category.label}</span>
                <span className="mt-0.5 block text-xs text-muted-foreground">{category.description}</span>
              </span>
            </Link>
          ))}
        </div>
      </section>

      <section className="mx-auto mt-20 max-w-7xl px-4 sm:px-6" aria-labelledby="featured-heading">
        <div className="flex items-end justify-between gap-4">
          <h2 id="featured-heading" className="text-2xl font-extrabold tracking-tight sm:text-3xl">
            Popular this week
          </h2>
          <Link to={ROUTES.catalog} className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
            View all <ArrowRight className="size-4" />
          </Link>
        </div>
        <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {featured.map((item) => <EquipmentCard key={item.id} item={item} />)}
        </div>
      </section>

      <HowItWorks />
    </>
  )
}

function LiveHomePage() {
  const stores = useCatalogStores()
  const products = useCatalogProducts({ per_page: 8, sort: 'created_at', sort_direction: 'desc' })

  const storeList = stores.state.status === 'success' ? stores.state.data : []
  const featured = (products.state.status === 'success' ? products.state.data.data : [])
    .slice(0, 4)
    .map((product) => toEquipment(product, storeFor(product, storeList)))

  return (
    <>
      <Hero />
      <AiFinderPromo />

      <section className="mx-auto mt-16 max-w-7xl px-4 sm:px-6" aria-labelledby="stores-heading">
        <h2 id="stores-heading" className="text-2xl font-extrabold tracking-tight sm:text-3xl">
          Shop by store
        </h2>
        {stores.state.status === 'loading' ? (
          <div className="mt-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3">
            {Array.from({ length: 3 }, (_, index) => <Skeleton key={index} className="h-28 rounded-3xl" />)}
          </div>
        ) : stores.state.status === 'error' ? (
          <div role="alert" className="mt-6 rounded-3xl border bg-card p-6">
            <AlertCircle className="size-6 text-destructive" aria-hidden="true" />
            <p className="mt-3 font-semibold">Unable to load stores</p>
            <p className="mt-1 text-sm text-muted-foreground">{stores.state.error}</p>
            <Button variant="outline" className="mt-4 rounded-full" onClick={() => stores.reload()}>Try again</Button>
          </div>
        ) : (
          <div className="mt-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3">
            {storeList.map((store) => (
              <Link
                key={store.id}
                to={`${ROUTES.catalog}?store=${store.id}`}
                className="group flex flex-col items-start gap-3 rounded-3xl border bg-card p-5 transition-all hover:-translate-y-1 hover:border-primary hover:shadow-lg hover:shadow-primary/10"
              >
                <span className="grid size-12 place-items-center rounded-2xl bg-secondary text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground">
                  <CategoryIcon category={store.id} className="size-6" />
                </span>
                <span>
                  <span className="block font-bold">{store.name}</span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">{store.location ?? store.description ?? ''}</span>
                </span>
              </Link>
            ))}
          </div>
        )}
      </section>

      <section className="mx-auto mt-20 max-w-7xl px-4 sm:px-6" aria-labelledby="featured-heading">
        <div className="flex items-end justify-between gap-4">
          <h2 id="featured-heading" className="text-2xl font-extrabold tracking-tight sm:text-3xl">
            New arrivals
          </h2>
          <Link to={ROUTES.catalog} className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
            View all <ArrowRight className="size-4" />
          </Link>
        </div>
        {products.state.status === 'loading' ? (
          <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className="h-80 rounded-3xl" />)}
          </div>
        ) : products.state.status === 'error' ? (
          <div role="alert" className="mt-6 rounded-3xl border bg-card p-6">
            <AlertCircle className="size-6 text-destructive" aria-hidden="true" />
            <p className="mt-3 font-semibold">Unable to load products</p>
            <p className="mt-1 text-sm text-muted-foreground">{products.state.error}</p>
            <Button variant="outline" className="mt-4 rounded-full" onClick={() => products.reload()}>Try again</Button>
          </div>
        ) : (
          <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {featured.map((item) => <EquipmentCard key={item.id} item={item} />)}
          </div>
        )}
      </section>

      <HowItWorks />
    </>
  )
}

export function HomePage() {
  return LIVE_CATALOG ? <LiveHomePage /> : <MockHomePage />
}
