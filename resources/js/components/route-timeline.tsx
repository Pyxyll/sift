import { ModelTag } from '@/components/signals';
import { Card, CardHeader } from '@/components/ui';
import { humanize, ms, num, usd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Run, Step } from '@/types';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

const TOOL_LABEL: Record<string, string> = {
    search_past_tickets: 'Searched past tickets',
    read_runbook: 'Read the runbook',
    recent_changes: 'Listed recent changes',
    service_health: 'Checked service health',
    search_docs: 'Searched the docs',
    read_doc: 'Read a doc',
    recent_errors: 'Checked recent errors',
    search_code: 'Searched the code',
    read_file: 'Read a file',
    blame: 'Blamed lines',
    show_change: "Read a change's diff",
    submit_findings: 'Submitted findings',
};

const PROBLEM: Record<string, { label: string; tone: 'bad' | 'warn' | 'muted' }> = {
    low_confidence: { label: 'Low confidence', tone: 'warn' },
    invalid_output: { label: 'Failed checks', tone: 'bad' },
    invalid_input: { label: 'Bad input', tone: 'warn' },
    unsupported_evidence: { label: 'Unsupported evidence', tone: 'warn' },
    refused: { label: 'Declined', tone: 'bad' },
    error: { label: 'Error', tone: 'bad' },
    timeout: { label: 'Timed out', tone: 'bad' },
    budget_exhausted: { label: 'Budget limit', tone: 'warn' },
    turn_limit: { label: 'Turn limit', tone: 'warn' },
    token_limit: { label: 'Token limit', tone: 'warn' },
    time_limit: { label: 'Time limit', tone: 'warn' },
    skipped: { label: 'Skipped', tone: 'muted' },
};

function label(step: Step): string {
    if (step.stage.startsWith('tool:')) return TOOL_LABEL[step.stage.slice(5)] ?? step.stage.slice(5);
    switch (step.stage) {
        case 'redact': {
            const replaced = (step.output?.replaced ?? {}) as Record<string, number>;
            const n = Object.values(replaced).reduce((a, b) => a + b, 0);
            return n ? `Removed ${n} personal ${n === 1 ? 'detail' : 'details'}` : 'Checked for personal details';
        }
        case 'candidates': {
            const n = ((step.output?.candidates ?? []) as unknown[]).length;
            return n ? `Found ${n} similar open ${n === 1 ? 'ticket' : 'tickets'}` : 'No similar open tickets';
        }
        case 'baseline':
            return 'Rules made a guess';
        case 'classify':
            return step.status === 'invalid_output' ? 'Sorting failed checks' : 'Sorted the ticket';
        case 'escalate':
            return step.note?.startsWith('To Opus') ? 'Passed to Opus' : 'Passed to Sonnet';
        case 'investigate':
            return step.served_model ? `Investigation turn ${(step.input as { turn?: number } | null)?.turn ?? ''}` : 'Investigation stopped';
        case 'review':
            return step.served_model ? 'Reviewed the investigation' : 'Review';
        case 'act':
            return 'Applied the decision';
        case 'pipeline':
            return 'Triage failed';
        default:
            return humanize(step.stage);
    }
}

