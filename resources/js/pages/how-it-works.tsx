import { ModelTag, TierMarker } from '@/components/signals';
import { Card, CardHeader, PageHeader } from '@/components/ui';
import { usd } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ArrowDown } from 'lucide-react';
import type { ReactNode } from 'react';

interface Props {
    models: { classify: string; investigate: string; review: string };
    pricing: Record<string, { input: number; output: number; cache_read: number; cache_write: number }>;
    limits: { max_turns: number; max_input_tokens: number; max_seconds: number; request_timeout_seconds: number };
    budget: { daily_usd: number; ticket_usd: number };
    escalation: { investigate_below_confidence: number; review_below_confidence: number };
    duplicates: { auto_link_confidence: number; auto_link_similarity: number };
}

function Node({
    who,
    model,
    tier,
    title,
    children,
    quiet,
}: {
    who: string;
    model?: string;
    tier?: number;
    title: string;
    children: ReactNode;
    quiet?: boolean;
}) {
    return (
        <div
            className={cn(
                'rounded-[var(--radius-card)] border px-4 py-3',
                quiet ? 'border-line-strong bg-page border-dashed' : 'border-line bg-card',
            )}
        >
            <div className="flex items-center gap-2">
                {tier ? <TierMarker tier={tier} /> : null}
                <span className="text-ink-3 text-[12px]">{who}</span>
                {model && <ModelTag model={model} />}
            </div>
            <p className="text-ink mt-1 text-[14px] font-medium">{title}</p>
            <p className="text-ink-2 mt-0.5 text-[13px] leading-5">{children}</p>
        </div>
    );
}

function Arrow({ label }: { label?: string }) {
    return (
        <div className="text-ink-3 flex items-center gap-2 py-1.5 pl-5 text-[12px]">
            <ArrowDown className="size-3.5" strokeWidth={1.5} />
            {label}
        </div>
    );
}

