import { Avatar } from '@/components/signals';
import { Button, Card, PageHeader } from '@/components/ui';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';

interface Engineer {
    id: number;
    name: string;
    handle: string;
    title: string;
    color: string;
    on_leave: boolean;
    capacity_points: number;
    skills: string[];
    expertise: { key: string; name: string; level: number }[];
    open_points: number;
    open_tickets: number;
}

const LEVEL = ['', 'Knows it', 'Works on it', 'Leads it'];

export default function Team({ engineers }: { engineers: Engineer[] }) {
    const { persona } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Team" />
            <PageHeader
                title="Team"
                description="What the assigner works from: the areas each person works on, and how much is on their plate. It never sees performance. Put someone on leave and new tickets skip them."
            />
            <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                {engineers.map((e) => {
                    const load = e.capacity_points ? Math.min(e.open_points / e.capacity_points, 1) : 0;
                    return (
                        <Card key={e.id} className={cn('p-5', e.on_leave && 'bg-raised')}>
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <Avatar person={e} size={36} />
                                    <div>
                                        <p className="text-ink text-[14px] font-medium">{e.name}</p>
                                        <p className="text-ink-3 text-[13px]">
                                            {e.title}
                                            {e.skills.includes('security') && ', covers security'}
                                        </p>
                                    </div>
                                </div>
                                {persona && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => router.post(`/team/${e.id}/leave`, {}, { preserveScroll: true })}
                                    >
                                        {e.on_leave ? 'Back from leave' : 'Put on leave'}
                                    </Button>
                                )}
                            </div>

                            <div className="mt-5">
                                <div className="mb-1.5 flex items-baseline justify-between text-[12px]">
                                    <span className="text-ink-3">
                                        {e.on_leave ? 'On leave' : `${e.open_tickets} open ${e.open_tickets === 1 ? 'ticket' : 'tickets'}`}
                                    </span>
                                    <span className="text-ink-2 tnum font-mono">
                                        {e.open_points} of {e.capacity_points} points
                                    </span>
                                </div>
                                <div className="bg-raised h-1.5 overflow-hidden rounded-full">
                                    <div
                                        className={cn('h-full rounded-full', load >= 0.85 ? 'bg-warn' : 'bg-ink-3')}
                                        style={{ width: `${load * 100}%` }}
                                    />
                                </div>
                            </div>

                            <ul className="mt-5 space-y-1.5">
                                {e.expertise.map((x) => (
                                    <li key={x.key} className="flex items-center justify-between text-[13px]">
                                        <span className="text-ink">{x.name}</span>
                                        <span className="text-ink-3 flex items-center gap-2 text-[12px]">
                                            {LEVEL[x.level]}
                                            <span className="flex gap-[2px]" aria-hidden>
                                                {[1, 2, 3].map((n) => (
                                                    <span
                                                        key={n}
                                                        className={cn('h-2 w-1 rounded-[1px]', n <= x.level ? 'bg-ink-2' : 'bg-line-strong')}
                                                    />
                                                ))}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    );
                })}
            </div>
        </>
    );
}