function detail(step: Step): string | null {
    const out = step.output ?? {};
    const input = step.input ?? {};
    if (step.stage === 'baseline' || step.stage === 'classify') {
        if (step.status === 'invalid_output') return step.note;
        const o = out as { category?: string; component?: string; priority?: string; confidence?: number };
        if (!o.category) return step.note;
        const conf = step.stage === 'classify' && o.confidence !== undefined ? `, ${Math.round(o.confidence * 100)}% sure` : '';
        return `${humanize(o.category)} in ${humanize(o.component)}, ${o.priority}${conf}`;
    }
    if (step.stage === 'escalate') return step.note?.replace(/^To (Sonnet|Opus): /, '') ?? null;
    if (step.stage === 'tool:search_past_tickets')
        return `"${String(input.query ?? '')}"${input.component ? ` in ${humanize(String(input.component))}` : ''}`;
    if (step.stage === 'tool:recent_changes')
        return `${input.component ? humanize(String(input.component)) : 'All components'}, last ${input.days} days`;
    if (step.stage === 'tool:read_runbook' || step.stage === 'tool:service_health') return humanize(String(input.component ?? ''));
    if (step.stage === 'tool:recent_errors') return input.component ? humanize(String(input.component)) : 'All components';
    if (step.stage === 'tool:search_docs' || step.stage === 'tool:search_code')
        return `"${String(input.query ?? '')}"${input.section ? ` in the ${input.section === 'help' ? 'help centre' : 'wiki'}` : ''}${input.path ? ` under ${String(input.path)}` : ''}`;
    if (step.stage === 'tool:read_doc') return String(input.slug ?? '');
    if (step.stage === 'tool:read_file')
        return `${String(input.path ?? '')}${input.start_line ? `, lines ${input.start_line}-${input.end_line ?? ''}` : ''}`;
    if (step.stage === 'tool:blame') return `${String(input.path ?? '')}, lines ${input.start_line}-${input.end_line}`;
    if (step.stage === 'tool:show_change') return String(input.ref ?? '');
    if (step.stage === 'investigate') {
        const calls = (out.tool_calls ?? []) as string[];
        if (!step.served_model) return step.note;
        return calls.length ? `Asked for: ${calls.map((c) => (TOOL_LABEL[c] ?? c).toLowerCase()).join(', ')}` : (out.text as string) || null;
    }
    if (step.stage === 'review') {
        const o = out as { verdict?: string };
        return o.verdict ? humanize(o.verdict) : step.note;
    }
    if (step.stage === 'act') return ((out.actions ?? []) as string[]).join(' ');
    return step.note;
}

function StepRow({ step, last }: { step: Step; last: boolean }) {
    const [open, setOpen] = useState(false);
    const tool = step.stage.startsWith('tool:');
    const model = step.served_model ?? null;
    const problem = PROBLEM[step.status];
    const text = detail(step);
    const hasTokens = step.input_tokens + step.output_tokens > 0;

    return (
        <li className={cn('relative grid grid-cols-[20px_1fr] gap-3', tool && 'pl-5')}>
            <span aria-hidden className="relative flex justify-center">
                {!last && <span className="bg-line-strong absolute top-4 bottom-[-4px] w-px" />}
                <span
                    className={cn(
                        'relative mt-[5px] size-2.5 rounded-full border-2',
                        model ? 'border-accent bg-card' : 'border-ink-3 bg-card',
                        tool && 'border-line-strong size-2 border-[1.5px]',
                        problem?.tone === 'bad' && 'border-bad',
                        problem?.tone === 'warn' && 'border-warn',
                    )}
                />
            </span>
            <div className="min-w-0 pb-4">
                <button
                    type="button"
                    onClick={() => setOpen(!open)}
                    className="group flex w-full items-start justify-between gap-3 text-left"
                    aria-expanded={open}
                >
                    <span className="min-w-0">
                        <span className="flex flex-wrap items-center gap-2">
                            <span className={cn('text-[13px] leading-5', tool ? 'text-ink-2' : 'text-ink font-medium')}>{label(step)}</span>
                            {model && <ModelTag model={model} />}
                            {problem && (
                                <span
                                    className={cn(
                                        'text-[12px]',
                                        problem.tone === 'bad' && 'text-bad',
                                        problem.tone === 'warn' && 'text-warn',
                                        problem.tone === 'muted' && 'text-ink-3',
                                    )}
                                >
                                    {problem.label}
                                </span>
                            )}
                        </span>
                        {text && <span className="text-ink-3 mt-0.5 line-clamp-2 block text-[12px] leading-4">{text}</span>}
                    </span>
                    <span className="text-ink-3 tnum flex shrink-0 items-center gap-2 pt-0.5 font-mono text-[11px]">
                        {step.latency_ms > 0 && <span>{ms(step.latency_ms)}</span>}
                        {step.cost_usd > 0 && <span className="text-ink-2">{usd(step.cost_usd, { precise: true })}</span>}
                        <ChevronRight className={cn('size-3.5 transition-transform duration-150', open && 'rotate-90')} strokeWidth={1.5} />
                    </span>
                </button>
                {open && (
                    <dl className="bg-raised text-ink-2 mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-[var(--radius-control)] px-3 py-2 font-mono text-[11px] leading-4">
                        <dt className="text-ink-3">Status</dt>
                        <dd>{step.status}</dd>
                        {step.model && (
                            <>
                                <dt className="text-ink-3">Model</dt>
                                <dd>
                                    {step.model}
                                    {step.served_model && step.served_model !== step.model && ` (answered by ${step.served_model})`}
                                </dd>
                            </>
                        )}
                        {hasTokens && (
                            <>
                                <dt className="text-ink-3">Tokens in</dt>
                                <dd>
                                    {num(step.input_tokens)} new, {num(step.cache_read_tokens)} from cache, {num(step.cache_write_tokens)} cached
                                </dd>
                                <dt className="text-ink-3">Tokens out</dt>
                                <dd>{num(step.output_tokens)}</dd>
                            </>
                        )}
                        {step.note && (
                            <>
                                <dt className="text-ink-3">Note</dt>
                                <dd className="font-sans whitespace-pre-wrap">{step.note}</dd>
                            </>
                        )}
                    </dl>
                )}
            </div>
        </li>
    );
}

