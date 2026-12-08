import { Link } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S15.4 Sends investors to the check they must pass before their first commitment. */
export function InvestorCheckNotice({ back }: { back: string }) {
    return (
        <p className="rounded-lg border border-amber-500 p-3 text-sm">
            Before your first investment, take the short <Link href={`/investor/check?back=${encodeURIComponent(back)}`}>investor check</Link>: your
            investor category and four questions about unlisted shares, escrow and loss.
        </p>
    );
}

/** S15.4 A warning, never a block, when an amount is more than 5% of the net worth the investor gave. */
export function LargeCommitmentWarning({
    amount,
    warnAbove,
    checked,
    onChange,
    error,
}: {
    amount: number;
    warnAbove: number | null;
    checked: boolean;
    onChange: (v: boolean) => void;
    error?: string;
}) {
    if (warnAbove === null || !(amount > warnAbove)) {
        return null;
    }

    return (
        <div className="space-y-2 rounded-lg border border-amber-500 p-3 text-sm">
            <p>
                {zar(amount)} is more than 5% of the net worth you gave us (5% is {zar(warnAbove)}). Most early-stage investments fail; you could lose
                all of it. Consider a smaller amount, or spreading it across several businesses.
            </p>
            <label className="flex items-start gap-2">
                <Checkbox
                    className="mt-0.5"
                    checked={checked}
                    onCheckedChange={(v) => onChange(v === true)}
                    aria-label="I still want to invest this amount"
                />
                I understand and still want to invest this amount.
            </label>
            <InputError message={error} />
        </div>
    );
}
