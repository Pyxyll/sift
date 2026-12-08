import { Card, CardHeader, Empty, Input, PageHeader } from '@/components/ui';
import { ago } from '@/lib/format';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

export interface DocRow {
    slug: string;
    section: 'engineering' | 'help';
    section_name: string;
    component: string | null;
    component_name: string | null;
    title: string;
    summary: string;
    updated_at: string;
}

interface Section {
    key: 'engineering' | 'help';
    name: string;
    docs: DocRow[];
}

const ABOUT = {
    engineering: 'How each service works, error codes, flags and processes',
    help: 'What studios and members are told',
};

export default function Docs({ sections }: { sections: Section[] }) {
    const { org } = usePage<SharedData>().props;
    const [filter, setFilter] = useState('');
    const words = filter.toLowerCase().split(/\s+/).filter(Boolean);
    const matches = (d: DocRow) => words.every((w) => `${d.title} ${d.summary} ${d.component_name ?? ''}`.toLowerCase().includes(w));

    return (
        <>
            <Head title={`${org}'s docs`} />
            <PageHeader
                title={`${org}'s docs`}
                description={`The engineering wiki ${org}'s team keeps, and the help centre its customers read. Sonnet searches and reads them when it investigates a ticket. Haiku sorts without them: in testing, the pages made its sorting worse. Written for this demo, like the rest of ${org}, and like any wiki some pages are out of date.`}
            >
                <Input value={filter} onChange={(e) => setFilter(e.target.value)} placeholder="Filter" aria-label="Filter docs" className="w-56" />
            </PageHeader>

            <div className="grid gap-6 xl:grid-cols-2">
                {sections.map((section) => {
                    const shown = section.docs.filter(matches);
                    return (
                        <Card key={section.key} className="enter self-start">
                            <CardHeader title={section.name} meta={ABOUT[section.key]}>
                                <span className="text-ink-3 tnum font-mono text-[12px]">{shown.length}</span>
                            </CardHeader>
                            {shown.length === 0 ? (
                                <Empty>No pages match.</Empty>
                            ) : (
                                <ul className="divide-line divide-y">
                                    {shown.map((d) => (
                                        <li key={d.slug}>
                                            <Link
                                                href={`/docs/${d.slug}`}
                                                className="hover:bg-raised grid gap-x-4 gap-y-0.5 px-5 py-3 transition-colors duration-150 sm:grid-cols-[1fr_auto]"
                                            >
                                                <span className="text-ink text-[13px] leading-5">{d.title}</span>
                                                <span className="text-ink-3 text-[12px] leading-5 sm:text-right">
                                                    {d.component_name && <span className="mr-3">{d.component_name}</span>}
                                                    <span className="tnum">updated {ago(d.updated_at)}</span>
                                                </span>
                                                <span className="text-ink-2 text-[13px] leading-5 sm:col-span-2">{d.summary}</span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    );
                })}
            </div>
        </>
    );
}
