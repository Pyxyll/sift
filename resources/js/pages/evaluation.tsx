import { ModelTag } from '@/components/signals';
import { Card, CardHeader, Empty, PageHeader } from '@/components/ui';
import { clock, ms, num, pct, perThousand, range, wilson } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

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

interface InvestigationRun {
    model: string;
    n: number;
    found: number;
    code_cases?: number;
    code_found?: number;
    controls?: number;
    controls_passed?: number;
    submitted: number;
    avg_turns: number;
    avg_cost: number;
    p50_ms: number | null;
    unsupported_evidence: number;
    cases: {
        id: string;
        title: string;
        status: string;
        found: boolean;
        code_found?: boolean | null;
        control?: boolean;
        confidence?: number;
        cited: string[];
        expected: string[];
        likely_cause: string | null;
        turns: number;
        cost: number;
        why: string;
    }[];
}

interface ClassificationEval {
    generated_at: string;
    dataset: { size: number; description: string };
    runs: EvalRun[];
    failures: Failure[];
    pending: string[];
    investigation: { runs: InvestigationRun[] } | null;
    review?: ReviewEval | null;
}

interface ReviewEval {
    model: string;
    caught: number;
    wrong_cases: number;
    agreed: number;
    right_cases: number;
    avg_cost: number;
    cases: { id: string; title: string; expect: 'agree' | 'reject'; verdict: string; correct: boolean; note: string | null; why: string }[];
}

