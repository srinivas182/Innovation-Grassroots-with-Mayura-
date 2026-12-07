import { ChipPicker } from '@/components/chip-picker';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type TeamForm = { name: string; description: string; sector: string; province: string; stage: string; languages: string[] };
export type TeamOptions = { sectors: string[]; languages: string[]; provinces: { value: string; label: string }[]; stages: string[] };

export const pretty = (s: string) => s.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** Team details, also used for mentor match scores. */
export function TeamFields({
    data,
    set,
    errors,
    options,
}: {
    data: TeamForm;
    set: <K extends keyof TeamForm>(k: K, v: TeamForm[K]) => void;
    errors: Partial<Record<keyof TeamForm, string>>;
    options: TeamOptions;
}) {
    return (
        <div className="space-y-4">
            <div className="grid gap-1.5">
                <Label htmlFor="name">Team name</Label>
                <Input id="name" value={data.name} onChange={(e) => set('name', e.target.value)} />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="description">What are you working on?</Label>
                <Textarea id="description" rows={2} value={data.description} onChange={(e) => set('description', e.target.value)} />
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                <select aria-label="Sector" className={selectClass} value={data.sector} onChange={(e) => set('sector', e.target.value)}>
                    <option value="">Sector</option>
                    {options.sectors.map((s) => (
                        <option key={s} value={s}>
                            {pretty(s)}
                        </option>
                    ))}
                </select>
                <select aria-label="Province" className={selectClass} value={data.province} onChange={(e) => set('province', e.target.value)}>
                    <option value="">Province</option>
                    {options.provinces.map((p) => (
                        <option key={p.value} value={p.value}>
                            {p.label}
                        </option>
                    ))}
                </select>
                <select aria-label="Stage" className={selectClass} value={data.stage} onChange={(e) => set('stage', e.target.value)}>
                    <option value="">Stage</option>
                    {options.stages.map((s) => (
                        <option key={s} value={s}>
                            {pretty(s)}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label>Languages the team speaks</Label>
                <ChipPicker name="Languages" options={options.languages} value={data.languages} onChange={(v) => set('languages', v)} />
            </div>
        </div>
    );
}
