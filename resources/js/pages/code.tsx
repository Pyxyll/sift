import { Card, CardHeader, PageHeader } from '@/components/ui';
import { ago } from '@/lib/format';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { FileCode2 } from 'lucide-react';

interface Commit {
    ref: string | null;
    sha: string;
    author: string;
    date: string;
    subject: string;
    in_change_log: boolean;
}

export default function Code({ tree, history }: { tree: { dir: string; files: string[] }[]; history: Commit[] }) {
    const { org } = usePage<SharedData>().props;
    return (
        <>
            <Head title={`${org}'s code`} />
            <PageHeader
                title={`${org}'s code`}
                description={`${org}'s services and apps, in TypeScript. The code doesn't run: it's here so Sift's investigator has real lines to search, read, blame and diff. Like the rest of ${org}, it was written for this demo, and some of its commits contain the bugs behind the example tickets.`}
            />

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <Card className="enter self-start">
                    <CardHeader title="Files" meta={`${tree.reduce((n, d) => n + d.files.length, 0)} files`} />
                    <div className="divide-line divide-y">
                        {tree.map((group) => (
                            <div key={group.dir} className="px-5 py-3">
                                <p className="text-ink-3 mb-1 font-mono text-[12px]">{group.dir}</p>
                                <ul>
                                    {group.files.map((path) => (
                                        <li key={path}>
                                            <Link
                                                href={`/code/${path}`}
                                                className="text-ink-2 hover:text-ink flex items-center gap-2 py-0.5 font-mono text-[12px] leading-5"
                                            >
                                                <FileCode2 className="text-ink-3 size-3.5 shrink-0" strokeWidth={1.5} />
                                                {path.slice(group.dir.length + 1)}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                </Card>

                <Card className="enter self-start [animation-delay:60ms]">
                    <CardHeader title="History" meta={`${history.length} commits, newest first`} />
                    <ul className="divide-line divide-y">
                        {history.map((c) => (
                            <li key={c.sha}>
                                <Link
                                    href={c.ref ? `/code/changes/${c.ref}` : '#'}
                                    className="hover:bg-raised grid grid-cols-[88px_1fr] gap-x-3 px-5 py-2.5 transition-colors duration-150"
                                >
                                    <span className="text-ink font-mono text-[12px] leading-5">{c.ref ?? c.sha}</span>
                                    <span className="min-w-0">
                                        <span className="text-ink block text-[13px] leading-5">{c.subject.replace(/^CHG-\d{4} /, '')}</span>
                                        <span className="text-ink-3 block text-[12px] leading-4">
                                            {c.author}, {ago(c.date)}
                                            {!c.in_change_log && ', before the recent change log'}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </>
    );
}
