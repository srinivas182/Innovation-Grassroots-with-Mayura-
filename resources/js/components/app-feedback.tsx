import { router } from '@inertiajs/react';
import { CheckCircle2, PartyPopper, X } from 'lucide-react';
import { Component, useEffect, useState, type ErrorInfo, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Issues 24 Dec: one look for confirmations and success messages everywhere.
 * - askConfirm() replaces the browser's own "site says" popup with the platform's dialog.
 * - Toaster shows a short "Saved" message after a save, where the person is looking, not at the top of a long page.
 * - AppErrorBoundary shows a way back instead of a blank page if a screen fails to draw.
 */

interface ConfirmRequest {
    message: string;
    title: string;
    confirmLabel: string;
    destructive: boolean;
    resolve: (ok: boolean) => void;
}

let show: ((r: ConfirmRequest) => void) | null = null;

/** Ask before doing something. Resolves true when the person confirms. */
export function askConfirm(message: string, options: { title?: string; confirmLabel?: string; destructive?: boolean } = {}): Promise<boolean> {
    return new Promise((resolve) => {
        const request = {
            message,
            title: options.title ?? 'Are you sure?',
            confirmLabel: options.confirmLabel ?? 'Yes, continue',
            destructive: options.destructive ?? false,
            resolve,
        };
        if (show) show(request);
        else resolve(window.confirm(message));
    });
}

export function ConfirmHost() {
    const [request, setRequest] = useState<ConfirmRequest | null>(null);
    useEffect(() => {
        show = setRequest;
        return () => {
            show = null;
        };
    }, []);
    const close = (ok: boolean) => {
        request?.resolve(ok);
        setRequest(null);
    };

    return (
        <Dialog open={request !== null} onOpenChange={(open) => !open && close(false)}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{request?.title}</DialogTitle>
                    <DialogDescription>{request?.message}</DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button variant="outline" className="min-h-11" onClick={() => close(false)}>
                        Cancel
                    </Button>
                    <Button variant={request?.destructive ? 'destructive' : 'default'} className="min-h-11" onClick={() => close(true)} autoFocus>
                        {request?.confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

const WORDS: Record<string, string> = {
    'profile-saved': 'Profile saved.',
    'profile-complete': 'Profile complete.',
    'settings-saved': 'Settings saved.',
    applied: 'Application sent.',
    sent: 'Sent.',
    uploaded: 'Uploaded.',
    withdrawn: 'Withdrawn.',
    voted: 'Vote counted.',
    scored: 'Score saved.',
    reported: 'Report sent. Thank you.',
};
const DONE =
    /-(saved|sent|updated|uploaded|submitted|added|removed|deleted|cancelled|closed|opened|reviewed|posted|published|linked|unlinked|signed|approved|rejected|created|requested|made|announced|confirmed)$/;

/** The words for a status the server flashed, or null for statuses that are not a "done" message. */
export function statusMessage(status: unknown): string | null {
    if (typeof status !== 'string' || status === '' || status === 'welcome') return null;
    if (WORDS[status]) return WORDS[status];
    if (/\s/.test(status) || /\.$/.test(status)) return status;
    if (!DONE.test(status)) return null;
    const text = status.replace(/-/g, ' ');

    return `${text.charAt(0).toUpperCase()}${text.slice(1)}.`;
}

/** Story 27 Dec: a finished milestone or an agreed plan gets a celebration colour and icon. */
const celebrate = (text: string) => /^(Milestone done|The plan is agreed)/.test(text);

const flashOf = (props: unknown) => (props as { flash?: { status?: unknown } } | undefined)?.flash?.status;

export function Toaster({ initial }: { initial?: unknown }) {
    const [toast, setToast] = useState<{ text: string; id: number } | null>(() => {
        const text = statusMessage(flashOf(initial));
        return text ? { text, id: Date.now() } : null;
    });
    useEffect(
        () =>
            router.on('success', (event) => {
                const text = statusMessage(flashOf(event.detail.page.props));
                if (text) setToast({ text, id: Date.now() });
            }),
        [],
    );
    useEffect(() => {
        if (!toast) return;
        const t = window.setTimeout(() => setToast(null), celebrate(toast.text) ? 7000 : 4500);
        return () => window.clearTimeout(t);
    }, [toast]);

    return (
        <div
            aria-live="polite"
            role="status"
            // Retest 28 Dec: success messages appear at the top right on every screen (top, full width on phones).
            className="pointer-events-none fixed inset-x-0 top-16 z-[60] flex justify-center px-4 md:top-4 md:right-4 md:left-auto md:justify-end md:px-0"
        >
            {toast && (
                <div
                    key={toast.id}
                    className={`pointer-events-auto flex min-h-12 max-w-md items-center gap-3 rounded-xl px-4 py-2 text-sm font-medium shadow-lg ${
                        celebrate(toast.text) ? 'bg-[#f6c453] text-[#3d2a00]' : 'bg-[#0b4f43] text-white'
                    }`}
                >
                    {celebrate(toast.text) ? (
                        <PartyPopper className="size-5 shrink-0" aria-hidden="true" />
                    ) : (
                        <CheckCircle2 className="size-5 shrink-0" aria-hidden="true" />
                    )}
                    <span>{toast.text}</span>
                    <button
                        type="button"
                        aria-label="Close"
                        className="-mr-2 flex size-9 items-center justify-center rounded-md hover:bg-white/10"
                        onClick={() => setToast(null)}
                    >
                        <X className="size-4" aria-hidden="true" />
                    </button>
                </div>
            )}
        </div>
    );
}

export class AppErrorBoundary extends Component<{ children: ReactNode; onChunkError: () => void }, { failed: boolean }> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    componentDidCatch(error: Error, info: ErrorInfo) {
        if (/dynamically imported module|Failed to fetch|Importing a module script failed|ChunkLoadError/i.test(String(error?.message))) {
            this.props.onChunkError();
        }
        console.error(error, info.componentStack);
    }

    render() {
        if (!this.state.failed) return this.props.children;

        return (
            <main className="flex min-h-screen flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-bold">This page did not load properly</h1>
                <p className="text-muted-foreground max-w-sm text-sm">The site may have just been updated. Reloading usually fixes it.</p>
                <div className="flex gap-2">
                    <Button className="min-h-11" onClick={() => window.location.reload()}>
                        Reload
                    </Button>
                    <Button variant="outline" className="min-h-11" onClick={() => (window.location.href = '/dashboard')}>
                        Go home
                    </Button>
                </div>
            </main>
        );
    }
}
