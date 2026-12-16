import { BarChart3 } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { EmptyState } from '@/components/common/empty-state'
import { formatConversionRate, formatCount, hasOrderData } from '@/lib/analytics'
import type { OrderAnalytics } from '@/types/analytics'

export function OrderFunnelPanel({ orders }: { orders: OrderAnalytics }) {
  if (!hasOrderData(orders)) {
    return (
      <EmptyState
        icon={BarChart3}
        title="No order activity"
        description="No orders were created, paid or cancelled in the selected period."
      />
    )
  }

  const rows = [
    { stage: 'Created', count: orders.funnel.created, fill: 'var(--chart-1)' },
    { stage: 'Paid', count: orders.funnel.paid, fill: 'var(--chart-3)' },
    { stage: 'Cancelled', count: orders.funnel.cancelled, fill: 'var(--chart-2)' },
  ]

  return (
    <section className="rounded-3xl border bg-card p-6" aria-labelledby="order-funnel-heading">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 id="order-funnel-heading" className="text-lg font-bold">Order funnel</h2>
          <p className="mt-1 text-sm text-muted-foreground">Created, paid and cancelled orders.</p>
        </div>
        <p className="rounded-full bg-secondary px-3 py-1.5 text-sm font-semibold text-secondary-foreground">
          Conversion {formatConversionRate(orders.conversionRate)}
        </p>
      </div>
      <div className="mt-6 h-72 w-full" role="img" aria-label="Order funnel by stage">
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={rows} margin={{ top: 8, right: 12, bottom: 0, left: -8 }}>
            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
            <XAxis
              dataKey="stage"
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
              tickLine={false}
              axisLine={false}
            />
            <YAxis
              allowDecimals={false}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
              tickLine={false}
              axisLine={false}
            />
            <Tooltip
              formatter={(value) => [formatCount(Number(value)), 'Orders']}
              cursor={{ fill: 'var(--muted)', opacity: 0.4 }}
              contentStyle={{
                backgroundColor: 'var(--card)',
                borderColor: 'var(--border)',
                borderRadius: '0.75rem',
                color: 'var(--card-foreground)',
              }}
              labelStyle={{ color: 'var(--foreground)', fontWeight: 600 }}
            />
            <Bar dataKey="count" name="Orders" radius={[8, 8, 0, 0]} isAnimationActive={false}>
              {rows.map((row) => (
                <Cell key={row.stage} fill={row.fill} />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
    </section>
  )
}
