import { PersonName, PriorityLabel, StatusLabel, TierMarker } from '@/components/signals';
import { Card, Empty, PageHeader, Select } from '@/components/ui';
import { ago, until } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Option, SharedData, TicketRow } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Phone } from 'lucide-react';

interface Props {
    view: string;
    component: string | null;
    components: Option[];
    counts: Record<string, number>;
    tickets: TicketRow[];
}

const VIEWS = [
    ['attention', 'Needs a person'],
    ['open', 'Open'],
    ['mine', 'Mine'],
    ['unassigned', 'Unassigned'],
    ['resolved', 'Resolved'],
] as const;

export default function Board({ view, component, components, counts, tickets }: Props) {
    const { persona } = usePage<SharedData>().props;
    const go = (params: Record<string, string | null>) =>
        router.get('/board', { view, component, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <>
            <Head title="Board" />
            <PageHeader
                title="Board"
                description="Every open ticket, highest priority first. The bars show how far up the model tiers each one went."
            />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <nav className="bg-raised flex flex-wrap gap-1 rounded-[var(--radius-control)] p-1" aria-label="Views">
                    {VIEWS.filter(([key]) => key !== 'mine' || persona).map(([key, label]) => (
                        <button
                            key={key}
                            onClick={() => go({ view: key })}
                            className={cn(
                                'flex h-7 items-center gap-2 rounded-[6px] px-3 text-[13px] transition-colors duration-150',
                                view === key ? 'bg-card text-ink shadow-[0_1px_2px_rgba(0,0,0,0.06)]' : 'text-ink-2 hover:text-ink',
                            )}
                        >
                            {label}
                            <span className={cn('tnum text-[11px]', key === 'attention' && counts.attention > 0 ? 'text-warn' : 'text-ink-3')}>
                                {counts[key]}
                            </span>
                        </button>
                    ))}
                </nav>
                <Select aria-label="Component" className="w-48" value={component ?? ''} onChange={(e) => go({ component: e.target.value || null })}>
                    <option value="">All components</option>
                    {components.map((c) => (
                        <option key={c.key} value={c.key}>
                            {c.name}
                        </option>
                    ))}
                </Select>
            </div>

            <Card className="overflow-hidden">
                {tickets.length === 0 ? (
                    <Empty>{view === 'attention' ? 'Nothing needs a person right now.' : 'No tickets here.'}</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[880px] text-[13px]">
                            <thead>
                                <tr className="border-line text-ink-3 border-b text-left text-[12px]">
                                    <th className="w-10 py-2.5 pl-5 font-normal" aria-label="Tier" />
                                    <th className="py-2.5 pr-4 font-normal">Ticket</th>
                                    <th className="py-2.5 pr-4 font-normal">Priority</th>
                                    <th className="py-2.5 pr-4 font-normal">Component</th>
                                    <th className="py-2.5 pr-4 font-normal">Assignee</th>
                                    <th className="py-2.5 pr-4 font-normal">Status</th>
                                    <th className="py-2.5 pr-5 text-right font-normal">Due</th>
                                </tr>
                            </thead>
                            <tbody className="divide-line divide-y">
                                {tickets.map((t) => {
                                    const due = until(t.due_at);
                                    const closed = t.status === 'resolved' || t.status === 'closed';
                                    return (
                                        <tr
                                            key={t.key}
                                            className="group hover:bg-raised cursor-pointer transition-colors duration-150"
                                            onClick={() => router.visit(`/tickets/${t.key}`)}
                                        >
                                            <td className="py-3 pl-5 align-top">
                                                <span className="inline-flex pt-1">
                                                    <TierMarker tier={t.tier} live={t.status === 'triaging' || t.status === 'new'} />
                                                </span>
                                            </td>
                                            <td className="max-w-[520px] py-3 pr-4">
                                                <Link href={`/tickets/${t.key}`} className="text-ink block" onClick={(e) => e.stopPropagation()}>
                                                    <span className="text-ink-3 tnum mr-2 text-[12px]">{t.key}</span>
                                                    {t.source === 'phone' && (
                                                        <Phone
                                                            className="text-ink-3 mr-1.5 inline size-3.5 -translate-y-px"
                                                            strokeWidth={1.5}
                                                            aria-label="Reported by phone"
                                                        />
                                                    )}
                                                    {t.title}
                                                </Link>
                                                <span className="text-ink-3 mt-0.5 flex items-center gap-2 text-[12px]">
                                                    {t.needs_human && <span className="text-warn">Needs a person</span>}
                                                    {t.duplicate_of && <span>Duplicate of {t.duplicate_of}</span>}
                                                    {!t.needs_human && !t.duplicate_of && t.summary && t.summary !== t.title && (
                                                        <span className="truncate">{t.summary}</span>
                                                    )}
                                                </span>
                                            </td>
                                            <td className="py-3 pr-4 align-top">
                                                <PriorityLabel priority={t.priority} />
                                            </td>
                                            <td className="text-ink-2 py-3 pr-4 align-top">{t.component_name ?? '—'}</td>
                                            <td className="py-3 pr-4 align-top">
                                                <PersonName person={t.assignee} />
                                            </td>
                                            <td className="py-3 pr-4 align-top">
                                                <StatusLabel status={t.status} />
                                            </td>
                                            <td
                                                className={cn(
                                                    'tnum py-3 pr-5 text-right align-top text-[12px]',
                                                    !closed && due.overdue ? 'text-bad' : 'text-ink-3',
                                                )}
                                            >
                                                {closed ? ago(t.created_at) : due.text}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </>
    );
}
