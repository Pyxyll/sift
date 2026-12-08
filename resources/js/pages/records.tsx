import { Card, CardHeader, Code, Dot, Mono, PageHeader } from '@/components/ui';
import { ago, ms } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronRight } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

interface Part {
    key: string;
    name: string;
    description: string;
}

interface Health {
    component: string;
    component_name: string;
    status: 'healthy' | 'degraded' | 'down';
    error_rate: number;
    p95_ms: number;
    notes: string | null;
    measured_at: string;
}

interface Change {
    ref: string;
    component: string;
    component_name: string;
    kind: 'deploy' | 'config' | 'provider' | 'flag';
    summary: string;
    details: string;
    author: string;
    happened_at: string;
    has_commit: boolean;
}

interface ErrorRow {
    key: string;
    component_name: string;
    level: 'error' | 'warning';
    title: string;
    count: number;
    first_seen_at: string;
    last_seen_at: string;
    frames: { function: string; path: string; line: number }[];
    context: Record<string, string> | null;
}

interface Runbook {
    component: string;
    title: string;
    body: string;
}

interface Props {
    about: string;
    components: Part[];
    health: Health[];
    changes: Change[];
    runbooks: Runbook[];
    past: { total: number; resolved: number };
    docs: { total: number; engineering: number; help: number };
    errors: ErrorRow[];
    code: { files: number; commits: number };
}

const STATUS = {
    healthy: { text: 'Healthy', dot: 'bg-good' },
    degraded: { text: 'Degraded', dot: 'bg-warn' },
    down: { text: 'Down', dot: 'bg-bad' },
};

const KIND = { deploy: 'Deploy', config: 'Config change', provider: 'Provider notice', flag: 'Feature flag' };

/** Reads the URL hash, so a citation on a ticket lands on its row here. Inertia uses pushState, so :target never matches. */
function useHashTarget() {
    const [target, setTarget] = useState<string | null>(null);
    useEffect(() => {
        const read = () => {
            const id = decodeURIComponent(window.location.hash.slice(1));
            setTarget(id || null);
            if (id) requestAnimationFrame(() => document.getElementById(id)?.scrollIntoView({ block: 'center' }));
        };
        read();
        window.addEventListener('hashchange', read);
        return () => window.removeEventListener('hashchange', read);
    }, []);
    return target;
}

function Section({ id, title, tool, meta, children }: { id: string; title: string; tool?: string; meta?: ReactNode; children: ReactNode }) {
    return (
        <Card id={id} className="scroll-mt-8">
            <CardHeader title={title} meta={meta}>
                {tool && (
                    <span className="text-ink-3 hidden text-[12px] sm:inline">
                        Read by <Code className="text-ink-2">{tool}</Code>
                    </span>
                )}
            </CardHeader>
            {children}
        </Card>
    );
}

