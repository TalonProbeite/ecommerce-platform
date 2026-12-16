import { CircleDollarSign } from 'lucide-react'
import {
  Bar,
  CartesianGrid,
  ComposedChart,
  Legend,
  Line,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import { EmptyState } from '@/components/common/empty-state'
import { StatCard } from '@/components/common/stat-card'
import {
  formatCompactMoney,
  formatMoney,
  formatPeriodLabel,
  hasRevenueData,
} from '@/lib/analytics'
import type { OrderAnalytics } from '@/types/analytics'

export function RevenuePanel({ orders }: { orders: OrderAnalytics }) {
  if (!hasRevenueData(orders)) {
    return (
      <EmptyState
        icon={CircleDollarSign}
        title="No revenue data"
        description="No paid orders match the selected filters."
      />
    )
  }

  const currency = orders.currency

  return (
    <section className="rounded-3xl border bg-card p-6" aria-labelledby="revenue-heading">
      <div>
        <h2 id="revenue-heading" className="text-lg font-bold">Revenue and average order value</h2>
        <p className="mt-1 text-sm text-muted-foreground">Paid revenue and average order value by period.</p>
      </div>

      <div className="mt-5 grid gap-4 sm:grid-cols-2">
        <StatCard
          label="Revenue"
          value={formatMoney(orders.revenue, currency)}
          hint={`${orders.paidOrders} paid ${orders.paidOrders === 1 ? 'order' : 'orders'}`}
        />
        <StatCard
          label="Average order value"
          value={formatMoney(orders.averageOrderValue, currency)}
          hint="Revenue divided by paid orders"
        />
      </div>

      <div className="mt-6 h-80 w-full" role="img" aria-label="Revenue and average order value by period">
        <ResponsiveContainer width="100%" height="100%">
          <ComposedChart data={orders.revenueByPeriod} margin={{ top: 8, right: 4, bottom: 0, left: -8 }}>
            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
            <XAxis
              dataKey="period"
              tickFormatter={(value) => formatPeriodLabel(String(value))}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
              tickLine={false}
              axisLine={false}
            />
            <YAxis
              yAxisId="revenue"
              tickFormatter={(value) => formatCompactMoney(Number(value), currency)}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
              tickLine={false}
              axisLine={false}
            />
            <YAxis
              yAxisId="aov"
              orientation="right"
              tickFormatter={(value) => formatCompactMoney(Number(value), currency)}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
              tickLine={false}
              axisLine={false}
            />
            <Tooltip
              labelFormatter={(label) => formatPeriodLabel(String(label))}
              formatter={(value, name) => [
                formatMoney(Number(value), currency),
                name === 'revenue' ? 'Revenue' : 'Average order value',
              ]}
              cursor={{ fill: 'var(--muted)', opacity: 0.4 }}
              contentStyle={{
                backgroundColor: 'var(--card)',
                borderColor: 'var(--border)',
                borderRadius: '0.75rem',
                color: 'var(--card-foreground)',
              }}
              labelStyle={{ color: 'var(--foreground)', fontWeight: 600 }}
            />
            <Legend
              formatter={(value) => (value === 'revenue' ? 'Revenue' : 'Average order value')}
              wrapperStyle={{ fontSize: 12 }}
            />
            <Bar
              yAxisId="revenue"
              dataKey="revenue"
              name="Revenue"
              fill="var(--chart-1)"
              radius={[8, 8, 0, 0]}
              isAnimationActive={false}
            />
            <Line
              yAxisId="aov"
              type="monotone"
              dataKey="averageOrderValue"
              name="Average order value"
              stroke="var(--chart-2)"
              strokeWidth={3}
              dot={{ r: 4, fill: 'var(--chart-2)', strokeWidth: 0 }}
              activeDot={{ r: 6 }}
              isAnimationActive={false}
            />
          </ComposedChart>
        </ResponsiveContainer>
      </div>
    </section>
  )
}
