import { CallOutcome, CallPlayer, seconds, type CallData } from '@/components/call';
import { Button, Card, CardHeader, Empty, PageHeader } from '@/components/ui';
import { pct } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, Loader2, Phone, PhoneOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    calls: CallData[];
    live_transcription: boolean;
}

export default function Calls({ calls, live_transcription }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const triaged = calls.filter((c) => c.match);
    const allRight = triaged.filter((c) => c.match && c.match.category && c.match.component && c.match.priority).length;
    const heard = calls.filter((c) => c.word_error_rate !== null);
    const accuracy = heard.length ? 1 - heard.reduce((sum, c) => sum + (c.word_error_rate ?? 0), 0) / heard.length : null;
    const models = calls.find((c) => c.models)?.models;

    return (
        <>
            <Head title="Phone calls" />
            <PageHeader
                title="Phone calls"
                description={
                    <>
                        Support calls to Larkspur. Each was written with the answer triage should reach and voiced by ElevenLabs as a two-person call.
                        Start one and listen in: when it ends, ElevenLabs Scribe transcribes the recording and labels who&apos;s who, code turns the
                        transcript into a ticket, and the same triage as the web form takes it from there. The callers, studios and phone numbers are
                        made up.
                    </>
                }
            />

            {errors.call && <p className="bg-warn-soft text-warn mb-6 rounded-md px-4 py-2.5 text-[13px]">{errors.call}</p>}

            {calls.length === 0 ? (
                <Empty>No calls yet. Run php artisan sift:calls:generate, then sift:calls:import.</Empty>
            ) : (
                <>
                    <dl className="text-ink-2 mb-6 flex flex-wrap gap-x-8 gap-y-2 text-[13px]">
                        <div>
                            <dt className="text-ink-3 text-[12px]">Calls</dt>
                            <dd className="text-ink tnum text-[20px]">{calls.length}</dd>
                        </div>
                        {accuracy !== null && (
                            <div>
                                <dt className="text-ink-3 text-[12px]">Words Scribe got right</dt>
                                <dd className="text-ink tnum text-[20px]">{pct(accuracy, 1)}</dd>
                            </div>
                        )}
                        <div>
                            <dt className="text-ink-3 text-[12px]">Triage fully right</dt>
                            <dd className="text-ink tnum text-[20px]">
                                {triaged.length ? `${allRight} of ${triaged.length}` : 'Waiting for triage'}
                            </dd>
                        </div>
                        {models && (
                            <div>
                                <dt className="text-ink-3 text-[12px]">ElevenLabs models</dt>
                                <dd className="text-ink-2 font-code pt-1.5 text-[12px]">
                                    {models.dialogue} · {models.transcribe}
                                </dd>
                            </div>
                        )}
                    </dl>

                    <div className="space-y-6">
                        {calls.map((call) => (
                            <Card key={call.slug} id={call.slug}>
                                <CardHeader
                                    title={call.title}
                                    meta={`${call.caller.about ?? ''}${call.duration_seconds ? `, ${seconds(call.duration_seconds)}` : ''}`}
                                />
                                <div className="px-5 pb-5">
                                    <CallSession call={call} live={live_transcription} />
                                    <div className="mt-5 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                                        <details className="group">
                                            <summary className="text-ink-2 hover:text-ink cursor-pointer text-[13px] select-none">
                                                The recording and what Scribe heard
                                            </summary>
                                            <div className="mt-4">
                                                <CallPlayer call={call} />
                                            </div>
                                        </details>
                                        <aside className="lg:border-line lg:border-l lg:pl-6">
                                            <p className="text-ink-3 mb-2 text-[12px]">The ticket imported with the demo</p>
                                            <CallOutcome call={call} />
                                            {call.why && <p className="text-ink-3 mt-3 text-[12px] leading-5">{call.why}</p>}
                                        </aside>
                                    </div>
                                </div>
                            </Card>
                        ))}
                    </div>

                    <p className="text-ink-3 mt-6 text-[12px]">Voices designed with ElevenLabs Voice Design; transcription by ElevenLabs Scribe.</p>
                </>
            )}
        </>
    );
}

/**
 * Start call: play the recording as if you were listening in. When it ends
 * (or you hang up), the server transcribes it, makes the ticket, and sends
 * you to the ticket page to watch triage.
 */
