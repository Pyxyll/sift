import { modelName } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Person, Priority } from '@/types';

const TIER_LABEL = ['Not triaged yet', 'Sorted by Haiku or the rules', 'Investigated by Sonnet', 'Reviewed by Opus'];

/** The signature: how far up the model tiers a ticket went. */
export function TierMarker({ tier, size = 'sm', live = false }: { tier: number; size?: 'sm' | 'lg'; live?: boolean }) {
    const heights = size === 'lg' ? [6, 10, 14] : [4, 7, 10];
    const width = size === 'lg' ? 4 : 3;
    return (
        <span className="inline-flex items-end gap-[2px]" role="img" aria-label={TIER_LABEL[tier] ?? ''} title={TIER_LABEL[tier] ?? ''}>
            {heights.map((h, i) => (
                <span
                    key={i}
                    className={cn(
                        'rounded-[1px] transition-colors duration-300',
                        i < tier ? 'bg-accent' : 'bg-line-strong',
                        live && i === tier && 'live bg-accent',
                    )}
                    style={{ height: h, width }}
                />
            ))}
        </span>
    );
}

const PRIORITY: Record<Priority, { label: string; dot: string; text: string }> = {
    P1: { label: 'Urgent', dot: 'bg-bad', text: 'text-bad' },
    P2: { label: 'High', dot: 'bg-warn', text: 'text-warn' },
    P3: { label: 'Normal', dot: 'bg-ink-3', text: 'text-ink-2' },
    P4: { label: 'Low', dot: 'bg-line-strong', text: 'text-ink-3' },
};

export function PriorityLabel({ priority, long = false }: { priority: Priority | null; long?: boolean }) {
    if (!priority) return <span className="text-ink-3">—</span>;
    const p = PRIORITY[priority];
    return (
        <span className={cn('inline-flex items-center gap-1.5 text-[13px]', p.text)}>
            <span aria-hidden className={cn('size-1.5 rounded-full', p.dot)} />
            <span className="font-mono text-[12px]">{priority}</span>
            {long && <span>{p.label}</span>}
        </span>
    );
}

export function ModelTag({ model, className }: { model: string | null; className?: string }) {
    if (!model) return null;
    return (
        <span
            className={cn(
                'border-line bg-raised text-ink-2 inline-flex h-5 items-center rounded-[5px] border px-1.5 font-mono text-[11px]',
                className,
            )}
        >
            {modelName(model)}
        </span>
    );
}

export function Avatar({ person, size = 20 }: { person: Pick<Person, 'name' | 'color'> | null; size?: number }) {
    if (!person) {
        return <span className="border-line-strong inline-block shrink-0 rounded-full border border-dashed" style={{ width: size, height: size }} />;
    }
    const initials = person.name
        .split(' ')
        .map((p) => p[0])
        .slice(0, 2)
        .join('');
    return (
        <span
            className="inline-flex shrink-0 items-center justify-center rounded-full font-medium text-white"
            style={{ width: size, height: size, backgroundColor: person.color, fontSize: Math.round(size * 0.42) }}
            aria-hidden
        >
            {initials}
        </span>
    );
}

export function PersonName({ person, fallback = 'Unassigned' }: { person: Person | null; fallback?: string }) {
    return (
        <span className="inline-flex min-w-0 items-center gap-2">
            <Avatar person={person} />
            <span className={cn('truncate', person ? 'text-ink' : 'text-ink-3')}>{person ? person.name : fallback}</span>
        </span>
    );
}

const STATUS: Record<string, string> = {
    new: 'New',
    triaging: 'Triaging',
    triaged: 'Triaged',
    in_progress: 'In progress',
    resolved: 'Resolved',
    closed: 'Closed',
};

export function StatusLabel({ status }: { status: string }) {
    const live = status === 'triaging' || status === 'new';
    return (
        <span className="text-ink-2 inline-flex items-center gap-1.5 text-[13px]">
            <span
                aria-hidden
                className={cn(
                    'size-1.5 rounded-full',
                    status === 'resolved' || status === 'closed' ? 'bg-good' : live ? 'live bg-accent' : 'bg-ink-3',
                )}
            />
            {STATUS[status] ?? status}
        </span>
    );
}