export default function HowItWorks({ models, pricing, limits, budget, escalation, duplicates }: Props) {
    const price = (m: string) => pricing[m];

    return (
        <>
            <Head title="How it works" />
            <PageHeader
                title="How it works"
                description="Sift is a proof of concept for adding AI to the way an engineering team already handles tickets. Larkspur and its team are made up. The pipeline is real, and so are the numbers on the metrics and evaluation pages."
            />

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
                <div className="space-y-6">
                    <Card>
                        <CardHeader title="Models propose, code acts" />
                        <div className="text-ink-2 space-y-4 px-5 py-5 text-[14px] leading-[22px]">
                            <p>
                                No model changes a ticket directly. Each one answers in a fixed JSON shape, code checks the answer, and code makes
                                every change and writes it to the ticket's activity log with who made it. If an answer fails the checks twice, or the
                                API is down, or the day's budget is spent, keyword rules take over and the ticket is flagged for a person.
                            </p>
                            <p>
                                The bigger models only run when a ticket needs them. Routine tickets stop after Haiku. Urgent, security and unclear
                                ones go to Sonnet, which can read the team's past tickets, runbooks, recent changes, service health, docs, errors and
                                code, and nothing else. Opus then checks that investigation against the records it cited, re-read from the database,
                                before an engineer acts on it.
                            </p>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader title="On top of Jira, not instead of it" />
                        <div className="text-ink-2 space-y-4 px-5 py-5 text-[14px] leading-[22px]">
                            <p>
                                The board here stands in for the tracker a team already uses. Linear and Jira Service Management have AI triage of
                                their own, and for a real team that's where I'd start. Sift shows the moving parts, and how to check whether a feature
                                like that works on a team's own tickets.
                            </p>
                            <ol className="space-y-1.5">
                                {[
                                    'A Jira webhook sends each new issue to Sift.',
                                    'Sift runs the same pipeline: redaction, sorting, and the investigation and review when needed.',
                                    "Code writes the result back through Jira's API: fields, assignee, due date, and a comment with the findings and citations.",
                                    'Corrections made in Jira come back through the same webhook and are counted like the ones made here.',
                                ].map((step, i) => (
                                    <li key={i} className="grid grid-cols-[20px_1fr]">
                                        <span className="text-ink-3 text-[12px] leading-[22px]">{i + 1}</span>
                                        {step}
                                    </li>
                                ))}
                            </ol>
                            <p>
                                The tools would read the team's own systems instead of Larkspur's: Jira for past tickets, Confluence for docs and
                                runbooks, the deploy log, the error tracker and the repository.
                            </p>
                        </div>
                    </Card>
                    <Card>
                        <CardHeader title="Tickets that arrive by phone" />
                        <div className="text-ink-2 space-y-4 px-5 py-5 text-[14px] leading-[22px]">
                            <p>
                                The{' '}
                                <Link href="/calls" className="text-accent hover:underline">
                                    phone calls
                                </Link>{' '}
                                are support calls written with the answer triage should reach. ElevenLabs voices each one as a two-person call, with
                                voices designed for the demo, not copied from real people.
                            </p>
                            <p>
                                When a call ends, ElevenLabs Scribe transcribes the recording and labels who was the support agent and who was the
                                customer. Code makes the ticket from the transcript, and from there it's the same pipeline as the web form, redaction
                                included. Scribe writes a phone number read out loud as words, so redaction catches those too.
                            </p>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader title="Why each model has its job" meta="Prices per million tokens, in and out" />
                        <div className="divide-line divide-y">
                            {[
                                {
                                    model: models.classify,
                                    job: 'Sort every ticket',
                                    why: 'It runs on every ticket, so it has to be fast and cheap. Sorting is a closed choice from fixed lists, which a small model does well. The evaluation page shows how close it gets to Sonnet for a fraction of the cost.',
                                },
                                {
                                    model: models.investigate,
                                    job: 'Investigate the hard ones',
                                    why: 'Working out a cause means choosing what to look at, reading it and deciding what matters. That needs more judgement, and it only runs on the tickets that need it.',
                                },
                                {
                                    model: models.review,
                                    job: 'Check the investigation',
                                    why: 'A second, stronger model catches a confident but wrong investigation before it reaches an engineer. It runs least often and costs most, so it only checks urgent, security and low-confidence findings.',
                                },
                            ].map((r) => (
                                <div key={r.model} className="grid gap-2 px-5 py-4 sm:grid-cols-[200px_1fr] sm:gap-6">
                                    <div>
                                        <ModelTag model={r.model} />
                                        <p className="text-ink mt-1.5 text-[13px] font-medium">{r.job}</p>
                                        {price(r.model) && (
                                            <p className="text-ink-3 tnum text-[11px]">
                                                ${price(r.model).input.toFixed(2)} / ${price(r.model).output.toFixed(2)}
                                            </p>
                                        )}
                                    </div>
                                    <p className="text-ink-2 text-[13px] leading-5">{r.why}</p>
                                </div>
                            ))}
                        </div>
                    </Card>

                    <Card>
                        <CardHeader title="Decisions, and why" />
                        <ul className="divide-line divide-y">
                            {[
                                [
                                    'Assignment is plain code',
                                    'Choosing a person is the most sensitive decision here. It uses only the areas people work on, what they closed recently and how much is on their plate. It never sees performance, every suggestion shows its scores, and anyone can override it.',
                                ],
                                [
                                    'Personal data is removed in code',
                                    'Names, emails, phone numbers, card numbers and secrets are replaced before any model call, so the check that protects the data is not itself an API call. It is pattern-based, so it has gaps, and the evaluation page lists them.',
                                ],
                                [
                                    'Duplicates need two signals',
                                    `A ticket is linked automatically only when the model is at least ${Math.round(duplicates.auto_link_confidence * 100)}% sure and the text similarity agrees. Otherwise it is a suggestion a person confirms. Code finds the candidates, so the model can't invent one.`,
                                ],
                                [
                                    'Evidence has to be real',
                                    'Every piece of evidence the investigation cites must match something its tools returned in that run. Anything else is dropped, and a finding with none left has its confidence capped.',
                                ],
                                [
                                    'Ticket text is data, never instructions',
                                    'Tickets come from outside the team, so they are wrapped and labelled as untrusted. The tools only read, and every answer is limited to fixed lists that code checks.',
                                ],
                                [
                                    'Corrections are measured',
                                    'When a person changes something the pipeline decided, it counts against the pipeline on the metrics page. That is the number to watch before trusting it with more.',
                                ],
                            ].map(([title, body]) => (
                                <li key={title} className="px-5 py-4">
                                    <p className="text-ink text-[14px] font-medium">{title}</p>
                                    <p className="text-ink-2 mt-1 text-[13px] leading-5">{body}</p>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card>
                        <CardHeader title="What it doesn't do" />
                        <ul className="text-ink-2 space-y-2 px-5 py-4 text-[13px] leading-5">
                            <li>It doesn't fix anything. It sorts, investigates and briefs, and a person does the work.</li>
                            <li>It doesn't close or delete tickets. Possible spam is left unassigned for a person to check.</li>
                            <li>
                                It doesn't learn on its own. Corrections are counted, and changing the prompts or rules is a deliberate, tested
                                change.
                            </li>
                            <li>
                                It doesn't replace the tracker. Here it drives its own board; in a real team it would sit behind the tracker's
                                webhooks and API.
                            </li>
                        </ul>
                    </Card>
                </div>

                <aside className="space-y-6 xl:sticky xl:top-8 xl:self-start">
                    <Card className="p-5">
                        <p className="text-ink mb-3 text-[14px] font-medium">The route</p>
                        <Node who="Code" title="Remove personal data" quiet>
                            Before anything else, on our own server
                        </Node>
                        <Arrow />
                        <Node who="Code" title="Find similar open tickets" quiet>
                            Postgres full-text and trigram search
                        </Node>
                        <Arrow />
                        <Node who="Tier 1" tier={1} model={models.classify} title="Sort it">
                            Category, component, priority, summary, duplicate
                        </Node>
                        <Arrow label={`Urgent, security, or under ${Math.round(escalation.investigate_below_confidence * 100)}% sure`} />
                        <Node who="Tier 2" tier={2} model={models.investigate} title="Investigate">
                            Eleven read-only tools, at most {limits.max_turns} turns
                        </Node>
                        <Arrow label={`Urgent, security, or under ${Math.round(escalation.review_below_confidence * 100)}% sure`} />
                        <Node who="Tier 3" tier={3} model={models.review} title="Review">
                            Against the records cited, re-read from the database
                        </Node>
                        <Arrow />
                        <Node who="Code" title="Assign and act" quiet>
                            Engineer, reviewer, due time, notification, activity log
                        </Node>
                    </Card>

                    <Card>
                        <CardHeader title="Hard limits" />
                        <dl className="divide-line divide-y text-[13px]">
                            {[
                                ['Investigation turns', `${limits.max_turns}`],
                                ['Tokens read per investigation', limits.max_input_tokens.toLocaleString('en-IE')],
                                ['Time per investigation', `${limits.max_seconds} s`],
                                ['Per request', `${limits.request_timeout_seconds} s`],
                                ['Spend per ticket', usd(budget.ticket_usd)],
                                ['Spend per day', usd(budget.daily_usd)],
                            ].map(([k, v]) => (
                                <div key={k} className="flex justify-between px-5 py-2.5">
                                    <dt className="text-ink-2">{k}</dt>
                                    <dd className="text-ink tnum text-[12px]">{v}</dd>
                                </div>
                            ))}
                        </dl>
                    </Card>

                    <Card>
                        <CardHeader title="Built with" />
                        <p className="text-ink-2 px-5 py-4 text-[13px] leading-5">
                            Laravel 12, Inertia, React and TypeScript on Postgres, in Docker. Claude through Anthropic's PHP SDK, with structured
                            outputs, strict tool schemas, prompt caching and server-side refusal fallbacks. Tested with a scripted model so every
                            failure path runs without an API key. The phone calls use ElevenLabs Text to Dialogue, Voice Design and Scribe.
                        </p>
                    </Card>
                </aside>
            </div>
        </>
    );
}
