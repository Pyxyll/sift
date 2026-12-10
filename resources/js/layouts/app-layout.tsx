import { TierMarker } from '@/components/signals';
import { usd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Archive, BookOpen, BookText, ClipboardCheck, FileCode2, Gauge, LayoutList, Menu, PenLine, Phone, Users, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

const NAV = [
    { href: '/', label: 'Report a problem', icon: PenLine, match: (u: string) => u === '/' },
    { href: '/board', label: 'Board', icon: LayoutList, match: (u: string) => u.startsWith('/board') || u.startsWith('/tickets') },
    { href: '/calls', label: 'Phone calls', icon: Phone, match: (u: string) => u.startsWith('/calls') },
    { href: '/team', label: 'Team', icon: Users, match: (u: string) => u.startsWith('/team') },
];

const LARKSPUR = [
    { href: '/records', label: 'Records', icon: Archive, match: (u: string) => u.startsWith('/records') },
    { href: '/docs', label: 'Docs', icon: BookText, match: (u: string) => u.startsWith('/docs') },
    { href: '/code', label: 'Code', icon: FileCode2, match: (u: string) => u.startsWith('/code') },
];

const INSIGHT = [
    { href: '/metrics', label: 'Metrics', icon: Gauge, match: (u: string) => u.startsWith('/metrics') },
    { href: '/evaluation', label: 'Evaluation', icon: ClipboardCheck, match: (u: string) => u.startsWith('/evaluation') },
    { href: '/how-it-works', label: 'How it works', icon: BookOpen, match: (u: string) => u.startsWith('/how-it-works') },
];

function NavLink({ item, url, onNavigate }: { item: (typeof NAV)[number]; url: string; onNavigate?: () => void }) {
    const { org } = usePage<SharedData>().props;
    const active = item.match(url.split('?')[0]);
    const Icon = item.icon;
    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            className={cn(
                'flex h-8 items-center gap-2.5 rounded-[var(--radius-control)] px-2.5 text-[14px] transition-colors duration-150',
                active ? 'bg-card text-ink ring-line shadow-[0_1px_2px_rgba(0,0,0,0.05)] ring-1' : 'text-ink-2 hover:bg-raised hover:text-ink',
            )}
        >
            <Icon className={cn('size-4 shrink-0', active ? 'text-ink' : 'text-ink-3')} strokeWidth={1.5} />
            {item.label.replace('{org}', org)}
        </Link>
    );
}

function Persona() {
    const { persona, team, unread } = usePage<SharedData>().props;
    return (
        <div className="space-y-2">
            <label htmlFor="persona" className="text-ink-3 flex items-center justify-between text-[12px]">
                Acting as
                {persona && unread > 0 && (
                    <Link href="/board?view=mine" className="text-accent tnum text-[11px] hover:underline">
                        {unread} new
                    </Link>
                )}
            </label>
            <select
                id="persona"
                value={persona?.id ?? ''}
                onChange={(e) => router.post('/persona', { engineer_id: e.target.value || null }, { preserveScroll: true })}
                className="select-chevron border-line-strong bg-card text-ink focus:border-accent h-9 w-full appearance-none rounded-[var(--radius-control)] border px-3 pr-8 text-[13px] focus:outline-none"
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
        <div className="text-ink-3 flex items-start gap-2 text-[12px] leading-4" title={ai.off_reason ?? undefined}>
            <span className={cn('mt-1 size-1.5 shrink-0 rounded-full', on ? 'bg-good' : 'bg-warn')} aria-hidden />
            <span>
                {on ? (
                    <>
                        Claude is on. <span className="tnum">{usd(ai.spent_today, { precise: true })}</span> of {usd(ai.daily_limit)} spent today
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
                <span className="text-ink-3 tnum ml-auto text-[11px]">{org}</span>
            </Link>

            <nav className="space-y-0.5" aria-label="Main">
                {NAV.map((item) => (
                    <NavLink key={item.href} item={item} url={url} onNavigate={onNavigate} />
                ))}
            </nav>

            <nav aria-labelledby="larkspur-label">
                <p id="larkspur-label" className="text-ink-3 mb-2 px-2.5 text-[12px]">
                    {org}, the made-up company
                </p>
                <div className="space-y-0.5">
                    {LARKSPUR.map((item) => (
                        <NavLink key={item.href} item={item} url={url} onNavigate={onNavigate} />
                    ))}
                </div>
            </nav>

            <nav aria-labelledby="insight-label">
                <p id="insight-label" className="text-ink-3 mb-2 px-2.5 text-[12px]">
                    Under the hood
                </p>
                <div className="space-y-0.5">
                    {INSIGHT.map((item) => (
                        <NavLink key={item.href} item={item} url={url} onNavigate={onNavigate} />
                    ))}
                </div>
            </nav>

            <div className="border-line mt-auto space-y-4 border-t pt-5">
                <Persona />
                <AiStatus />
                <p className="text-ink-3 text-[12px] leading-4">
                    {org} is a made-up company. The demo data resets every night.{' '}
                    <a
                        href="https://github.com/Pyxyll/sift"
                        target="_blank"
                        rel="noopener"
                        className="text-ink-2 hover:text-ink underline underline-offset-2"
                    >
                        Source on GitHub
                    </a>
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
        <div
            role="status"
            className="enter bg-ink fixed right-6 bottom-6 z-50 max-w-sm rounded-[var(--radius-card)] px-4 py-3 text-[13px] text-white shadow-[0_8px_24px_rgba(0,0,0,0.16)]"
        >
            {shown}
        </div>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { url } = usePage();
    const [open, setOpen] = useState(false);

    return (
        <div className="min-h-screen lg:grid lg:grid-cols-[256px_1fr]">
            <aside className="border-line bg-page sticky top-0 hidden h-screen border-r lg:block">
                <Sidebar url={url} />
            </aside>

            <div className="border-line bg-page flex h-14 items-center justify-between border-b px-4 lg:hidden">
                <Link href="/" className="flex items-center gap-2">
                    <TierMarker tier={3} size="lg" />
                    <span className="text-[16px] font-semibold">Sift</span>
                </Link>
                <button
                    onClick={() => setOpen(!open)}
                    className="text-ink-2 hover:bg-raised rounded-[var(--radius-control)] p-2"
                    aria-label={open ? 'Close menu' : 'Open menu'}
                >
                    {open ? <X className="size-5" strokeWidth={1.5} /> : <Menu className="size-5" strokeWidth={1.5} />}
                </button>
            </div>
            {open && (
                <div className="border-line bg-page border-b lg:hidden">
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