function Failures({ runs, failures }: { runs: string[]; failures: Failure[] }) {
    const preferred = runs.find((r) => r.startsWith('Haiku')) ?? runs[0];
    const [run, setRun] = useState(preferred);
    const mine = failures.filter((f) => f.run === run);
    const byTicket = Object.values(
        mine.reduce<Record<string, { id: string; title: string; note: string | null; errors: Failure[] }>>((acc, f) => {
            acc[f.id] ??= { id: f.id, title: f.title, note: f.note, errors: [] };
            acc[f.id].errors.push(f);
            return acc;
        }, {}),
    );

    return (
        <Card className="mt-6">
            <CardHeader title="Where each one got it wrong" meta={`${byTicket.length} tickets with at least one mistake, every one listed`}>
                <div className="bg-raised flex rounded-[var(--radius-control)] p-0.5 text-[12px]">
                    {runs.map((r) => (
                        <button
                            key={r}
                            type="button"
                            onClick={() => setRun(r)}
                            className={cn(
                                'h-7 rounded-[6px] px-2.5 transition-colors duration-150',
                                run === r ? 'bg-card text-ink shadow-[0_1px_2px_rgba(0,0,0,0.06)]' : 'text-ink-3 hover:text-ink',
                            )}
                        >
                            {r}
                        </button>
                    ))}
                </div>
            </CardHeader>
            {byTicket.length === 0 ? (
                <Empty>No mistakes recorded for {run}.</Empty>
            ) : (
                <ul className="divide-line divide-y">
                    {byTicket.map((t) => (
                        <li key={t.id} className="grid gap-2 px-5 py-3 lg:grid-cols-[1fr_auto] lg:gap-6">
                            <span className="min-w-0 text-[13px] leading-5">
                                <span className="text-ink">{t.title}</span>
                                {t.note && <span className="text-ink-3 block text-[12px]">{t.note}</span>}
                            </span>
                            <span className="text-ink-2 tnum space-y-0.5 text-[12px] lg:text-right">
                                {t.errors.map((f) => (
                                    <span key={f.field} className="block whitespace-nowrap">
                                        {f.field}: <span className="text-bad">{f.got}</span> <span className="text-ink-3">not</span>{' '}
                                        <span className="text-good">{f.expected}</span>
                                    </span>
                                ))}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

function Investigations({ runs }: { runs: InvestigationRun[] }) {
    return (
        <Card className="mt-6">
            <CardHeader title="Did the investigation find the real cause?" meta="A known cause among the changes, docs or code, or none at all" />
            <div className="divide-line divide-y">
                {runs.map((r) => (
                    <div key={r.model} className="px-5 py-5">
                        <div className="flex flex-wrap items-baseline justify-between gap-3">
                            <p className="text-ink max-w-3xl text-[13px] leading-6">
                                <ModelTag model={r.model} /> found the cause in <b className="font-medium">{r.found}</b> of{' '}
                                <b className="font-medium">{r.n}</b>
                                {!!r.code_cases && (
                                    <>
                                        , and cited the faulty line in <b className="font-medium">{r.code_found}</b> of{' '}
                                        <b className="font-medium">{r.code_cases}</b> where the cause is in the code
                                    </>
                                )}
                                .
                                {!!r.controls && (
                                    <>
                                        {' '}
                                        In <b className="font-medium">{r.controls_passed}</b> of <b className="font-medium">{r.controls}</b> cases
                                        with nothing planted, it didn't claim a cause.
                                    </>
                                )}
                            </p>
                            <p className="text-ink-3 tnum text-[12px]">
                                {r.avg_turns} turns, {perThousand(r.avg_cost)} per 1,000, median {ms(r.p50_ms)}
                                {r.unsupported_evidence > 0 && (
                                    <span className="text-warn ml-2">{r.unsupported_evidence} invented citations dropped</span>
                                )}
                            </p>
                        </div>
                        <ul className="mt-3 grid gap-x-6 gap-y-1.5 sm:grid-cols-2">
                            {r.cases.map((c) => (
                                <li key={c.id} className="flex items-baseline gap-2 text-[13px] leading-5" title={c.likely_cause ?? c.status}>
                                    <span className={cn('size-1.5 shrink-0 translate-y-[-1px] rounded-full', c.found ? 'bg-good' : 'bg-bad')} />
                                    <span className="text-ink">{c.title}</span>
                                    <span className="text-ink-3 text-[11px]">
                                        {c.control ? 'nothing planted' : c.expected.map((e) => e.split(':')[1]).join(' or ')}
                                    </span>
                                    {c.code_found !== undefined && c.code_found !== null && (
                                        <span className={cn('text-[11px]', c.code_found ? 'text-good' : 'text-bad')}>
                                            {c.code_found ? 'line cited' : 'line missed'}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </Card>
    );
}

function Reviews({ review }: { review: ReviewEval }) {
    const label = (v: string) => ({ agree: 'Agreed', revise: 'Revised', insufficient_evidence: 'Not enough evidence', failed: 'Failed' })[v] ?? v;
    return (
        <Card className="mt-6">
            <CardHeader title="Does the review earn its place?" meta="Prepared investigations, some right and some wrong, given to the reviewer">
                <ModelTag model={review.model} />
            </CardHeader>
            <p className="text-ink px-5 pt-4 text-[13px] leading-6">
                It caught <b className="font-medium">{review.caught}</b> of <b className="font-medium">{review.wrong_cases}</b> wrong investigations
                and agreed with <b className="font-medium">{review.agreed}</b> of <b className="font-medium">{review.right_cases}</b> right ones, for
                about {perThousand(review.avg_cost)} per 1,000 reviews.
            </p>
            <ul className="divide-line mt-3 divide-y">
                {review.cases.map((c) => (
                    <li key={c.id} className="grid gap-1 px-5 py-3 lg:grid-cols-[1fr_auto] lg:gap-6">
                        <span className="min-w-0 text-[13px] leading-5">
                            <span className="text-ink">
                                {c.title}{' '}
                                <span className="text-ink-3">({c.expect === 'agree' ? 'a right investigation' : 'a wrong investigation'})</span>
                            </span>
                            <span className="text-ink-3 block text-[12px]">{c.why}</span>
                            {c.note && <span className="text-ink-2 mt-1 block text-[12px] leading-4">Reviewer: {c.note}</span>}
                        </span>
                        <span className={cn('text-[12px] whitespace-nowrap lg:text-right', c.correct ? 'text-good' : 'text-bad')}>
                            {label(c.verdict)}
                        </span>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Whisker({ p, n }: { p: number; n: number }) {
    const [lo, hi] = wilson(p, n);
    return (
        <span
            aria-hidden
            className="border-ink/45 absolute top-1/2 h-1.5 -translate-y-1/2 border-x"
            style={{ left: `${lo * 100}%`, width: `${(hi - lo) * 100}%` }}
        >
            <span className="bg-ink/45 absolute top-1/2 right-0 left-0 h-px -translate-y-1/2" />
        </span>
    );
}

interface HistoryColumn {
    label: string;
    detail: string;
    unseen: boolean;
    size: number;
    all_three: Record<string, number>;
}

const CHANGES = [
    {
        after: 'After run 1',
        items: [
            "The duplicate check only saw candidate titles, so two reports of the same error code looked unrelated. It now sees each candidate's priority and the start of its text.",
            'A duplicate takes the priority of the open ticket it repeats. The guide never said so, and every duplicate label assumed it.',
            'The priority guide said "money or data at risk" without saying for whom. It now spells out what makes a ticket P1 or P2.',
            'The prompt called injected instructions a sign of spam, so Haiku filed a real problem as spam. It now sorts the real problem.',
            'Six labels contradicted the written guide and were corrected.',
        ],
    },
    {
        after: 'After run 2',
        items: [
            'Larkspur got 34 pages of docs. Giving the closest pages to Haiku made its sorting worse on every set, so it sorts without them; Sonnet reads them when it investigates.',
            'Larkspur got a codebase with a git history, and the investigator got five code tools: errors with stack traces, search, read, blame and diffs. Investigations now cite the faulty line.',
            'Twelve more unseen tickets were written and committed before the run, because the first unseen set had been read by then.',
        ],
    },
];

function Iterations({ history }: { history: HistoryColumn[] }) {
    const names = ['Rules', 'Haiku 5.5', 'Sonnet 5.5'];
    const cell = (v: number | undefined) => (v === undefined ? '—' : pct(v));
    return (
        <Card className="mt-6">
            <CardHeader title="How the numbers moved" meta="All three fields right, on each set of tickets" />
            <div className="overflow-x-auto">
                <table className="w-full min-w-[720px] text-[13px]">
                    <thead>
                        <tr className="text-ink-3 text-right text-[12px]">
                            <th className="pt-3 pl-5 text-left font-normal" rowSpan={2}>
                                Approach
                            </th>
                            {history.map((c, i) => (
                                <th
                                    key={i}
                                    className={cn('pt-3 pr-5 font-normal', c.unseen && i > 0 && !history[i - 1].unseen && 'border-line border-l')}
                                >
                                    <span className={cn(c.unseen ? 'text-ink-2' : 'text-ink-3')}>{c.label}</span>
                                </th>
                            ))}
                        </tr>
                        <tr className="border-line text-ink-3 border-b text-right text-[12px]">
                            {history.map((c, i) => (
                                <th
                                    key={i}
                                    className={cn('pr-5 pb-2.5 font-normal', c.unseen && i > 0 && !history[i - 1].unseen && 'border-line border-l')}
                                >
                                    {c.detail}, <span className="tnum">{c.size}</span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-line tnum divide-y text-[12px]">
                        {names.map((name) => (
                            <tr key={name} className="text-right">
                                <td className="text-ink py-2.5 pl-5 text-left font-sans text-[13px]">{name}</td>
                                {history.map((c, i) => (
                                    <td
                                        key={i}
                                        className={cn(
                                            'py-2.5 pr-5',
                                            i === history.length - 1 ? 'text-ink' : 'text-ink-2',
                                            c.unseen && i > 0 && !history[i - 1].unseen && 'border-line border-l',
                                        )}
                                    >
                                        {cell(c.all_three[name])}
                                        {c.all_three[name] !== undefined && (
                                            <span className="text-ink-3 block text-[11px] leading-4">{range(c.all_three[name], c.size)}</span>
                                        )}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="border-line grid gap-6 border-t px-5 py-5 lg:grid-cols-2">
                {CHANGES.map((group) => (
                    <div key={group.after}>
                        <p className="text-ink-2 mb-2 text-[13px]">{group.after}</p>
                        <ol className="space-y-2">
                            {group.items.map((c, i) => (
                                <li key={i} className="text-ink grid grid-cols-[20px_1fr] text-[13px] leading-5">
                                    <span className="text-ink-3 tnum text-[12px]">{i + 1}</span>
                                    {c}
                                </li>
                            ))}
                        </ol>
                    </div>
                ))}
            </div>
            <p className="border-line text-ink-3 border-t px-5 py-3 text-[12px] leading-4">
                The small numbers under each score are 95% ranges. The main set was used to find what to fix, so its later runs are optimistic. Each
                unseen set was written before the run it was first scored in. Every change, including each corrected label, is in evals/ITERATIONS.md.
            </p>
        </Card>
    );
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

const SERIES: Record<string, string> = { Rules: 'bg-ink-3/35', 'Haiku 5.5': 'bg-accent', 'Sonnet 5.5': 'bg-ink-2/75', 'Opus 5.5': 'bg-ink/90' };

export default function Evaluation({
    classification,
    history,
    redaction,
}: {
    classification: ClassificationEval | null;
    history: HistoryColumn[];
    redaction: RedactionEval | null;
}) {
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
                        <CardHeader
                            title="Accuracy on the test set"
                            meta={`${classification.dataset.size} tickets, run ${clock(classification.generated_at)}`}
                        >
                            <div className="text-ink-2 hidden items-center gap-4 text-[12px] sm:flex">
                                {classification.runs.map((r) => (
                                    <span key={r.name} className="inline-flex items-center gap-1.5">
                                        <span className={cn('size-2 rounded-[2px]', SERIES[r.name] ?? 'bg-ink-3')} />
                                        {r.name}
                                    </span>
                                ))}
                            </div>
                        </CardHeader>
                        <div className="space-y-5 px-5 py-5">
                            {FIELDS.map(([key, label]) => (
                                <div key={key} className="grid gap-2 sm:grid-cols-[200px_1fr] sm:gap-6">
                                    <p className="text-ink text-[13px] sm:pt-0.5">{label}</p>
                                    <div className="space-y-1.5">
                                        {classification.runs.map((r) => (
                                            <div key={r.name} className="grid grid-cols-[1fr_52px] items-center gap-3">
                                                <div
                                                    className="bg-raised relative h-2.5 rounded-full"
                                                    title={`${r.name}: ${pct(r.accuracy[key])}, likely ${range(r.accuracy[key], r.n)}%`}
                                                >
                                                    <div
                                                        className={cn('h-full rounded-full', SERIES[r.name] ?? 'bg-ink-3')}
                                                        style={{ width: `${r.accuracy[key] * 100}%` }}
                                                    />
                                                    <Whisker p={r.accuracy[key]} n={r.n} />
                                                </div>
                                                <span className="text-ink-2 tnum text-right text-[12px]">{pct(r.accuracy[key])}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                            <p className="text-ink-3 text-[12px] leading-4">
                                The thin line on each bar is a 95% range: with {classification.dataset.size} tickets, the true rate is likely
                                somewhere along it. Bars whose ranges overlap aren't clearly different.
                            </p>
                            {classification.pending.length > 0 && (
                                <p className="text-ink-3 text-[13px]">
                                    Not run yet: {classification.pending.join(', ')}. The page fills in when they are.
                                </p>
                            )}
                        </div>
                    </Card>

                    <Card className="mt-6">
                        <CardHeader title="What each approach costs" meta="Per 1,000 tickets, and per call" />
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-[13px]">
                                <thead>
                                    <tr className="border-line text-ink-3 border-b text-right text-[12px]">
                                        <th className="py-2.5 pl-5 text-left font-normal">Approach</th>
                                        <th className="py-2.5 pr-4 font-normal">Per 1,000</th>
                                        <th className="py-2.5 pr-4 font-normal">Median</th>
                                        <th className="py-2.5 pr-4 font-normal">Slowest 5%</th>
                                        <th className="py-2.5 pr-4 font-normal">Failed checks</th>
                                        <th className="py-2.5 pr-4 font-normal">Duplicates found</th>
                                        <th className="py-2.5 pr-4 font-normal">Wrong links</th>
                                        <th className="py-2.5 pr-5 font-normal">Escalation agrees</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-line tnum divide-y text-[12px]">
                                    {classification.runs.map((r) => (
                                        <tr key={r.name} className="text-right">
                                            <td className="py-3 pl-5 text-left font-sans text-[13px]">
                                                <span className="text-ink">{r.name}</span>
                                            </td>
                                            <td className="text-ink py-3 pr-4">{r.model ? perThousand(r.cost_per_ticket) : '$0'}</td>
                                            <td className="py-3 pr-4">{r.model ? ms(r.p50_ms) : 'under 1 ms'}</td>
                                            <td className="py-3 pr-4">{r.model ? ms(r.p95_ms) : 'under 1 ms'}</td>
                                            <td className="py-3 pr-4">{pct(r.invalid_rate)}</td>
                                            <td className="py-3 pr-4">{r.duplicates.recall === null ? '—' : pct(r.duplicates.recall)}</td>
                                            <td className="py-3 pr-4">{r.duplicates.precision === null ? '—' : pct(1 - r.duplicates.precision)}</td>
                                            <td className="py-3 pr-5">{pct(r.escalation_agreement)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    {history.length > 1 && <Iterations history={history} />}

                    {classification.investigation && classification.investigation.runs.length > 0 && (
                        <Investigations runs={classification.investigation.runs} />
                    )}

                    {classification.review && <Reviews review={classification.review} />}

                    <Failures runs={classification.runs.map((r) => r.name)} failures={classification.failures} />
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
                                <dt className="text-ink-3 text-[13px]">Personal details caught</dt>
                                <dd className="tnum text-[28px] leading-8 font-medium">{pct(redaction.caught / redaction.items)}</dd>
                                <dd className="text-ink-3 text-[12px]">
                                    {num(redaction.caught)} of {num(redaction.items)} across {num(redaction.cases)} test texts
                                </dd>
                            </div>
                            <div>
                                <dt className="text-ink-3 text-[13px]">Ordinary text left alone</dt>
                                <dd className="tnum text-[20px] leading-7">
                                    {num(redaction.clean_untouched)} of {num(redaction.clean_cases)}
                                </dd>
                            </div>
                        </dl>
                        <div>
                            <p className="text-ink-2 mb-2 text-[13px]">What slips through</p>
                            {redaction.misses.length === 0 ? (
                                <p className="text-ink-3 text-[13px]">Nothing in this test set. That doesn't mean nothing ever will.</p>
                            ) : (
                                <ul className="divide-line border-line divide-y rounded-[var(--radius-control)] border">
                                    {redaction.misses.map((m, i) => (
                                        <li key={i} className="px-3 py-2.5 text-[13px] leading-5">
                                            <span className="text-ink">{m.text}</span>
                                            <span className="text-bad tnum mt-0.5 block text-[12px]">missed: {m.missed}</span>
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
