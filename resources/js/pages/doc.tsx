import { Card, CardHeader, Mono } from '@/components/ui';
import { ago } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { MouseEvent } from 'react';
import type { DocRow } from './docs';

/** Links between pages are relative slugs; follow them without a full page load. */
function followInternalLinks(e: MouseEvent<HTMLDivElement>) {
    const a = (e.target as HTMLElement).closest('a');
    const href = a?.getAttribute('href');
    if (!a || !href || /^[a-z]+:|^\/|^#/.test(href) || e.metaKey || e.ctrlKey) return;
    e.preventDefault();
    router.visit(`/docs/${href}`);
}

export default function Doc({ doc, related }: { doc: DocRow & { html: string }; related: DocRow[] }) {
    return (
        <>
            <Head title={doc.title} />
            <Link href="/docs" className="text-ink-3 hover:text-ink mb-4 inline-flex items-center gap-1.5 text-[13px]">
                <ArrowLeft className="size-3.5" strokeWidth={1.5} />
                Docs
            </Link>

            <header className="max-w-3xl pb-6">
                <p className="text-ink-3 flex flex-wrap gap-x-3 text-[12px]">
                    <span>{doc.section_name}</span>
                    {doc.component_name && <span>{doc.component_name}</span>}
                    <span className="tnum">Updated {ago(doc.updated_at)}</span>
                </p>
                <h1 className="mt-1 text-[24px] leading-[30px] font-medium tracking-[-0.01em] text-balance">{doc.title}</h1>
                <p className="text-ink-2 mt-2 text-[14px] leading-[22px]">{doc.summary}</p>
            </header>

            <div className="grid gap-6 xl:grid-cols-[minmax(0,760px)_300px]">
                <Card className="enter px-5 py-5 sm:px-7 sm:py-6">
                    {/* Seeded content, rendered server-side with raw HTML stripped. */}
                    <div className="doc-body" onClick={followInternalLinks} dangerouslySetInnerHTML={{ __html: doc.html }} />
                </Card>

                <aside className="space-y-6 xl:sticky xl:top-8 xl:self-start">
                    <Card>
                        <CardHeader title="Who reads this" />
                        <p className="text-ink-2 px-5 py-4 text-[13px] leading-5">
                            Sonnet can find this page with <Mono className="text-ink">search_docs</Mono> and open it with{' '}
                            <Mono className="text-ink">read_doc</Mono>. Haiku is given its title and summary when a ticket shares enough of its words.
                            A citation of <Mono className="text-ink">{doc.slug}</Mono> on a ticket links here.
                        </p>
                    </Card>
                    {related.length > 0 && (
                        <Card>
                            <CardHeader
                                title={doc.component_name ? `More on ${doc.component_name}` : `More in the ${doc.section_name.toLowerCase()}`}
                            />
                            <ul className="py-1">
                                {related.map((d) => (
                                    <li key={d.slug}>
                                        <Link href={`/docs/${d.slug}`} className="hover:bg-raised block px-5 py-2 transition-colors duration-150">
                                            <span className="text-ink block text-[13px] leading-5">{d.title}</span>
                                            <span className="text-ink-3 block text-[12px] leading-4">{d.section_name}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </aside>
            </div>
        </>
    );
}
