import { CodeLines, type BlameRun, type CodeLine } from '@/components/code';
import { Card, CardHeader } from '@/components/ui';
import { ago } from '@/lib/format';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect } from 'react';

interface Commit {
    ref: string | null;
    sha: string;
    author: string;
    date: string;
    subject: string;
    in_change_log: boolean;
}

export default function CodeFile({
    path,
    lines,
    blame,
    history,
    highlight,
}: {
    path: string;
    lines: CodeLine[];
    blame: BlameRun[];
    history: Commit[];
    highlight: [number, number] | null;
}) {
    const { org } = usePage<SharedData>().props;
    useEffect(() => {
        if (highlight) document.getElementById(`L${highlight[0]}`)?.scrollIntoView({ block: 'center' });
    }, [highlight]);

    return (
        <>
            <Head title={path.split('/').pop()!} />
            <Link href="/code" className="text-ink-3 hover:text-ink mb-4 inline-flex items-center gap-1.5 text-[13px]">
                <ArrowLeft className="size-3.5" strokeWidth={1.5} />
                {org}'s code
            </Link>
            <header className="pb-6">
                <h1 className="font-mono text-[18px] leading-7 font-medium break-all">{path}</h1>
                <p className="text-ink-3 mt-1 text-[13px]">{lines.length} lines. The left column shows which change last touched each line.</p>
            </header>

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_300px]">
                <Card className="enter min-w-0 py-3">
                    <CodeLines lines={lines} blame={blame} highlight={highlight} />
                </Card>
                <aside className="xl:sticky xl:top-8 xl:self-start">
                    <Card>
                        <CardHeader title="History of this file" />
                        <ul className="py-1">
                            {history.map((c) => (
                                <li key={c.sha}>
                                    <Link
                                        href={c.ref ? `/code/changes/${c.ref}` : '#'}
                                        className="hover:bg-raised block px-5 py-2 transition-colors duration-150"
                                    >
                                        <span className="text-ink font-mono text-[12px]">{c.ref ?? c.sha}</span>
                                        <span className="text-ink-2 block text-[13px] leading-5">{c.subject.replace(/^CHG-\d{4} /, '')}</span>
                                        <span className="text-ink-3 block text-[12px] leading-4">
                                            {c.author}, {ago(c.date)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </aside>
            </div>
        </>
    );
}
