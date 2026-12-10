import { PhoneCallCard, type CallData } from '@/components/call';
import { CodeLines, codeHref } from '@/components/code';
import { RouteTimeline } from '@/components/route-timeline';
import { Avatar, ModelTag, PersonName, PriorityLabel, StatusLabel, TierMarker } from '@/components/signals';
import { Button, Card, CardHeader, Label, Select, Textarea } from '@/components/ui';
import { ago, clock, humanize, pct, until } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Option, Run, SharedData, TicketDetail, TicketEvent } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, BookText, Bug, Check, FileCode2, FileText, GitCommitHorizontal, HeartPulse, Ticket as TicketIcon } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    ticket: TicketDetail;
    run: Run | null;
    runs: number;
    events: TicketEvent[];
    docs: { seen_by_model: boolean; items: { slug: string; title: string; section: 'engineering' | 'help' }[] };
    options: { categories: Option[]; components: Option[]; priorities: Option[] };
    call: CallData | null;
}

const TIER_TEXT = ['Waiting to be sorted', 'Sorted by the first tier', 'Investigated by Sonnet', 'Investigation reviewed by Opus'];

export default function TicketPage({ ticket, run, events, docs, options, call }: Props) {
    const { persona } = usePage<SharedData>().props;
    const running = ticket.status === 'new' || ticket.status === 'triaging' || run?.status === 'running';

    useEffect(() => {
        if (!running) return;
        const t = setInterval(() => router.reload({ only: ['ticket', 'run', 'events', 'runs', 'docs', 'call'] }), 1200);
        return () => clearInterval(t);
    }, [running]);

    return (
        <>
            <Head title={`${ticket.key} ${ticket.title}`} />
            <Link href="/board" className="text-ink-3 hover:text-ink mb-4 inline-flex items-center gap-1.5 text-[13px]">
                <ArrowLeft className="size-3.5" strokeWidth={1.5} />
                Board
            </Link>

            <header className="pb-6">
                <p className="text-ink-3 tnum text-[12px]">{ticket.key}</p>
                <h1 className="mt-1 max-w-3xl text-[24px] leading-[30px] font-medium tracking-[-0.01em] text-balance">{ticket.title}</h1>
                <div className="text-ink-2 mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px]">
                    <StatusLabel status={ticket.status} />
                    <PriorityLabel priority={ticket.priority} long />
                    {ticket.component_name && (
                        <Link
                            href={`/records#part-${ticket.component}`}
                            className="decoration-line-strong hover:text-ink underline decoration-dotted underline-offset-4"
                        >
                            {ticket.component_name}
                        </Link>
                    )}
                    {ticket.category && <span className="text-ink-3">{humanize(ticket.category)}</span>}
                    <span className="inline-flex items-center gap-2">
                        <TierMarker tier={ticket.tier} live={running} />
                        <span className="text-ink-3">
                            {running
                                ? 'Triage in progress'
                                : ticket.tier === 0 && ticket.source === 'seed'
                                  ? 'Imported with the demo backlog'
                                  : TIER_TEXT[ticket.tier]}
                        </span>
                    </span>
                    <span className="text-ink-3">Opened {ago(ticket.created_at)}</span>
                </div>
            </header>

            {ticket.needs_human && !running && <NeedsHuman ticket={ticket} canAct={!!persona} />}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
                <div className="min-w-0 space-y-6">
                    {call && <PhoneCallCard call={call} />}
                    <ReportCard ticket={ticket} />
                    {!running && (ticket.tier > 0 || ticket.source === 'seed') && <TriageCard ticket={ticket} options={options} canAct={!!persona} />}
                    {ticket.findings && <InvestigationCard ticket={ticket} />}
                    {ticket.review && <ReviewCard ticket={ticket} />}
                    {!running && (ticket.tier > 0 || ticket.source === 'seed') && <AssignmentCard ticket={ticket} canAct={!!persona} />}
                    <ActivityCard events={events} />
                </div>
                <aside className="space-y-6 xl:sticky xl:top-8 xl:self-start">
                    <RouteTimeline run={run} running={running} imported={ticket.source === 'seed'} />
                    {docs.items.length > 0 && <RelatedDocs docs={docs} />}
                    {!running && persona && <EngineerActions ticket={ticket} />}
                    {!persona && (
                        <p className="text-ink-3 px-1 text-[13px] leading-5">
                            To act on this ticket as an engineer, choose who you are at the bottom of the sidebar.
                        </p>
                    )}
                </aside>
            </div>
        </>
    );
}

