import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/**
 * S59 Minutes of 30 Dec: HQ's two steps on an idea sale, each with its own receipt.
 * "received": check the buyer's proof, upload HQ's receipt, then Transaction completed (invoice and certificate are issued).
 * "released": pay the seller, upload the payout slip (the seller sees it), then Mark seller paid.
 */
export function IdeaDealAction({ id, step, reference }: { id: number; step: 'received' | 'released'; reference: string | null }) {
    const form = useForm<{ action: string; note: string; receipt: File | null }>({ action: step, note: '', receipt: null });
    const received = step === 'received';
    return (
        <form
            className="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-start"
            onSubmit={(e) => {
                e.preventDefault();
                // S64 Mohit 31 Dec, point 5: always send the step shown now (the form used to keep the first step after a success).
                form.transform((d) => ({ ...d, action: step }));
                form.post(route('ventures.admin.idea-deals.act', id), { preserveScroll: true, forceFormData: true });
            }}
        >
            <div>
                <label className="text-xs font-medium" htmlFor={`receipt-${id}`}>
                    {received ? 'HQ receipt (money received)' : 'Payout slip for the seller'}
                </label>
                <input
                    id={`receipt-${id}`}
                    type="file"
                    accept="application/pdf,image/png,image/jpeg"
                    className="mt-1 block w-full text-xs"
                    onChange={(e) => form.setData('receipt', e.target.files?.[0] ?? null)}
                />
                <InputError message={form.errors.receipt} />
            </div>
            <div>
                <label className="text-xs font-medium" htmlFor={`note-${id}`}>
                    Partner reference
                </label>
                <Input
                    id={`note-${id}`}
                    placeholder={`Reference for ${reference ?? 'this deal'}`}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                <InputError message={form.errors.note} />
            </div>
            <Button type="submit" size="sm" className="sm:mt-5" disabled={form.processing}>
                {received ? 'Transaction completed' : 'Mark seller paid'}
            </Button>
        </form>
    );
}