export function RouteTimeline({ run, running, imported = false }: { run: Run | null; running: boolean; imported?: boolean }) {
    if (!run && imported && !running) {
        return (
            <Card>
                <CardHeader title="Route" meta="No triage run yet" />
                <p className="text-ink-2 px-5 py-5 text-[13px] leading-5">
                    This ticket came with the demo backlog, so it was sorted by hand. Engineers can run triage on it to see the route.
                </p>
            </Card>
        );
    }

    if (!run) {
        return (
            <Card>
                <CardHeader title="Route" meta="Waiting for the queue" />
                <p className="text-ink-3 px-5 py-6 text-[13px]">
                    <span className="live bg-accent mr-2 inline-block size-1.5 rounded-full align-middle" />
                    Queued. Triage usually starts within a second or two.
                </p>
            </Card>
        );
    }

    const tokens = run.steps.reduce((a, s) => a + s.input_tokens + s.cache_read_tokens + s.cache_write_tokens + s.output_tokens, 0);
    const calls = run.steps.filter((s) => s.served_model).length;

    return (
        <Card>
            <CardHeader
                title="Route"
                meta={running ? 'In progress' : run.status === 'failed' ? 'Failed' : `${calls} model ${calls === 1 ? 'call' : 'calls'}`}
            >
                <span className="text-ink tnum font-mono text-[12px]">{usd(run.cost_usd, { precise: true })}</span>
            </CardHeader>
            {run.mode === 'baseline' && run.mode_reason && (
                <p className="border-line bg-warn-soft text-warn border-b px-5 py-3 text-[13px]">{run.mode_reason}</p>
            )}
            <ol className="px-5 pt-4">
                {run.steps.map((step, i) => (
                    <StepRow key={step.sequence} step={step} last={i === run.steps.length - 1 && !running} />
                ))}
                {running && (
                    <li className="grid grid-cols-[20px_1fr] gap-3 pb-4">
                        <span className="flex justify-center">
                            <span className="live bg-accent mt-[5px] size-2.5 rounded-full" />
                        </span>
                        <span className="text-ink-3 text-[13px]">Working</span>
                    </li>
                )}
            </ol>
            <footer className="border-line grid grid-cols-3 border-t text-[12px]">
                {[
                    ['Time', ms(run.latency_ms)],
                    ['Tokens', num(tokens)],
                    ['Per 1,000 like it', usd(run.cost_usd * 1000)],
                ].map(([k, v]) => (
                    <div key={k} className="border-line border-r px-5 py-3 last:border-0">
                        <p className="text-ink-3">{k}</p>
                        <p className="text-ink tnum mt-0.5 font-mono">{v}</p>
                    </div>
                ))}
            </footer>
        </Card>
    );
}
