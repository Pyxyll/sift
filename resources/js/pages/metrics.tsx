import { ModelTag, TierMarker } from '@/components/signals';
import { Card, CardHeader, Empty, PageHeader } from '@/components/ui';
import { humanize, ms, num, pct, perThousand, usd } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head } from '@inertiajs/react';

interface Metrics {
    runs: number;
    ai_runs: number;
    baseline_runs: number;
    failed_runs: number;
    avg_cost: number | null;
    median_latency_ms: number | null;
    tiers: { tier: number; runs: number; avg_cost: number | null; p50_latency_ms: number | null }[];
    stages: {
        stage: string;
        model: string;
        calls: number;
        ok: number;
        p50_ms: number | null;
        p95_ms: number | null;
        avg_input_tokens: number | null;
        avg_output_tokens: number | null;
        cache_share: number | null;
        cost: number;
        avg_cost: number | null;
    }[];
    tools: { tool: string; calls: number; ok: number }[];
    problems: { stage: string; status: string; count: number }[];
    fallbacks: number;
    corrections: { field: string; decided: number; changed: number }[];
    budget: { spent_today: number; daily_limit: number; ticket_limit: number; spent_total: number };
}

const TIER_NAME = ['', 'Stopped after the first tier', 'Investigated by Sonnet', 'Reviewed by Opus'];
const STAGE_NAME: Record<string, string> = { classify: 'Sort every ticket', investigate: 'Investigate', review: 'Review the investigation' };

function Stat({ label, value, note }: { label: string; value: string; note?: string }) {
    return (
        <Card className="p-5">
            <p className="text-ink-3 text-[13px]">{label}</p>
            <p className="text-ink tnum mt-2 font-mono text-[28px] leading-8 font-medium tracking-[-0.01em]">{value}</p>
            {note && <p className="text-ink-3 mt-1 text-[12px]">{note}</p>}
        </Card>
    );
}