function CallSession({ call, live }: { call: CallData; live: boolean }) {
    const audio = useRef<HTMLAudioElement>(null);
    const [state, setState] = useState<'idle' | 'calling' | 'transcribing'>('idle');
    const [elapsed, setElapsed] = useState(0);
    const duration = call.duration_seconds ?? 0;

    useEffect(() => {
        if (state === 'calling') void audio.current?.play();
    }, [state]);

    const putThrough = () => {
        audio.current?.pause();
        setState('transcribing');
        // Hold the modal up for a beat, so it reads as a step and not a flash
        // when the server answers quickly.
        window.setTimeout(
            () => router.post(`/calls/${call.slug}/start`, {}, { onError: () => setState('idle'), onCancel: () => setState('idle') }),
            900,
        );
    };

    return (
        <div className={cn('rounded-md border px-4 py-3', state === 'idle' ? 'border-line' : 'border-accent-line bg-accent-soft')}>
            <audio
                ref={audio}
                src={call.audio_url}
                preload="none"
                onTimeUpdate={(e) => setElapsed(e.currentTarget.currentTime)}
                onEnded={() => state === 'calling' && putThrough()}
            />
            {state === 'idle' && (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-ink-2 text-[13px]">
                        {call.caller.name} is calling Larkspur support. Listen in, then watch the ticket get made and triaged.
                    </p>
                    <Button
                        variant="accent"
                        onClick={() => {
                            setElapsed(0);
                            if (audio.current) audio.current.currentTime = 0;
                            setState('calling');
                        }}
                    >
                        <Phone className="size-4" strokeWidth={1.5} />
                        Start call
                    </Button>
                </div>
            )}
            {state === 'calling' && (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <span className="relative flex size-2.5">
                            <span className="bg-accent absolute inline-flex size-full animate-ping rounded-full opacity-60" />
                            <span className="bg-accent relative inline-flex size-2.5 rounded-full" />
                        </span>
                        <span className="text-ink text-[13px]">On the line with {call.caller.name}</span>
                        <span className="text-ink-3 tnum text-[12px]">
                            {seconds(elapsed)} / {seconds(duration)}
                        </span>
                    </div>
                    <Button variant="secondary" onClick={putThrough}>
                        <PhoneOff className="size-4" strokeWidth={1.5} />
                        Hang up
                    </Button>
                </div>
            )}
            {state === 'transcribing' && <p className="text-ink-2 text-[13px]">Call ended.</p>}
            {state === 'transcribing' && <MovingToTriage call={call} live={live} />}
        </div>
    );
}

/** After the call: what happens between hanging up and the ticket page, so the jump isn't a surprise. */
function MovingToTriage({ call, live }: { call: CallData; live: boolean }) {
    const steps = [
        { label: `Call with ${call.caller.name ?? 'the caller'} ended`, done: true },
        {
            label: live
                ? 'Scribe is transcribing the recording and labelling who said what'
                : 'Making the ticket from the transcript Scribe made earlier',
            done: false,
        },
        { label: 'Moving to triage', done: false, waiting: true },
    ];
    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-[rgb(15_15_15/0.35)] p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="moving-to-triage"
        >
            <div className="bg-card w-full max-w-md rounded-[var(--radius-card)] p-6 shadow-xl">
                <h2 id="moving-to-triage" className="text-ink text-[16px] font-medium">
                    Moving to triage
                </h2>
                <p className="text-ink-3 mt-1 text-[13px] leading-5">The ticket opens next, with Haiku sorting it as you watch.</p>
                <ol className="mt-5 space-y-3" aria-live="polite">
                    {steps.map((s, i) => (
                        <li key={i} className={cn('flex items-start gap-3 text-[13px] leading-5', s.waiting ? 'text-ink-3' : 'text-ink')}>
                            <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center">
                                {s.done ? (
                                    <Check className="text-good size-4" strokeWidth={2} />
                                ) : s.waiting ? (
                                    <span className="bg-line-strong size-1.5 rounded-full" />
                                ) : (
                                    <Loader2 className="text-accent size-4 animate-spin" strokeWidth={2} />
                                )}
                            </span>
                            {s.label}
                        </li>
                    ))}
                </ol>
            </div>
        </div>
    );
}