function NeedsHuman({ ticket, canAct }: { ticket: TicketDetail; canAct: boolean }) {
    return (
        <div className="bg-warn-soft mb-6 flex flex-wrap items-center justify-between gap-4 rounded-[var(--radius-card)] border border-[rgb(180_110_10/0.22)] px-5 py-3">
            <p className="text-warn text-[13px] leading-5">
                <span className="font-medium">Needs a person.</span> {ticket.needs_human_reason}
            </p>
            {canAct && (
                <Button size="sm" onClick={() => router.post(`/tickets/${ticket.key}/checked`, {}, { preserveScroll: true })}>
                    <Check className="size-3.5" strokeWidth={1.5} />
                    I've checked it
                </Button>
            )}
        </div>
    );
}

function ReportCard({ ticket }: { ticket: TicketDetail }) {
    const [aiView, setAiView] = useState(false);
    const removed = Object.entries(ticket.redactions ?? {});
    const text = aiView ? ticket.body_for_ai : ticket.body;

    return (
        <Card>
            <CardHeader
                title="The report"
                meta={ticket.showing_original ? (aiView ? 'What the AI saw' : 'What you wrote') : 'Redacted, as the AI saw it'}
            >
                {ticket.showing_original && (
                    <div className="bg-raised flex rounded-[var(--radius-control)] p-0.5 text-[12px]">
                        {[
                            [false, 'Yours'],
                            [true, 'AI view'],
                        ].map(([v, l]) => (
                            <button
                                key={String(v)}
                                type="button"
                                onClick={() => setAiView(v as boolean)}
                                className={cn(
                                    'h-7 rounded-[6px] px-2.5 transition-colors duration-150',
                                    aiView === v ? 'bg-card text-ink shadow-[0_1px_2px_rgba(0,0,0,0.06)]' : 'text-ink-3 hover:text-ink',
                                )}
                            >
                                {l as string}
                            </button>
                        ))}
                    </div>
                )}
            </CardHeader>
            <div className="px-5 py-4">
                <p className="text-ink text-[14px] leading-[22px] whitespace-pre-wrap">
                    {aiView || !ticket.showing_original ? <Redacted text={text} /> : text}
                </p>
                {removed.length > 0 && (
                    <p className="text-ink-3 mt-4 text-[12px]">
                        Removed before any model saw it:{' '}
                        {removed.map(([type, n], i) => (
                            <span key={type}>
                                {i > 0 && ', '}
                                {n} {type.toLowerCase()}
                                {n > 1 ? 's' : ''}
                            </span>
                        ))}
                    </p>
                )}
            </div>
        </Card>
    );
}

function Redacted({ text }: { text: string }) {
    const parts = text.split(/(\[[A-Z]+_\d+\])/g);
    return (
        <>
            {parts.map((p, i) =>
                /^\[[A-Z]+_\d+\]$/.test(p) ? (
                    <span key={i} className="bg-raised text-ink-2 tnum rounded-[4px] px-1 text-[12px]">
                        {p.slice(1, -1).toLowerCase().replace('_', ' ')}
                    </span>
                ) : (
                    <span key={i}>{p}</span>
                ),
            )}
        </>
    );
}

