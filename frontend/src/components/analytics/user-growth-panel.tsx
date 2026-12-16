import { Users } from 'lucide-react'
import { CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { EmptyState } from '@/components/common/empty-state'
import { formatCount, formatPeriodLabel, hasUserGrowthData } from '@/lib/analytics'
import type { UserGrowthPoint } from '@/types/analytics'

export function UserGrowthPanel({ points }: { points: UserGrowthPoint[] }) {
  if (!hasUserGrowthData(points)) {
    return (
      <EmptyState
        icon={Users}
        title="No registration data"
        description="No registration events match the selected filters."
      />
    )
  }

  const total = points.reduce((sum, point) => sum + point.count, 0)

  return (
    <section className="rounded-3xl border bg-card p-6" aria-labelledby="user-growth-heading">
      <div>
        <h2 id="user-growth-heading" className="text-lg font-bold">Registration growth</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          {formatCount(total)} new {total === 1 ? 'registration' : 'registrations'} in the selected period.
        </p>
      </div>
      <div className="mt-6 h-72 w-full" role="img" aria-label="Registration growth by period">
        <ResponsiveContainer width="100%" height="100%">
          <LineChart data={points} margin={{ top: 8, right: 12, bottom: 0, left: -8 }}>
            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
            <XAxis
              dataKey="period"
              tickFormatter={(value) => formatPeriodLabel(String(value))}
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
              labelFormatter={(label) => formatPeriodLabel(String(label))}
              formatter={(value) => [formatCount(Number(value)), 'Registrations']}
              contentStyle={{
                backgroundColor: 'var(--card)',
                borderColor: 'var(--border)',
                borderRadius: '0.75rem',
                color: 'var(--card-foreground)',
              }}
              labelStyle={{ color: 'var(--foreground)', fontWeight: 600 }}
            />
            <Line
              type="monotone"
              dataKey="count"
              name="Registrations"
              stroke="var(--chart-1)"
              strokeWidth={3}
              dot={{ r: 4, fill: 'var(--chart-1)', strokeWidth: 0 }}
              activeDot={{ r: 6 }}
              isAnimationActive={false}
            />
          </LineChart>
        </ResponsiveContainer>
      </div>
    </section>
  )
}
