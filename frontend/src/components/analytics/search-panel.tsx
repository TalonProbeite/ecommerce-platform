import { Search } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { EmptyState } from '@/components/common/empty-state'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatCount, hasSearchData } from '@/lib/analytics'
import type { SearchAnalytics } from '@/types/analytics'

export function SearchPanel({ search }: { search: SearchAnalytics }) {
  if (!hasSearchData(search)) {
    return (
      <EmptyState
        icon={Search}
        title="No search data"
        description="No search events match the selected filters."
      />
    )
  }

  return (
    <section className="rounded-3xl border bg-card p-6" aria-labelledby="search-heading">
      <div>
        <h2 id="search-heading" className="text-lg font-bold">Search behavior</h2>
        <p className="mt-1 text-sm text-muted-foreground">Most frequent queries and searches that returned nothing.</p>
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <div>
          <h3 className="text-sm font-semibold">Top search queries</h3>
          {search.topQueries.length === 0 ? (
            <p className="mt-4 rounded-2xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
              No search queries in this period.
            </p>
          ) : (
            <div className="mt-4 h-72 w-full" role="img" aria-label="Top search queries">
              <ul className="sr-only">
                {search.topQueries.map((entry) => (
                  <li key={entry.query}>{entry.query}: {formatCount(entry.searches)} searches</li>
                ))}
              </ul>
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={search.topQueries}
                  layout="vertical"
                  margin={{ top: 4, right: 16, bottom: 0, left: 8 }}
                >
                  <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" horizontal={false} />
                  <XAxis
                    type="number"
                    allowDecimals={false}
                    tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
                    tickLine={false}
                    axisLine={false}
                  />
                  <YAxis
                    type="category"
                    dataKey="query"
                    width={110}
                    tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
                    tickLine={false}
                    axisLine={false}
                  />
                  <Tooltip
                    formatter={(value) => [formatCount(Number(value)), 'Searches']}
                    cursor={{ fill: 'var(--muted)', opacity: 0.4 }}
                    contentStyle={{
                      backgroundColor: 'var(--card)',
                      borderColor: 'var(--border)',
                      borderRadius: '0.75rem',
                      color: 'var(--card-foreground)',
                    }}
                    labelStyle={{ color: 'var(--foreground)', fontWeight: 600 }}
                  />
                  <Bar
                    dataKey="searches"
                    name="Searches"
                    fill="var(--chart-1)"
                    radius={[0, 8, 8, 0]}
                    isAnimationActive={false}
                  />
                </BarChart>
              </ResponsiveContainer>
            </div>
          )}
        </div>

        <div>
          <h3 className="text-sm font-semibold">Zero-result queries</h3>
          {search.zeroResultQueries.length === 0 ? (
            <p className="mt-4 rounded-2xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
              No zero-result searches in this period.
            </p>
          ) : (
            <div className="mt-4 overflow-hidden rounded-2xl border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead className="pl-4">Query</TableHead>
                    <TableHead className="pr-4 text-right">Searches</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {search.zeroResultQueries.map((entry) => (
                    <TableRow key={entry.query}>
                      <TableCell className="max-w-64 whitespace-normal break-words pl-4 font-medium">
                        {entry.query}
                      </TableCell>
                      <TableCell className="pr-4 text-right tabular-nums">{formatCount(entry.searches)}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </div>
      </div>
    </section>
  )
}
