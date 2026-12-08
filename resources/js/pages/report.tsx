import { Avatar, PriorityLabel, TierMarker } from '@/components/signals';
import { Button, Card, CardHeader, Empty, Input, Label, PageHeader, Textarea } from '@/components/ui';
import { ago } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SharedData, TicketRow } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

interface Example {
    label: string;
    title: string;
    body: string;
}

const ROUTE = [
    { who: 'Code', what: 'Removes names, emails, numbers and card details', when: 'Every ticket' },
    { who: 'Haiku', what: 'Sorts it and checks it against open tickets', when: 'Every ticket', tier: 1 },
    { who: 'Sonnet', what: "Investigates with {org}'s records", when: 'Urgent, security or unclear', tier: 2 },
    { who: 'Opus', what: 'Checks the investigation before anyone acts on it', when: 'Urgent, security or unsure', tier: 3 },
    { who: 'Code', what: 'Picks an engineer, sets a due time and tells them', when: 'Every ticket' },
];

export default function Report({ examples, recent }: { examples: Example[]; recent: TicketRow[] }) {
    const { org, ai } = usePage<SharedData>().props;
    const form = useForm({ title: '', body: '', name: '', email: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/tickets');
    };

    return (
        <>
            <Head title="Report a problem" />
            <PageHeader
                title={`Report a problem with ${org}`}
                description={`Send a problem as one of ${org}'s customers and watch Sift sort it, look into it and hand it to the right engineer. Every step is shown, with what it cost and why.`}
            />

            <Card className="enter mb-6">
                <dl className="divide-line grid divide-y md:grid-cols-3 md:divide-x md:divide-y-0">
                    <Setup term="You">
                        A fitness studio, or one of its members, using {org} to book classes and take payments. {org} is a made-up company.
                    </Setup>
                    <Setup term="Sift">
                        The real part. The triage tool {org}'s engineers use: three Claude models and plain code that sort each ticket and pass it on.
                    </Setup>
                    <Setup term={`${org}'s records`}>
                        Past tickets, runbooks, recent changes, service health, errors, docs and code, written for this demo. When Sift investigates,
                        these are all it can read.{' '}
                        <Link href="/records" className="text-accent whitespace-nowrap hover:underline">
                            See every record
                        </Link>
                    </Setup>
                </dl>
            </Card>

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
                <Card className="enter self-start">
                    <form onSubmit={submit} className="space-y-5 p-5 sm:p-6">
                        <div>
                            <p className="text-ink-3 mb-2 text-[13px]">Start from an example, or write your own</p>
                            <div className="flex flex-wrap gap-2">
                                {examples.map((ex) => (
                                    <button
                                        key={ex.label}
                                        type="button"
                                        onClick={() => form.setData({ ...form.data, title: ex.title, body: ex.body })}
                                        className={cn(
                                            'h-8 rounded-[var(--radius-control)] border px-3 text-[13px] transition-colors duration-150',
                                            form.data.title === ex.title
                                                ? 'border-accent-line bg-accent-soft text-accent-ink'
                                                : 'border-line-strong bg-card text-ink-2 hover:bg-raised hover:text-ink',
                                        )}
                                    >
                                        {ex.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="title">What's wrong, in a line</Label>
                            <Input
                                id="title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                maxLength={140}
                                required
                            />
                            {form.errors.title && <p className="text-bad text-[13px]">{form.errors.title}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="body">What's happening</Label>
                            <Textarea
                                id="body"
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                                rows={7}
                                maxLength={4000}
                                placeholder="What you expected, what happened instead, and who it affects"
                                required
                            />
                            {form.errors.body && <p className="text-bad text-[13px]">{form.errors.body}</p>}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="name">
                                    Your name <span className="text-ink-3 font-normal">optional</span>
                                </Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    maxLength={80}
                                    autoComplete="name"
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="email">
                                    Email <span className="text-ink-3 font-normal">optional</span>
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    maxLength={160}
                                    autoComplete="email"
                                />
                                {form.errors.email && <p className="text-bad text-[13px]">{form.errors.email}</p>}
                            </div>
                        </div>

                        <div className="border-line flex flex-wrap items-center justify-between gap-4 border-t pt-5">
                            <p className="text-ink-3 max-w-md text-[13px] leading-5">
                                Names, emails, phone numbers and card details are removed in code before any model sees the ticket. Other visitors
                                only see the redacted version.
                            </p>
                            <Button type="submit" variant="primary" size="lg" disabled={form.processing}>
                                Send to triage
                                <ArrowRight className="size-4" strokeWidth={1.5} />
                            </Button>
                        </div>
                    </form>
                </Card>

                <div className="space-y-6">
                    <Card className="enter [animation-delay:60ms]">
                        <CardHeader title="What happens to it" meta={ai.off_reason ? 'Rules only right now' : 'Three Claude models'} />
                        <ol className="px-5 py-2">
                            {ROUTE.map((step, i) => (
                                <li key={i} className="border-line grid grid-cols-[84px_1fr] gap-3 border-b py-3 last:border-0">
                                    <div className="flex items-center gap-2 pt-0.5">
                                        {step.tier ? <TierMarker tier={step.tier} /> : <span className="w-[13px]" />}
                                        <span className="text-ink text-[13px] font-medium">{step.who}</span>
                                    </div>
                                    <div>
                                        <p className="text-ink text-[13px] leading-5">{step.what.replace('{org}', org)}</p>
                                        <p className="text-ink-3 text-[12px] leading-4">{step.when}</p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </Card>

                    <Card className="enter [animation-delay:120ms]">
                        <CardHeader title="Recently reported">
                            <Link href="/board" className="text-ink-2 hover:text-ink text-[13px]">
                                Board
                            </Link>
                        </CardHeader>
                        {recent.length === 0 ? (
                            <Empty>Nothing reported since the demo reset. Send one and it appears here.</Empty>
                        ) : (
                            <ul>
                                {recent.map((t) => (
                                    <li key={t.key} className="border-line border-b last:border-0">
                                        <Link
                                            href={`/tickets/${t.key}`}
                                            className="hover:bg-raised grid grid-cols-[16px_1fr_auto] items-center gap-3 px-5 py-3 transition-colors duration-150"
                                        >
                                            <TierMarker tier={t.tier} live={t.status === 'triaging' || t.status === 'new'} />
                                            <span className="min-w-0">
                                                <span className="text-ink block truncate text-[13px]">{t.title}</span>
                                                <span className="text-ink-3 flex items-center gap-2 text-[12px]">
                                                    <span className="tnum">{t.key}</span>
                                                    <span>{ago(t.created_at)}</span>
                                                </span>
                                            </span>
                                            <span className="flex items-center gap-3">
                                                <PriorityLabel priority={t.priority} />
                                                <Avatar person={t.assignee} />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>
        </>
    );
}

function Setup({ term, children }: { term: string; children: React.ReactNode }) {
    return (
        <div className="px-5 py-4">
            <dt className="text-ink-3 text-[12px]">{term}</dt>
            <dd className="text-ink-2 mt-1 text-[13px] leading-5">{children}</dd>
        </div>
    );
}
