import { TierMarker } from '@/components/signals';
import { usd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { BookOpen, ClipboardCheck, Gauge, LayoutList, Menu, PenLine, Users, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

const NAV = [
    { href: '/', label: 'Report a problem', icon: PenLine, match: (u: string) => u === '/' },
    { href: '/board', label: 'Board', icon: LayoutList, match: (u: string) => u.startsWith('/board') || u.startsWith('/tickets') },
    { href: '/team', label: 'Team', icon: Users, match: (u: string) => u.startsWith('/team') },
];

const INSIGHT = [
    { href: '/metrics', label: 'Metrics', icon: Gauge, match: (u: string) => u.startsWith('/metrics') },
    { href: '/evaluation', label: 'Evaluation', icon: ClipboardCheck, match: (u: string) => u.startsWith('/evaluation') },
    { href: '/how-it-works', label: 'How it works', icon: BookOpen, match: (u: string) => u.startsWith('/how-it-works') },
];

function NavLink({ item, url, onNavigate }: { item: (typeof NAV)[number]; url: string; onNavigate?: () => void }) {
    const active = item.match(url.split('?')[0]);
    const Icon = item.icon;
    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            className={cn(
                'flex h-8 items-center gap-2.5 rounded-[var(--radius-control)] px-2.5 text-[14px] transition-colors duration-150',
                active ? 'bg-card text-ink shadow-[0_1px_2px_rgba(0,0,0,0.05)] ring-1 ring-line' : 'text-ink-2 hover:bg-raised hover:text-ink',
            )}
        >
            <Icon className={cn('size-4 shrink-0', active ? 'text-ink' : 'text-ink-3')} strokeWidth={1.5} />
            {item.label}
        </Link>
    );
}

function Persona() {
    const { persona, team, unread } = usePage<SharedData>().props;
    return (
        <div className="space-y-2">
            <label htmlFor="persona" className="flex items-center justify-between text-[12px] text-ink-3">
                Acting as
                {persona && unread > 0 && (
                    <Link href="/board?view=mine" className="font-mono text-[11px] text-accent hover:underline">
                        {unread} new
                    </Link>
                )}
            </label>
            <select
                id="persona"
                value={persona?.id ?? ''}
                onChange={(e) => router.post('/persona', { engineer_id: e.target.value || null }, { preserveScroll: true })}
                className="h-9 w-full appearance-none rounded-[var(--radius-control)] border border-line-strong bg-card bg-[url(&quot;data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%23737373' stroke-width='1.5'%3E%3Cpath d='m3 4.5 3 3 3-3'/%3E%3C/svg%3E&quot;)] bg-[position:right_10px_center] bg-no-repeat px-3 pr-8 text-[13px] text-ink focus:border-accent focus:outline-none"
            >
                <option value="">A visitor reporting problems</option>
                {team
                    .filter((p) => !p.on_leave)
                    .map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name}, {p.title.toLowerCase()}
                        </option>
                    ))}
            </select>
        </div>
    );
}

function AiStatus() {
    const { ai } = usePage<SharedData>().props;
    const on = ai.off_reason === null;
    return (
        <div className="flex items-start gap-2 text-[12px] leading-4 text-ink-3" title={ai.off_reason ?? undefined}>
            <span className={cn('mt-1 size-1.5 shrink-0 rounded-full', on ? 'bg-good' : 'bg-warn')} aria-hidden />
            <span>
                {on ? (
                    <>
                        Claude is on. <span className="font-mono tnum">{usd(ai.spent_today, { precise: true })}</span> of {usd(ai.daily_limit)} spent today
                    </>
                ) : (
                    <>Claude is off, so the rules are sorting tickets</>
                )}
            </span>
        </div>
    );
}

function Sidebar({ url, onNavigate }: { url: string; onNavigate?: () => void }) {
    const { org } = usePage<SharedData>().props;
    return (
        <div className="flex h-full flex-col gap-6 px-4 py-5">
            <Link href="/" onClick={onNavigate} className="flex items-center gap-2.5 px-2.5">
                <TierMarker tier={3} size="lg" />
                <span className="text-[17px] leading-none font-semibold tracking-[-0.01em]">Sift</span>
                <span className="ml-auto font-mono text-[11px] text-ink-3">{org}</span>
            </Link>

            <nav className="space-y-0.5" aria-label="Main">
                {NAV.map((item) => (
                    <NavLink key={item.href} item={item} url={url} onNavigate={onNavigate} />
                ))}
            </nav>

            <nav aria-labelledby="insight-label">
                <p id="insight-label" className="mb-2 px-2.5 text-[12px] text-ink-3">
                    Under the hood
                </p>
                <div className="space-y-0.5">
                    {INSIGHT.map((item) => (
                        <NavLink key={item.href} item={item} url={url} onNavigate={onNavigate} />
                    ))}
                </div>
            </nav>

            <div className="mt-auto space-y-4 border-t border-line pt-5">
                <Persona />
                <AiStatus />
                <p className="text-[12px] leading-4 text-ink-3">
                    {org} is a made-up company. The demo data resets every night.
                </p>
            </div>
        </div>
    );
}

function Flash() {
    const { flash } = usePage<SharedData>().props;
    const [shown, setShown] = useState<string | null>(flash);
    useEffect(() => {
        setShown(flash);
        if (!flash) return;
        const t = setTimeout(() => setShown(null), 4200);
        return () => clearTimeout(t);
    }, [flash]);
    if (!shown) return null;
    return (
        <div role="status" className="enter fixed right-6 bottom-6 z-50 max-w-sm rounded-[var(--radius-card)] bg-ink px-4 py-3 text-[13px] text-white shadow-[0_8px_24px_rgba(0,0,0,0.16)]">
            {shown}
        </div>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { url } = usePage();
    const [open, setOpen] = useState(false);

    return (
        <div className="min-h-screen lg:grid lg:grid-cols-[256px_1fr]">
            <aside className="sticky top-0 hidden h-screen border-r border-line bg-page lg:block">
                <Sidebar url={url} />
            </aside>

            <div className="flex h-14 items-center justify-between border-b border-line bg-page px-4 lg:hidden">
                <Link href="/" className="flex items-center gap-2">
                    <TierMarker tier={3} size="lg" />
                    <span className="text-[16px] font-semibold">Sift</span>
                </Link>
                <button onClick={() => setOpen(!open)} className="rounded-[var(--radius-control)] p-2 text-ink-2 hover:bg-raised" aria-label={open ? 'Close menu' : 'Open menu'}>
                    {open ? <X className="size-5" strokeWidth={1.5} /> : <Menu className="size-5" strokeWidth={1.5} />}
                </button>
            </div>
            {open && (
                <div className="border-b border-line bg-page lg:hidden">
                    <Sidebar url={url} onNavigate={() => setOpen(false)} />
                </div>
            )}

            <main className="min-w-0 px-4 py-6 sm:px-8 sm:py-8">
                <div className="mx-auto max-w-[1360px]">{children}</div>
            </main>
            <Flash />
        </div>
    );
}
