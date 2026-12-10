import { PersonName, PriorityLabel, StatusLabel } from '@/components/signals';
import { Card, CardHeader } from '@/components/ui';
import { humanize, pct } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Check, Phone, X } from 'lucide-react';
import { useRef, useState } from 'react';

export interface CallTurn {
    speaker: 'larkspur' | 'caller';
    text: string;
    start: number;
    end: number;
}

export interface CallData {
    slug: string;
    title: string;
    caller: { name: string | null; about: string | null };
    audio_url: string;
    duration_seconds: number | null;
    word_error_rate: number | null;
    turns: CallTurn[];
    roles: 'scribe' | 'first_speaker';
    roles_match: boolean | null;
    live: boolean;
    script: [CallTurn['speaker'], string][];
    models: { dialogue: string; transcribe: string } | null;
    expect: { category: string; component: string; priority: string };
    why: string | null;
    ticket: {
        key: string;
        title: string;
        status: string;
        tier: number;
        category: string | null;
        component: string | null;
        component_name: string | null;
        priority: 'P1' | 'P2' | 'P3' | 'P4' | null;
        assignee: { name: string; color: string } | null;
    } | null;
    match: { category: boolean; component: boolean; priority: boolean } | null;
}

export function seconds(s: number | null): string {
    if (s === null) return '';
    const m = Math.floor(s / 60);
    return `${m}:${String(Math.round(s % 60)).padStart(2, '0')}`;
}

function speakerName(call: CallData, speaker: CallTurn['speaker']) {
    return speaker === 'larkspur' ? 'Larkspur' : (call.caller.name ?? 'Caller');
}

/** The audio, and what Scribe heard turn by turn. The turn being spoken lights up; click a turn to jump to it. */
export function CallPlayer({ call }: { call: CallData }) {
    const audio = useRef<HTMLAudioElement>(null);
    const [now, setNow] = useState(-1);
    const [showScript, setShowScript] = useState(false);

    return (
        <div className="space-y-4">
            <audio
                ref={audio}
                src={call.audio_url}
                controls
                preload="none"
                className="w-full"
                onTimeUpdate={(e) => setNow(e.currentTarget.currentTime)}
                onEnded={() => setNow(-1)}
            />
            <ol className="space-y-2">
                {call.turns.map((t, i) => {
                    const speaking = now >= t.start && now < t.end + 0.25;
                    return (
                        <li key={i}>
                            <button
                                type="button"
                                onClick={() => {
                                    if (!audio.current) return;
                                    audio.current.currentTime = t.start;
                                    void audio.current.play();
                                }}
                                className={cn(
                                    'grid w-full grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-md px-2 py-1.5 text-left text-[13px] leading-5 transition-colors',
                                    speaking ? 'bg-accent-soft' : 'hover:bg-raised',
                                )}
                            >
                                <span className={cn('pt-px text-[12px]', t.speaker === 'larkspur' ? 'text-accent' : 'text-ink-2 font-medium')}>
                                    {speakerName(call, t.speaker)}
                                </span>
                                <span className="text-ink">{t.text}</span>
                            </button>
                        </li>
                    );
                })}
            </ol>
            <div className="text-ink-3 flex flex-wrap items-start justify-between gap-2 text-[12px] leading-5">
                <span className="max-w-xl">
                    {call.word_error_rate !== null && <>Scribe got {pct(1 - call.word_error_rate, 1)} of the script&apos;s words right. </>}
                    {call.roles === 'scribe'
                        ? 'Scribe labelled who was the support agent and who was the customer'
                        : 'Code split the speakers: whoever spoke first is Larkspur'}
                    {call.roles_match === true && ', and every turn went to the right person.'}
                    {call.roles_match === false && ', but some turns went to the wrong person.'}
                    {call.roles_match === null && '.'}
                </span>
                <button type="button" onClick={() => setShowScript((s) => !s)} className="text-accent hover:underline">
                    {showScript ? 'Hide the script' : 'Compare with the script'}
                </button>
            </div>
            {showScript && (
                <ol className="bg-sunken space-y-1.5 rounded-md px-3 py-2.5">
                    {call.script.map(([speaker, text], i) => (
                        <li key={i} className="grid grid-cols-[76px_minmax(0,1fr)] gap-3 text-[12px] leading-5">
                            <span className="text-ink-3">{speakerName(call, speaker)}</span>
                            <span className="text-ink-2">
                                {text.split(/(\[[^\]]+\])/g).map((part, j) =>
                                    part.startsWith('[') ? (
                                        <span key={j} className="text-ink-3 italic">
                                            {part}
                                        </span>
                                    ) : (
                                        part
                                    ),
                                )}
                            </span>
                        </li>
                    ))}
                </ol>
            )}
        </div>
    );
}

