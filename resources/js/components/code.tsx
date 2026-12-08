import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

export interface CodeLine {
    n: number;
    text: string;
}

export interface BlameRun {
    start: number;
    end: number;
    ref: string | null;
    sha: string;
    author: string;
    date: string;
    summary: string;
}

/** Numbered lines of code, with optional highlighted lines and a blame gutter. */
export function CodeLines({
    lines,
    highlight,
    blame,
    className,
}: {
    lines: CodeLine[];
    highlight?: [number, number] | null;
    blame?: BlameRun[];
    className?: string;
}) {
    const runStart = new Map((blame ?? []).map((r) => [r.start, r]));
    const lit = (n: number) => !!highlight && n >= highlight[0] && n <= highlight[1];

    return (
        <div className={cn('overflow-x-auto', className)}>
            <table className="font-code w-full border-collapse text-[12px] leading-5">
                <tbody>
                    {lines.map((line) => {
                        const run = runStart.get(line.n);
                        return (
                            <tr
                                key={line.n}
                                id={`L${line.n}`}
                                className={cn(lit(line.n) && 'bg-accent-soft', run && line.n > 1 && 'border-line border-t')}
                            >
                                {blame && (
                                    <td className="text-ink-3 w-[1%] py-0 pr-4 pl-4 align-top whitespace-nowrap select-none">
                                        {run &&
                                            (run.ref ? (
                                                <Link
                                                    href={`/code/changes/${run.ref}`}
                                                    className="hover:text-accent"
                                                    title={`${run.author}, ${run.date}: ${run.summary}`}
                                                >
                                                    {run.ref}
                                                </Link>
                                            ) : (
                                                run.sha
                                            ))}
                                    </td>
                                )}
                                <td
                                    className={cn(
                                        'w-[1%] py-0 pr-3 pl-4 text-right align-top whitespace-nowrap select-none',
                                        lit(line.n) ? 'text-accent-ink' : 'text-ink-3/70',
                                    )}
                                >
                                    {line.n}
                                </td>
                                <td className={cn('py-0 pr-4 whitespace-pre', lit(line.n) ? 'text-ink' : 'text-ink-2')}>{line.text || ' '}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

export function codeHref(path: string, highlight?: [number, number] | null) {
    const lines = highlight ? (highlight[0] === highlight[1] ? `${highlight[0]}` : `${highlight[0]}-${highlight[1]}`) : null;
    return `/code/${path}${lines ? `?lines=${lines}#L${Math.max(1, highlight![0] - 6)}` : ''}`;
}
