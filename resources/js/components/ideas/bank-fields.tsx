import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export const BANK_TYPES = ['Cheque', 'Savings', 'Transmission', 'Business'];

export type BankData = {
    bank_holder: string;
    bank_name: string;
    bank_account: string;
    bank_branch: string;
    bank_type: string;
};

export interface SavedBank {
    holder: string;
    bank: string;
    branch: string;
    type: string;
    masked: string | null;
}

export const bankDefaults = (saved: SavedBank | null): BankData => ({
    bank_holder: saved?.holder ?? '',
    bank_name: saved?.bank ?? '',
    bank_account: '',
    bank_branch: saved?.branch ?? '',
    bank_type: saved?.type ?? 'Cheque',
});

/**
 * S59 Minutes of 30 Dec, point 1: where an idea seller is paid. Filled in from last time; the account number is never
 * shown again, so leaving it empty keeps the saved one.
 */
export function BankInputs({
    data,
    setData,
    errors,
    savedMask,
}: {
    data: BankData;
    setData: <K extends keyof BankData>(key: K, value: BankData[K]) => void;
    errors: Partial<Record<keyof BankData, string>>;
    savedMask: string | null;
}) {
    const field = (key: keyof BankData, label: string, props: Record<string, unknown> = {}) => (
        <div className="grid gap-1">
            <Label htmlFor={key}>{label}</Label>
            <Input id={key} value={data[key]} onChange={(e) => setData(key, e.target.value)} {...props} />
            <InputError message={errors[key]} />
        </div>
    );
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            {field('bank_holder', 'Name on the account', { autoComplete: 'name' })}
            {field('bank_name', 'Bank', { placeholder: 'e.g. FNB, Capitec, Standard Bank' })}
            {field('bank_account', savedMask ? `Account number (leave empty to keep ${savedMask})` : 'Account number', {
                inputMode: 'numeric',
                autoComplete: 'off',
            })}
            {field('bank_branch', 'Branch code', { inputMode: 'numeric', placeholder: '6 digits' })}
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor="bank_type">Account type</Label>
                <select
                    id="bank_type"
                    className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                    value={data.bank_type}
                    onChange={(e) => setData('bank_type', e.target.value)}
                >
                    {BANK_TYPES.map((t) => (
                        <option key={t}>{t}</option>
                    ))}
                </select>
                <InputError message={errors.bank_type} />
            </div>
            <p className="text-muted-foreground text-xs sm:col-span-2">
                Kept encrypted. Only HQ sees the full number, when paying you from escrow. Buyers never see it.
            </p>
        </div>
    );
}

/** The same fields as a form of their own, for changing the account from a deal. */
export function BankFields({ saved, onDone }: { saved: boolean; onDone?: () => void }) {
    const form = useForm<BankData>(bankDefaults(null));
    return (
        <form
            className="space-y-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('ventures.ideas.bank'), { preserveScroll: true, onSuccess: () => onDone?.() });
            }}
        >
            <BankInputs data={form.data} setData={form.setData} errors={form.errors} savedMask={saved ? 'the saved number' : null} />
            <Button type="submit" size="sm" disabled={form.processing}>
                Save bank details
            </Button>
        </form>
    );
}