export default function MetricsPage({ metrics: m }: { metrics: Metrics }) {
    const firstTierShare = m.ai_runs ? (m.tiers[0]?.runs ?? 0) / m.ai_runs : null;
    const maxRuns = Math.max(1, ...m.tiers.map((t) => t.runs));
    // Every ticket passes tier one; tiers two and three are subsets. Show how many reached each tier.
    const reached = [m.tiers[0].runs + m.tiers[1].runs + m.tiers[2].runs, m.tiers[1].runs + m.tiers[2].runs, m.tiers[2].runs];

    return (
        <>
            <Head title="Metrics" />
            <PageHeader
                title="Metrics"
                description="What the pipeline has actually done since the demo last reset, read from its step log. Every model call is counted with its tokens, time and cost."
            />

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Stat
                    label="Tickets triaged"
                    value={num(m.runs)}
                    note={m.baseline_runs ? `${m.baseline_runs} by the rules alone` : 'All with Claude on'}
                />
                <Stat label="Handled by the first tier alone" value={pct(firstTierShare)} note="The rest needed a bigger model" />
                <Stat
                    label="Cost per 1,000 tickets"
                    value={perThousand(m.avg_cost)}
                    note={m.avg_cost !== null ? `${usd(m.avg_cost, { precise: true })} a ticket on average` : 'No AI runs yet'}
                />
                <Stat label="Median time to triage" value={ms(m.median_latency_ms)} note="From queue to assigned" />
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <Card>
                    <CardHeader title="How far tickets went" meta="Bigger models only run when they're needed" />
                    {m.ai_runs === 0 ? (
                        <Empty>No AI runs yet. Report a problem and it shows up here.</Empty>
                    ) : (
                        <div className="space-y-5 px-5 py-5">
                            {[1, 2, 3].map((tier) => {
                                const row = m.tiers[tier - 1];
                                const share = reached[tier - 1] / Math.max(1, reached[0]);
                                return (
                                    <div key={tier} className="grid grid-cols-[24px_1fr] gap-3">
                                        <span className="pt-1">
                                            <TierMarker tier={tier} size="lg" />
                                        </span>
                                        <div>
                                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                                <p className="text-ink text-[13px]">
                                                    {tier === 1 ? 'Sorted by Haiku' : tier === 2 ? 'Reached Sonnet' : 'Reached Opus'}
                                                    <span className="text-ink-3 ml-2">{TIER_NAME[tier]}</span>
                                                </p>
                                                <p className="text-ink-2 tnum font-mono text-[12px]">
                                                    {num(reached[tier - 1])} tickets, {pct(share)}
                                                </p>
                                            </div>
                                            <div className="bg-raised mt-2 h-2.5 overflow-hidden rounded-full">
                                                <div className="bg-accent h-full rounded-full" style={{ width: `${share * 100}%` }} />
                                            </div>
                                            <p className="text-ink-3 tnum mt-1.5 font-mono text-[11px]">
                                                Stopped here: {num(row.runs)}, {usd(row.avg_cost, { precise: true })} each on average, median{' '}
                                                {ms(row.p50_latency_ms)}
                                                {row.runs > 0 && maxRuns ? '' : ''}
                                            </p>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </Card>

                <Card>
                    <CardHeader title="Spend" meta="Hard limits, checked before every call" />
                    <div className="space-y-4 px-5 py-5">
                        <div>
                            <div className="mb-1.5 flex items-baseline justify-between text-[13px]">
                                <span className="text-ink-2">Today</span>
                                <span className="text-ink tnum font-mono text-[12px]">
                                    {usd(m.budget.spent_today, { precise: true })} of {usd(m.budget.daily_limit)}
                                </span>
                            </div>
                            <div className="bg-raised h-1.5 overflow-hidden rounded-full">
                                <div
                                    className="bg-ink-3 h-full rounded-full"
                                    style={{ width: `${Math.min(1, m.budget.spent_today / Math.max(m.budget.daily_limit, 0.0001)) * 100}%` }}
                                />
                            </div>
                        </div>
                        <dl className="space-y-2 text-[13px]">
                            <div className="flex justify-between">
                                <dt className="text-ink-2">Limit per ticket</dt>
                                <dd className="tnum font-mono text-[12px]">{usd(m.budget.ticket_limit)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-ink-2">Spent since the reset</dt>
                                <dd className="tnum font-mono text-[12px]">{usd(m.budget.spent_total, { precise: true })}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-ink-2">Fell back to the rules</dt>
                                <dd className="tnum font-mono text-[12px]">{num(m.fallbacks)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-ink-2">Runs that failed</dt>
                                <dd className="tnum font-mono text-[12px]">{num(m.failed_runs)}</dd>
                            </div>
                        </dl>
                    </div>
                </Card>
            </div>

            <Card className="mt-6">
                <CardHeader title="Each model's job" meta="Latency and tokens per call" />
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-[13px]">
                        <thead>
                            <tr className="border-line text-ink-3 border-b text-right text-[12px]">
                                <th className="py-2.5 pl-5 text-left font-normal">Job</th>
                                <th className="py-2.5 pr-4 font-normal">Calls</th>
                                <th className="py-2.5 pr-4 font-normal">Passed checks</th>
                                <th className="py-2.5 pr-4 font-normal">Median</th>
                                <th className="py-2.5 pr-4 font-normal">Slowest 5%</th>
                                <th className="py-2.5 pr-4 font-normal">Tokens in</th>
                                <th className="py-2.5 pr-4 font-normal">Out</th>
                                <th className="py-2.5 pr-4 font-normal">From cache</th>
                                <th className="py-2.5 pr-5 font-normal">Per call</th>
                            </tr>
                        </thead>
                        <tbody className="divide-line tnum divide-y font-mono text-[12px]">
                            {m.stages.map((s) => (
                                <tr key={s.stage} className="text-right">
                                    <td className="py-3 pl-5 text-left font-sans text-[13px]">
                                        <span className="text-ink mr-2">{STAGE_NAME[s.stage]}</span>
                                        <ModelTag model={s.model} />
                                    </td>
                                    <td className="py-3 pr-4">{num(s.calls)}</td>
                                    <td className="py-3 pr-4">{s.calls ? pct(s.ok / s.calls) : '—'}</td>
                                    <td className="py-3 pr-4">{ms(s.p50_ms)}</td>
                                    <td className="py-3 pr-4">{ms(s.p95_ms)}</td>
                                    <td className="py-3 pr-4">{num(s.avg_input_tokens)}</td>
                                    <td className="py-3 pr-4">{num(s.avg_output_tokens)}</td>
                                    <td className="py-3 pr-4">{pct(s.cache_share)}</td>
                                    <td className="text-ink py-3 pr-5">{usd(s.avg_cost, { precise: true })}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader title="People changed it" meta="After the pipeline set it" />
                    <ul className="divide-line divide-y">
                        {m.corrections.map((c) => (
                            <li key={c.field} className="flex items-center justify-between px-5 py-3 text-[13px]">
                                <span className="text-ink">{humanize(c.field)}</span>
                                <span className="text-ink-2 tnum font-mono text-[12px]">
                                    {c.changed} of {c.decided}
                                    <span className="text-ink-3 ml-2">{c.decided ? pct(c.changed / c.decided) : '—'}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card>
                    <CardHeader title="Investigation tools" meta="Read-only" />
                    {m.tools.length === 0 ? (
                        <Empty>No investigations yet.</Empty>
                    ) : (
                        <ul className="divide-line divide-y">
                            {m.tools.map((t) => (
                                <li key={t.tool} className="flex items-center justify-between px-5 py-3 text-[13px]">
                                    <span className="text-ink font-mono text-[12px]">{t.tool}</span>
                                    <span className="text-ink-2 tnum font-mono text-[12px]">
                                        {t.calls} calls{t.ok < t.calls && <span className="text-warn ml-2">{t.calls - t.ok} rejected</span>}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card>
                    <CardHeader title="What went wrong" meta="Caught and handled" />
                    {m.problems.length === 0 ? (
                        <Empty>Nothing yet. Failed checks, refusals, timeouts and limits show up here.</Empty>
                    ) : (
                        <ul className="divide-line divide-y">
                            {m.problems.map((p) => (
                                <li key={`${p.stage}-${p.status}`} className="flex items-center justify-between gap-3 px-5 py-3 text-[13px]">
                                    <span className="min-w-0 truncate">
                                        <span className="text-ink">{humanize(p.status)}</span>
                                        <span className="text-ink-3 ml-2 font-mono text-[12px]">{p.stage}</span>
                                    </span>
                                    <span
                                        className={cn(
                                            'tnum font-mono text-[12px]',
                                            ['refused', 'error', 'timeout'].includes(p.status) ? 'text-bad' : 'text-ink-2',
                                        )}
                                    >
                                        {p.count}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </>
    );
}