export default function Records({ about, components, health, changes, runbooks, past, docs, errors, code }: Props) {
    const { org } = usePage<SharedData>().props;
    const target = useHashTarget();
    const hit = (id: string) => target === id && 'bg-accent-soft';

    return (
        <>
            <Head title={`${org}'s records`} />
            <PageHeader
                title={`${org}'s records`}
                description={`Everything Sift's investigator can read when it looks into a ticket. In a real team these would come from the issue tracker, the wiki, the deploy log and monitoring. ${org} doesn't exist, so they were written for this demo.`}
            />

            <div className="space-y-6">
                <Card className="enter">
                    <dl className="divide-line grid divide-y md:grid-cols-3 md:divide-x md:divide-y-0">
                        <Fact term="Made up, on purpose">
                            {org}, its team and every record on this page are fictional. Some records were written so the example tickets on the
                            report page have a real cause to find.
                        </Fact>
                        <Fact term="The answer isn't given">
                            The investigator isn't told which record explains a ticket. It searches with eleven read-only tools and has to pick the
                            right one out of everything here, or say the records don't explain it.
                        </Fact>
                        <Fact term="Citations are checked">
                            A citation only counts if a tool returned it during that investigation. Each one on a ticket links back to its row here,
                            so you can check it yourself.
                        </Fact>
                    </dl>
                </Card>

                <Section id="parts" title={`What ${org} is`}>
                    <p className="text-ink-2 px-5 pt-4 text-[13px] leading-5">{about} Haiku files every ticket under one of these parts.</p>
                    <ul className="grid gap-x-6 gap-y-1 px-2 py-2 sm:grid-cols-2 xl:grid-cols-3">
                        {components.map((c) => (
                            <li
                                key={c.key}
                                id={`part-${c.key}`}
                                className={cn(
                                    'scroll-mt-8 rounded-[var(--radius-control)] px-3 py-3 transition-colors duration-300',
                                    hit(`part-${c.key}`),
                                )}
                            >
                                <p className="text-ink text-[13px] font-medium">{c.name}</p>
                                <p className="text-ink-2 mt-1 text-[13px] leading-5">{c.description}</p>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section id="health" title="Service health" tool="service_health" meta="Snapshot from the last reset">
                    <div className="text-ink-3 hidden grid-cols-[180px_120px_80px_80px_1fr] gap-4 px-5 pt-3 pb-2 text-[12px] lg:grid">
                        <span>Part</span>
                        <span>Status</span>
                        <span className="text-right">Errors</span>
                        <span className="text-right">p95</span>
                        <span>Monitoring note</span>
                    </div>
                    <ul>
                        {health.map((h) => (
                            <li
                                key={h.component}
                                id={`health-${h.component}`}
                                className={cn(
                                    'border-line grid scroll-mt-8 grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t px-5 py-3 transition-colors duration-300 lg:grid-cols-[180px_120px_80px_80px_1fr] lg:items-baseline',
                                    hit(`health-${h.component}`),
                                )}
                            >
                                <span className="text-ink text-[13px]">{h.component_name}</span>
                                <span className="text-ink-2 flex items-center gap-2 text-[13px]">
                                    <Dot className={STATUS[h.status].dot} />
                                    {STATUS[h.status].text}
                                </span>
                                <Mono className="text-ink-2 hidden text-right lg:block">{h.error_rate.toFixed(1)}%</Mono>
                                <Mono className="text-ink-2 hidden text-right lg:block">{ms(h.p95_ms)}</Mono>
                                <span className={cn('col-span-2 text-[13px] leading-5 lg:col-span-1', h.notes ? 'text-ink-2' : 'text-ink-3')}>
                                    {h.notes ?? 'Nothing unusual'}
                                    <Mono className="text-ink-3 ml-2 lg:hidden">
                                        {h.error_rate.toFixed(1)}% errors, p95 {ms(h.p95_ms)}
                                    </Mono>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section id="changes" title="Recent changes" tool="recent_changes" meta={`${changes.length} from the last two weeks`}>
                    <ul>
                        {changes.map((c) => (
                            <li
                                key={c.ref}
                                id={c.ref}
                                className={cn(
                                    'border-line grid scroll-mt-8 gap-x-6 gap-y-1 border-b px-5 py-4 transition-colors duration-300 last:border-0 md:grid-cols-[120px_1fr]',
                                    hit(c.ref),
                                )}
                            >
                                <div className="flex items-baseline gap-3 md:block">
                                    <Mono className="text-ink block">{c.ref}</Mono>
                                    <span className="text-ink-3 block text-[12px] leading-5">{ago(c.happened_at)}</span>
                                </div>
                                <div className="min-w-0">
                                    <p className="text-ink text-[14px] leading-[22px]">{c.summary}</p>
                                    <p className="text-ink-2 mt-0.5 text-[13px] leading-5">{c.details}</p>
                                    <p className="text-ink-3 mt-1.5 flex flex-wrap gap-x-3 text-[12px] leading-4">
                                        <span>{KIND[c.kind]}</span>
                                        <span>{c.component_name}</span>
                                        <span>{c.author}</span>
                                        {c.has_commit && (
                                            <Link href={`/code/changes/${c.ref}`} className="text-accent hover:underline">
                                                Diff
                                            </Link>
                                        )}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Runbooks runbooks={runbooks} target={target} />

                <Section id="errors" title="Errors" tool="recent_errors" meta="From the error tracker, grouped">
                    <ul>
                        {errors.map((e) => (
                            <li
                                key={e.key}
                                id={e.key}
                                className={cn('border-line scroll-mt-8 border-b px-5 py-4 transition-colors duration-300 last:border-0', hit(e.key))}
                            >
                                <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <Mono className="text-ink">{e.key}</Mono>
                                    <span className="text-ink-2 flex items-center gap-2 text-[13px]">
                                        <Dot className={e.level === 'error' ? 'bg-bad' : 'bg-warn'} />
                                        {e.level === 'error' ? 'Error' : 'Warning'}
                                    </span>
                                    <span className="text-ink-3 text-[12px]">{e.component_name}</span>
                                    <span className="text-ink-3 tnum text-[12px]">
                                        {e.count.toLocaleString('en-IE')} times since {ago(e.first_seen_at)}, last {ago(e.last_seen_at)}
                                    </span>
                                </div>
                                <p className="text-ink font-code mt-1 text-[12px] leading-5 break-all">{e.title}</p>
                                <ul className="mt-1">
                                    {e.frames.map((f, i) => (
                                        <li key={i} className="text-ink-3 font-code text-[12px] leading-5">
                                            at {f.function} (
                                            <Link
                                                href={`/code/${f.path}?lines=${f.line}#L${Math.max(1, f.line - 6)}`}
                                                className="text-ink-2 hover:text-accent"
                                            >
                                                {f.path}:{f.line}
                                            </Link>
                                            )
                                        </li>
                                    ))}
                                </ul>
                                {e.context && (
                                    <p className="text-ink-3 mt-1.5 flex flex-wrap gap-x-4 text-[12px] leading-4">
                                        {Object.entries(e.context).map(([k, v]) => (
                                            <span key={k}>
                                                {k.replace(/_/g, ' ')}: <span className="text-ink-2">{v}</span>
                                            </span>
                                        ))}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section id="code" title="Code" tool="search_code, read_file, blame, show_change">
                    <div className="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <p className="text-ink-2 max-w-2xl text-[13px] leading-5">
                            {code.files} files of TypeScript and {code.commits} commits. The code doesn't run; the investigator searches it, reads it,
                            blames lines to find the change that touched them, and reads each change's diff.
                        </p>
                        <Link href="/code" className="text-accent inline-flex items-center gap-1.5 text-[13px] hover:underline">
                            Browse the code
                            <ArrowRight className="size-3.5" strokeWidth={1.5} />
                        </Link>
                    </div>
                </Section>

                <Section id="docs" title="Docs" tool="search_docs, read_doc">
                    <div className="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <p className="text-ink-2 max-w-2xl text-[13px] leading-5">
                            {docs.total} pages: {docs.engineering} in the engineering wiki and {docs.help} in the help centre. Sonnet searches and
                            reads them when it investigates. Each page shows when it was last updated, and some are out of date on purpose.
                        </p>
                        <Link href="/docs" className="text-accent inline-flex items-center gap-1.5 text-[13px] hover:underline">
                            Read the docs
                            <ArrowRight className="size-3.5" strokeWidth={1.5} />
                        </Link>
                    </div>
                </Section>

                <Section id="past-tickets" title="Past tickets" tool="search_past_tickets">
                    <div className="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <p className="text-ink-2 max-w-2xl text-[13px] leading-5">
                            {past.total} tickets came with the demo, and {past.resolved} of them are resolved with a note on how they were fixed.
                            Tickets reported since the last reset are searchable too, in their redacted form.
                        </p>
                        <Link href="/board?view=resolved" className="text-accent inline-flex items-center gap-1.5 text-[13px] hover:underline">
                            Resolved tickets
                            <ArrowRight className="size-3.5" strokeWidth={1.5} />
                        </Link>
                    </div>
                </Section>

                <p className="text-ink-3 px-1 pb-2 text-[12px] leading-4">
                    The investigator can't run code, read logs, query {org}'s database or see anything that isn't on this page.
                </p>
            </div>
        </>
    );
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
    return (
        <div className="px-5 py-4">
            <dt className="text-ink text-[13px] font-medium">{term}</dt>
            <dd className="text-ink-2 mt-1 text-[13px] leading-5">{children}</dd>
        </div>
    );
}

function Runbooks({ runbooks, target }: { runbooks: Runbook[]; target: string | null }) {
    const [open, setOpen] = useState<string | null>(null);
    useEffect(() => {
        if (target?.startsWith('runbook-')) setOpen(target.slice('runbook-'.length));
    }, [target]);

    return (
        <Section id="runbooks" title="Runbooks" tool="read_runbook" meta="One per part">
            <ul>
                {runbooks.map((r) => {
                    const expanded = open === r.component;
                    return (
                        <li
                            key={r.component}
                            id={`runbook-${r.component}`}
                            className={cn(
                                'border-line scroll-mt-8 border-b transition-colors duration-300 last:border-0',
                                target === `runbook-${r.component}` && 'bg-accent-soft',
                            )}
                        >
                            <button
                                type="button"
                                onClick={() => setOpen(expanded ? null : r.component)}
                                aria-expanded={expanded}
                                className="hover:bg-raised flex w-full items-center gap-3 px-5 py-3 text-left transition-colors duration-150"
                            >
                                <ChevronRight
                                    className={cn('text-ink-3 size-4 shrink-0 transition-transform duration-150', expanded && 'rotate-90')}
                                    strokeWidth={1.5}
                                />
                                <span className="text-ink text-[13px]">{r.title}</span>
                                <Code className="text-ink-3 ml-auto hidden sm:inline">{r.component}</Code>
                            </button>
                            {expanded && <RunbookBody body={r.body} />}
                        </li>
                    );
                })}
            </ul>
        </Section>
    );
}

/** Runbooks are short plain text: paragraphs, "Label:" lines and "- " lists. */
function RunbookBody({ body }: { body: string }) {
    return (
        <div className="space-y-3 px-5 pt-1 pb-5 pl-12">
            {body.split(/\n{2,}/).map((block, i) => {
                const lines = block.split('\n');
                const items = lines.filter((l) => l.startsWith('- '));
                const head = lines.filter((l) => !l.startsWith('- '));
                return (
                    <div key={i} className="max-w-3xl">
                        {head.map((l, j) =>
                            /^[A-Z][\w ]+:$/.test(l) ? (
                                <p key={j} className="text-ink-3 mb-1 text-[12px]">
                                    {l.slice(0, -1)}
                                </p>
                            ) : (
                                <p key={j} className="text-ink-2 text-[13px] leading-5">
                                    {l}
                                </p>
                            ),
                        )}
                        {items.length > 0 && (
                            <ul className="space-y-1">
                                {items.map((l, j) => (
                                    <li key={j} className="text-ink-2 grid grid-cols-[12px_1fr] text-[13px] leading-5">
                                        <span className="text-ink-3">·</span>
                                        {l.slice(2)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