function TriageCard({ ticket, options, canAct }: { ticket: TicketDetail; options: Props['options']; canAct: boolean }) {
    const fields: { field: 'category' | 'component' | 'priority'; label: string; value: string | null; choices: Option[] }[] = [
        { field: 'category', label: 'Category', value: ticket.category, choices: options.categories },
        { field: 'component', label: 'Component', value: ticket.component, choices: options.components },
        { field: 'priority', label: 'Priority', value: ticket.priority, choices: options.priorities },
    ];

    return (
        <Card>
            <CardHeader
                title="Triage"
                meta={
                    ticket.confidence !== null
                        ? `${pct(ticket.confidence)} sure`
                        : ticket.source === 'seed'
                          ? 'Sorted by hand'
                          : 'Sorted by the rules'
                }
            />
            <div className="space-y-4 px-5 py-4">
                {ticket.summary && <p className="text-ink text-[15px] leading-[22px]">{ticket.summary}</p>}
                <dl className="grid gap-3 sm:grid-cols-3">
                    {fields.map((f) => (
                        <div key={f.field}>
                            <dt className="text-ink-3 mb-1 text-[12px]">{f.label}</dt>
                            <dd>
                                {canAct ? (
                                    <Select
                                        aria-label={`Change ${f.label.toLowerCase()}`}
                                        value={f.value ?? ''}
                                        onChange={(e) =>
                                            router.post(
                                                `/tickets/${ticket.key}/override`,
                                                { field: f.field, value: e.target.value },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {f.choices.map((c) => (
                                            <option key={c.key} value={c.key}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </Select>
                                ) : (
                                    <span className="text-ink text-[13px]">{f.choices.find((c) => c.key === f.value)?.name ?? '—'}</span>
                                )}
                            </dd>
                        </div>
                    ))}
                </dl>
                {(ticket.duplicate_of || ticket.duplicate_suggestion) && <DuplicateNote ticket={ticket} canAct={canAct} />}
            </div>
        </Card>
    );
}

function DuplicateNote({ ticket, canAct }: { ticket: TicketDetail; canAct: boolean }) {
    const linked = ticket.duplicate_of;
    const target = linked ?? ticket.duplicate_suggestion!;
    const decide = (decision: 'confirm' | 'reject') => router.post(`/tickets/${ticket.key}/duplicate`, { decision }, { preserveScroll: true });

    return (
        <div className="border-line bg-raised flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] border px-4 py-3">
            <p className="text-ink-2 text-[13px]">
                {linked ? 'Linked as a duplicate of ' : 'Might duplicate '}
                <Link href={`/tickets/${target.key}`} className="text-accent tnum text-[12px] hover:underline">
                    {target.key}
                </Link>{' '}
                <span className="text-ink">{target.title}</span>
            </p>
            {canAct && (
                <div className="flex gap-2">
                    {!linked && (
                        <Button size="sm" onClick={() => decide('confirm')}>
                            It's a duplicate
                        </Button>
                    )}
                    <Button size="sm" variant="ghost" onClick={() => decide('reject')}>
                        Not a duplicate
                    </Button>
                </div>
            )}
        </div>
    );
}

function codeHrefFromRef(ref: string) {
    const m = ref.match(/^(.+):(\d+)(?:-(\d+))?$/);
    return m ? codeHref(m[1], [Number(m[2]), Number(m[3] ?? m[2])]) : `/code`;
}

const SOURCE_ICON = {
    ticket: TicketIcon,
    change: GitCommitHorizontal,
    runbook: FileText,
    health: HeartPulse,
    doc: BookText,
    code: FileCode2,
    error: Bug,
};

function EvidenceRef({ source, refId }: { source: keyof typeof SOURCE_ICON; refId: string }) {
    const href = {
        ticket: `/tickets/${refId}`,
        change: `/records#${refId}`,
        runbook: `/records#runbook-${refId}`,
        health: `/records#health-${refId}`,
        doc: `/docs/${refId}`,
        code: codeHrefFromRef(refId),
        error: `/records#${refId}`,
    }[source];
    return (
        <Link href={href} className={cn('text-accent text-[12px] hover:underline', source === 'code' ? 'font-code' : 'tnum')}>
            {source === 'ticket' || source === 'change' || source === 'doc' || source === 'code' || source === 'error'
                ? refId
                : `${humanize(refId)} ${source}`}
        </Link>
    );
}

function InvestigationCard({ ticket }: { ticket: TicketDetail }) {
    const f = ticket.findings!;
    const done = f.status === 'submitted';

    return (
        <Card>
            <CardHeader
                title="Investigation"
                meta={done ? `${pct(f.confidence)} sure, ${f.turns} ${f.turns === 1 ? 'turn' : 'turns'}` : humanize(f.status)}
            >
                <ModelTag model="claude-sonnet-5-5" />
            </CardHeader>
            {done ? (
                <div className="space-y-5 px-5 py-4">
                    <div>
                        <p className="text-ink-3 mb-1 text-[12px]">Most likely cause</p>
                        <p className="text-ink text-[15px] leading-[22px]">{f.likely_cause}</p>
                    </div>
                    {f.evidence.length > 0 && (
                        <div>
                            <p className="text-ink-3 mb-2 text-[12px]">Evidence it looked at</p>
                            <ul className="divide-line border-line divide-y rounded-[var(--radius-control)] border">
                                {f.evidence.map((e, i) => {
                                    const Icon = SOURCE_ICON[e.source];
                                    return (
                                        <li key={i} className="px-3 py-2.5">
                                            <div className="grid grid-cols-[16px_auto_1fr] items-baseline gap-3">
                                                <Icon className="text-ink-3 size-4 translate-y-[3px]" strokeWidth={1.5} />
                                                <EvidenceRef source={e.source} refId={e.ref} />
                                                <span className="text-ink-2 text-[13px] leading-5">{e.note}</span>
                                            </div>
                                            {e.snippet && (
                                                <Link
                                                    href={codeHref(e.snippet.path, e.snippet.highlight)}
                                                    className="border-line bg-page hover:border-line-strong mt-2 ml-7 block overflow-hidden rounded-[var(--radius-control)] border py-1.5 transition-colors duration-150"
                                                >
                                                    <CodeLines lines={e.snippet.lines} highlight={e.snippet.highlight} />
                                                </Link>
                                            )}
                                            {e.error && (
                                                <p className="text-ink-3 font-code mt-1 ml-7 text-[12px] leading-4 break-all">
                                                    {e.error.title}
                                                    {e.error.frame && (
                                                        <>
                                                            {' '}
                                                            at{' '}
                                                            <Link
                                                                href={codeHref(e.error.frame.path, [e.error.frame.line, e.error.frame.line])}
                                                                className="text-ink-2 hover:text-accent"
                                                            >
                                                                {e.error.frame.path}:{e.error.frame.line}
                                                            </Link>
                                                        </>
                                                    )}
                                                </p>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    )}
                    {f.steps.length > 0 && (
                        <div>
                            <p className="text-ink-3 mb-2 text-[12px]">Check first</p>
                            <ol className="space-y-1.5">
                                {f.steps.map((s, i) => (
                                    <li key={i} className="text-ink grid grid-cols-[20px_1fr] text-[13px] leading-5">
                                        <span className="text-ink-3 tnum text-[12px]">{i + 1}</span>
                                        {s}
                                    </li>
                                ))}
                            </ol>
                        </div>
                    )}
                    {f.note && <p className="text-warn text-[12px] leading-4">{f.note}</p>}
                </div>
            ) : (
                <p className="text-ink-2 px-5 py-4 text-[13px] leading-5">{f.note}</p>
            )}
        </Card>
    );
}

const VERDICT = {
    agree: { text: 'Agrees with the investigation', tone: 'text-good' },
    revise: { text: 'Revised the investigation', tone: 'text-warn' },
    insufficient_evidence: { text: 'Not enough evidence to act on', tone: 'text-bad' },
};

function ReviewCard({ ticket }: { ticket: TicketDetail }) {
    const r = ticket.review!;
    const v = VERDICT[r.verdict];
    return (
        <Card>
            <CardHeader title="Review" meta={`${pct(r.confidence)} sure`}>
                <ModelTag model={r.model} />
            </CardHeader>
            <div className="space-y-4 px-5 py-4">
                <p className={cn('text-[13px] font-medium', v.tone)}>{v.text}</p>
                <p className="text-ink text-[15px] leading-[22px]">{r.note_for_engineer}</p>
                {r.verdict !== 'agree' && (
                    <div className="border-line space-y-2 border-t pt-4">
                        <p className="text-ink-3 text-[12px]">Revised cause</p>
                        <p className="text-ink text-[13px] leading-5">{r.likely_cause}</p>
                        {r.steps.length > 0 && (
                            <ol className="space-y-1 pt-1">
                                {r.steps.map((s, i) => (
                                    <li key={i} className="text-ink grid grid-cols-[20px_1fr] text-[13px] leading-5">
                                        <span className="text-ink-3 tnum text-[12px]">{i + 1}</span>
                                        {s}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </div>
                )}
            </div>
        </Card>
    );
}

function AssignmentCard({ ticket, canAct }: { ticket: TicketDetail; canAct: boolean }) {
    const [showScores, setShowScores] = useState(false);
    const a = ticket.assignment;
    const due = until(ticket.due_at);

    return (
        <Card>
            <CardHeader title="Who's on it" meta={ticket.due_at ? `Due ${clock(ticket.due_at)}` : undefined}>
                {ticket.due_at && <span className={cn('tnum text-[12px]', due.overdue ? 'text-bad' : 'text-ink-3')}>{due.text}</span>}
            </CardHeader>
            <div className="space-y-4 px-5 py-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p className="text-ink-3 mb-1.5 text-[12px]">Assignee</p>
                        <PersonName
                            person={ticket.assignee}
                            fallback={ticket.category === 'spam' ? 'Left unassigned, possible spam' : 'Unassigned'}
                        />
                    </div>
                    <div>
                        <p className="text-ink-3 mb-1.5 text-[12px]">Reviewer</p>
                        <PersonName person={ticket.reviewer} fallback="None" />
                    </div>
                </div>
                {a && <p className="text-ink-2 text-[13px] leading-5">{a.rationale}</p>}
                {a?.flag && <p className="text-warn text-[13px]">{a.flag}</p>}
                {a && a.candidates.length > 0 && (
                    <div>
                        <button
                            type="button"
                            onClick={() => setShowScores(!showScores)}
                            className="text-accent text-[13px] hover:underline"
                            aria-expanded={showScores}
                        >
                            {showScores ? 'Hide the scores' : 'How everyone scored'}
                        </button>
                        {showScores && <ScoreTable candidates={a.candidates} assigneeId={a.assignee_id} />}
                    </div>
                )}
                {!canAct && ticket.assignee && a && (
                    <p className="text-ink-3 text-[12px]">
                        Picked by code from stated expertise, recent work and current load. Never by performance.
                    </p>
                )}
            </div>
        </Card>
    );
}

function ScoreTable({ candidates, assigneeId }: { candidates: NonNullable<TicketDetail['assignment']>['candidates']; assigneeId: number | null }) {
    const sign = (n: number) => (n > 0 ? `+${n.toFixed(1)}` : n < 0 ? n.toFixed(1) : '0');
    return (
        <div className="border-line mt-3 overflow-x-auto rounded-[var(--radius-control)] border">
            <table className="w-full text-[12px]">
                <thead className="bg-raised text-ink-3">
                    <tr>
                        {['Engineer', 'Expertise', 'Recent work', 'Load', 'Security', 'Score'].map((h, i) => (
                            <th key={h} className={cn('px-3 py-2 font-normal', i === 0 ? 'text-left' : 'text-right')}>
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-line divide-y">
                    {candidates.map((c) => (
                        <tr key={c.engineer_id} className={cn(c.engineer_id === assigneeId && 'bg-accent-soft')}>
                            <td className="px-3 py-2">
                                <span className="text-ink">{c.name}</span>
                                {c.excluded && <span className="text-ink-3 ml-2">{c.excluded}</span>}
                            </td>
                            <td className="tnum px-3 py-2 text-right">{sign(c.expertise_points)}</td>
                            <td className="tnum px-3 py-2 text-right">{sign(c.experience_points)}</td>
                            <td className="tnum px-3 py-2 text-right" title={`${c.open_points} of ${c.capacity} points in use`}>
                                {sign(c.load_points)}
                            </td>
                            <td className="tnum px-3 py-2 text-right">{sign(c.security_points)}</td>
                            <td className="tnum px-3 py-2 text-right font-medium">{c.total.toFixed(1)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function EngineerActions({ ticket }: { ticket: TicketDetail }) {
    const { persona, team } = usePage<SharedData>().props;
    const resolve = useForm({ resolution: '' });
    const reassign = useForm({ engineer_id: String(ticket.assignee?.id ?? '') });
    const open = ticket.status !== 'resolved' && ticket.status !== 'closed';
    const mine = ticket.assignee?.id === persona?.id;

    return (
        <Card>
            <CardHeader title="Your move" meta={`As ${persona?.name}`} />
            <div className="space-y-5 px-5 py-4">
                {open && (
                    <div className="flex flex-wrap gap-2">
                        {!(mine && ticket.status === 'in_progress') && (
                            <Button
                                variant="primary"
                                size="sm"
                                onClick={() => router.post(`/tickets/${ticket.key}/accept`, {}, { preserveScroll: true })}
                            >
                                {mine ? 'Start working on it' : "I'll take it"}
                            </Button>
                        )}
                        {ticket.tier < 2 && (
                            <Button size="sm" onClick={() => router.post(`/tickets/${ticket.key}/investigate`, {}, { preserveScroll: true })}>
                                Ask Sonnet to investigate
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => router.post(`/tickets/${ticket.key}/retriage`, {}, { preserveScroll: true })}
                        >
                            Run triage again
                        </Button>
                    </div>
                )}

                {open && (
                    <form
                        className="space-y-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            reassign.post(`/tickets/${ticket.key}/reassign`, { preserveScroll: true });
                        }}
                    >
                        <Label htmlFor="reassign">Give it to someone else</Label>
                        <div className="flex gap-2">
                            <Select
                                id="reassign"
                                className="h-9"
                                value={reassign.data.engineer_id}
                                onChange={(e) => reassign.setData('engineer_id', e.target.value)}
                            >
                                {team.map((p) => (
                                    <option key={p.id} value={p.id} disabled={p.on_leave}>
                                        {p.name}
                                        {p.on_leave ? ' (on leave)' : ''}
                                    </option>
                                ))}
                            </Select>
                            <Button
                                size="md"
                                type="submit"
                                disabled={reassign.processing || reassign.data.engineer_id === String(ticket.assignee?.id ?? '')}
                            >
                                Reassign
                            </Button>
                        </div>
                    </form>
                )}

                {open ? (
                    <form
                        className="space-y-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            resolve.post(`/tickets/${ticket.key}/resolve`, { preserveScroll: true, onSuccess: () => resolve.reset() });
                        }}
                    >
                        <Label htmlFor="resolution">Resolve with a note</Label>
                        <Textarea
                            id="resolution"
                            className="min-h-20"
                            rows={3}
                            value={resolve.data.resolution}
                            onChange={(e) => resolve.setData('resolution', e.target.value)}
                            placeholder="What fixed it. Future investigations can find this."
                        />
                        {resolve.errors.resolution && <p className="text-bad text-[13px]">{resolve.errors.resolution}</p>}
                        <Button size="sm" type="submit" disabled={resolve.processing || resolve.data.resolution.length < 5}>
                            Resolve
                        </Button>
                    </form>
                ) : (
                    <div>
                        <p className="text-ink-3 mb-1 text-[12px]">Resolution</p>
                        <p className="text-ink text-[13px] leading-5">{ticket.resolution}</p>
                    </div>
                )}
            </div>
        </Card>
    );
}

function describe(e: TicketEvent): string {
    const value = (v: string | null) => (v ? humanize(v) : 'nothing');
    switch (e.action) {
        case 'created':
            return 'Reported the problem';
        case 'imported':
            return 'Added to the demo backlog';
        case 'set':
            return e.from ? `Changed ${e.field} from ${value(e.from)} to ${value(e.to)}` : `Set ${e.field} to ${value(e.to)}`;
        case 'override':
            if (e.field === 'status') return `Moved it to ${value(e.to)}`;
            if (e.field === 'duplicate_of') return e.to ? `Linked it to ${e.to}` : `Unlinked it from ${e.from}`;
            return `Changed ${e.field} from ${value(e.from)} to ${value(e.to)}`;
        case 'linked_duplicate':
            return `Linked it as a duplicate of ${e.to}`;
        case 'suggested_duplicate':
            return `Suggested it may duplicate ${e.to}`;
        case 'assigned':
            return `Assigned it to ${e.to}`;
        case 'reviewer_set':
            return `Asked ${e.to} to review`;
        case 'due_set':
            return `Set it due ${clock(e.to)}`;
        case 'notified':
            return e.note ?? 'Sent a notification';
        case 'flagged':
            return 'Flagged it for a person';
        case 'left_unassigned':
            return 'Left it unassigned';
        case 'investigated':
            return 'Investigated it';
        case 'checked':
            return "Checked the AI's work";
        default:
            return humanize(e.action);
    }
}

function ActivityCard({ events }: { events: TicketEvent[] }) {
    return (
        <Card>
            <CardHeader title="Activity" meta={`${events.length} ${events.length === 1 ? 'event' : 'events'}`} />
            <ol className="divide-line divide-y">
                {events.map((e) => (
                    <li key={e.id} className="grid grid-cols-[132px_1fr] gap-4 px-5 py-2.5 sm:grid-cols-[148px_1fr_auto]">
                        <span className="flex min-w-0 items-center gap-2 text-[13px]">
                            {e.actor_type === 'ai' ? (
                                <ModelTag model={e.actor} />
                            ) : e.actor_type === 'human' ? (
                                <>
                                    <Avatar person={{ name: e.actor_name, color: '#525252' }} size={18} />
                                    <span className="text-ink truncate">{e.actor_name.split(' ')[0]}</span>
                                </>
                            ) : (
                                <span className="text-ink-3 tnum text-[12px]">{e.actor === 'rules' ? 'rules' : e.actor}</span>
                            )}
                        </span>
                        <span className="text-ink min-w-0 text-[13px] leading-5">
                            {describe(e)}
                            {e.note && e.action !== 'notified' && <span className="text-ink-3 block text-[12px] leading-4">{e.note}</span>}
                        </span>
                        <span className="text-ink-3 tnum hidden text-[11px] sm:block">{clock(e.created_at)}</span>
                    </li>
                ))}
            </ol>
        </Card>
    );
}

function RelatedDocs({ docs }: { docs: Props['docs'] }) {
    return (
        <Card>
            <CardHeader
                title="Related docs"
                meta={docs.seen_by_model ? 'Given to Haiku when it sorted this' : 'Closest pages by keyword, for the engineer'}
            />
            <ul className="py-1">
                {docs.items.map((d) => (
                    <li key={d.slug}>
                        <Link
                            href={`/docs/${d.slug}`}
                            className="hover:bg-raised grid grid-cols-[16px_1fr] items-baseline gap-3 px-5 py-2 transition-colors duration-150"
                        >
                            <BookText className="text-ink-3 size-4 translate-y-[3px]" strokeWidth={1.5} />
                            <span className="min-w-0">
                                <span className="text-ink block text-[13px] leading-5">{d.title}</span>
                                <span className="text-ink-3 block text-[12px] leading-4">
                                    {d.section === 'help' ? 'Help centre' : 'Engineering wiki'}
                                </span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Card>
    );
}
