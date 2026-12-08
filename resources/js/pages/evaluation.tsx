import { ModelTag } from '@/components/signals';
import { Card, CardHeader, Empty, PageHeader } from '@/components/ui';
import { clock, ms, num, pct, perThousand } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head } from '@inertiajs/react';

interface EvalRun {
    name: string;
    model: string | null;
    n: number;
    accuracy: Record<'category' | 'component' | 'priority' | 'priority_within_one' | 'all_three', number>;
    duplicates: { precision: number | null; recall: number | null };
    escalation_agreement: number | null;
    invalid_rate: number;
    fallback_rate: number;
    cost_per_ticket: number;
    p50_ms: number | null;
    p95_ms: number | null;
}

interface Failure {
    id: string;
    title: string;
    run: string;
    field: string;
    expected: string;
    got: string;
    note: string | null;
}

interface ClassificationEval {
    generated_at: string;
    dataset: { size: number; description: string };
    runs: EvalRun[];
    failures: Failure[];
    pending: string[];
}

interface RedactionEval {
    generated_at: string;
    cases: number;
    items: number;
    caught: number;
    clean_cases: number;
    clean_untouched: number;
    misses: { text: string; missed: string }[];
}

const FIELDS: [keyof EvalRun['accuracy'], string][] = [
    ['category', 'Category'],
    ['component', 'Component'],
    ['priority', 'Priority, exact'],
    ['priority_within_one', 'Priority, within one level'],
    ['all_three', 'All three right'],
];

const SERIES = ['bg-ink-3/45', 'bg-accent/45', 'bg-accent'];

