import { useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';

/** "Send a new code" with a 60-second countdown, and an optional switch to the other channel. */
export function ResendCode({
    onResend,
    processing,
    channel,
    onSwitchChannel,
    seconds = 60,
}: {
    onResend: (done: () => void) => void;
    processing: boolean;
    channel?: 'whatsapp' | 'sms';
    onSwitchChannel?: (channel: 'whatsapp' | 'sms', done: () => void) => void;
    seconds?: number;
}) {
    const [left, setLeft] = useState(seconds);

    useEffect(() => {
        if (left <= 0) return;
        const t = window.setTimeout(() => setLeft((s) => s - 1), 1000);
        return () => window.clearTimeout(t);
    }, [left]);

    const restart = () => setLeft(seconds);
    const other = channel === 'sms' ? 'whatsapp' : 'sms';

    return (
        <div className="flex flex-col items-center gap-1 text-sm">
            {left > 0 ? (
                <p className="text-muted-foreground" aria-live="polite">
                    Didn&apos;t get it? You can ask for a new code in{' '}
                    <span className="text-foreground font-semibold tabular-nums">0:{String(left).padStart(2, '0')}</span>
                </p>
            ) : (
                <div className="flex flex-wrap items-center justify-center gap-1">
                    <Button variant="link" size="sm" className="h-auto px-1" disabled={processing} onClick={() => onResend(restart)}>
                        Send a new code
                    </Button>
                    {channel && onSwitchChannel && (
                        <>
                            <span className="text-muted-foreground">or</span>
                            <Button
                                variant="link"
                                size="sm"
                                className="h-auto px-1"
                                disabled={processing}
                                onClick={() => onSwitchChannel(other, restart)}
                            >
                                send it by {other === 'whatsapp' ? 'WhatsApp' : 'SMS'} instead
                            </Button>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}
