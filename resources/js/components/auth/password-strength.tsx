import { cn } from '@/lib/utils';

/** Scores a password 0-4 from length and the mix of character types. */
export function passwordScore(password: string): number {
    if (!password) return 0;
    let score = 0;
    if (password.length >= 8) score++;
    if (password.length >= 12) score++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score++;
    if (/\d/.test(password) && /[^A-Za-z0-9]/.test(password)) score++;
    return Math.min(score, 4);
}

const LABELS = ['Too short', 'Weak', 'Fair', 'Good', 'Strong'];
const COLOURS = ['bg-red-500', 'bg-red-500', 'bg-amber-500', 'bg-emerald-500', 'bg-emerald-600'];

/** Four-segment strength meter with a word and a tip, shown under a new password. */
export function PasswordStrength({ password }: { password: string }) {
    if (!password) return null;
    const score = password.length < 8 ? 0 : passwordScore(password);

    return (
        <div className="grid gap-1.5" aria-live="polite">
            <div className="grid grid-cols-4 gap-1.5" aria-hidden>
                {[1, 2, 3, 4].map((i) => (
                    <span key={i} className={cn('h-1.5 rounded-full transition-colors', i <= Math.max(score, 1) ? COLOURS[score] : 'bg-muted')} />
                ))}
            </div>
            <p className="text-muted-foreground text-xs">
                <span className="text-foreground font-medium">{LABELS[score]}.</span>{' '}
                {score < 3 ? 'Use 12 or more characters with upper and lower case, a number and a symbol.' : 'Nice: hard to guess.'}
            </p>
        </div>
    );
}