export default function Evaluation({ classification, redaction }: { classification: ClassificationEval | null; redaction: RedactionEval | null }) {
    return (
        <>
            <Head title="Evaluation" />
            <PageHeader
                title="Evaluation"
                description="The same hand-labelled tickets, sorted three ways: by keyword rules, by Haiku and by Sonnet. This is how each model earned its job, and where each one gets it wrong."
            />

            {!classification ? (
                <Card>
                    <Empty>The evaluation hasn't been run yet. Run php artisan sift:eval to produce it.</Empty>
                </Card>
            ) : (
                <>
                    <Card>
                        <CardHeader title="Accuracy on the test set" meta={`${classification.dataset.size} tickets, run ${clock(classification.generated_at)}`}>
                            <div className="hidden items-center gap-4 text-[12px] text-ink-2 sm:flex">
                                {classification.runs.map((r, i) => (
                                    <span key={r.name} className="inline-flex items-center gap-1.5">
                                        <span className={cn('size-2 rounded-[2px]', SERIES[i])} />
                                        {r.name}
                                    </span>
                                ))}
                            </div>
                        </CardHeader>
                        <div className="space-y-5 px-5 py-5">
                            {FIELDS.map(([key, label]) => (
                                <div key={key} className="grid gap-2 sm:grid-cols-[200px_1fr] sm:gap-6">
                                    <p className="text-[13px] text-ink sm:pt-0.5">{label}</p>
                                    <div className="space-y-1.5">
                                        {classification.runs.map((r, i) => (
                                            <div key={r.name} className="grid grid-cols-[1fr_52px] items-center gap-3">
                                                <div className="h-2.5 overflow-hidden rounded-full bg-raised" title={r.name}>
                                                    <div className={cn('h-full rounded-full', SERIES[i])} style={{ width: `${r.accuracy[key] * 100}%` }} />
                                                </div>
                                                <span className="text-right font-mono text-[12px] text-ink-2 tnum">{pct(r.accuracy[key])}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                            {classification.pending.length > 0 && <p className="text-[13px] text-ink-3">Not run yet: {classification.pending.join(', ')}. The page fills in when they are.</p>}
                        </div>
                    </Card>

                    <Card className="mt-6">
                        <CardHeader title="What each approach costs" meta="Per 1,000 tickets, and per call" />
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-[13px]">
                                <thead>
                                    <tr className="border-b border-line text-right text-[12px] text-ink-3">
                                        <th className="py-2.5 pl-5 text-left font-normal">Approach</th>
                                        <th className="py-2.5 pr-4 font-normal">Per 1,000</th>
                                        <th className="py-2.5 pr-4 font-normal">Median</th>
                                        <th className="py-2.5 pr-4 font-normal">Slowest 5%</th>
                                        <th className="py-2.5 pr-4 font-normal">Failed checks</th>
                                        <th className="py-2.5 pr-4 font-normal">Duplicates found</th>
                                        <th className="py-2.5 pr-5 font-normal">Escalation agrees</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line font-mono text-[12px] tnum">
                                    {classification.runs.map((r) => (
                                        <tr key={r.name} className="text-right">
                                            <td className="py-3 pl-5 text-left font-sans text-[13px]">
                                                <span className="mr-2 text-ink">{r.name}</span>
                                                {r.model && <ModelTag model={r.model} />}
                                            </td>
                                            <td className="py-3 pr-4 text-ink">{r.model ? perThousand(r.cost_per_ticket) : '$0'}</td>
                                            <td className="py-3 pr-4">{ms(r.p50_ms)}</td>
                                            <td className="py-3 pr-4">{ms(r.p95_ms)}</td>
                                            <td className="py-3 pr-4">{pct(r.invalid_rate)}</td>
                                            <td className="py-3 pr-4">{r.duplicates.recall === null ? '—' : pct(r.duplicates.recall)}</td>
                                            <td className="py-3 pr-5">{pct(r.escalation_agreement)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    <Card className="mt-6">
                        <CardHeader title="Where it got it wrong" meta={`${classification.failures.length} mistakes, every one listed`} />
                        {classification.failures.length === 0 ? (
                            <Empty>No mistakes recorded.</Empty>
                        ) : (
                            <ul className="divide-y divide-line">
                                {classification.failures.map((f, i) => (
                                    <li key={i} className="grid gap-2 px-5 py-3 sm:grid-cols-[120px_1fr_auto] sm:gap-4">
                                        <span className="text-[12px] text-ink-3">{f.run}</span>
                                        <span className="min-w-0 text-[13px] leading-5">
                                            <span className="text-ink">{f.title}</span>
                                            {f.note && <span className="block text-[12px] text-ink-3">{f.note}</span>}
                                        </span>
                                        <span className="font-mono text-[12px] whitespace-nowrap text-ink-2">
                                            {f.field}: <span className="text-bad">{f.got}</span> <span className="text-ink-3">not</span> <span className="text-good">{f.expected}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </>
            )}

            <Card className="mt-6">
                <CardHeader title="Personal-data removal" meta="Runs in code, before any model call" />
                {!redaction ? (
                    <Empty>Not run yet.</Empty>
                ) : (
                    <div className="grid gap-6 px-5 py-5 lg:grid-cols-[280px_1fr]">
                        <dl className="space-y-3">
                            <div>
                                <dt className="text-[13px] text-ink-3">Personal details caught</dt>
                                <dd className="font-mono text-[28px] leading-8 font-medium tnum">{pct(redaction.caught / redaction.items)}</dd>
                                <dd className="text-[12px] text-ink-3">
                                    {num(redaction.caught)} of {num(redaction.items)} across {num(redaction.cases)} test texts
                                </dd>
                            </div>
                            <div>
                                <dt className="text-[13px] text-ink-3">Ordinary text left alone</dt>
                                <dd className="font-mono text-[20px] leading-7 tnum">
                                    {num(redaction.clean_untouched)} of {num(redaction.clean_cases)}
                                </dd>
                            </div>
                        </dl>
                        <div>
                            <p className="mb-2 text-[13px] text-ink-2">What slips through</p>
                            {redaction.misses.length === 0 ? (
                                <p className="text-[13px] text-ink-3">Nothing in this test set. That doesn't mean nothing ever will.</p>
                            ) : (
                                <ul className="divide-y divide-line rounded-[var(--radius-control)] border border-line">
                                    {redaction.misses.map((m, i) => (
                                        <li key={i} className="px-3 py-2.5 text-[13px] leading-5">
                                            <span className="text-ink">{m.text}</span>
                                            <span className="mt-0.5 block font-mono text-[12px] text-bad">missed: {m.missed}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                )}
            </Card>
        </>
    );
}
