import { Card, CardHeader } from '@/components/ui';
import { ago } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface DiffLine {
    type: 'add' | 'del' | 'ctx';
    text: string;
    old: number | null;
    new: number | null;
}

interface Change {
    ref: string;
    sha: string;
    author: string;
    date: string;
    message: string;
    files: { path: string; status: 'modified' | 'added' | 'deleted'; hunks: { header: string; lines: DiffLine[] }[] }[];
}

const ROW = { add: 'bg-good-soft', del: 'bg-bad-soft', ctx: '' };
const SIGN = { add: '+', del: '-', ctx: ' ' };

export default function CodeChange({ change, logged }: { change: Change; logged: { summary: string; details: string; kind: string } | null }) {
    const [subject, ...rest] = change.message.split('\n');
    const added = change.files.flatMap((f) => f.hunks.flatMap((h) => h.lines)).filter((l) => l.type === 'add').length;
    const removed = change.files.flatMap((f) => f.hunks.flatMap((h) => h.lines)).filter((l) => l.type === 'del').length;

    return (
        <>
            <Head title={`${change.ref} ${subject}`} />
            <Link href="/code" className="text-ink-3 hover:text-ink mb-4 inline-flex items-center gap-1.5 text-[13px]">
                <ArrowLeft className="size-3.5" strokeWidth={1.5} />
                Code
            </Link>
            <header className="max-w-3xl pb-6">
                <p className="text-ink-3 flex flex-wrap gap-x-3 text-[12px]">
                    <span className="font-mono">{change.ref}</span>
                    <span className="font-mono">{change.sha}</span>
                    <span>
                        {change.author}, {ago(change.date)}
                    </span>
                    <span className="tnum">
                        <span className="text-good">+{added}</span> <span className="text-bad">-{removed}</span>
                    </span>
                </p>
                <h1 className="mt-1 text-[24px] leading-[30px] font-medium tracking-[-0.01em] text-balance">{subject}</h1>
                {rest.join('\n').trim() && <p className="text-ink-2 mt-2 text-[14px] leading-[22px] whitespace-pre-line">{rest.join('\n').trim()}</p>}
                {logged ? (
                    <p className="text-ink-3 mt-3 text-[13px] leading-5">
                        In the change log as: <span className="text-ink-2">{logged.details}</span>{' '}
                        <Link href={`/records#${change.ref}`} className="text-accent hover:underline">
                            See the record
                        </Link>
                    </p>
                ) : (
                    <p className="text-ink-3 mt-3 text-[13px] leading-5">
                        Older than the two weeks the change log tool lists, so the investigator only reaches it through blame or the diff.
                    </p>
                )}
            </header>

            <div className="space-y-6">
                {change.files.map((file) => (
                    <Card key={file.path} className="enter min-w-0">
                        <CardHeader
                            title={
                                file.status === 'deleted' ? (
                                    <span className="font-mono text-[13px]">{file.path}</span>
                                ) : (
                                    <Link href={`/code/${file.path}`} className="hover:text-accent font-mono text-[13px]">
                                        {file.path}
                                    </Link>
                                )
                            }
                            meta={file.status === 'modified' ? undefined : file.status === 'added' ? 'New file' : 'Deleted'}
                        />
                        <div className="overflow-x-auto py-2">
                            <table className="w-full border-collapse font-mono text-[12px] leading-5">
                                <tbody>
                                    {file.hunks.map((hunk, h) => [
                                        <tr key={`h${h}`} className="text-ink-3">
                                            <td colSpan={4} className="px-4 py-1.5">
                                                {hunk.header}
                                            </td>
                                        </tr>,
                                        ...hunk.lines.map((line, i) => (
                                            <tr key={`${h}-${i}`} className={ROW[line.type]}>
                                                <td className="text-ink-3/70 w-[1%] pr-2 pl-4 text-right select-none">{line.old ?? ''}</td>
                                                <td className="text-ink-3/70 w-[1%] pr-3 text-right select-none">{line.new ?? ''}</td>
                                                <td
                                                    className={cn(
                                                        'w-[1%] pr-2 select-none',
                                                        line.type === 'add' ? 'text-good' : line.type === 'del' ? 'text-bad' : 'text-ink-3',
                                                    )}
                                                >
                                                    {SIGN[line.type]}
                                                </td>
                                                <td className={cn('pr-4 whitespace-pre', line.type === 'ctx' ? 'text-ink-2' : 'text-ink')}>
                                                    {line.text || ' '}
                                                </td>
                                            </tr>
                                        )),
                                    ])}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                ))}
            </div>
        </>
    );
}