/** What triage decided, next to the answer the script was written to get. */
export function CallOutcome({ call }: { call: CallData }) {
    const t = call.ticket;
    if (!t) return null;
    const rows: { label: string; want: string; got: string | null; ok: boolean | undefined }[] = [
        { label: 'Category', want: humanize(call.expect.category), got: t.category ? humanize(t.category) : null, ok: call.match?.category },
        { label: 'Part', want: humanize(call.expect.component), got: t.component_name, ok: call.match?.component },
        { label: 'Priority', want: call.expect.priority, got: t.priority, ok: call.match?.priority },
    ];
    return (
        <div className="space-y-3 text-[13px]">
            <Link href={`/tickets/${t.key}`} className="text-ink group block">
                <span className="text-ink-3 tnum mr-2 text-[12px]">{t.key}</span>
                <span className="group-hover:underline">{t.title}</span>
            </Link>
            <div className="text-ink-2 flex flex-wrap items-center gap-x-4 gap-y-1.5">
                <StatusLabel status={t.status} />
                <PriorityLabel priority={t.priority} />
                <PersonName person={t.assignee ? { ...t.assignee, id: 0, handle: '', title: '' } : null} />
            </div>
            <table className="w-full text-[12px]">
                <thead className="text-ink-3">
                    <tr>
                        <th className="py-1 pr-3 text-left font-normal" />
                        <th className="py-1 pr-3 text-left font-normal">Script&apos;s answer</th>
                        <th className="py-1 text-left font-normal">Triage</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r) => (
                        <tr key={r.label} className="border-line border-t">
                            <td className="text-ink-3 py-1.5 pr-3">{r.label}</td>
                            <td className="text-ink-2 py-1.5 pr-3">{r.want}</td>
                            <td className="py-1.5">
                                {r.got === null ? (
                                    <span className="text-ink-3">Waiting</span>
                                ) : (
                                    <span className={cn('inline-flex items-center gap-1', r.ok ? 'text-good' : 'text-bad')}>
                                        {r.ok ? <Check className="size-3.5" strokeWidth={2} /> : <X className="size-3.5" strokeWidth={2} />}
                                        {r.got}
                                    </span>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** On the ticket page: the call this ticket came from, and what was heard this time. */
export function PhoneCallCard({ call }: { call: CallData }) {
    return (
        <Card>
            <CardHeader
                title={
                    <span className="inline-flex items-center gap-2">
                        <Phone className="text-ink-3 size-4" strokeWidth={1.5} />
                        Reported by phone
                    </span>
                }
                meta={`${call.caller.name ?? 'Caller'}, ${seconds(call.duration_seconds)}`}
            />
            <div className="px-5 pb-5">
                <p className="text-ink-3 mb-4 text-[12px] leading-5">
                    A generated support call: ElevenLabs voiced the script,{' '}
                    {call.live ? 'Scribe transcribed the recording just now' : 'Scribe transcribed it when it was made'}, and code turned the
                    transcript into this ticket. The caller isn&apos;t real.{' '}
                    <Link href="/calls" className="text-accent hover:underline">
                        All calls
                    </Link>
                </p>
                <CallPlayer call={call} />
            </div>
        </Card>
    );
}
