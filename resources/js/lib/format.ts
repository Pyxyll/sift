export function usd(value: number | null | undefined, opts: { precise?: boolean } = {}): string {
    if (value === null || value === undefined) return '—';
    if (value === 0) return '$0';
    if (opts.precise || value < 0.01) return `$${value.toFixed(4)}`;
    return `$${value.toFixed(2)}`;
}

export function perThousand(value: number | null | undefined): string {
    if (value === null || value === undefined) return '—';
    const v = value * 1000;
    return v < 10 ? `$${v.toFixed(2)}` : `$${Math.round(v).toLocaleString('en-IE')}`;
}

export function ms(value: number | null | undefined): string {
    if (value === null || value === undefined) return '—';
    if (value < 1000) return `${value} ms`;
    return `${(value / 1000).toFixed(value < 10000 ? 1 : 0)} s`;
}

export function num(value: number | null | undefined): string {
    if (value === null || value === undefined) return '—';
    return value.toLocaleString('en-IE');
}

export function pct(value: number | null | undefined, digits = 0): string {
    if (value === null || value === undefined) return '—';
    return `${(value * 100).toFixed(digits)}%`;
}

export function ago(iso: string | null | undefined, now = Date.now()): string {
    if (!iso) return '—';
    const s = Math.round((now - new Date(iso).getTime()) / 1000);
    if (s < 45) return 'just now';
    const m = Math.round(s / 60);
    if (m < 60) return `${m} min ago`;
    const h = Math.round(m / 60);
    if (h < 24) return `${h} h ago`;
    const d = Math.round(h / 24);
    return `${d} d ago`;
}

export function until(iso: string | null | undefined, now = Date.now()): { text: string; overdue: boolean } {
    if (!iso) return { text: '—', overdue: false };
    const diff = Math.round((new Date(iso).getTime() - now) / 60000);
    const overdue = diff < 0;
    const m = Math.abs(diff);
    const text = m < 60 ? `${m} min` : m < 60 * 48 ? `${Math.round(m / 60)} h` : `${Math.round(m / 1440)} d`;
    return { text: overdue ? `${text} overdue` : `in ${text}`, overdue };
}

export function clock(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('en-IE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

export function time(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleTimeString('en-IE', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

export function humanize(value: string | null | undefined): string {
    if (!value) return '—';
    const s = value.replace(/_/g, ' ');
    return s.charAt(0).toUpperCase() + s.slice(1);
}

export function modelName(id: string | null | undefined): string {
    if (!id) return '';
    const m = id.match(/claude-(haiku|sonnet|opus|fable)-(\d+)(?:-(\d+))?/);
    if (!m) return id;
    return `${m[1].charAt(0).toUpperCase()}${m[1].slice(1)} ${m[2]}${m[3] ? `.${m[3]}` : ''}`;
}

/**
 * 95% Wilson interval for a proportion: with this many tickets, the true
 * rate is likely somewhere in this range. Behaves well on small samples.
 */
export function wilson(p: number, n: number): [number, number] {
    if (n <= 0) return [0, 1];
    const z = 1.96;
    const denom = 1 + (z * z) / n;
    const centre = (p + (z * z) / (2 * n)) / denom;
    const half = (z * Math.sqrt((p * (1 - p)) / n + (z * z) / (4 * n * n))) / denom;
    return [Math.max(0, centre - half), Math.min(1, centre + half)];
}

export function range(p: number, n: number): string {
    const [lo, hi] = wilson(p, n);
    return `${Math.round(lo * 100)}–${Math.round(hi * 100)}`;
}
