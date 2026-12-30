import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';

import InputError from '@/components/input-error';
import { pretty } from '@/components/teams/team-fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type Criterion = { name: string; weight: number };
export type ChallengeForm = {
    title: string;
    summary: string;
    brief: string;
    sector: string;
    prize_description: string;
    prize_value: string;
    criteria: Criterion[];
    pathways: string[];
    nda_required: boolean;
    nda_text: string;
    opens_at: string;
    closes_at: string;
    sponsor_organisation_id: string;
};
export type ChallengeOptions = { sectors: string[]; pathways: Record<string, string>; sponsors?: { id: number; name: string }[] };
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export const emptyChallenge: ChallengeForm = {
    title: '',
    summary: '',
    brief: '',
    sector: '',
    prize_description: '',
    prize_value: '',
    criteria: [
        { name: 'Impact on the problem', weight: 40 },
        { name: 'Feasibility', weight: 30 },
        { name: 'Originality', weight: 30 },
    ],
    pathways: ['mentoring', 'pilot'],
    nda_required: false,
    nda_text: '',
    opens_at: '',
    closes_at: '',
    sponsor_organisation_id: '',
};

/** CO-03 Challenge brief: prize, judging criteria with weights, dates, optional NDA and winner pathways. */
export function ChallengeFormFields({
    initial,
    options,
    submitLabel,
    onSubmit,
    lockedCriteria = false,
}: {
    initial: ChallengeForm;
    options: ChallengeOptions;
    submitLabel: string;
    onSubmit: (form: ReturnType<typeof useForm<ChallengeForm>>) => void;
    lockedCriteria?: boolean;
}) {
    const form = useForm<ChallengeForm>(initial);
    const errors = form.errors as Record<string, string | undefined>;
    const setCriterion = (i: number, patch: Partial<Criterion>) =>
        form.setData(
            'criteria',
            form.data.criteria.map((c, j) => (j === i ? { ...c, ...patch } : c)),
        );

    return (
        <form
            className="bg-card space-y-4 rounded-xl border p-4 md:p-6"
            onSubmit={(e) => {
                e.preventDefault();
                onSubmit(form);
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="title">Title</Label>
                <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                <InputError message={errors.title} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="summary">One-line summary</Label>
                <Input id="summary" value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                <InputError message={errors.summary} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="brief">The brief: the problem, who has it, what a good answer looks like</Label>
                <Textarea id="brief" rows={8} value={form.data.brief} onChange={(e) => form.setData('brief', e.target.value)} />
                <InputError message={errors.brief} />
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="sector">Sector</Label>
                    <select id="sector" className={selectClass} value={form.data.sector} onChange={(e) => form.setData('sector', e.target.value)}>
                        <option value="">Any</option>
                        {options.sectors.map((s) => (
                            <option key={s} value={s}>
                                {pretty(s)}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="opens_at">Opens</Label>
                    <DateInput id="opens_at" value={form.data.opens_at} onValue={(v) => form.setData('opens_at', v)} />
                    <InputError message={errors.opens_at} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="closes_at">Closes</Label>
                    <DateInput id="closes_at" value={form.data.closes_at} onValue={(v) => form.setData('closes_at', v)} />
                    <InputError message={errors.closes_at} />
                </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-[1fr_200px]">
                <div className="grid gap-1.5">
                    <Label htmlFor="prize_description">Prize</Label>
                    <Input
                        id="prize_description"
                        placeholder="e.g. R50 000 and a paid pilot"
                        value={form.data.prize_description}
                        onChange={(e) => form.setData('prize_description', e.target.value)}
                    />
                    <InputError message={errors.prize_description} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="prize_value">Prize value (R, optional)</Label>
                    <Input
                        id="prize_value"
                        type="number"
                        min={0}
                        value={form.data.prize_value}
                        onChange={(e) => form.setData('prize_value', e.target.value)}
                    />
                </div>
            </div>
            {(options.sponsors ?? []).length > 0 && (
                <div className="grid gap-1.5">
                    <Label htmlFor="sponsor_organisation_id">Prize sponsor (optional)</Label>
                    <select
                        id="sponsor_organisation_id"
                        className={selectClass}
                        value={form.data.sponsor_organisation_id}
                        onChange={(e) => form.setData('sponsor_organisation_id', e.target.value)}
                    >
                        <option value="">No sponsor: we fund the prize</option>
                        {(options.sponsors ?? []).map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.sponsor_organisation_id} />
                    <span className="text-muted-foreground text-xs">
                        The sponsor is named on the challenge and sees its reach as totals, never people’s details.
                    </span>
                </div>
            )}
            <p className="text-muted-foreground text-xs">
                Your organisation (or the sponsor) pays prizes directly to winners. Grassroots Enterprise never holds prize money.
            </p>
            <fieldset className="space-y-2" disabled={lockedCriteria}>
                <legend className="text-sm font-medium">Judging criteria and weights {lockedCriteria && '(fixed once people have entered)'}</legend>
                {form.data.criteria.map((c, i) => (
                    <div key={i} className="flex gap-2">
                        <Input aria-label={`Criterion ${i + 1}`} value={c.name} onChange={(e) => setCriterion(i, { name: e.target.value })} />
                        <Input
                            aria-label={`Weight ${i + 1}`}
                            type="number"
                            className="w-24"
                            min={1}
                            max={100}
                            value={c.weight}
                            onChange={(e) => setCriterion(i, { weight: Number(e.target.value) })}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-11 shrink-0"
                            aria-label="Remove criterion"
                            onClick={() =>
                                form.setData(
                                    'criteria',
                                    form.data.criteria.filter((_, j) => j !== i),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                {form.data.criteria.length < 8 && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => form.setData('criteria', [...form.data.criteria, { name: '', weight: 10 }])}
                    >
                        <Plus className="size-4" /> Add criterion
                    </Button>
                )}
                <InputError message={errors.criteria ?? Object.entries(errors).find(([key]) => key.startsWith('criteria.'))?.[1]} />
            </fieldset>
            <fieldset className="space-y-2">
                <legend className="text-sm font-medium">What winners get next</legend>
                {Object.entries(options.pathways).map(([k, label]) => (
                    <label key={k} className="flex min-h-11 items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.pathways.includes(k)}
                            onCheckedChange={(v) =>
                                form.setData('pathways', v === true ? [...form.data.pathways, k] : form.data.pathways.filter((p) => p !== k))
                            }
                            aria-label={label}
                        />
                        {label}
                    </label>
                ))}
                <InputError message={errors.pathways} />
            </fieldset>
            <fieldset className="space-y-2" disabled={lockedCriteria}>
                <label className="flex min-h-11 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.nda_required}
                        onCheckedChange={(v) => form.setData('nda_required', v === true)}
                        aria-label="Protect entries with an NDA"
                    />
                    Protect entries with a non-disclosure agreement (your judges and admins accept it before seeing entries)
                </label>
                {form.data.nda_required && (
                    <Textarea
                        aria-label="NDA text"
                        rows={4}
                        placeholder="Confidentiality terms"
                        value={form.data.nda_text}
                        onChange={(e) => form.setData('nda_text', e.target.value)}
                    />
                )}
                <InputError message={errors.nda_text} />
            </fieldset>
            <Button type="submit" disabled={form.processing}>
                {submitLabel}
            </Button>
        </form>
    );
}
