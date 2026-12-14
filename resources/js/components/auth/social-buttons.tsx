import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

function GoogleMark() {
    return (
        <svg viewBox="0 0 48 48" className="size-5" aria-hidden>
            <path
                fill="#FFC107"
                d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"
            />
            <path
                fill="#FF3D00"
                d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"
            />
            <path
                fill="#4CAF50"
                d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"
            />
            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z" />
        </svg>
    );
}

function FacebookMark() {
    return (
        <svg viewBox="0 0 24 24" className="size-5" aria-hidden>
            <path
                fill="#1877F2"
                d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.7 4.53-4.7 1.31 0 2.69.24 2.69.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"
            />
        </svg>
    );
}

const PROVIDERS = {
    google: { label: 'Google', Mark: GoogleMark },
    facebook: { label: 'Facebook', Mark: FacebookMark },
} as const;

/** "Continue with Google / Facebook" buttons, shown only for providers the platform has keys for. */
export function SocialButtons({ verb = 'Continue' }: { verb?: string }) {
    const { socialProviders = [] } = usePage<SharedData & { socialProviders?: string[] }>().props;
    const providers = socialProviders.filter((p): p is keyof typeof PROVIDERS => p in PROVIDERS);

    if (providers.length === 0) return null;

    return (
        <div className="grid gap-3">
            <div className={providers.length > 1 ? 'grid gap-3 sm:grid-cols-2' : 'grid'}>
                {providers.map((p) => {
                    const { label, Mark } = PROVIDERS[p];
                    return (
                        <a
                            key={p}
                            href={route('identity.social.redirect', p)}
                            className="bg-background hover:bg-muted focus-visible:ring-ring inline-flex h-11 items-center justify-center gap-3 rounded-lg border text-sm font-semibold shadow-xs transition-colors focus-visible:ring-2 focus-visible:outline-hidden"
                        >
                            <Mark />
                            <span>
                                <span className={providers.length > 1 ? 'sm:hidden' : undefined}>{verb} with </span>
                                {label}
                            </span>
                        </a>
                    );
                })}
            </div>
            <div className="text-muted-foreground flex items-center gap-3 text-xs tracking-wider uppercase">
                <span className="bg-border h-px flex-1" />
                or with email
                <span className="bg-border h-px flex-1" />
            </div>
        </div>
    );
}
