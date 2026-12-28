import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { label } from '@/lib/labels';

export interface IdeaFields {
    title: string;
    teaser: string;
    body: string;
    sector: string;
    deal: string;
    asking_price: string;
    problem: string;
    readiness: string;
    [key: string]: string;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S8-C1 The fields of an idea, shared by "new idea" and "edit draft". */
export function IdeaForm({
    data,
    setData,
    errors,
    sectors,
    deals,
    hideSector = false,
}: {
    data: IdeaFields;
    setData: (key: keyof IdeaFields, value: string) => void;
    errors: Partial<Record<keyof IdeaFields, string>>;
    sectors: string[];
    deals: Record<string, string>;
    hideSector?: boolean;
}) {
    return (
        <div className="space-y-3 text-sm">
            <label className="block space-y-1">
                <span>Title</span>
                <Input value={data.title} onChange={(e) => setData('title', e.target.value)} />
                <InputError message={errors.title} />
            </label>
            <label className="block space-y-1">
                <span>Teaser: what buyers see before the NDA (do not give the idea away)</span>
                <Textarea rows={3} value={data.teaser} onChange={(e) => setData('teaser', e.target.value)} />
                <InputError message={errors.teaser} />
            </label>
            <label className="block space-y-1">
                <span>The problem it solves (shown to buyers before the NDA, optional)</span>
                <Textarea rows={2} value={data.problem} onChange={(e) => setData('problem', e.target.value)} />
                <InputError message={errors.problem} />
            </label>
            <label className="block space-y-1">
                <span>The full idea: only buyers who sign the NDA see this (at least 200 characters)</span>
                <Textarea rows={10} value={data.body} onChange={(e) => setData('body', e.target.value)} aria-describedby="body-count" />
                {/* QA E2E-13 The minimum is shown up front, with a live count. */}
                <span
                    id="body-count"
                    className={data.body.length < 200 ? 'text-muted-foreground block text-xs' : 'block text-xs text-green-700 dark:text-green-300'}
                >
                    {data.body.length < 200 ? `${data.body.length} of 200 characters needed` : `${data.body.length} characters`}
                </span>
                <InputError message={errors.body} />
            </label>
            <div className="grid gap-3 sm:grid-cols-3">
                <label className={hideSector ? 'hidden' : 'space-y-1'}>
                    <span>Sector</span>
                    <select className={selectClass} value={data.sector} onChange={(e) => setData('sector', e.target.value)}>
                        <option value="">Choose</option>
                        {sectors.map((s) => (
                            <option key={s} value={s}>
                                {label(s)}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.sector} />
                </label>
                <label className="space-y-1">
                    <span>Open to</span>
                    <select className={selectClass} value={data.deal} onChange={(e) => setData('deal', e.target.value)}>
                        {Object.entries(deals).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    <span>Asking price (R, optional)</span>
                    <Input type="number" min={1000} value={data.asking_price} onChange={(e) => setData('asking_price', e.target.value)} />
                    <InputError message={errors.asking_price} />
                </label>
            </div>
        </div>
    );
}
