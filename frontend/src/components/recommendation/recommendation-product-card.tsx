import { ArrowUpRight, CheckCircle2, PackageSearch, Sparkles, XCircle } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ROUTES } from '@/app/routes'
import { formatEurCents } from '@/lib/money'
import { cn } from '@/lib/utils'
import type { RecommendationProduct } from '@/types/recommendation'

export function RecommendationProductCard({
  product,
  index,
}: {
  product: RecommendationProduct
  index: number
}) {
  return (
    <Link
      to={ROUTES.equipment(product.productId)}
      className="group flex flex-col rounded-2xl border bg-background p-4 transition-all hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-lg hover:shadow-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
    >
      <div className="flex items-start justify-between gap-3">
        <span className="grid size-10 place-items-center rounded-xl bg-brand-soft text-primary">
          <PackageSearch className="size-5" aria-hidden="true" />
        </span>
        <span className={cn(
          'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold',
          product.available ? 'bg-success/10 text-success' : 'bg-muted text-muted-foreground',
        )}>
          {product.available
            ? <CheckCircle2 className="size-3" aria-hidden="true" />
            : <XCircle className="size-3" aria-hidden="true" />}
          {product.available ? 'Available' : 'Unavailable'}
        </span>
      </div>

      <p className="mt-3 inline-flex items-center gap-1 text-[11px] font-bold uppercase tracking-[0.12em] text-primary">
        <Sparkles className="size-3" aria-hidden="true" />
        {index === 0 ? 'Best match' : 'Also matches'}
      </p>
      <h4 className="mt-1 text-balance font-bold leading-snug">{product.name}</h4>
      {product.description ? (
        <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-muted-foreground">{product.description}</p>
      ) : null}

      <div className="mt-auto flex items-end justify-between gap-3 pt-4">
        <div>
          <p className="text-xs text-muted-foreground">From</p>
          <p>
            <span className="text-lg font-extrabold">{formatEurCents(product.pricePerHour)}</span>
            <span className="text-xs text-muted-foreground"> / hour</span>
          </p>
        </div>
        <div className="text-right">
          <p className="text-xs text-muted-foreground">Deposit</p>
          <p className="text-sm font-semibold">{formatEurCents(product.depositAmount)}</p>
        </div>
      </div>

      <span className="mt-3 inline-flex items-center gap-1 border-t pt-3 text-xs font-bold text-primary">
        View item <ArrowUpRight className="size-3.5 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5" aria-hidden="true" />
      </span>
    </Link>
  )
}
