import { cn } from '@/lib/utils';

export interface ThreadEntry {
    id: string;
    /** "me" is the person viewing (right, green); "them" the other side (left); "event" a centred note. */
    side: 'me' | 'them' | 'event';
    text: string;
    label?: string;
    /** Highlights an entry that needs the viewer's reply. */
    waiting?: boolean;
    at?: string;
}

/** S36 A conversation as a chat: one place for an application, its questions, answers and decisions. */
export function Thread({ entries }: { entries: ThreadEntry[] }) {
    return (
        <ol className="flex flex-col gap-3">
            {entries.map((e) =>
                e.side === 'event' ? (
                    <li key={e.id} className="bg-card text-muted-foreground self-center rounded-lg px-3 py-1 text-xs">
                        {e.text}
                        {e.at && ` · ${e.at}`}
                    </li>
                ) : (
                    <li
                        key={e.id}
                        className={cn(
                            'max-w-[85%] rounded-2xl px-3 py-2.5',
                            e.side === 'me' ? 'bg-primary text-primary-foreground self-end rounded-br-md' : 'bg-card self-start rounded-bl-md border',
                            e.waiting && 'border-2 border-[#E8A33D]',
                        )}
                    >
                        {e.label && (
                            <p
                                className={cn(
                                    'mb-1 text-xs font-semibold',
                                    e.side === 'me' ? 'text-primary-foreground' : e.waiting ? 'text-[#7A4B00] dark:text-[#F2C46D]' : 'text-primary',
                                )}
                            >
                                {e.label}
                            </p>
                        )}
                        <p className="text-sm leading-relaxed whitespace-pre-line">{e.text}</p>
                        {e.at && (
                            <p className={cn('mt-1 text-[11px]', e.side === 'me' ? 'text-primary-foreground' : 'text-muted-foreground')}>{e.at}</p>
                        )}
                    </li>
                ),
            )}
        </ol>
    );
}

/** S36 Steps across the top of a conversation: Applied → Question → Answer → Decision. */
export function StageBar({ stages, current }: { stages: string[]; current: number }) {
    return (
        <div>
            <div className="flex gap-1" aria-hidden="true">
                {stages.map((s, i) => (
                    <span
                        key={s}
                        className={cn('h-1.5 flex-1 rounded-full', i < current ? 'bg-primary' : i === current ? 'bg-[#E8A33D]' : 'bg-muted')}
                    />
                ))}
            </div>
            <ol className="mt-1.5 grid text-[11px] md:text-xs" style={{ gridTemplateColumns: `repeat(${stages.length}, minmax(0, 1fr))` }}>
                {stages.map((s, i) => (
                    <li
                        key={s}
                        aria-current={i === current ? 'step' : undefined}
                        className={i === current ? 'font-semibold' : 'text-muted-foreground'}
                    >
                        {s}
                    </li>
                ))}
            </ol>
        </div>
    );
}

export interface ConversationData {
    stages: string[];
    current: number;
    entries: ThreadEntry[];
}

/** S41d A stage bar over the chat: quotes, investor questions, idea deals and milestone reviews all read this way. */
export function Conversation({ data, compact = false }: { data: ConversationData; compact?: boolean }) {
    return (
        <div className={compact ? 'space-y-3' : 'space-y-4'}>
            <StageBar stages={data.stages} current={data.current} />
            {data.entries.length > 0 && <Thread entries={data.entries} />}
        </div>
    );
}
